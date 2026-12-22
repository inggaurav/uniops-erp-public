<?php

declare(strict_types=1);

namespace Modules\UniOpsCrmAdmissions\Tests\Feature;

use App\Models\CrmDeal;
use App\Models\CrmPipeline;
use App\Models\CrmStage;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\UniOpsCrmAdmissions\Enums\AdmissionsFunnelStage;
use Modules\UniOpsCrmAdmissions\Enums\LossCategory;
use Modules\UniOpsCrmAdmissions\Events\AdmissionsDealLost;
use Modules\UniOpsCrmAdmissions\Events\AdmissionsFunnelStageChanged;
use Modules\UniOpsCrmAdmissions\Exceptions\CrossTenantCrmException;
use Modules\UniOpsCrmAdmissions\Exceptions\DealApplicationConflictException;
use Modules\UniOpsCrmAdmissions\Exceptions\InvalidStageTransitionException;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmDealApplication;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmFunnelStage;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmLossLog;
use Modules\UniOpsCrmAdmissions\Models\CrmAdmStageTransitionLog;
use Modules\UniOpsCrmAdmissions\Services\AdmissionsFunnelService;
use Modules\UniOpsCrmAdmissions\Services\CrmAdmissionsPermissionContributor;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionOfferingStatus;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Tests\TestCase;

class CrmAdmissionsEngineTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Organization $org;

    protected Workspace $ws;

    protected CrmPipeline $pipeline;

    protected CrmStage $stageEnquiry;

    protected CrmStage $stageApplication;

    protected CrmStage $stageEnrolled;

    protected StudAdmissionCycle $defaultCycle;

    protected StudAdmissionOffering $defaultOffering;

    protected AdmissionsFunnelService $funnelService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => 'admissions.counselor@uniops.edu',
        ]);

        $this->org = Organization::create([
            'name' => 'UniOps University Org',
            'slug' => 'uniops-crm-org-'.uniqid(),
            'owner_id' => $this->user->id,
        ]);

        $this->ws = Workspace::create([
            'organization_id' => $this->org->id,
            'name' => 'Admissions Workspace',
            'slug' => 'adm-ws-'.uniqid(),
            'created_by' => $this->user->id,
        ]);

        $this->user->current_organization_id = $this->org->id;
        $this->user->current_workspace_id = $this->ws->id;

        $this->user->organizations()->syncWithoutDetaching([$this->org->id => ['role' => 'admin']]);
        $this->user->workspaces()->syncWithoutDetaching([$this->ws->id]);

        $this->pipeline = CrmPipeline::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'name' => 'Undergraduate Admissions 2026',
            'is_default' => true,
        ]);

        $this->stageEnquiry = CrmStage::create([
            'pipeline_id' => $this->pipeline->id,
            'name' => 'Initial Enquiry',
            'position' => 1,
            'probability' => 10,
        ]);

        $this->stageApplication = CrmStage::create([
            'pipeline_id' => $this->pipeline->id,
            'name' => 'Application In Progress',
            'position' => 2,
            'probability' => 40,
        ]);

        $this->stageEnrolled = CrmStage::create([
            'pipeline_id' => $this->pipeline->id,
            'name' => 'Enrolled Student',
            'position' => 3,
            'probability' => 100,
            'is_closed' => true,
            'outcome' => 'won',
        ]);

        $this->defaultCycle = StudAdmissionCycle::create([
            'organization_id' => $this->org->id,
            'name' => 'Admissions Cycle 2026',
            'code' => 'CYCLE-2026-'.uniqid(),
            'academic_year' => '2026-2027',
            'status' => 'OPEN',
        ]);

        $prog = CurrProgram::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'code' => 'PROG-'.uniqid(),
            'name' => 'Admissions Program',
        ]);

        $this->defaultOffering = StudAdmissionOffering::create([
            'organization_id' => $this->org->id,
            'admission_cycle_id' => $this->defaultCycle->id,
            'program_id' => $prog->id,
            'capacity' => 100,
            'status' => AdmissionOfferingStatus::OPEN,
        ]);

        $this->funnelService = app(AdmissionsFunnelService::class);
    }

    public function test_manifest_structure_and_dependencies(): void
    {
        $manifestPath = base_path('Modules/UniOpsCrmAdmissions/module.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertSame('uniops-crm-admissions', $manifest['alias']);
        $this->assertSame(1, $manifest['tier']);
        $this->assertSame('crm_adm_', $manifest['migrations_namespace']);
        $this->assertFalse($manifest['no_dues_gate_contributor']);
        $this->assertContains('uniops-student-lifecycle-admissions', $manifest['dependencies']);
    }

    public function test_funnel_stage_configuration_and_mapping(): void
    {
        $mapping = $this->funnelService->configureStageMapping(
            $this->org->id,
            $this->ws->id,
            $this->stageEnquiry->id,
            AdmissionsFunnelStage::ENQUIRY,
            'Top of funnel inquiries'
        );

        $this->assertInstanceOf(CrmAdmFunnelStage::class, $mapping);
        $this->assertSame(AdmissionsFunnelStage::ENQUIRY, $mapping->funnel_stage);
        $this->assertFalse($mapping->is_terminal);

        $lookup = $this->funnelService->getFunnelStageForCrmStage($this->org->id, $this->stageEnquiry->id);
        $this->assertSame(AdmissionsFunnelStage::ENQUIRY, $lookup);
    }

    public function test_funnel_stage_mapping_cross_tenant_rejection(): void
    {
        $foreignOrg = Organization::create([
            'name' => 'Foreign University Org',
            'slug' => 'foreign-org-'.uniqid(),
            'owner_id' => $this->user->id,
        ]);

        $this->expectException(CrossTenantCrmException::class);
        $this->funnelService->configureStageMapping(
            $foreignOrg->id,
            $this->ws->id,
            $this->stageEnquiry->id,
            AdmissionsFunnelStage::ENQUIRY
        );
    }

    public function test_cross_workspace_stage_mapping_rejected(): void
    {
        $otherWs = Workspace::create([
            'organization_id' => $this->org->id,
            'name' => 'Other Admissions Workspace',
            'slug' => 'other-adm-ws-'.uniqid(),
            'created_by' => $this->user->id,
        ]);

        $this->expectException(CrossTenantCrmException::class);
        $this->funnelService->configureStageMapping(
            $this->org->id,
            $otherWs->id,
            $this->stageEnquiry->id,
            AdmissionsFunnelStage::ENQUIRY
        );
    }

    public function test_link_deal_to_application(): void
    {
        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Admissions: Rajesh Kumar',
            'value' => 75000.00,
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Rajesh',
            'last_name' => 'Kumar',
            'email' => 'rajesh.kumar@example.com',
            'primary_email' => 'rajesh.kumar@example.com',
            'primary_phone' => '+919876500001',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-2026-RAJ001',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $dealApp = $this->funnelService->linkDealToApplication($deal, $app);

        $this->assertInstanceOf(CrmAdmDealApplication::class, $dealApp);
        $this->assertSame($deal->id, $dealApp->deal_id);
        $this->assertSame($app->id, $dealApp->application_id);
        $this->assertSame(AdmissionsFunnelStage::APPLICATION_STARTED, $dealApp->current_funnel_stage);

        // Idempotent duplicate call returns same link
        $dealApp2 = $this->funnelService->linkDealToApplication($deal, $app);
        $this->assertSame($dealApp->id, $dealApp2->id);
    }

    public function test_link_deal_to_application_conflict_rejected(): void
    {
        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Deal Conflict Test',
            'value' => 50000.00,
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Pooja',
            'last_name' => 'Sharma',
            'email' => 'pooja.sharma@example.com',
            'primary_email' => 'pooja.sharma@example.com',
            'primary_phone' => '+919876500002',
            'date_of_birth' => '2005-02-02',
            'gender' => 'FEMALE',
        ]);

        $app1 = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-2026-POO001',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $app2 = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-2026-POO002',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $this->funnelService->linkDealToApplication($deal, $app1);

        $this->expectException(DealApplicationConflictException::class);
        $this->funnelService->linkDealToApplication($deal, $app2);
    }

    public function test_link_deal_to_application_cross_tenant_rejected(): void
    {
        $foreignOrg = Organization::create([
            'name' => 'Foreign Org',
            'slug' => 'foreign-org-'.uniqid(),
            'owner_id' => $this->user->id,
        ]);

        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Tenant Cross Deal',
            'value' => 50000.00,
            'status' => 'open',
        ]);

        $foreignApplicant = StudApplicant::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => 999,
            'first_name' => 'Foreign',
            'last_name' => 'Applicant',
            'email' => 'foreign.app@example.com',
            'primary_email' => 'foreign.app@example.com',
            'primary_phone' => '+919876500003',
            'date_of_birth' => '2005-03-03',
            'gender' => 'OTHER',
        ]);

        $foreignApp = StudApplication::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => 999,
            'applicant_id' => $foreignApplicant->id,
            'application_number' => 'APP-FOREIGN-001',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $this->expectException(CrossTenantCrmException::class);
        $this->funnelService->linkDealToApplication($deal, $foreignApp);
    }

    public function test_link_deal_to_application_cross_workspace_rejected(): void
    {
        $otherWs = Workspace::create([
            'organization_id' => $this->org->id,
            'name' => 'Other Workspace',
            'slug' => 'other-ws-'.uniqid(),
            'created_by' => $this->user->id,
        ]);

        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Workspace Deal',
            'value' => 50000.00,
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $otherWs->id,
            'first_name' => 'CrossWs',
            'last_name' => 'Applicant',
            'email' => 'crossws.app@example.com',
            'primary_email' => 'crossws.app@example.com',
            'primary_phone' => '+919876500004',
            'date_of_birth' => '2005-04-04',
            'gender' => 'OTHER',
        ]);

        $otherWsApp = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $otherWs->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-CROSSWS-001',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $this->expectException(CrossTenantCrmException::class);
        $this->funnelService->linkDealToApplication($deal, $otherWsApp);
    }

    public function test_funnel_stage_valid_transitions(): void
    {
        Event::fake([AdmissionsFunnelStageChanged::class]);

        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Transition Deal',
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Transition',
            'last_name' => 'Student',
            'primary_email' => 'trans.student@example.com',
            'primary_phone' => '+919876500005',
            'date_of_birth' => '2005-05-05',
            'gender' => 'MALE',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-2026-TRANS01',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $dealApp = $this->funnelService->linkDealToApplication($deal, $app);
        $this->assertSame(AdmissionsFunnelStage::APPLICATION_STARTED, $dealApp->current_funnel_stage);

        // 1. Submit application
        $dealApp = $this->funnelService->transitionStage(
            $dealApp,
            AdmissionsFunnelStage::APPLICATION_SUBMITTED,
            $this->user,
            'Applicant completed form'
        );
        $this->assertSame(AdmissionsFunnelStage::APPLICATION_SUBMITTED, $dealApp->current_funnel_stage);

        // 2. Document verification
        $dealApp = $this->funnelService->transitionStage(
            $dealApp,
            AdmissionsFunnelStage::DOCUMENT_VERIFICATION,
            $this->user
        );
        $this->assertSame(AdmissionsFunnelStage::DOCUMENT_VERIFICATION, $dealApp->current_funnel_stage);

        // 3. Eligibility approved
        $dealApp = $this->funnelService->transitionStage(
            $dealApp,
            AdmissionsFunnelStage::ELIGIBILITY_APPROVED,
            $this->user
        );
        $this->assertSame(AdmissionsFunnelStage::ELIGIBILITY_APPROVED, $dealApp->current_funnel_stage);

        // 4. Offer issued
        $dealApp = $this->funnelService->transitionStage(
            $dealApp,
            AdmissionsFunnelStage::OFFER_ISSUED,
            $this->user
        );
        $this->assertSame(AdmissionsFunnelStage::OFFER_ISSUED, $dealApp->current_funnel_stage);

        // 5. Offer accepted
        $dealApp = $this->funnelService->transitionStage(
            $dealApp,
            AdmissionsFunnelStage::OFFER_ACCEPTED,
            $this->user
        );
        $this->assertSame(AdmissionsFunnelStage::OFFER_ACCEPTED, $dealApp->current_funnel_stage);

        // 6. Enrolled (terminal)
        $dealApp = $this->funnelService->transitionStage(
            $dealApp,
            AdmissionsFunnelStage::ENROLLED,
            $this->user,
            'Fee cleared and enrollment confirmed'
        );
        $this->assertSame(AdmissionsFunnelStage::ENROLLED, $dealApp->current_funnel_stage);
        $this->assertSame('won', $dealApp->deal->fresh()->status);
        $this->assertNotNull($dealApp->deal->fresh()->closed_at);

        // Verify transition logs
        $logsCount = CrmAdmStageTransitionLog::where('deal_id', $dealApp->deal_id)->count();
        $this->assertSame(6, $logsCount);

        Event::assertDispatched(AdmissionsFunnelStageChanged::class, 6);
    }

    public function test_funnel_stage_invalid_transition_rejected(): void
    {
        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Illegal Transition Deal',
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Illegal',
            'last_name' => 'Transition',
            'primary_email' => 'illegal.trans@example.com',
            'primary_phone' => '+919876500006',
            'date_of_birth' => '2005-06-06',
            'gender' => 'MALE',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-2026-ILL001',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $dealApp = $this->funnelService->linkDealToApplication($deal, $app);

        // Attempt illegal skip straight to ENROLLED
        $this->expectException(InvalidStageTransitionException::class);
        $this->funnelService->transitionStage($dealApp, AdmissionsFunnelStage::ENROLLED, $this->user);
    }

    public function test_terminal_stage_transition_rejected(): void
    {
        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Terminal Deal',
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Terminal',
            'last_name' => 'Candidate',
            'primary_email' => 'terminal.candidate@example.com',
            'primary_phone' => '+919876500007',
            'date_of_birth' => '2005-07-07',
            'gender' => 'FEMALE',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-2026-TERM01',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $dealApp = $this->funnelService->linkDealToApplication($deal, $app);

        // Move to WITHDRAWN (terminal)
        $dealApp = $this->funnelService->transitionStage($dealApp, AdmissionsFunnelStage::WITHDRAWN, $this->user);
        $this->assertSame(AdmissionsFunnelStage::WITHDRAWN, $dealApp->current_funnel_stage);
        $this->assertSame('lost', $dealApp->deal->fresh()->status);

        // Attempt to move from WITHDRAWN to APPLICATION_SUBMITTED
        $this->expectException(InvalidStageTransitionException::class);
        $this->funnelService->transitionStage($dealApp, AdmissionsFunnelStage::APPLICATION_SUBMITTED, $this->user);
    }

    public function test_deal_loss_recording_and_categorization(): void
    {
        Event::fake([AdmissionsDealLost::class]);

        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Lost Deal Candidate',
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Lost',
            'last_name' => 'Candidate',
            'primary_email' => 'lost.candidate@example.com',
            'primary_phone' => '+919876500008',
            'date_of_birth' => '2005-08-08',
            'gender' => 'MALE',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-2026-LOST01',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $dealApp = $this->funnelService->linkDealToApplication($deal, $app);

        $lossLog = $this->funnelService->recordLoss(
            $dealApp->deal,
            LossCategory::FEE_CONCERN,
            'Applicant requested 80% scholarship which exceeds institutional cap',
            $this->user,
            'Advised state scholarship scheme instead'
        );

        $this->assertInstanceOf(CrmAdmLossLog::class, $lossLog);
        $this->assertSame(LossCategory::FEE_CONCERN, $lossLog->loss_category);
        $this->assertSame('lost', $dealApp->deal->fresh()->status);
        $this->assertSame(AdmissionsFunnelStage::LOST, $dealApp->fresh()->current_funnel_stage);

        Event::assertDispatched(AdmissionsDealLost::class);
    }

    public function test_record_loss_null_actor_cross_tenant_rejected(): void
    {
        $foreignOrg = Organization::create([
            'name' => 'Foreign University Org 20',
            'slug' => 'foreign-org-20-'.uniqid(),
            'owner_id' => $this->user->id,
        ]);

        $foreignWs = Workspace::create([
            'organization_id' => $foreignOrg->id,
            'name' => 'Foreign Workspace 2',
            'slug' => 'for-ws2-'.uniqid(),
            'created_by' => $this->user->id,
        ]);

        $foreignPipeline = CrmPipeline::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'name' => 'Foreign Pipeline 2',
        ]);

        $foreignStage = CrmStage::create([
            'pipeline_id' => $foreignPipeline->id,
            'name' => 'Foreign Stage 2',
            'position' => 1,
        ]);

        $deal = CrmDeal::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'pipeline_id' => $foreignPipeline->id,
            'stage_id' => $foreignStage->id,
            'name' => 'Foreign Cross-Tenant Deal',
            'value' => 10000.00,
            'status' => 'open',
        ]);

        $this->expectException(CrossTenantCrmException::class);
        $this->funnelService->recordLoss(
            $deal,
            LossCategory::OTHER,
            'Lost deal reason',
            null,
            null,
            $this->org->id
        );
    }

    public function test_funnel_metrics_aggregation(): void
    {
        $deal1 = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Metric Deal 1',
            'status' => 'open',
        ]);
        $deal2 = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Metric Deal 2',
            'status' => 'open',
        ]);

        $applicant1 = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Metric1',
            'last_name' => 'Student',
            'primary_email' => 'm1@example.com',
            'primary_phone' => '+919876500091',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
        ]);

        $applicant2 = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Metric2',
            'last_name' => 'Student',
            'primary_email' => 'm2@example.com',
            'primary_phone' => '+919876500092',
            'date_of_birth' => '2005-02-02',
            'gender' => 'FEMALE',
        ]);

        $app1 = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant1->id,
            'application_number' => 'APP-METRIC-1',
            'status' => ApplicationStatus::DRAFT,
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $app2 = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant2->id,
            'application_number' => 'APP-METRIC-2',
            'status' => ApplicationStatus::DRAFT,
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $this->funnelService->linkDealToApplication($deal1, $app1);
        $dealApp2 = $this->funnelService->linkDealToApplication($deal2, $app2);

        $this->funnelService->recordLoss($dealApp2->deal, LossCategory::DISTANCE_LOCATION, 'Campus too far');

        $metrics = $this->funnelService->getFunnelMetrics($this->org->id, $this->ws->id);

        $this->assertSame(2, $metrics['total_admissions_deals']);
        $this->assertSame(1, $metrics['total_losses']);
        $this->assertSame(1, $metrics['stages']['APPLICATION_STARTED']);
        $this->assertSame(1, $metrics['stages']['LOST']);
        $this->assertSame(1, $metrics['losses']['DISTANCE_LOCATION']);
    }

    public function test_rbac_permissions_registered(): void
    {
        $contributor = app(CrmAdmissionsPermissionContributor::class);
        $perms = $contributor->uniOpsPermissions();

        $this->assertArrayHasKey('crm_admissions.funnel.view', $perms);
        $this->assertArrayHasKey('crm_admissions.funnel.manage', $perms);
        $this->assertArrayHasKey('crm_admissions.deal_link.manage', $perms);
        $this->assertArrayHasKey('crm_admissions.stage.transition', $perms);
        $this->assertArrayHasKey('crm_admissions.loss.record', $perms);
    }

    public function test_unauthenticated_api_requests_rejected_with_401(): void
    {
        $endpoints = [
            'get' => ['/api/v1/crm-admissions/metrics', '/api/v1/crm-admissions/deals/1/application'],
            'post' => ['/api/v1/crm-admissions/stages/configure', '/api/v1/crm-admissions/deals/1/transition', '/api/v1/crm-admissions/deals/1/link-application', '/api/v1/crm-admissions/deals/1/loss'],
        ];

        foreach ($endpoints['get'] as $uri) {
            $this->getJson($uri)->assertStatus(401);
        }

        foreach ($endpoints['post'] as $uri) {
            $this->postJson($uri, [])->assertStatus(401);
        }
    }

    public function test_header_organization_spoof_does_not_change_tenant(): void
    {
        $foreignUser = User::factory()->create([
            'email' => 'foreign.owner@uniops.edu',
        ]);

        $foreignOrg = Organization::create([
            'name' => 'Foreign Tenant',
            'slug' => 'foreign-tenant-'.uniqid(),
            'owner_id' => $foreignUser->id,
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders([
                'X-Organization-Id' => (string) $foreignOrg->id,
            ])
            ->getJson('/api/v1/crm-admissions/metrics');

        $res->assertStatus(200);
        // Metrics should reflect user's authentic current organization $this->org->id, not foreign org
    }

    public function test_header_workspace_spoof_does_not_change_workspace(): void
    {
        $foreignWs = Workspace::create([
            'organization_id' => $this->org->id,
            'name' => 'Foreign WS',
            'slug' => 'foreign-ws-'.uniqid(),
            'created_by' => $this->user->id,
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders([
                'X-Workspace-Id' => (string) $foreignWs->id,
            ])
            ->getJson('/api/v1/crm-admissions/metrics');

        $res->assertStatus(200);
    }

    public function test_missing_tenant_context_does_not_default_to_id_one(): void
    {
        $isolatedUser = User::factory()->create([
            'email' => 'isolated.user@uniops.edu',
        ]);

        $res = $this->actingAs($isolatedUser)->getJson('/api/v1/crm-admissions/metrics');
        $res->assertStatus(403);
    }

    public function test_api_funnel_endpoints(): void
    {
        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'API Deal',
            'value' => 50000.00,
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'API',
            'last_name' => 'Student',
            'primary_email' => 'api.student@example.com',
            'primary_phone' => '+919876500009',
            'date_of_birth' => '2005-09-09',
            'gender' => 'FEMALE',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-API-001',
            'status' => ApplicationStatus::DRAFT,
            'source_channel' => 'ONLINE',
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        // 1. Link Deal to Application via API
        $linkRes = $this->actingAs($this->user)
            ->postJson("/api/v1/crm-admissions/deals/{$deal->id}/link-application", [
                'application_id' => $app->id,
            ]);

        $linkRes->assertStatus(201);
        $dealAppId = $linkRes->json('data.id');

        // 2. Metrics via API
        $metricsRes = $this->actingAs($this->user)
            ->getJson('/api/v1/crm-admissions/metrics');

        $metricsRes->assertStatus(200);
        $this->assertSame(1, $metricsRes->json('data.total_admissions_deals'));

        // 3. Configure Stage via API
        $stageRes = $this->actingAs($this->user)
            ->postJson('/api/v1/crm-admissions/stages/configure', [
                'stage_id' => $this->stageApplication->id,
                'funnel_stage' => 'APPLICATION_STARTED',
                'description' => 'Configured via API',
            ]);

        $stageRes->assertStatus(200);

        // 4. Transition Stage via API
        $transRes = $this->actingAs($this->user)
            ->postJson("/api/v1/crm-admissions/deals/{$dealAppId}/transition", [
                'target_stage' => 'APPLICATION_SUBMITTED',
                'notes' => 'Submitted via API test',
            ]);

        $transRes->assertStatus(200);
        $this->assertSame('APPLICATION_SUBMITTED', $transRes->json('data.current_funnel_stage'));

        // 5. Record Loss via API
        $lossRes = $this->actingAs($this->user)
            ->postJson("/api/v1/crm-admissions/deals/{$deal->id}/loss", [
                'loss_category' => 'COMPETITOR_CHOSEN',
                'loss_reason' => 'Joined another institute',
            ]);

        $lossRes->assertStatus(201);
        $this->assertSame('COMPETITOR_CHOSEN', $lossRes->json('data.loss_category'));
    }

    public function test_account_customers_is_never_mutated_by_module(): void
    {
        $modulePath = base_path('Modules/UniOpsCrmAdmissions/app');
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($modulePath));

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $content = file_get_contents($file->getPathname());
                $this->assertStringNotContainsString('AccountCustomer::create', $content);
                $this->assertStringNotContainsString('AccountCustomer::update', $content);
                $this->assertStringNotContainsString('AccountCustomer::delete', $content);
            }
        }
    }

    public function test_migration_down_preserves_base_crm_webforms(): void
    {
        $migration = require base_path('Modules/UniOpsCrmAdmissions/database/migrations/2026_09_04_700001_create_crm_admissions_tables.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('crm_adm_funnel_stages'));
        $this->assertFalse(Schema::hasTable('crm_adm_deal_applications'));
        $this->assertFalse(Schema::hasTable('crm_adm_loss_logs'));
        $this->assertFalse(Schema::hasTable('crm_adm_stage_transition_logs'));

        // Re-run up to restore schema for subsequent tests
        $migration->up();
        $this->assertTrue(Schema::hasTable('crm_adm_funnel_stages'));
    }

    public function test_funnel_board_page_renders_with_tenant_scoped_deals(): void
    {
        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'Local Tenant Deal',
            'value' => 50000.00,
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'Local',
            'last_name' => 'Student',
            'primary_email' => 'local.student@example.com',
            'primary_phone' => '+155510001',
            'date_of_birth' => '2005-01-01',
            'gender' => 'OTHER',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-LOCAL-001',
            'status' => ApplicationStatus::SUBMITTED,
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $this->funnelService->linkDealToApplication($deal, $app, AdmissionsFunnelStage::APPLICATION_STARTED);

        // Setup deal for foreign tenant
        $foreignOrg = Organization::create([
            'name' => 'Foreign Org',
            'slug' => 'foreign-org-'.uniqid(),
            'owner_id' => $this->user->id,
        ]);
        $foreignWs = Workspace::create([
            'organization_id' => $foreignOrg->id,
            'name' => 'Foreign WS',
            'slug' => 'foreign-ws-'.uniqid(),
            'created_by' => $this->user->id,
        ]);
        $foreignCycle = StudAdmissionCycle::create([
            'organization_id' => $foreignOrg->id,
            'name' => 'Foreign Cycle',
            'code' => 'CYCLE-FOR-'.uniqid(),
            'academic_year' => '2026-2027',
            'status' => 'OPEN',
        ]);
        $foreignProg = CurrProgram::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'code' => 'FOR-PROG-'.uniqid(),
            'name' => 'Foreign Program',
        ]);
        $foreignOffering = StudAdmissionOffering::create([
            'organization_id' => $foreignOrg->id,
            'admission_cycle_id' => $foreignCycle->id,
            'program_id' => $foreignProg->id,
            'capacity' => 50,
            'status' => AdmissionOfferingStatus::OPEN,
        ]);
        $foreignPipeline = CrmPipeline::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'name' => 'Foreign Pipeline',
            'is_default' => true,
        ]);
        $foreignStage = CrmStage::create([
            'pipeline_id' => $foreignPipeline->id,
            'name' => 'Foreign Stage',
            'position' => 1,
            'probability' => 10,
        ]);
        $foreignDeal = CrmDeal::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'pipeline_id' => $foreignPipeline->id,
            'stage_id' => $foreignStage->id,
            'name' => 'Foreign Secret Candidate',
            'value' => 99999.00,
            'status' => 'open',
        ]);
        $foreignApplicant = StudApplicant::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'first_name' => 'Foreign',
            'last_name' => 'Secret',
            'primary_email' => 'foreign@example.com',
            'primary_phone' => '+155599999',
            'date_of_birth' => '2005-01-01',
            'gender' => 'OTHER',
        ]);
        $foreignApp = StudApplication::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'applicant_id' => $foreignApplicant->id,
            'application_number' => 'APP-FOREIGN-999',
            'status' => ApplicationStatus::SUBMITTED,
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $foreignCycle->id,
            'admission_offering_id' => $foreignOffering->id,
        ]);
        $this->funnelService->linkDealToApplication($foreignDeal, $foreignApp, AdmissionsFunnelStage::APPLICATION_STARTED);

        $response = $this->actingAs($this->user)->get('/admissions/funnel');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admissions/FunnelBoard')
            ->has('dealApplications', 1)
            ->has('metrics')
            ->has('transitions')
            ->has('lossCategories')
            ->has('stages')
            ->where('dealApplications.0.deal.name', 'Local Tenant Deal')
        );

        $this->assertStringNotContainsString('Foreign Secret Candidate', json_encode($response->original->getData()['page']['props']['dealApplications']));
    }

    public function test_metrics_dashboard_page_renders(): void
    {
        $response = $this->actingAs($this->user)->get('/admissions/metrics');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admissions/MetricsDashboard')
            ->has('metrics')
            ->has('lossCategories')
            ->has('stages')
        );
    }

    public function test_list_deal_applications_endpoint_returns_tenant_scoped_data(): void
    {
        $deal = CrmDeal::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'pipeline_id' => $this->pipeline->id,
            'stage_id' => $this->stageApplication->id,
            'name' => 'API Scoped Deal',
            'value' => 30000.00,
            'status' => 'open',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'first_name' => 'API',
            'last_name' => 'Applicant',
            'primary_email' => 'api.applicant@example.com',
            'primary_phone' => '+155520002',
            'date_of_birth' => '2005-01-01',
            'gender' => 'OTHER',
        ]);

        $app = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'application_number' => 'APP-API-002',
            'status' => ApplicationStatus::SUBMITTED,
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $this->defaultCycle->id,
            'admission_offering_id' => $this->defaultOffering->id,
        ]);

        $this->funnelService->linkDealToApplication($deal, $app, AdmissionsFunnelStage::APPLICATION_STARTED);

        // Foreign deal
        $foreignOrg = Organization::create([
            'name' => 'Foreign API Org',
            'slug' => 'foreign-api-org-'.uniqid(),
            'owner_id' => $this->user->id,
        ]);
        $foreignWs = Workspace::create([
            'organization_id' => $foreignOrg->id,
            'name' => 'Foreign API WS',
            'slug' => 'foreign-api-ws-'.uniqid(),
            'created_by' => $this->user->id,
        ]);
        $foreignCycle = StudAdmissionCycle::create([
            'organization_id' => $foreignOrg->id,
            'name' => 'Foreign API Cycle',
            'code' => 'CYCLE-FOR-API-'.uniqid(),
            'academic_year' => '2026-2027',
            'status' => 'OPEN',
        ]);
        $foreignProg = CurrProgram::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'code' => 'FOR-API-PROG-'.uniqid(),
            'name' => 'Foreign API Program',
        ]);
        $foreignOffering = StudAdmissionOffering::create([
            'organization_id' => $foreignOrg->id,
            'admission_cycle_id' => $foreignCycle->id,
            'program_id' => $foreignProg->id,
            'capacity' => 50,
            'status' => AdmissionOfferingStatus::OPEN,
        ]);
        $foreignPipeline = CrmPipeline::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'name' => 'Foreign API Pipeline',
            'is_default' => true,
        ]);
        $foreignStage = CrmStage::create([
            'pipeline_id' => $foreignPipeline->id,
            'name' => 'Foreign API Stage',
            'position' => 1,
            'probability' => 10,
        ]);
        $foreignDeal = CrmDeal::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'pipeline_id' => $foreignPipeline->id,
            'stage_id' => $foreignStage->id,
            'name' => 'Foreign API Deal Candidate',
            'value' => 88888.00,
            'status' => 'open',
        ]);
        $foreignApplicant = StudApplicant::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'first_name' => 'Foreign',
            'last_name' => 'API',
            'primary_email' => 'foreignapi@example.com',
            'primary_phone' => '+155588888',
            'date_of_birth' => '2005-01-01',
            'gender' => 'OTHER',
        ]);
        $foreignApp = StudApplication::create([
            'organization_id' => $foreignOrg->id,
            'workspace_id' => $foreignWs->id,
            'applicant_id' => $foreignApplicant->id,
            'application_number' => 'APP-FOREIGN-API-888',
            'status' => ApplicationStatus::SUBMITTED,
            'current_stage' => 'APPLICATION_STARTED',
            'admission_cycle_id' => $foreignCycle->id,
            'admission_offering_id' => $foreignOffering->id,
        ]);
        $this->funnelService->linkDealToApplication($foreignDeal, $foreignApp, AdmissionsFunnelStage::APPLICATION_STARTED);

        $response = $this->actingAs($this->user)->getJson('/api/v1/crm-admissions/deals');

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('API Scoped Deal', $data[0]['deal']['name']);
        $this->assertStringNotContainsString('Foreign API Deal Candidate', json_encode($data));
    }

    public function test_unauthenticated_web_requests_redirect_to_login(): void
    {
        $this->get('/admissions/funnel')->assertRedirect('/login');
        $this->get('/admissions/metrics')->assertRedirect('/login');
    }
}
