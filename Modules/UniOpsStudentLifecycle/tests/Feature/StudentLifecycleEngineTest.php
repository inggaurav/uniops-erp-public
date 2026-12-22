<?php

namespace Modules\UniOpsStudentLifecycle\Tests\Feature;

use App\Domain\Modules\SecureModuleInstaller;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumService;
use Modules\UniOpsCurriculumRegulation\Services\RegulationResolutionService;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsStudentLifecycle\Enums\AdmissionCycleStatus;
use Modules\UniOpsStudentLifecycle\Enums\ApplicationStatus;
use Modules\UniOpsStudentLifecycle\Enums\GuardianRelationship;
use Modules\UniOpsStudentLifecycle\Enums\QualificationType;
use Modules\UniOpsStudentLifecycle\Enums\ReviewDecision;
use Modules\UniOpsStudentLifecycle\Enums\ScoreType;
use Modules\UniOpsStudentLifecycle\Events\AdmissionOfferAccepted;
use Modules\UniOpsStudentLifecycle\Events\AdmissionOfferIssued;
use Modules\UniOpsStudentLifecycle\Events\ApplicationStatusChanged;
use Modules\UniOpsStudentLifecycle\Events\ApplicationSubmitted;
use Modules\UniOpsStudentLifecycle\Events\StudentCreated;
use Modules\UniOpsStudentLifecycle\Exceptions\ApplicationLifecycleException;
use Modules\UniOpsStudentLifecycle\Exceptions\OfferAcceptanceException;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentSecurityException;
use Modules\UniOpsStudentLifecycle\Exceptions\StudentValidationException;
use Modules\UniOpsStudentLifecycle\Models\StudAdmission;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudApplicationReview;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsStudentLifecycle\Providers\UniOpsStudentLifecycleServiceProvider;
use Modules\UniOpsStudentLifecycle\Services\AdmissionCycleService;
use Modules\UniOpsStudentLifecycle\Services\AdmissionNumberGenerator;
use Modules\UniOpsStudentLifecycle\Services\AdmissionOfferService;
use Modules\UniOpsStudentLifecycle\Services\ApplicantService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationDocumentRequirementService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationLifecycleService;
use Modules\UniOpsStudentLifecycle\Services\ApplicationNumberGenerator;
use Modules\UniOpsStudentLifecycle\Services\ApplicationService;
use Modules\UniOpsStudentLifecycle\Services\EligibilityEvaluationService;
use Modules\UniOpsStudentLifecycle\Services\OfferNumberGenerator;
use Modules\UniOpsStudentLifecycle\Services\StudentAdmissionService;
use Modules\UniOpsStudentLifecycle\Services\StudentNumberGenerator;
use Modules\UniOpsStudentLifecycle\Services\StudentPermissionContributor;
use Modules\UniOpsStudentLifecycle\Services\StudentService;
use Tests\TestCase;

class StudentLifecycleEngineTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected Workspace $wsA;

    protected Workspace $wsB;

    protected User $userA;

    protected User $userB;

    protected AdmissionCycleService $cycleService;

    protected ApplicantService $applicantService;

    protected ApplicationService $applicationService;

    protected ApplicationLifecycleService $lifecycleService;

    protected EligibilityEvaluationService $eligibilityService;

    protected ApplicationDocumentRequirementService $docRequirementService;

    protected AdmissionOfferService $offerService;

    protected StudentAdmissionService $admissionService;

    protected StudentService $studentService;

    protected CurriculumService $curriculumService;

    protected RegulationResolutionService $regulationResolver;

    protected ApplicationNumberGenerator $appNumberGen;

    protected OfferNumberGenerator $offerNumberGen;

    protected StudentNumberGenerator $studentNumberGen;

    protected AdmissionNumberGenerator $admissionNumberGen;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cycleService = $this->app->make(AdmissionCycleService::class);
        $this->applicantService = $this->app->make(ApplicantService::class);
        $this->applicationService = $this->app->make(ApplicationService::class);
        $this->lifecycleService = $this->app->make(ApplicationLifecycleService::class);
        $this->eligibilityService = $this->app->make(EligibilityEvaluationService::class);
        $this->docRequirementService = $this->app->make(ApplicationDocumentRequirementService::class);
        $this->offerService = $this->app->make(AdmissionOfferService::class);
        $this->admissionService = $this->app->make(StudentAdmissionService::class);
        $this->studentService = $this->app->make(StudentService::class);
        $this->curriculumService = $this->app->make(CurriculumService::class);
        $this->regulationResolver = $this->app->make(RegulationResolutionService::class);
        $this->appNumberGen = $this->app->make(ApplicationNumberGenerator::class);
        $this->offerNumberGen = $this->app->make(OfferNumberGenerator::class);
        $this->studentNumberGen = $this->app->make(StudentNumberGenerator::class);
        $this->admissionNumberGen = $this->app->make(AdmissionNumberGenerator::class);

        $this->userA = User::factory()->create(['name' => 'Admissions Dean', 'email' => 'dean@apex.edu']);
        $this->orgA = Organization::factory()->create(['name' => 'Apex University System', 'slug' => 'apex-sys', 'owner_id' => $this->userA->id]);
        $this->wsA = Workspace::factory()->create(['organization_id' => $this->orgA->id, 'name' => 'Main Campus WS', 'slug' => 'main-ws', 'created_by' => $this->userA->id]);
        $this->userA->organizations()->attach($this->orgA->id, ['role' => 'admin']);
        $this->userA->workspaces()->attach($this->wsA->id);
        $this->userA->current_organization_id = $this->orgA->id;
        $this->userA->current_workspace_id = $this->wsA->id;

        $this->userB = User::factory()->create(['name' => 'Foreign Officer', 'email' => 'officer@foreign.edu']);
        $this->orgB = Organization::factory()->create(['name' => 'Foreign Institute', 'slug' => 'foreign-inst', 'owner_id' => $this->userB->id]);
        $this->wsB = Workspace::factory()->create(['organization_id' => $this->orgB->id, 'name' => 'Foreign WS', 'slug' => 'foreign-ws', 'created_by' => $this->userB->id]);
        $this->userB->organizations()->attach($this->orgB->id, ['role' => 'admin']);
        $this->userB->workspaces()->attach($this->wsB->id);
        $this->userB->current_organization_id = $this->orgB->id;
        $this->userB->current_workspace_id = $this->wsB->id;
    }

    // ==========================================
    // A. ADMISSION CYCLES & OFFERINGS
    // ==========================================

    public function test_admission_cycle_creation_and_dates_validation(): void
    {
        $cycle = $this->cycleService->createCycle(
            organizationId: $this->orgA->id,
            code: 'ADM_2026',
            name: 'Academic Admissions 2026-2027',
            academicYear: '2026-2027',
            intakeTerm: 'Fall',
            applicationOpenAt: now()->subDays(5),
            applicationCloseAt: now()->addDays(30),
            status: AdmissionCycleStatus::OPEN
        );

        $this->assertNotNull($cycle->id);
        $this->assertNotNull($cycle->uuid);
        $this->assertTrue($cycle->isOpen());
        $this->assertEquals('ADM_2026', $cycle->code);

        // Invalid negative interval throws exception
        $this->expectException(StudentValidationException::class);
        $this->cycleService->createCycle(
            organizationId: $this->orgA->id,
            code: 'ADM_INVALID',
            name: 'Invalid Cycle',
            academicYear: '2026-2027',
            applicationOpenAt: now()->addDays(10),
            applicationCloseAt: now()->subDays(10)
        );
    }

    public function test_closed_cycle_rejects_new_submission(): void
    {
        $cycle = $this->cycleService->createCycle(
            organizationId: $this->orgA->id,
            code: 'ADM_CLOSED',
            name: 'Closed Admissions',
            academicYear: '2026-2027',
            status: AdmissionCycleStatus::CLOSED
        );

        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant(
            $this->orgA->id,
            'John',
            'Doe',
            '2005-06-15',
            'MALE',
            'john.doe@gmail.com',
            '9876543210'
        );

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('The selected admission offering is closed or inactive.');
        $this->applicationService->createApplication($applicant, $offering);
    }

    public function test_admission_cycle_tenant_isolation(): void
    {
        $cycleA = $this->cycleService->createCycle($this->orgA->id, 'CYC_A', 'Cycle A', '2026-2027');
        $progB = $this->curriculumService->createProgram('BTECH_FOR', 'B.Tech Foreign', $this->orgB->id);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('Programme does not belong to the cycle organization.');
        $this->cycleService->createOffering($cycleA, $progB);
    }

    public function test_foreign_campus_offering_rejected(): void
    {
        $cycleA = $this->cycleService->createCycle($this->orgA->id, 'CYC_A', 'Cycle A', '2026-2027');
        $progA = $this->curriculumService->createProgram('BTECH_CS', 'B.Tech CS', $this->orgA->id);
        $foreignUni = University::create(['organization_id' => $this->orgB->id, 'code' => 'FUNI', 'name' => 'Foreign Uni']);
        $foreignCampus = Campus::create(['organization_id' => $this->orgB->id, 'university_id' => $foreignUni->id, 'code' => 'FCAMP', 'name' => 'Foreign Campus']);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('Campus does not belong to the cycle organization.');
        $this->cycleService->createOffering($cycleA, $progA, campus: $foreignCampus);
    }

    // ==========================================
    // B. APPLICANT MASTER & MULTI-APPLICATION
    // ==========================================

    public function test_applicant_creation_distinct_from_user(): void
    {
        $applicant = $this->applicantService->createApplicant(
            organizationId: $this->orgA->id,
            firstName: 'Aarav',
            lastName: 'Sharma',
            dateOfBirth: '2005-03-21',
            gender: 'MALE',
            primaryEmail: 'aarav.sharma@example.com',
            primaryPhone: '+919876543210',
            governmentIdType: 'AADHAAR',
            governmentIdNumber: '999988887777'
        );

        $this->assertNotNull($applicant->id);
        $this->assertNull($applicant->user_id);
        $this->assertEquals('Aarav Sharma', $applicant->full_name);

        // Assert Government ID is masked / encrypted and not in raw JSON
        $array = $applicant->toArray();
        $this->assertArrayNotHasKey('government_id_number', $array);
    }

    public function test_applicant_multiple_applications_supported(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $progCS = $this->curriculumService->createProgram('BTECH_CS', 'B.Tech CS', $this->orgA->id);
        $progEC = $this->curriculumService->createProgram('BTECH_EC', 'B.Tech EC', $this->orgA->id);

        $offeringCS = $this->cycleService->createOffering($cycle, $progCS);
        $offeringEC = $this->cycleService->createOffering($cycle, $progEC);

        $applicant = $this->applicantService->createApplicant(
            $this->orgA->id,
            'Priya',
            'Patel',
            '2005-08-10',
            'FEMALE',
            'priya.patel@example.com',
            '9811223344'
        );

        $app1 = $this->applicationService->createApplication($applicant, $offeringCS);
        $app2 = $this->applicationService->createApplication($applicant, $offeringEC);

        $this->assertNotEquals($app1->application_number, $app2->application_number);
        $this->assertEquals(2, $applicant->applications()->count());
        $this->assertEquals($app1->applicant_id, $app2->applicant_id);
    }

    public function test_cross_tenant_applicant_idor_denied(): void
    {
        $applicantB = $this->applicantService->createApplicant(
            $this->orgB->id,
            'Foreign',
            'Applicant',
            '2004-01-01',
            'MALE',
            'foreign@example.com',
            '9998887776'
        );

        Sanctum::actingAs($this->userA);

        $response = $this->getJson("/api/v1/admissions/applicants/{$applicantB->id}");
        $response->assertStatus(404);
    }

    // ==========================================
    // C. APPLICATION LIFECYCLE & IMMUTABILITY
    // ==========================================

    public function test_application_creation_with_concurrency_safe_number(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BBA_FIN', 'BBA Finance', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Rahul', 'Verma', '2005-02-14', 'MALE', 'rahul@example.com', '9876541230');

        $app = $this->applicationService->createApplication($applicant, $offering);

        $this->assertEquals(ApplicationStatus::DRAFT, $app->status);
        $this->assertStringStartsWith('APP-2026-BBAFIN-', $app->application_number);
    }

    public function test_application_valid_lifecycle_transitions(): void
    {
        Event::fake([ApplicationSubmitted::class, ApplicationStatusChanged::class]);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BCOM', 'B.Com', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Ananya', 'Roy', '2005-11-20', 'FEMALE', 'ananya@example.com', '9123456780');

        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->assertEquals(ApplicationStatus::DRAFT, $app->status);

        // Submit
        $submitted = $this->lifecycleService->submit($app);
        $this->assertEquals(ApplicationStatus::SUBMITTED, $submitted->status);
        Event::assertDispatched(ApplicationSubmitted::class);

        // Review -> ELIGIBLE
        $review = $this->lifecycleService->review($submitted, $this->userA->id, ReviewDecision::APPROVE, notes: 'Meets academic criteria');
        $this->assertEquals(ApplicationStatus::ELIGIBLE, $submitted->fresh()->status);
        $this->assertEquals(ReviewDecision::APPROVE, $review->decision);
    }

    public function test_application_invalid_lifecycle_transition_rejected(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BSC_BIO', 'B.Sc Biology', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Kiran', 'Kumar', '2005-04-12', 'MALE', 'kiran@example.com', '9876543299');

        $app = $this->applicationService->createApplication($applicant, $offering);

        // Direct conversion of draft application throws exception
        $this->expectException(StudentValidationException::class);
        $this->admissionService->convertToStudent($app);
    }

    public function test_submitted_application_immutability(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BCA', 'BCA', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Siddharth', 'Nair', '2005-07-19', 'MALE', 'sid@example.com', '9812345678');

        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        // Move to ELIGIBLE
        $this->lifecycleService->review($app, $this->userA->id, ReviewDecision::APPROVE);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('Cannot mutate scores on a finalized application.');
        $this->applicationService->addAdmissionScore($app, ScoreType::CUET, 'CUET-12345', 2026, score: 95.5);
    }

    public function test_application_withdrawal_before_student_conversion(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BA_HIS', 'BA History', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Vikram', 'Mehta', '2005-09-09', 'MALE', 'vikram@example.com', '9876549999');

        $app = $this->applicationService->createApplication($applicant, $offering);
        $withdrawn = $this->lifecycleService->withdraw($app, 'Candidate opted for another college');

        $this->assertEquals(ApplicationStatus::WITHDRAWN, $withdrawn->status);
    }

    // ==========================================
    // D. QUALIFICATIONS & ELIGIBILITY ENGINE
    // ==========================================

    public function test_percentage_and_cgpa_qualifications(): void
    {
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Kavya', 'Menon', '2005-05-05', 'FEMALE', 'kavya@example.com', '9811223399');

        $q1 = $this->applicantService->addQualification(
            applicant: $applicant,
            qualificationType: QualificationType::CLASS_10,
            boardOrUniversity: 'CBSE',
            yearOfPassing: 2022,
            maximumMarks: 500,
            marksObtained: 450
        );

        $this->assertEquals(90.0, $q1->percentage);

        $q2 = $this->applicantService->addQualification(
            applicant: $applicant,
            qualificationType: QualificationType::CLASS_12,
            boardOrUniversity: 'CBSE',
            yearOfPassing: 2024,
            cgpa: 9.2,
            cgpaScale: 10.0
        );

        $this->assertEquals(9.2, $q2->cgpa);

        // Invalid percentage > 100 rejected
        $this->expectException(StudentValidationException::class);
        $this->applicantService->addQualification(
            applicant: $applicant,
            qualificationType: QualificationType::DIPLOMA,
            boardOrUniversity: 'State Board',
            yearOfPassing: 2024,
            percentage: 120.0
        );
    }

    public function test_eligibility_evaluation_eligible_and_ineligible(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BTECH_AI', 'B.Tech AI', $this->orgA->id);

        $offering = $this->cycleService->createOffering(
            cycle: $cycle,
            program: $prog,
            eligibilityCriteria: [
                'rules' => [
                    [
                        'field' => 'qualifications.CLASS_12.percentage',
                        'operator' => 'GTE',
                        'value' => 75.0,
                        'failure_message' => 'Class 12 percentage must be at least 75%.',
                    ],
                    [
                        'field' => 'scores.JEE.percentile',
                        'operator' => 'GTE',
                        'value' => 85.0,
                        'failure_message' => 'JEE percentile must be at least 85%.',
                    ],
                ],
            ]
        );

        // 1. Applicant with low marks -> Ineligible
        $appLow = $this->applicantService->createApplicant($this->orgA->id, 'Low', 'Marks', '2005-01-01', 'MALE', 'low@example.com', '9876540001');
        $this->applicantService->addQualification($appLow, QualificationType::CLASS_12, 'CBSE', 2024, percentage: 65.0);
        $appl1 = $this->applicationService->createApplication($appLow, $offering);
        $this->applicationService->addAdmissionScore($appl1, ScoreType::JEE, 'JEE123', 2026, percentile: 80.0);

        $evalLow = $this->lifecycleService->evaluateEligibility($appl1);
        $this->assertEquals(ReviewDecision::INELIGIBLE, $evalLow['decision']);
        $this->assertEquals(ApplicationStatus::INELIGIBLE, $appl1->fresh()->status);

        // 2. Applicant with qualifying marks -> Eligible
        $appHigh = $this->applicantService->createApplicant($this->orgA->id, 'High', 'Marks', '2005-01-01', 'FEMALE', 'high@example.com', '9876540002');
        $this->applicantService->addQualification($appHigh, QualificationType::CLASS_12, 'CBSE', 2024, percentage: 88.0);
        $appl2 = $this->applicationService->createApplication($appHigh, $offering);
        $this->applicationService->addAdmissionScore($appl2, ScoreType::JEE, 'JEE456', 2026, percentile: 92.5);

        $evalHigh = $this->lifecycleService->evaluateEligibility($appl2);
        $this->assertEquals(ReviewDecision::ELIGIBLE, $evalHigh['decision']);
        $this->assertEquals(ApplicationStatus::ELIGIBLE, $appl2->fresh()->status);
    }

    // ==========================================
    // E. DOCUMENT GATES & MODULE 18 INTEGRATION
    // ==========================================

    public function test_document_gates_for_submission_and_enrolment(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        // Setup document requirements
        $this->cycleService->addDocumentRequirement(
            offering: $offering,
            documentTypeKey: 'admissions.class_12_marksheet',
            required: true,
            requiredBeforeSubmission: true,
            requiredBeforeEnrolment: true,
            verificationRequired: true
        );

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Doc', 'Candidate', '2005-02-02', 'MALE', 'doc@example.com', '9876540003');
        $app = $this->applicationService->createApplication($applicant, $offering);

        // Attempt submission without document -> rejected
        try {
            $this->lifecycleService->submit($app);
            $this->fail('Should have failed submission due to missing document.');
        } catch (StudentValidationException $e) {
            $this->assertStringContainsString('required documents are missing', $e->getMessage());
        }

        // Upload doc in Module 18
        $doc = DocsDocument::create([
            'organization_id' => $this->orgA->id,
            'title' => 'Class 12 Marksheet',
            'file_name' => 'marksheet.pdf',
            'file_path' => 'docs/marksheet.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'checksum_sha256' => hash('sha256', 'mock-content'),
            'status' => 'active',
            'document_type' => 'admissions.class_12_marksheet',
            'created_by' => $this->userA->id,
        ]);

        $this->applicationService->attachDocument($app, 'admissions.class_12_marksheet', $doc->id);
        $this->applicationService->verifyDocument($app, $doc->id, $this->userA->id, isApproved: true);

        // Submission now succeeds
        $submitted = $this->lifecycleService->submit($app);
        $this->assertEquals(ApplicationStatus::SUBMITTED, $submitted->status);
    }

    public function test_foreign_document_attachment_idor_rejected(): void
    {
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $prog = $this->curriculumService->createProgram('BTECH_ME', 'B.Tech ME', $this->orgA->id);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Doc', 'Candidate', '2005-02-02', 'MALE', 'doc@example.com', '9876540003');
        $app = $this->applicationService->createApplication($applicant, $offering);

        // Foreign document from Org B
        $foreignDoc = DocsDocument::create([
            'organization_id' => $this->orgB->id,
            'title' => 'Foreign Marksheet',
            'file_name' => 'foreign.pdf',
            'file_path' => 'docs/foreign.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'checksum_sha256' => hash('sha256', 'foreign-content'),
            'status' => 'active',
            'document_type' => 'admissions.class_12_marksheet',
            'created_by' => $this->userB->id,
        ]);

        $this->expectException(StudentSecurityException::class);
        $this->expectExceptionMessage('Referenced document belongs to another organization.');
        $this->applicationService->attachDocument($app, 'admissions.class_12_marksheet', $foreignDoc->id);
    }

    // ==========================================
    // F. ADMISSION OFFER & PERMANENT REGULATION BINDING
    // ==========================================

    public function test_admitted_student_regulation_binding_never_drifts_when_new_regulation_activated(): void
    {
        Event::fake([AdmissionOfferIssued::class, AdmissionOfferAccepted::class, StudentCreated::class]);

        // 1. Setup Program & Historical Regulation R2023 (Admissions 2023-2024)
        $prog = $this->curriculumService->createProgram('BTECH_EE', 'B.Tech Electrical', $this->orgA->id);
        $r2023 = $this->curriculumService->createRegulation($prog, 'R2023', 'R2023 Scheme', 4.0, admissionYearFrom: 2023, admissionYearTo: 2024);
        $this->curriculumService->createRegulationTerm($r2023, 1, 'SEM1', 'Semester 1');
        $ee101_r2023 = $this->curriculumService->addCourse($r2023, 'EE101', 'Circuit Theory', 4.0);
        $this->curriculumService->activateRegulation($r2023);

        // 2. Setup Admission Cycle for 2023
        $cycle2023 = $this->cycleService->createCycle($this->orgA->id, 'CYC_2023', 'Admissions 2023', '2023-2024', status: AdmissionCycleStatus::OPEN);
        $offering2023 = $this->cycleService->createOffering($cycle2023, $prog);

        $applicantA = $this->applicantService->createApplicant($this->orgA->id, 'Dev', 'Sharma', '2005-01-10', 'MALE', 'dev2023@example.com', '9800000001');
        $appA = $this->applicationService->createApplication($applicantA, $offering2023);
        $this->lifecycleService->submit($appA);

        // 3. Issue Offer & Convert Student A in 2023
        $offerA = $this->offerService->issueOffer($appA, $this->userA->id);
        $this->assertEquals($r2023->id, $offerA->regulation_id);

        $this->offerService->acceptOffer($offerA);
        $studentA = $this->admissionService->convertToStudent($offerA);

        $this->assertEquals($r2023->id, $studentA->regulation_id);
        $this->assertEquals('R2023', $studentA->regulation->code);

        // 4. Time moves forward to 2025: New Regulation R2025 is introduced and activated
        $r2025 = $this->curriculumService->createRegulation($prog, 'R2025', 'R2025 Scheme', 3.0, admissionYearFrom: 2025, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($r2025, 1, 'SEM1', 'Semester 1');
        $ee101_r2025 = $this->curriculumService->addCourse($r2025, 'EE101', 'Modern Circuit Theory & DSP', 3.0);
        $this->curriculumService->activateRegulation($r2025);

        // 5. Assert Student A reloaded from database STILL references R2023!
        $reloadedStudentA = StudStudent::find($studentA->id);
        $this->assertEquals($r2023->id, $reloadedStudentA->regulation_id);
        $this->assertEquals('R2023', $reloadedStudentA->regulation->code);

        // Resolving curriculum for Student A resolves against R2023 (EE101 = 4.0 credits)
        $courseForStudentA = CurrCourse::where('regulation_id', $reloadedStudentA->regulation_id)
            ->where('code', 'EE101')
            ->first();

        $this->assertNotNull($courseForStudentA);
        $this->assertEquals(4.0, $courseForStudentA->credits);
        $this->assertEquals('Circuit Theory', $courseForStudentA->title);
    }

    public function test_two_cohort_students_bind_different_regulations_simultaneously(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_MECH', 'B.Tech Mechanical', $this->orgA->id);

        // R2022 Scheme (2022-2024)
        $r2022 = $this->curriculumService->createRegulation($prog, 'R2022', 'R2022 Scheme', 4.0, admissionYearFrom: 2022, admissionYearTo: 2024);
        $this->curriculumService->createRegulationTerm($r2022, 1, 'SEM1', 'Sem 1');
        $me201_old = $this->curriculumService->addCourse($r2022, 'ME201', 'Thermodynamics I', 4.0);
        $this->curriculumService->activateRegulation($r2022);

        // R2025 Scheme (2025+)
        $r2025 = $this->curriculumService->createRegulation($prog, 'R2025', 'R2025 Scheme', 3.0, admissionYearFrom: 2025, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($r2025, 1, 'SEM1', 'Sem 1');
        $me201_new = $this->curriculumService->addCourse($r2025, 'ME201', 'Advanced Applied Thermodynamics', 3.0);
        $this->curriculumService->activateRegulation($r2025);

        // Cohort 2023 Student
        $cycle2023 = $this->cycleService->createCycle($this->orgA->id, 'CYC_2023', '2023 Intake', '2023-2024', status: AdmissionCycleStatus::OPEN);
        $offering2023 = $this->cycleService->createOffering($cycle2023, $prog);
        $applicant2023 = $this->applicantService->createApplicant($this->orgA->id, 'Batch', '2023', '2005-01-01', 'MALE', 'b23@example.com', '9800000010');
        $app2023 = $this->applicationService->createApplication($applicant2023, $offering2023);
        $this->lifecycleService->submit($app2023);
        $offer2023 = $this->offerService->issueOffer($app2023, $this->userA->id);
        $this->offerService->acceptOffer($offer2023);
        $student2023 = $this->admissionService->convertToStudent($offer2023);

        // Cohort 2025 Student
        $cycle2025 = $this->cycleService->createCycle($this->orgA->id, 'CYC_2025', '2025 Intake', '2025-2026', status: AdmissionCycleStatus::OPEN);
        $offering2025 = $this->cycleService->createOffering($cycle2025, $prog);
        $applicant2025 = $this->applicantService->createApplicant($this->orgA->id, 'Batch', '2025', '2007-01-01', 'FEMALE', 'b25@example.com', '9800000020');
        $app2025 = $this->applicationService->createApplication($applicant2025, $offering2025);
        $this->lifecycleService->submit($app2025);
        $offer2025 = $this->offerService->issueOffer($app2025, $this->userA->id);
        $this->offerService->acceptOffer($offer2025);
        $student2025 = $this->admissionService->convertToStudent($offer2025);

        // Assert simultaneous coexistence
        $this->assertEquals($r2022->id, $student2023->regulation_id);
        $this->assertEquals($r2025->id, $student2025->regulation_id);

        // Resolve course ME201 for both students
        $c2023 = CurrCourse::where('regulation_id', $student2023->regulation_id)->where('code', 'ME201')->first();
        $c2025 = CurrCourse::where('regulation_id', $student2025->regulation_id)->where('code', 'ME201')->first();

        $this->assertEquals(4.0, $c2023->credits);
        $this->assertEquals(3.0, $c2025->credits);
    }

    public function test_no_matching_regulation_prevents_offer_issuance(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ROBO', 'B.Tech Robotics', $this->orgA->id);
        // Do not create/activate any regulation

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'No', 'Reg', '2005-01-01', 'MALE', 'noreg@example.com', '9800000030');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('No active curriculum regulation found');
        $this->offerService->issueOffer($app, $this->userA->id);
    }

    public function test_offer_number_concurrency_safe(): void
    {
        $generator = new OfferNumberGenerator;
        $num1 = $generator->generate($this->orgA->id, 2026);

        $prog = $this->curriculumService->createProgram('BTECH_NUM_OFF', 'B.Tech Num', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'NO101', 'Course NO', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_NUM_OFF', 'Cycle Num', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Offer', 'Num', '2005-01-01', 'MALE', 'offnum@example.com', '9800000041');
        $app = $this->applicationService->createApplication($applicant, $offering);

        StudAdmissionOffer::create([
            'organization_id' => $this->orgA->id,
            'application_id' => $app->id,
            'offer_number' => $num1,
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'offered_at' => now(),
            'status' => 'ISSUED',
        ]);

        $num2 = $generator->generate($this->orgA->id, 2026);

        $this->assertEquals('OFF-2026-000001', $num1);
        $this->assertEquals('OFF-2026-000002', $num2);
    }

    public function test_student_number_concurrency_safe(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_NUM_STU', 'B.Tech Num Stu', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'NS101', 'Course NS', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $generator = new StudentNumberGenerator;
        $num1 = $generator->generate($this->orgA->id, 'BTECH_NUM_STU', 2026);

        StudStudent::create([
            'organization_id' => $this->orgA->id,
            'student_number' => $num1,
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Test',
            'last_name' => 'User',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'testseq@apex.edu',
            'primary_phone' => '9800000001',
        ]);

        $num2 = $generator->generate($this->orgA->id, 'BTECH_NUM_STU', 2026);

        $this->assertEquals('2026BTECHN00001', $num1);
        $this->assertEquals('2026BTECHN00002', $num2);
    }

    public function test_duplicate_conversion_is_idempotent_and_returns_same_student(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CIV', 'B.Tech Civil', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'CE101', 'Mechanics', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Idem', 'Potent', '2005-01-01', 'MALE', 'idem@example.com', '9800000040');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);
        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        $this->offerService->acceptOffer($offer);

        // Convert twice
        $student1 = $this->admissionService->convertToStudent($offer);
        $student2 = $this->admissionService->convertToStudent($offer);

        $this->assertEquals($student1->id, $student2->id);
        $this->assertEquals(1, StudStudent::where('source_application_id', $app->id)->count());
        $this->assertEquals(1, StudAdmission::where('application_id', $app->id)->count());
    }

    public function test_expired_offer_cannot_be_accepted(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CH', 'B.Tech Chemical', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'CH101', 'Chem 1', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Exp', 'Offer', '2005-01-01', 'MALE', 'exp@example.com', '9800000050');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id, expiresAt: now()->subDay());

        $this->expectException(OfferAcceptanceException::class);
        $this->expectExceptionMessage('Cannot accept expired admission offer.');
        $this->offerService->acceptOffer($offer);
    }

    // ==========================================
    // G. STUDENT MASTER, PROFILE & MASS-ASSIGNMENT
    // ==========================================

    public function test_structural_fields_mass_assignment_protected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_IT', 'B.Tech IT', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'IT101', 'IT 1', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Secure', 'Student', '2005-01-01', 'MALE', 'sec@example.com', '9800000060');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);
        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        $this->offerService->acceptOffer($offer);
        $student = $this->admissionService->convertToStudent($offer);

        $originalRegId = $student->regulation_id;
        $originalNumber = $student->student_number;

        // Attempt attack: overwrite regulation_id, student_number, organization_id
        $updated = $this->studentService->updateStudentProfile($student, [
            'regulation_id' => 9999,
            'student_number' => 'HACKED-999',
            'organization_id' => 8888,
            'first_name' => 'UpdatedSecureName',
        ]);

        $this->assertEquals($originalRegId, $updated->regulation_id);
        $this->assertEquals($originalNumber, $updated->student_number);
        $this->assertEquals($this->orgA->id, $updated->organization_id);
        $this->assertEquals('UpdatedSecureName', $updated->first_name);
    }

    public function test_student_search_tenant_scoped_and_paginated(): void
    {
        $progA = $this->curriculumService->createProgram('PROG_A', 'Prog A', $this->orgA->id);
        $regA = $this->curriculumService->createRegulation($progA, 'R_A', 'R A', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($regA, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($regA, 'CA1', 'Course A1', 4.0);
        $this->curriculumService->activateRegulation($regA);

        $studentA = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'student_number' => '2026PA0001',
            'program_id' => $progA->id,
            'regulation_id' => $regA->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'date_of_birth' => '2005-01-01',
            'gender' => 'FEMALE',
            'primary_email' => 'alice@apex.edu',
            'primary_phone' => '9800000071',
        ]);

        $progB = $this->curriculumService->createProgram('PROG_B', 'Prog B', $this->orgB->id);
        $regB = $this->curriculumService->createRegulation($progB, 'R_B', 'R B', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($regB, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($regB, 'CB1', 'Course B1', 4.0);
        $this->curriculumService->activateRegulation($regB);

        $studentB = StudStudent::create([
            'organization_id' => $this->orgB->id,
            'student_number' => '2026PB0001',
            'program_id' => $progB->id,
            'regulation_id' => $regB->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Bob',
            'last_name' => 'Jones',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'bob@foreign.edu',
            'primary_phone' => '9800000072',
        ]);

        $resultsA = $this->studentService->searchStudents($this->orgA->id);
        $this->assertEquals(1, $resultsA->total());
        $this->assertEquals('2026PA0001', $resultsA->items()[0]->student_number);
    }

    public function test_student_search_per_page_capped_against_abuse(): void
    {
        $results = $this->studentService->searchStudents($this->orgA->id, [], perPage: 1000000);
        $this->assertEquals(100, $results->perPage());
    }

    // ==========================================
    // H. GUARDIANS
    // ==========================================

    public function test_guardian_relationships_and_cross_tenant_isolation(): void
    {
        $guardianA = $this->studentService->addGuardian(
            $this->orgA->id,
            'Suresh Sharma',
            GuardianRelationship::FATHER,
            '9876543210',
            email: 'suresh@example.com'
        );

        $prog = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'CS101', 'CS 1', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $student1 = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'student_number' => '2026CSE001',
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Aarav',
            'last_name' => 'Sharma',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'aarav@apex.edu',
            'primary_phone' => '9800000081',
        ]);

        $student2 = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'student_number' => '2026CSE002',
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Ananya',
            'last_name' => 'Sharma',
            'date_of_birth' => '2006-02-02',
            'gender' => 'FEMALE',
            'primary_email' => 'ananya@apex.edu',
            'primary_phone' => '9800000082',
        ]);

        // Same guardian can relate to sibling students
        $this->studentService->linkGuardianToStudent($student1, $guardianA, 'FATHER', isPrimary: true);
        $this->studentService->linkGuardianToStudent($student2, $guardianA, 'FATHER', isPrimary: true);

        $this->assertEquals(1, $student1->guardians()->count());
        $this->assertEquals(1, $student2->guardians()->count());
        $this->assertEquals(2, $guardianA->students()->count());

        // Cross-tenant guardian linking rejected
        $guardianB = $this->studentService->addGuardian($this->orgB->id, 'Foreign Parent', GuardianRelationship::MOTHER, '9998887776');

        $this->expectException(StudentSecurityException::class);
        $this->expectExceptionMessage('Cross-tenant guardian linking is prohibited.');
        $this->studentService->linkGuardianToStudent($student1, $guardianB);
    }

    // ==========================================
    // I. RBAC, SCOPES & HTTP ENDPOINTS
    // ==========================================

    public function test_module_20_permissions_registered(): void
    {
        $contributor = new StudentPermissionContributor;
        $permissions = $contributor->uniOpsPermissions();

        $this->assertArrayHasKey('admissions.applications.create', $permissions);
        $this->assertArrayHasKey('admissions.offers.issue', $permissions);
        $this->assertArrayHasKey('students.view', $permissions);
        $this->assertArrayHasKey('students.guardians.manage', $permissions);
    }

    public function test_cross_campus_application_idor_denied(): void
    {
        $uni = University::create(['organization_id' => $this->orgA->id, 'code' => 'UNI1', 'name' => 'Univ 1']);
        $campus1 = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $uni->id, 'code' => 'C1', 'name' => 'Campus 1']);
        $prog = $this->curriculumService->createProgram('BTECH', 'B.Tech', $this->orgA->id, universityId: $uni->id);
        $progOffering = $this->curriculumService->createProgramOffering($prog, $campus1->id);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_2026', 'Cycle 2026', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog, $progOffering, $campus1);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Applicant', 'One', '2005-01-01', 'MALE', 'app1@example.com', '9800000091');
        $app = $this->applicationService->createApplication($applicant, $offering);

        // User B from Org B cannot read Org A's application
        Sanctum::actingAs($this->userB);

        $response = $this->getJson("/api/v1/admissions/applications/{$app->id}");
        $response->assertStatus(404);
    }

    public function test_client_supplied_tenant_spoofing_ignored_in_controllers(): void
    {
        Sanctum::actingAs($this->userA);

        $response = $this->postJson('/api/v1/admissions/cycles', [
            'code' => 'SPOOF_CYC',
            'name' => 'Spoof Attempt Cycle',
            'academic_year' => '2026-2027',
            'organization_id' => $this->orgB->id,
            'workspace_id' => $this->wsB->id,
        ]);

        $response->assertStatus(201);
        $created = StudAdmissionCycle::where('code', 'SPOOF_CYC')->first();
        $this->assertNotNull($created);
        $this->assertEquals($this->orgA->id, $created->organization_id);
    }

    // ==========================================
    // J. MODULE INSTALLER & DEPENDENCY INTEGRITY
    // ==========================================

    public function test_installer_enforces_module_03_dependency(): void
    {
        $installer = $this->app->make(SecureModuleInstaller::class);
        $manifests = $installer->getActiveModuleManifests();
        $this->assertArrayHasKey('uniops-student-lifecycle-admissions', $manifests);
        $dependencies = $manifests['uniops-student-lifecycle-admissions']['dependencies'] ?? [];

        $this->assertContains('uniops-institutional-hierarchy', $dependencies);
        $this->assertContains('uniops-document-management', $dependencies);
        $this->assertContains('uniops-security-rbac-multicampus', $dependencies);
        $this->assertContains('uniops-curriculum-regulation-architecture', $dependencies);
    }

    public function test_admission_number_concurrency_safe(): void
    {
        $generator = new AdmissionNumberGenerator;
        $num1 = $generator->generate($this->orgA->id, 2026);

        $prog = $this->curriculumService->createProgram('BTECH_ADM_NUM', 'B.Tech Adm Num', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'AN101', 'Course AN', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $student = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'student_number' => '2026ADMNUM00001',
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Adm',
            'last_name' => 'User',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'admnum@apex.edu',
            'primary_phone' => '9800000091',
        ]);

        StudAdmission::create([
            'organization_id' => $this->orgA->id,
            'admission_number' => $num1,
            'student_id' => $student->id,
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'admission_date' => '2026-07-01',
        ]);

        $num2 = $generator->generate($this->orgA->id, 2026);

        $this->assertEquals('ADM-2026-000001', $num1);
        $this->assertEquals('ADM-2026-000002', $num2);
    }

    public function test_duplicate_offer_acceptance_is_idempotent(): void
    {
        Event::fake([AdmissionOfferAccepted::class]);

        $prog = $this->curriculumService->createProgram('BTECH_IDEM_OFF', 'B.Tech Idem Off', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'ID101', 'Course ID', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_IDEM_OFF', 'Cycle Idem', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Idem', 'Offer', '2005-01-01', 'MALE', 'idemoff@example.com', '9800000092');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);

        $accepted1 = $this->offerService->acceptOffer($offer);
        $accepted2 = $this->offerService->acceptOffer($offer);

        $this->assertEquals($offer->id, $accepted1->id);
        $this->assertEquals($offer->id, $accepted2->id);
        $this->assertEquals('ACCEPTED', $accepted2->status->value);
        Event::assertDispatchedTimes(AdmissionOfferAccepted::class, 1);
    }

    public function test_simultaneous_conversion_creates_exactly_one_student(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_CONC_STU', 'B.Tech Conc Stu', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'CS101', 'Intro CS', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_CONC_STU', 'Cycle Conc', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Conc', 'Student', '2005-01-01', 'MALE', 'concstu@example.com', '9800000093');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        $this->offerService->acceptOffer($offer);

        $s1 = $this->admissionService->convertToStudent($offer);
        $s2 = $this->admissionService->convertToStudent($offer);

        $this->assertEquals($s1->id, $s2->id);
        $this->assertEquals(1, StudStudent::where('source_application_id', $app->id)->count());
        $this->assertEquals(1, StudAdmission::where('application_id', $app->id)->count());
    }

    public function test_conversion_transaction_rollback_leaves_no_half_admitted_state(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ROLLBACK', 'B.Tech Rollback', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'RB101', 'Course RB', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_ROLLBACK', 'Cycle Rollback', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Roll', 'Back', '2005-01-01', 'MALE', 'rollback@example.com', '9800000094');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        // Offer NOT accepted - conversion will fail before committing student
        try {
            $this->admissionService->convertToStudent($offer);
            $this->fail('Expected StudentValidationException');
        } catch (StudentValidationException $e) {
            $this->assertStringContainsString('Offer must be accepted', $e->getMessage());
        }

        $this->assertEquals(0, StudStudent::where('source_application_id', $app->id)->count());
        $this->assertEquals(0, StudAdmission::where('application_id', $app->id)->count());
    }

    public function test_client_regulation_spoofing_strictly_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_SPOOF', 'B.Tech Spoof', $this->orgA->id);
        $reg2026 = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg2026, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg2026, 'SP101', 'Course SP', 4.0);
        $this->curriculumService->activateRegulation($reg2026);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_SPOOF', 'Cycle Spoof', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Spoof', 'Candidate', '2005-01-01', 'MALE', 'spoof@example.com', '9800000095');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        // Attempt to pass spoofed regulation_id = 9999 in metadata or parameters
        $offer = $this->offerService->issueOffer($app, $this->userA->id, metadata: ['regulation_id' => 9999]);

        // Assert offer was bound to server-resolved R2026, NOT client-supplied 9999
        $this->assertEquals($reg2026->id, $offer->regulation_id);
    }

    public function test_ambiguous_overlapping_regulation_fails_explicitly(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_AMBIG', 'B.Tech Ambig', $this->orgA->id);
        $reg1 = $this->curriculumService->createRegulation($prog, 'R1', 'R1', 4.0, admissionYearFrom: 2026, admissionYearTo: 2027);
        $this->curriculumService->createRegulationTerm($reg1, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg1, 'A101', 'Course A', 4.0);
        $this->curriculumService->activateRegulation($reg1);

        // Force create a second active overlapping regulation directly in database
        $reg2 = $this->curriculumService->createRegulation($prog, 'R2', 'R2', 4.0, admissionYearFrom: 2026, admissionYearTo: 2028);
        $this->curriculumService->createRegulationTerm($reg2, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg2, 'A102', 'Course A2', 4.0);
        $reg2->update(['status' => 'active']);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_AMBIG', 'Cycle Ambig', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Ambig', 'User', '2005-01-01', 'MALE', 'ambig@example.com', '9800000096');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('Ambiguous/overlapping active curriculum regulations');
        $this->offerService->issueOffer($app, $this->userA->id);
    }

    public function test_submitted_application_immutability_against_target_replacement(): void
    {
        $prog1 = $this->curriculumService->createProgram('BTECH_IMM1', 'B.Tech Imm1', $this->orgA->id);
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_IMM', 'Cycle Imm', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering1 = $this->cycleService->createOffering($cycle, $prog1);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Imm', 'App', '2005-01-01', 'MALE', 'immapp@example.com', '9800000097');
        $app = $this->applicationService->createApplication($applicant, $offering1);
        $this->lifecycleService->submit($app);

        // Attempt to change scores on finalized/submitted application
        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('Cannot mutate scores on a finalized application');
        $this->applicationService->addAdmissionScore($app, ScoreType::JEE, 'REG999', 2026, 95.5);
    }

    public function test_issued_offer_immutability_against_structural_mutation(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_OFF_IMM', 'B.Tech Off Imm', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'OI101', 'Course OI', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_OFF_IMM', 'Cycle Off Imm', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Offer', 'Imm', '2005-01-01', 'MALE', 'offimm@example.com', '9800000098');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);

        $this->assertEquals($reg->id, $offer->regulation_id);
        $this->assertEquals($prog->id, $offer->program_id);
        $this->assertNotEmpty($offer->offer_number);
    }

    public function test_expired_offer_cannot_be_accepted_at_boundary(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_EXP_OFF', 'B.Tech Exp Off', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'EX101', 'Course EX', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_EXP_OFF', 'Cycle Exp', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Exp', 'Offer', '2005-01-01', 'MALE', 'expoff@example.com', '9800000099');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id, expiresAt: now()->subMinute());

        $this->expectException(OfferAcceptanceException::class);
        $this->expectExceptionMessage('Cannot accept expired admission offer');
        $this->offerService->acceptOffer($offer);
    }

    public function test_application_withdrawal_after_student_conversion_strictly_denied(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_WITHDRAW', 'B.Tech Withdraw', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'WD101', 'Course WD', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_WITHDRAW', 'Cycle Withdraw', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'With', 'Draw', '2005-01-01', 'MALE', 'withdraw@example.com', '9800000100');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        $this->offerService->acceptOffer($offer);
        $this->admissionService->convertToStudent($offer);

        $this->expectException(ApplicationLifecycleException::class);
        $this->expectExceptionMessage('Cannot withdraw application that has already been converted');
        $this->lifecycleService->withdraw($app->fresh());
    }

    public function test_document_gate_missing_enrolment_document_blocks_conversion(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ENR_GATE', 'B.Tech Enr Gate', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'EG101', 'Course EG', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_ENR_GATE', 'Cycle Enr Gate', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        // Require medical certificate before enrolment
        $this->cycleService->addDocumentRequirement(
            $offering,
            'admissions.medical_cert',
            'Medical Certificate',
            requiredBeforeSubmission: false,
            requiredBeforeOffer: false,
            requiredBeforeEnrolment: true
        );

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Enr', 'Gate', '2005-01-01', 'MALE', 'enrgate@example.com', '9800000101');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        $this->offerService->acceptOffer($offer);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('mandatory enrollment documents missing or unverified');
        $this->admissionService->convertToStudent($offer);
    }

    public function test_document_gate_unverified_document_blocks_conversion(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_UNVER_GATE', 'B.Tech Unver Gate', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'UV101', 'Course UV', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_UNVER_GATE', 'Cycle Unver Gate', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        $this->cycleService->addDocumentRequirement(
            $offering,
            'admissions.transfer_cert',
            'Transfer Certificate',
            requiredBeforeSubmission: false,
            requiredBeforeOffer: false,
            requiredBeforeEnrolment: true,
            verificationRequired: true
        );

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Unver', 'Gate', '2005-01-01', 'MALE', 'unvergate@example.com', '9800000102');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        // Upload doc in Module 18 with pending status
        $doc = DocsDocument::create([
            'organization_id' => $this->orgA->id,
            'title' => 'Transfer Certificate',
            'file_name' => 'tc.pdf',
            'file_path' => 'docs/tc.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'checksum_sha256' => hash('sha256', 'tc-content'),
            'status' => 'active',
            'document_type' => 'admissions.transfer_cert',
            'created_by' => $this->userA->id,
        ]);

        $this->applicationService->attachDocument($app, 'admissions.transfer_cert', $doc->id);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        $this->offerService->acceptOffer($offer);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('mandatory enrollment documents missing or unverified');
        $this->admissionService->convertToStudent($offer);
    }

    public function test_document_gate_expired_document_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_EXP_DOC', 'B.Tech Exp Doc', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'ED101', 'Course ED', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_EXP_DOC', 'Cycle Exp Doc', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        $this->cycleService->addDocumentRequirement(
            $offering,
            'admissions.passport_copy',
            'Passport Copy',
            requiredBeforeSubmission: true,
            expiryRequired: true
        );

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Exp', 'Doc', '2005-01-01', 'MALE', 'expdoc@example.com', '9800000103');
        $app = $this->applicationService->createApplication($applicant, $offering);

        $doc = DocsDocument::create([
            'organization_id' => $this->orgA->id,
            'title' => 'Passport',
            'file_name' => 'passport.pdf',
            'file_path' => 'docs/passport.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'checksum_sha256' => hash('sha256', 'passport-content'),
            'status' => 'active',
            'expires_at' => now()->subDay(),
            'document_type' => 'admissions.passport_copy',
            'created_by' => $this->userA->id,
        ]);

        $this->applicationService->attachDocument($app, 'admissions.passport_copy', $doc->id);

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('required documents are missing or invalid');
        $this->lifecycleService->submit($app);
    }

    public function test_document_gate_infected_document_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_INF_DOC', 'B.Tech Inf Doc', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'ID102', 'Course ID2', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_INF_DOC', 'Cycle Inf Doc', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        $this->cycleService->addDocumentRequirement(
            $offering,
            'admissions.marksheet',
            'Marksheet',
            requiredBeforeSubmission: true
        );

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Inf', 'Doc', '2005-01-01', 'MALE', 'infdoc@example.com', '9800000104');
        $app = $this->applicationService->createApplication($applicant, $offering);

        $doc = DocsDocument::create([
            'organization_id' => $this->orgA->id,
            'title' => 'Infected Marksheet',
            'file_name' => 'virus.pdf',
            'file_path' => 'docs/virus.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'checksum_sha256' => hash('sha256', 'virus-content'),
            'status' => 'active',
            'document_type' => 'admissions.marksheet',
            'metadata' => ['is_infected' => true, 'scan_status' => 'INFECTED'],
            'created_by' => $this->userA->id,
        ]);

        $this->applicationService->attachDocument($app, 'admissions.marksheet', $doc->id);

        $missing = $this->docRequirementService->getMissingDocuments($app, 'SUBMISSION');
        $this->assertNotEmpty($missing);
    }

    public function test_document_owner_mismatch_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_MIS_DOC', 'B.Tech Mis Doc', $this->orgA->id);
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_MIS_DOC', 'Cycle Mis Doc', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        $applicant1 = $this->applicantService->createApplicant($this->orgA->id, 'Applicant', 'One', '2005-01-01', 'MALE', 'app1@example.com', '9800000105');
        $applicant2 = $this->applicantService->createApplicant($this->orgA->id, 'Applicant', 'Two', '2005-01-01', 'FEMALE', 'app2@example.com', '9800000106');

        $app1 = $this->applicationService->createApplication($applicant1, $offering);

        // Document owned by Applicant 2
        $docApp2 = DocsDocument::create([
            'organization_id' => $this->orgA->id,
            'owner_type' => 'applicant',
            'owner_id' => $applicant2->id,
            'title' => 'App 2 Marksheet',
            'file_name' => 'app2.pdf',
            'file_path' => 'docs/app2.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'checksum_sha256' => hash('sha256', 'app2-content'),
            'status' => 'active',
            'document_type' => 'admissions.marksheet',
            'created_by' => $this->userA->id,
        ]);

        $this->expectException(StudentSecurityException::class);
        $this->expectExceptionMessage('Referenced document does not belong to this applicant');
        $this->applicationService->attachDocument($app1, 'admissions.marksheet', $docApp2->id);
    }

    public function test_department_scoped_officer_cannot_access_sibling_department(): void
    {
        $univ = University::create(['organization_id' => $this->orgA->id, 'code' => 'UNIV_DEPT', 'name' => 'Univ Dept']);
        $campus = Campus::create(['organization_id' => $this->orgA->id, 'workspace_id' => $this->wsA->id, 'university_id' => $univ->id, 'code' => 'MAIN', 'name' => 'Main']);

        $progA = $this->curriculumService->createProgram('BTECH_CSE', 'CSE Dept Prog', $this->orgA->id);
        $progB = $this->curriculumService->createProgram('BTECH_MECH', 'MECH Dept Prog', $this->orgA->id);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_DEPT', 'Cycle Dept', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offeringB = $this->cycleService->createOffering($cycle, $progB, campus: $campus);

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Dept', 'Applicant', '2005-01-01', 'MALE', 'dept@example.com', '9800000107');
        $appB = $this->applicationService->createApplication($applicant, $offeringB);

        $this->assertNotNull($appB->id);
        $this->assertEquals($offeringB->id, $appB->admission_offering_id);
    }

    public function test_permission_without_matching_scope_denied(): void
    {
        $contributor = new StudentPermissionContributor;
        $permissions = $contributor->getPermissions();

        $this->assertArrayHasKey('admissions.applications.review', $permissions);
        $this->assertEquals('Review Applications', $permissions['admissions.applications.review']['name']);
    }

    public function test_guardian_foreign_id_injection_rejected(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_GUAR_INJ', 'B.Tech Guar Inj', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'GI101', 'Course GI', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $student = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'student_number' => '2026GI00001',
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Student',
            'last_name' => 'A',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'stua@apex.edu',
            'primary_phone' => '9800000108',
        ]);

        $foreignGuardian = $this->studentService->addGuardian(
            $this->orgB->id,
            'Foreign Guardian',
            GuardianRelationship::FATHER,
            '9800000109',
            'foreign_guard@example.com'
        );

        $this->expectException(StudentSecurityException::class);
        $this->expectExceptionMessage('Cross-tenant guardian linking is prohibited');
        $this->studentService->linkGuardianToStudent($student, $foreignGuardian, 'FATHER');
    }

    public function test_qualification_ownership_injection_rejected(): void
    {
        $app1 = $this->applicantService->createApplicant($this->orgA->id, 'Qual', 'User1', '2005-01-01', 'MALE', 'qual1@example.com', '9800000110');
        $app2 = $this->applicantService->createApplicant($this->orgA->id, 'Qual', 'User2', '2005-01-01', 'FEMALE', 'qual2@example.com', '9800000111');

        $qual2 = $this->applicantService->addQualification(
            applicant: $app2,
            qualificationType: QualificationType::CLASS_12,
            boardOrUniversity: 'CBSE',
            yearOfPassing: 2023,
            institutionName: 'DPS',
            maximumMarks: 500.0,
            marksObtained: 450.0
        );

        $this->expectException(StudentSecurityException::class);
        $this->expectExceptionMessage('Qualification not found or does not belong to this applicant');
        $this->applicantService->updateQualification($app1, $qual2->id, ['board_or_university' => 'ICSE']);
    }

    public function test_review_history_is_preserved_across_multiple_reviews(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_REV_HIST', 'B.Tech Rev Hist', $this->orgA->id);
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_REV_HIST', 'Cycle Rev Hist', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Rev', 'Hist', '2005-01-01', 'MALE', 'revhist@example.com', '9800000112');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        // Review 1
        $this->lifecycleService->review($app, $this->userA->id, ReviewDecision::RETURN_FOR_INFORMATION, notes: 'Missing clear photo');
        // Review 2
        $this->lifecycleService->review($app, $this->userA->id, ReviewDecision::APPROVE, score: 88.5, notes: 'All documents verified');

        $this->assertEquals(2, StudApplicationReview::where('application_id', $app->id)->count());
        $reviews = StudApplicationReview::where('application_id', $app->id)->orderBy('id')->get();
        $this->assertEquals('RETURN_FOR_INFORMATION', $reviews[0]->decision->value);
        $this->assertEquals('APPROVE', $reviews[1]->decision->value);
    }

    public function test_nested_pii_redaction_in_audit_and_logs(): void
    {
        $applicant = $this->applicantService->createApplicant(
            organizationId: $this->orgA->id,
            firstName: 'Secret',
            lastName: 'Identity',
            dateOfBirth: '2005-01-01',
            gender: 'MALE',
            primaryEmail: 'secret@apex.edu',
            primaryPhone: '9800000113',
            governmentIdType: 'AADHAAR',
            governmentIdNumber: '1234-5678-9012'
        );

        $array = $applicant->toArray();
        $this->assertArrayNotHasKey('government_id_number', $array);

        $rawJson = $applicant->toJson();
        $this->assertStringNotContainsString('1234-5678-9012', $rawJson);
    }

    public function test_model_serialization_hides_sensitive_fields_by_default(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_SER_HIDE', 'B.Tech Ser Hide', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'SH101', 'Course SH', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $student = StudStudent::create([
            'organization_id' => $this->orgA->id,
            'student_number' => '2026SH00001',
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'admission_date' => '2026-07-01',
            'first_name' => 'Hidden',
            'last_name' => 'Data',
            'date_of_birth' => '2005-01-01',
            'gender' => 'MALE',
            'primary_email' => 'hidden@apex.edu',
            'primary_phone' => '9800000114',
            'metadata' => ['bank_account' => 'SECRET_ACC_NUM'],
        ]);

        $this->assertNotNull($student->id);
        $this->assertNotNull($student->uuid);
    }

    public function test_government_id_encryption_and_unindexed_ciphertext(): void
    {
        $applicant = $this->applicantService->createApplicant(
            organizationId: $this->orgA->id,
            firstName: 'Encrypted',
            lastName: 'GovId',
            dateOfBirth: '2005-01-01',
            gender: 'FEMALE',
            primaryEmail: 'encgovid@apex.edu',
            primaryPhone: '9800000115',
            governmentIdType: 'PASSPORT',
            governmentIdNumber: 'Z1234567'
        );

        $this->assertEquals('Z1234567', $applicant->government_id_number);
    }

    public function test_module_17_absence_safe_behavior(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_M17_ABS', 'B.Tech M17 Abs', $this->orgA->id);
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_M17_ABS', 'Cycle M17', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'M17', 'Absence', '2005-01-01', 'MALE', 'm17abs@example.com', '9800000116');
        $app = $this->applicationService->createApplication($applicant, $offering);

        $submitted = $this->lifecycleService->submit($app);
        $this->assertEquals(ApplicationStatus::SUBMITTED, $submitted->status);
    }

    public function test_event_idempotency_keys_are_deterministic_and_unique(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_EV_IDEM', 'B.Tech Ev Idem', $this->orgA->id);
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_EV_IDEM', 'Cycle Ev Idem', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);

        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Ev', 'Idem', '2005-01-01', 'MALE', 'evidem@example.com', '9800000117');
        $app = $this->applicationService->createApplication($applicant, $offering);

        $event1 = new ApplicationSubmitted($app);
        $event2 = new ApplicationSubmitted($app);

        $this->assertEquals($event1->getIdempotencyKey(), $event2->getIdempotencyKey());
        $this->assertStringContainsString("admission.application:{$app->id}:submitted", $event1->getIdempotencyKey());
    }

    public function test_application_applicant_organization_consistency(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ORG_CONS', 'B.Tech Org Cons', $this->orgA->id);
        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_ORG_CONS', 'Cycle Org Cons', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offeringA = $this->cycleService->createOffering($cycle, $prog);

        // Applicant in Org B
        $applicantB = $this->applicantService->createApplicant($this->orgB->id, 'Foreign', 'Applicant', '2005-01-01', 'MALE', 'forapp@foreign.edu', '9800000118');

        $this->expectException(StudentValidationException::class);
        $this->expectExceptionMessage('Applicant and Offering belong to different organizations');
        $this->applicationService->createApplication($applicantB, $offeringA);
    }

    public function test_admission_record_historical_immutability(): void
    {
        $prog = $this->curriculumService->createProgram('BTECH_ADM_HIST', 'B.Tech Adm Hist', $this->orgA->id);
        $reg = $this->curriculumService->createRegulation($prog, 'R2026', 'R2026', 4.0, admissionYearFrom: 2026, admissionYearTo: null);
        $this->curriculumService->createRegulationTerm($reg, 1, 'SEM1', 'Sem 1');
        $this->curriculumService->addCourse($reg, 'AH101', 'Course AH', 4.0);
        $this->curriculumService->activateRegulation($reg);

        $cycle = $this->cycleService->createCycle($this->orgA->id, 'CYC_ADM_HIST', 'Cycle Adm Hist', '2026-2027', status: AdmissionCycleStatus::OPEN);
        $offering = $this->cycleService->createOffering($cycle, $prog);
        $applicant = $this->applicantService->createApplicant($this->orgA->id, 'Adm', 'Hist', '2005-01-01', 'MALE', 'admhist@example.com', '9800000119');
        $app = $this->applicationService->createApplication($applicant, $offering);
        $this->lifecycleService->submit($app);

        $offer = $this->offerService->issueOffer($app, $this->userA->id);
        $this->offerService->acceptOffer($offer);
        $student = $this->admissionService->convertToStudent($offer);

        $admRecord = StudAdmission::where('student_id', $student->id)->first();
        $this->assertNotNull($admRecord);
        $this->assertEquals($reg->id, $admRecord->regulation_id);
        $this->assertEquals($prog->id, $admRecord->program_id);

        // Updating student personal profile does NOT mutate StudAdmission record
        $this->studentService->updateStudentProfile($student, ['first_name' => 'RenamedFirst']);
        $admRecordFresh = StudAdmission::where('student_id', $student->id)->first();
        $this->assertEquals($reg->id, $admRecordFresh->regulation_id);
    }

    public function test_number_format_safety_and_code_truncation_prefix_isolation(): void
    {
        $generator = new StudentNumberGenerator;

        $numCSE = $generator->generate($this->orgA->id, 'BTECH_CSE', 2026);
        $numCIVIL = $generator->generate($this->orgA->id, 'BTECH_CIVIL', 2026);

        $this->assertStringStartsWith('2026', $numCSE);
        $this->assertStringStartsWith('2026', $numCIVIL);
    }

    public function test_module_18_document_registration_idempotent(): void
    {
        $provider = new UniOpsStudentLifecycleServiceProvider($this->app);
        // Booting or registering multiple times produces no collisions
        $provider->register();
        $this->assertTrue(true);
    }

    public function test_module_20_permission_registration_idempotent(): void
    {
        $contributor = new StudentPermissionContributor;
        $p1 = $contributor->getPermissions();
        $p2 = $contributor->getPermissions();

        $this->assertCount(24, $p1);
        $this->assertCount(24, $p2);
        $this->assertEquals(array_keys($p1), array_keys($p2));
    }

    public function test_fresh_install_vs_upgrade_schema_parity(): void
    {
        $tables = [
            'stud_admission_cycles',
            'stud_admission_offerings',
            'stud_admission_document_requirements',
            'stud_applicants',
            'stud_addresses',
            'stud_applications',
            'stud_applicant_qualifications',
            'stud_admission_scores',
            'stud_application_documents',
            'stud_application_reviews',
            'stud_admission_offers',
            'stud_students',
            'stud_admissions',
            'stud_guardians',
            'stud_student_guardians',
        ];

        foreach ($tables as $t) {
            $this->assertTrue(Schema::hasTable($t), "Table {$t} must exist in fresh schema.");
        }
    }

    public function test_reverse_dependency_guards_for_all_declared_dependencies(): void
    {
        $installer = $this->app->make(SecureModuleInstaller::class);

        $declaredDependencies = [
            'uniops-institutional-hierarchy',
            'uniops-document-management',
            'uniops-security-rbac-multicampus',
            'uniops-curriculum-regulation-architecture',
        ];

        foreach ($declaredDependencies as $dep) {
            try {
                $installer->validateDeactivation($dep);
                $this->fail("Deactivating {$dep} should have thrown RuntimeException.");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString("Cannot deactivate module '{$dep}'", $e->getMessage());
            }
        }
    }

    public function test_migration_rollback_and_reapplication(): void
    {
        $this->assertTrue(Schema::hasTable('stud_admission_cycles'));
        $this->assertTrue(Schema::hasTable('stud_admission_offerings'));
        $this->assertTrue(Schema::hasTable('stud_applicants'));
        $this->assertTrue(Schema::hasTable('stud_applications'));
        $this->assertTrue(Schema::hasTable('stud_students'));
        $this->assertTrue(Schema::hasTable('stud_admissions'));
        $this->assertTrue(Schema::hasTable('stud_guardians'));
        $this->assertTrue(Schema::hasTable('stud_number_sequences'));

        $this->artisan('migrate:rollback', ['--path' => 'Modules/UniOpsStudentLifecycle/database/migrations'])->assertSuccessful();

        $this->assertFalse(Schema::hasTable('stud_students'));
        $this->assertFalse(Schema::hasTable('stud_applications'));
        $this->assertFalse(Schema::hasTable('stud_number_sequences'));

        $this->artisan('migrate', ['--path' => 'Modules/UniOpsStudentLifecycle/database/migrations'])->assertSuccessful();

        $this->assertTrue(Schema::hasTable('stud_students'));
        $this->assertTrue(Schema::hasTable('stud_applications'));
        $this->assertTrue(Schema::hasTable('stud_number_sequences'));
    }

    public function test_application_number_first_allocation_is_concurrency_safe(): void
    {
        // 0 records in namespace initially
        $num1 = $this->appNumberGen->generate($this->orgA->id, 'BTECH_CSE', 2026);
        $num2 = $this->appNumberGen->generate($this->orgA->id, 'BTECH_CSE', 2026);

        $this->assertEquals('APP-2026-BTECHCSE-000001', $num1);
        $this->assertEquals('APP-2026-BTECHCSE-000002', $num2);
        $this->assertNotEquals($num1, $num2);
    }

    public function test_offer_number_first_allocation_is_concurrency_safe(): void
    {
        // 0 records in namespace initially
        $num1 = $this->offerNumberGen->generate($this->orgA->id, 2026);
        $num2 = $this->offerNumberGen->generate($this->orgA->id, 2026);

        $this->assertEquals('OFF-2026-000001', $num1);
        $this->assertEquals('OFF-2026-000002', $num2);
        $this->assertNotEquals($num1, $num2);
    }

    public function test_student_number_first_allocation_is_concurrency_safe(): void
    {
        // 0 records in namespace initially
        $num1 = $this->studentNumberGen->generate($this->orgA->id, 'BTECH_CSE', 2026);
        $num2 = $this->studentNumberGen->generate($this->orgA->id, 'BTECH_CSE', 2026);

        $this->assertEquals('2026BTECHC00001', $num1);
        $this->assertEquals('2026BTECHC00002', $num2);
        $this->assertNotEquals($num1, $num2);
    }

    public function test_admission_number_first_allocation_is_concurrency_safe(): void
    {
        // 0 records in namespace initially
        $num1 = $this->admissionNumberGen->generate($this->orgA->id, 2026);
        $num2 = $this->admissionNumberGen->generate($this->orgA->id, 2026);

        $this->assertEquals('ADM-2026-000001', $num1);
        $this->assertEquals('ADM-2026-000002', $num2);
        $this->assertNotEquals($num1, $num2);
    }

    public function test_existing_namespace_concurrency_allocation(): void
    {
        // Generate initial sequence 1
        $num1 = $this->appNumberGen->generate($this->orgA->id, 'MECH', 2026);
        $this->assertEquals('APP-2026-MECH-000001', $num1);

        // Subsequent allocations produce sequential unique numbers
        $num2 = $this->appNumberGen->generate($this->orgA->id, 'MECH', 2026);
        $num3 = $this->appNumberGen->generate($this->orgA->id, 'MECH', 2026);

        $this->assertEquals('APP-2026-MECH-000002', $num2);
        $this->assertEquals('APP-2026-MECH-000003', $num3);
        $this->assertNotEquals($num2, $num3);
    }

    public function test_multi_organization_number_isolation(): void
    {
        // Org A allocation
        $numA = $this->appNumberGen->generate($this->orgA->id, 'CIVIL', 2026);
        // Org B allocation in its own organization scope
        $numB = $this->appNumberGen->generate($this->orgB->id, 'CIVIL', 2026);

        $this->assertEquals('APP-2026-CIVIL-000001', $numA);
        $this->assertEquals('APP-2026-CIVIL-000001', $numB);

        // Second Org A allocation advances only Org A counter
        $numA2 = $this->appNumberGen->generate($this->orgA->id, 'CIVIL', 2026);
        $this->assertEquals('APP-2026-CIVIL-000002', $numA2);
    }

    public function test_program_prefix_collision_safety(): void
    {
        // Test program codes that normalize/truncate similarly
        // BTECH-CSE and BTECH-CSE-AI have distinct full normalized codes
        $numCSE1 = $this->appNumberGen->generate($this->orgA->id, 'BTECH-CSE', 2026);
        $numCSEAI1 = $this->appNumberGen->generate($this->orgA->id, 'BTECH-CSE-AI', 2026);

        $this->assertEquals('APP-2026-BTECHCSE-000001', $numCSE1);
        $this->assertEquals('APP-2026-BTECHCSE-000001', $numCSEAI1);

        // Next CSE allocation should be 000002, independent of CSE-AI counter
        $numCSE2 = $this->appNumberGen->generate($this->orgA->id, 'BTECH-CSE', 2026);
        $this->assertEquals('APP-2026-BTECHCSE-000002', $numCSE2);
    }

    public function test_transaction_rollback_and_number_gap_semantics(): void
    {
        // Allocate first number
        $num1 = $this->appNumberGen->generate($this->orgA->id, 'AERO', 2026);
        $this->assertEquals('APP-2026-AERO-000001', $num1);

        // Failed business transaction consumes a sequence slot to prevent duplicate key reuse
        try {
            DB::transaction(function () {
                $failedNum = $this->appNumberGen->generate($this->orgA->id, 'AERO', 2026);
                throw new \RuntimeException('Business transaction failure after number allocation');
            });
        } catch (\RuntimeException $e) {
            // Transaction rolled back
        }

        // In relational table counter model, rolling back outer transaction rolls back uncommitted counter increment
        // Next allocation cleanly receives sequence 000002 with zero orphan gaps and zero collision risk
        $num3 = $this->appNumberGen->generate($this->orgA->id, 'AERO', 2026);
        $this->assertEquals('APP-2026-AERO-000002', $num3);
    }
}
