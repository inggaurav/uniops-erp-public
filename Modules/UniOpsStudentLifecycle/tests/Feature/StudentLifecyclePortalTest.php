<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Tests\Feature;

use App\Models\Organization;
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

class StudentLifecyclePortalTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected Workspace $ws;

    protected StudAdmissionCycle $cycle;

    protected CurrProgram $program;

    protected CurrRegulation $regulation;

    protected StudAdmissionOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();

        (new DatabaseSeeder)->run();

        $owner = User::factory()->create([
            'role' => 'company_admin',
            'type' => 'company',
        ]);

        $this->org = Organization::create([
            'name' => 'Premier University',
            'slug' => 'premier-uni',
            'owner_id' => $owner->id,
            'is_active' => true,
        ]);

        $this->ws = Workspace::create([
            'name' => 'Campus Workspace',
            'slug' => 'campus-ws',
            'organization_id' => $this->org->id,
            'created_by' => $owner->id,
        ]);

        $this->cycle = StudAdmissionCycle::create([
            'organization_id' => $this->org->id,
            'code' => 'CYCLE-2026',
            'name' => 'Fall 2026 Admissions',
            'academic_year' => '2026-2027',
            'status' => 'OPEN',
        ]);

        $this->program = CurrProgram::create([
            'organization_id' => $this->org->id,
            'code' => 'BTECH-AI',
            'name' => 'B.Tech Artificial Intelligence',
            'short_name' => 'B.Tech AI',
            'status' => 'ACTIVE',
        ]);

        $this->regulation = CurrRegulation::create([
            'organization_id' => $this->org->id,
            'program_id' => $this->program->id,
            'code' => 'REG-AI-2026',
            'name' => 'AI Regulation 2026',
            'catalog_year' => 2026,
            'admission_year_from' => 2026,
            'admission_year_to' => 2027,
            'status' => RegulationStatus::ACTIVE,
        ]);

        $this->offering = StudAdmissionOffering::create([
            'organization_id' => $this->org->id,
            'admission_cycle_id' => $this->cycle->id,
            'program_id' => $this->program->id,
            'capacity' => 120,
            'status' => 'OPEN',
        ]);
    }

    public function test_guest_can_register_as_applicant(): void
    {
        $response = $this->post(route('uniops.apply.register.submit'), [
            'first_name' => 'Sneha',
            'last_name' => 'Patel',
            'email' => 'sneha.patel@applicant.test',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'phone' => '9988771122',
            'date_of_birth' => '2005-08-12',
            'gender' => 'FEMALE',
            'nationality' => 'Indian',
        ]);

        $response->assertRedirect(route('uniops.apply.dashboard'));

        $this->assertDatabaseHas('users', [
            'email' => 'sneha.patel@applicant.test',
            'type' => 'applicant',
        ]);

        $this->assertDatabaseHas('stud_applicants', [
            'primary_email' => 'sneha.patel@applicant.test',
            'first_name' => 'Sneha',
        ]);

        $this->assertAuthenticated();
    }

    public function test_applicant_can_submit_admission_wizard(): void
    {
        $applicantUser = User::create([
            'name' => 'Kunal Roy',
            'email' => 'kunal.roy@applicant.test',
            'password' => Hash::make('password'),
            'type' => 'applicant',
            'role' => 'applicant',
            'is_active' => true,
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'user_id' => $applicantUser->id,
            'first_name' => 'Kunal',
            'last_name' => 'Roy',
            'date_of_birth' => '2004-11-05',
            'gender' => 'MALE',
            'primary_email' => 'kunal.roy@applicant.test',
            'primary_phone' => '7766554433',
        ]);

        $wizardPayload = [
            'applicant' => [
                'first_name' => 'Kunal',
                'middle_name' => 'S.',
                'last_name' => 'Roy',
                'date_of_birth' => '2004-11-05',
                'gender' => 'MALE',
                'primary_email' => 'kunal.roy@applicant.test',
                'primary_phone' => '7766554433',
                'nationality' => 'Indian',
            ],
            'address' => [
                'street_line1' => '12 Park Street',
                'city' => 'Kolkata',
                'state' => 'West Bengal',
                'postal_code' => '700016',
                'country' => 'India',
            ],
            'qualifications' => [
                [
                    'qualification_type' => 'CLASS_12',
                    'institution_name' => 'St. Xavier School',
                    'board_or_university' => 'CISCE',
                    'year_of_passing' => 2024,
                    'percentage_or_gpa' => 94.0,
                ],
            ],
            'admission_offering_id' => $this->offering->id,
            'notes' => 'Looking forward to admission',
        ];

        $response = $this->actingAs($applicantUser)
            ->post(route('uniops.apply.applications.store'), $wizardPayload);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $this->assertDatabaseHas('stud_applications', [
            'applicant_id' => $applicant->id,
            'admission_offering_id' => $this->offering->id,
            'status' => 'SUBMITTED',
        ]);
    }

    public function test_applicant_can_accept_and_download_offer(): void
    {
        Pdf::fake();

        $applicantUser = User::create([
            'name' => 'Ananya Sen',
            'email' => 'ananya.sen@applicant.test',
            'password' => Hash::make('password'),
            'type' => 'applicant',
            'role' => 'applicant',
        ]);

        $applicant = StudApplicant::create([
            'organization_id' => $this->org->id,
            'user_id' => $applicantUser->id,
            'first_name' => 'Ananya',
            'last_name' => 'Sen',
            'date_of_birth' => '2004-09-14',
            'gender' => 'FEMALE',
            'primary_email' => 'ananya.sen@applicant.test',
            'primary_phone' => '6655443322',
        ]);

        $application = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $applicant->id,
            'admission_cycle_id' => $this->cycle->id,
            'admission_offering_id' => $this->offering->id,
            'application_number' => 'APP-PORTAL-001',
            'status' => 'OFFERED',
        ]);

        $offer = StudAdmissionOffer::create([
            'organization_id' => $this->org->id,
            'application_id' => $application->id,
            'program_id' => $this->program->id,
            'regulation_id' => $this->regulation->id,
            'offer_number' => 'OFF-PORTAL-001',
            'status' => 'ISSUED',
            'offered_at' => now(),
        ]);

        // 1. View Offer
        $viewResp = $this->actingAs($applicantUser)->get(route('uniops.apply.offers.show', $offer->id));
        $viewResp->assertOk();

        // 2. Download Offer PDF
        $pdfResp = $this->actingAs($applicantUser)->get(route('uniops.apply.offers.pdf', $offer->id));
        $pdfResp->assertOk();

        // 3. Accept Offer
        $acceptResp = $this->actingAs($applicantUser)->post(route('uniops.apply.offers.accept', $offer->id));
        $acceptResp->assertRedirect();
        $this->assertEquals('ACCEPTED', $offer->fresh()->status->value);
    }

    public function test_portal_isolation_applicant_cannot_access_other_applicant_offer(): void
    {
        $userA = User::create([
            'name' => 'Applicant A',
            'email' => 'app.a@test.com',
            'password' => Hash::make('password'),
            'type' => 'applicant',
            'role' => 'applicant',
        ]);

        $appA = StudApplicant::create([
            'organization_id' => $this->org->id,
            'user_id' => $userA->id,
            'first_name' => 'App',
            'last_name' => 'A',
            'date_of_birth' => '2004-01-01',
            'gender' => 'MALE',
            'primary_email' => 'app.a@test.com',
            'primary_phone' => '1111111111',
        ]);

        $userB = User::create([
            'name' => 'Applicant B',
            'email' => 'app.b@test.com',
            'password' => Hash::make('password'),
            'type' => 'applicant',
            'role' => 'applicant',
        ]);

        $appB = StudApplicant::create([
            'organization_id' => $this->org->id,
            'user_id' => $userB->id,
            'first_name' => 'App',
            'last_name' => 'B',
            'date_of_birth' => '2004-02-02',
            'gender' => 'FEMALE',
            'primary_email' => 'app.b@test.com',
            'primary_phone' => '2222222222',
        ]);

        $applB = StudApplication::create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'applicant_id' => $appB->id,
            'admission_cycle_id' => $this->cycle->id,
            'admission_offering_id' => $this->offering->id,
            'application_number' => 'APP-SECRET-B',
            'status' => 'OFFERED',
        ]);

        $offerB = StudAdmissionOffer::create([
            'organization_id' => $this->org->id,
            'application_id' => $applB->id,
            'program_id' => $this->program->id,
            'regulation_id' => $this->regulation->id,
            'offer_number' => 'OFF-SECRET-B',
            'status' => 'ISSUED',
            'offered_at' => now(),
        ]);

        // User A attempts to access Offer B
        $response = $this->actingAs($userA)->get(route('uniops.apply.offers.show', $offerB->id));
        $response->assertNotFound();

        // User A attempts to view Application B
        $respApp = $this->actingAs($userA)->get(route('uniops.apply.applications.show', $applB->id));
        $respApp->assertNotFound();
    }
}
