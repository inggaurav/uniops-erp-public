<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\UniOpsCurriculumRegulation\Enums\RegulationStatus;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionCycle;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffer;
use Modules\UniOpsStudentLifecycle\Models\StudAdmissionOffering;
use Modules\UniOpsStudentLifecycle\Models\StudApplicant;
use Modules\UniOpsStudentLifecycle\Models\StudApplication;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\TestCase;

class StudentLifecycleWebTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected Workspace $wsA;

    protected Workspace $wsB;

    protected User $staffA;

    protected User $staffB;

    protected StudAdmissionCycle $cycleA;

    protected CurrProgram $programA;

    protected StudAdmissionOffering $offeringA;

    protected function setUp(): void
    {
        parent::setUp();

        (new DatabaseSeeder)->run();
        $adminRole = Role::where('name', 'workspace-admin')->first();

        // Org A
        $this->staffA = User::factory()->create([
            'email' => 'staff.a@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
            'password' => Hash::make('password'),
        ]);

        $this->orgA = Organization::create([
            'name' => 'University A',
            'slug' => 'uni-a',
            'owner_id' => $this->staffA->id,
            'is_active' => true,
        ]);

        $this->wsA = Workspace::create([
            'name' => 'Main Workspace A',
            'slug' => 'ws-a',
            'organization_id' => $this->orgA->id,
            'created_by' => $this->staffA->id,
        ]);

        $this->staffA->organizations()->attach($this->orgA->id, ['role' => 'owner']);
        $this->staffA->workspaces()->attach($this->wsA->id, ['role_id' => $adminRole->id]);

        // Org B
        $this->staffB = User::factory()->create([
            'email' => 'staff.b@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
            'password' => Hash::make('password'),
        ]);

        $this->orgB = Organization::create([
            'name' => 'University B',
            'slug' => 'uni-b',
            'owner_id' => $this->staffB->id,
            'is_active' => true,
        ]);

        $this->wsB = Workspace::create([
            'name' => 'Main Workspace B',
            'slug' => 'ws-b',
            'organization_id' => $this->orgB->id,
            'created_by' => $this->staffB->id,
        ]);

        $this->staffB->organizations()->attach($this->orgB->id, ['role' => 'owner']);
        $this->staffB->workspaces()->attach($this->wsB->id, ['role_id' => $adminRole->id]);

        // Program and cycle for Org A
        $this->cycleA = StudAdmissionCycle::create([
            'organization_id' => $this->orgA->id,
            'code' => 'AY-2026-A',
            'name' => 'Academic Year 2026',
            'academic_year' => '2026-2027',
            'status' => 'OPEN',
        ]);

        $this->programA = CurrProgram::create([
            'organization_id' => $this->orgA->id,
            'code' => 'CS-BS',
            'name' => 'Bachelor of Science in Computer Science',
            'short_name' => 'B.S. CS',
            'status' => 'ACTIVE',
        ]);

        CurrRegulation::create([
            'organization_id' => $this->orgA->id,
            'program_id' => $this->programA->id,
            'code' => 'REG-CS-2026',
            'name' => 'CS Regulation 2026',
            'catalog_year' => 2026,
            'admission_year_from' => 2026,
            'admission_year_to' => 2027,
            'status' => RegulationStatus::ACTIVE,
        ]);

        $this->offeringA = StudAdmissionOffering::create([
            'organization_id' => $this->orgA->id,
            'admission_cycle_id' => $this->cycleA->id,
            'program_id' => $this->programA->id,
            'capacity' => 60,
            'status' => 'OPEN',
        ]);
    }

    public function test_staff_can_view_applicants_index(): void
    {
        StudApplicant::create([
            'organization_id' => $this->orgA->id,
            'first_name' => 'John',
            'last_name' => 'Doe',
            'date_of_birth' => '2004-01-01',
            'gender' => 'MALE',
            'primary_email' => 'john.doe@test.com',
            'primary_phone' => '1234567890',
        ]);

        $response = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->get(route('uniops.students.applicants.index'));

        $response->assertOk();
    }

    public function test_staff_can_create_applicant_via_web(): void
    {
        $response = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->post(route('uniops.students.applicants.store'), [
                'first_name' => 'Jane',
                'last_name' => 'Smith',
                'date_of_birth' => '2004-02-15',
                'gender' => 'FEMALE',
                'primary_email' => 'jane.smith@test.com',
                'primary_phone' => '9876543210',
                'nationality' => 'Indian',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('stud_applicants', [
            'organization_id' => $this->orgA->id,
            'primary_email' => 'jane.smith@test.com',
        ]);
    }

    public function test_staff_can_walk_through_admission_wizard_submit(): void
    {
        $wizardData = [
            'applicant' => [
                'first_name' => 'Arjun',
                'last_name' => 'Verma',
                'date_of_birth' => '2004-06-10',
                'gender' => 'MALE',
                'primary_email' => 'arjun.verma@test.com',
                'primary_phone' => '9988776655',
                'nationality' => 'Indian',
            ],
            'address' => [
                'street_line1' => '45 Tech Road',
                'city' => 'Bengaluru',
                'state' => 'Karnataka',
                'postal_code' => '560001',
                'country' => 'India',
            ],
            'qualifications' => [
                [
                    'qualification_type' => 'CLASS_12',
                    'institution_name' => 'Central Academy',
                    'board_or_university' => 'CBSE',
                    'year_of_passing' => 2024,
                    'percentage_or_gpa' => 92.5,
                ],
            ],
            'admission_offering_id' => $this->offeringA->id,
            'source_channel' => 'STAFF_WIZARD',
            'notes' => 'Walk-in applicant',
        ];

        $response = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->post(route('uniops.students.wizard.submit'), $wizardData);

        $response->assertRedirect();

        $this->assertDatabaseHas('stud_applicants', [
            'organization_id' => $this->orgA->id,
            'primary_email' => 'arjun.verma@test.com',
        ]);

        $this->assertDatabaseHas('stud_applications', [
            'organization_id' => $this->orgA->id,
            'admission_offering_id' => $this->offeringA->id,
        ]);
    }

    public function test_staff_can_review_and_issue_offer_and_convert(): void
    {
        Pdf::fake();

        // 1. Create applicant and application
        $applicant = StudApplicant::create([
            'organization_id' => $this->orgA->id,
            'first_name' => 'Priya',
            'last_name' => 'Nair',
            'date_of_birth' => '2004-03-20',
            'gender' => 'FEMALE',
            'primary_email' => 'priya.nair@test.com',
            'primary_phone' => '8877665544',
        ]);

        $application = StudApplication::create([
            'organization_id' => $this->orgA->id,
            'workspace_id' => $this->wsA->id,
            'applicant_id' => $applicant->id,
            'admission_cycle_id' => $this->cycleA->id,
            'admission_offering_id' => $this->offeringA->id,
            'application_number' => 'APP-2026-99999',
            'status' => 'SUBMITTED',
        ]);

        // 2. Evaluate Eligibility
        $evalResp = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->post(route('uniops.students.applications.evaluate', $application->id));

        $evalResp->assertRedirect();

        // 3. Record Review
        $reviewResp = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->post(route('uniops.students.applications.review', $application->id), [
                'decision' => 'APPROVE',
                'score' => 95,
                'notes' => 'Outstanding portfolio',
            ]);

        $reviewResp->assertRedirect();

        // 4. Issue Offer
        $offerResp = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->post(route('uniops.students.offers.store'), [
                'application_id' => $application->id,
                'conditions' => 'Must submit hard copy documents.',
            ]);

        $offerResp->assertRedirect();

        $offer = StudAdmissionOffer::where('application_id', $application->id)->firstOrFail();
        $this->assertEquals('ISSUED', $offer->status->value);

        // 5. Accept Offer
        $acceptResp = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->post(route('uniops.students.offers.accept', $offer->id));

        $acceptResp->assertRedirect();
        $this->assertEquals('ACCEPTED', $offer->fresh()->status->value);

        // 6. Download PDF (Assert PDF fake)
        $pdfResp = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->get(route('uniops.students.offers.pdf', $offer->id));

        $pdfResp->assertOk();

        // 7. Convert to Student
        $convertResp = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->post(route('uniops.students.offers.convert', $offer->id));

        $convertResp->assertRedirect();
        $this->assertDatabaseHas('stud_students', [
            'organization_id' => $this->orgA->id,
            'primary_email' => 'priya.nair@test.com',
            'current_status' => 'ACTIVE',
        ]);
    }

    public function test_cross_tenant_isolation_staff_cannot_access_other_org_applicant(): void
    {
        $applicantB = StudApplicant::create([
            'organization_id' => $this->orgB->id,
            'first_name' => 'Bob',
            'last_name' => 'Builder',
            'date_of_birth' => '2003-01-01',
            'gender' => 'MALE',
            'primary_email' => 'bob@uni-b.test',
            'primary_phone' => '1122334455',
        ]);

        $response = $this->actingAs($this->staffA)
            ->withSession([
                'current_organization_id' => $this->orgA->id,
                'current_workspace_id' => $this->wsA->id,
            ])
            ->get(route('uniops.students.applicants.show', $applicantB->id));

        $response->assertNotFound();
    }
}
