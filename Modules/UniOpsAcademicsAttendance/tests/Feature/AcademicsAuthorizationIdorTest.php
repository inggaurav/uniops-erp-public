<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Tests\Feature;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;
use Modules\UniOpsAcademicsAttendance\Services\CourseEnrolmentService;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;
use Tests\TestCase;

class AcademicsAuthorizationIdorTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected User $userA;

    protected User $userB;

    protected TtCourseDelivery $deliveryA;

    protected TtCourseDelivery $deliveryB;

    protected StudStudent $studentA;

    protected StudStudent $studentB;

    protected AcadAttendanceSession $sessionA;

    protected function setUp(): void
    {
        parent::setUp();
        (new DatabaseSeeder)->run();

        // Org A setup
        $this->userA = User::factory()->create([
            'email' => 'admin.a@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
        ]);

        $this->orgA = Organization::factory()->create([
            'name' => 'University A',
            'slug' => 'univ-a-'.uniqid(),
            'owner_id' => $this->userA->id,
            'is_active' => true,
        ]);

        $wsA = Workspace::factory()->create([
            'organization_id' => $this->orgA->id,
            'name' => 'Workspace A',
            'slug' => 'ws-a-'.uniqid(),
            'is_active' => true,
        ]);

        $this->userA->organizations()->attach($this->orgA->id, ['role' => 'company_admin']);

        $this->univA = University::create(['organization_id' => $this->orgA->id, 'code' => 'UA', 'name' => 'Univ A']);
        $campusA = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $this->univA->id, 'code' => 'CAMP-A', 'name' => 'Campus A']);
        $facultyA = Faculty::create(['organization_id' => $this->orgA->id, 'university_id' => $this->univA->id, 'campus_id' => $campusA->id, 'code' => 'FAC-A', 'name' => 'Faculty A']);
        $deptA = Department::create(['organization_id' => $this->orgA->id, 'university_id' => $this->univA->id, 'campus_id' => $campusA->id, 'faculty_id' => $facultyA->id, 'code' => 'DEPT-A', 'name' => 'Dept A']);
        $progA = CurrProgram::create(['organization_id' => $this->orgA->id, 'department_id' => $deptA->id, 'code' => 'PROG-A', 'name' => 'Prog A', 'level' => 'undergraduate', 'duration_years' => 4, 'total_terms' => 8]);
        $regA = CurrRegulation::create(['organization_id' => $this->orgA->id, 'program_id' => $progA->id, 'code' => 'R26-A', 'name' => 'Reg A', 'effective_year' => 2026, 'total_credits' => 160]);
        $termA = CurrRegulationTerm::create([
            'organization_id' => $this->orgA->id,
            'regulation_id' => $regA->id,
            'sequence' => 1,
            'name' => 'Sem 1',
            'code' => 'SEM1',
        ]);
        $courseA = CurrCourse::create(['organization_id' => $this->orgA->id, 'department_id' => $deptA->id, 'regulation_id' => $regA->id, 'code' => 'CS-A', 'title' => 'Course A', 'course_type' => 'core']);
        $offeringA = CurrProgramOffering::create(['organization_id' => $this->orgA->id, 'campus_id' => $campusA->id, 'program_id' => $progA->id, 'status' => 'active']);
        $periodA = TtSchedulingPeriod::create(['organization_id' => $this->orgA->id, 'campus_id' => $campusA->id, 'code' => 'PER-A', 'name' => 'Period A', 'academic_year' => '2026-27', 'start_date' => '2026-08-01', 'end_date' => '2026-12-31', 'status' => 'PUBLISHED']);
        $this->deliveryA = TtCourseDelivery::create(['organization_id' => $this->orgA->id, 'campus_id' => $campusA->id, 'program_id' => $progA->id, 'program_offering_id' => $offeringA->id, 'regulation_id' => $regA->id, 'regulation_term_id' => $termA->id, 'course_id' => $courseA->id, 'scheduling_period_id' => $periodA->id, 'delivery_code' => 'DELIV-A', 'delivery_mode' => 'IN_PERSON', 'status' => 'active']);
        $this->studentA = StudStudent::create(['organization_id' => $this->orgA->id, 'campus_id' => $campusA->id, 'program_id' => $progA->id, 'regulation_id' => $regA->id, 'student_number' => 'STU-A', 'first_name' => 'Alice', 'last_name' => 'Smith', 'date_of_birth' => '2005-01-01', 'gender' => 'female', 'admission_date' => '2026-08-01', 'primary_email' => 'alice@test.edu', 'primary_phone' => '+919876543214', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);

        app(CourseEnrolmentService::class)->enrolStudent($this->orgA->id, $campusA->id, $this->studentA->id, $this->deliveryA->id);

        $this->sessionA = AcadAttendanceSession::create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $campusA->id,
            'course_delivery_id' => $this->deliveryA->id,
            'session_date' => '2026-09-15',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'status' => 'SCHEDULED',
            'total_enrolled' => 1,
        ]);

        // Org B setup
        $this->userB = User::factory()->create([
            'email' => 'admin.b@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
        ]);

        $this->orgB = Organization::factory()->create([
            'name' => 'University B',
            'slug' => 'univ-b-'.uniqid(),
            'owner_id' => $this->userB->id,
            'is_active' => true,
        ]);

        $wsB = Workspace::factory()->create([
            'organization_id' => $this->orgB->id,
            'name' => 'Workspace B',
            'slug' => 'ws-b-'.uniqid(),
            'is_active' => true,
        ]);

        $this->userB->organizations()->attach($this->orgB->id, ['role' => 'company_admin']);

        $univB = University::create(['organization_id' => $this->orgB->id, 'code' => 'UB', 'name' => 'Univ B']);
        $campusB = Campus::create(['organization_id' => $this->orgB->id, 'university_id' => $univB->id, 'code' => 'CAMP-B', 'name' => 'Campus B']);
        $facultyB = Faculty::create(['organization_id' => $this->orgB->id, 'university_id' => $univB->id, 'campus_id' => $campusB->id, 'code' => 'FAC-B', 'name' => 'Faculty B']);
        $deptB = Department::create(['organization_id' => $this->orgB->id, 'university_id' => $univB->id, 'campus_id' => $campusB->id, 'faculty_id' => $facultyB->id, 'code' => 'DEPT-B', 'name' => 'Dept B']);
        $progB = CurrProgram::create(['organization_id' => $this->orgB->id, 'department_id' => $deptB->id, 'code' => 'PROG-B', 'name' => 'Prog B', 'level' => 'undergraduate', 'duration_years' => 4, 'total_terms' => 8]);
        $regB = CurrRegulation::create(['organization_id' => $this->orgB->id, 'program_id' => $progB->id, 'code' => 'R26-B', 'name' => 'Reg B', 'effective_year' => 2026, 'total_credits' => 160]);
        $termB = CurrRegulationTerm::create([
            'organization_id' => $this->orgB->id,
            'regulation_id' => $regB->id,
            'sequence' => 1,
            'name' => 'Sem 1',
            'code' => 'SEM1',
        ]);
        $courseB = CurrCourse::create(['organization_id' => $this->orgB->id, 'department_id' => $deptB->id, 'regulation_id' => $regB->id, 'code' => 'CS-B', 'title' => 'Course B', 'course_type' => 'core']);
        $offeringB = CurrProgramOffering::create(['organization_id' => $this->orgB->id, 'campus_id' => $campusB->id, 'program_id' => $progB->id, 'status' => 'active']);
        $periodB = TtSchedulingPeriod::create(['organization_id' => $this->orgB->id, 'campus_id' => $campusB->id, 'code' => 'PER-B', 'name' => 'Period B', 'academic_year' => '2026-27', 'start_date' => '2026-08-01', 'end_date' => '2026-12-31', 'status' => 'PUBLISHED']);
        $this->deliveryB = TtCourseDelivery::create(['organization_id' => $this->orgB->id, 'campus_id' => $campusB->id, 'program_id' => $progB->id, 'program_offering_id' => $offeringB->id, 'regulation_id' => $regB->id, 'regulation_term_id' => $termB->id, 'course_id' => $courseB->id, 'scheduling_period_id' => $periodB->id, 'delivery_code' => 'DELIV-B', 'delivery_mode' => 'IN_PERSON', 'status' => 'active']);
        $this->studentB = StudStudent::create(['organization_id' => $this->orgB->id, 'campus_id' => $campusB->id, 'program_id' => $progB->id, 'regulation_id' => $regB->id, 'student_number' => 'STU-B', 'first_name' => 'Bob', 'last_name' => 'Jones', 'date_of_birth' => '2005-01-01', 'gender' => 'male', 'admission_date' => '2026-08-01', 'primary_email' => 'bob@test.edu', 'primary_phone' => '+919876543215', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);
    }

    public function test_unauthenticated_api_requests_are_rejected(): void
    {
        $responseEnrolments = $this->getJson('/api/v1/uniops/academics/enrolments');
        $responseEnrolments->assertUnauthorized();

        $responseSessions = $this->getJson('/api/v1/uniops/academics/sessions');
        $responseSessions->assertUnauthorized();
    }

    public function test_missing_active_tenant_context_is_rejected(): void
    {
        $userNoContext = User::factory()->create([
            'email' => 'no.context@uniops.test',
            'role' => 'member',
        ]);
        $userNoContext->organizations()->attach($this->orgA->id);

        Sanctum::actingAs($userNoContext);
        session()->forget(['active_organization_id', 'current_organization_id']);

        $response = $this->getJson('/api/v1/uniops/academics/enrolments');
        $response->assertForbidden();
    }

    protected University $univA;

    protected function createTestRole(string $name, array $permissionNames): Role
    {
        $role = Role::firstOrCreate(
            ['name' => $name],
            ['display_name' => ucwords(str_replace(['-', '_'], ' ', $name)), 'is_system' => false]
        );

        $permIds = [];
        foreach ($permissionNames as $pName) {
            $parts = explode('.', $pName);
            $mod = $parts[0] ?? 'attendance';
            $res = $parts[1] ?? 'record';
            $act = $parts[2] ?? 'view';

            $perm = Permission::firstOrCreate(
                ['name' => $pName],
                ['module' => $mod, 'resource' => $res, 'action' => $act]
            );
            $permIds[] = $perm->id;
        }

        $role->permissions()->syncWithoutDetaching($permIds);

        return $role;
    }

    public function test_global_permission_without_where_scope_is_denied_on_campus_b(): void
    {
        // User with legacy 'company_admin' or 'admin' role, attached to Org A but no Module 20 scope
        $globalUser = User::factory()->create([
            'email' => 'global.admin@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
        ]);
        $globalUser->organizations()->attach($this->orgA->id);

        Sanctum::actingAs($globalUser);
        session(['active_organization_id' => $this->orgA->id]);

        // 1. Marking on Campus A without Module20 scope -> 403
        $responseMark = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/mark", [
            'records' => [['student_id' => $this->studentA->id, 'status' => 'PRESENT']],
        ]);
        $responseMark->assertForbidden();

        // 2. Finalizing on Campus A without Module20 scope -> 403
        $responseFinalize = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/finalize");
        $responseFinalize->assertForbidden();

        // 3. Reports view without Module20 scope -> 403
        $responseReports = $this->getJson("/api/v1/uniops/academics/reports/defaulters/{$this->deliveryA->id}");
        $responseReports->assertForbidden();
    }

    public function test_permission_with_foreign_campus_scope_is_denied(): void
    {
        $authService = app(InstitutionalAuthorizationService::class);

        $userCampusB = User::factory()->create([
            'email' => 'campus.b.instructor@uniops.test',
            'role' => 'instructor',
        ]);
        $userCampusB->organizations()->attach($this->orgA->id);

        $campusA2 = Campus::create(['organization_id' => $this->orgA->id, 'university_id' => $this->univA->id, 'code' => 'CAMP-A2', 'name' => 'Campus A2']);

        $roleInstructor = $this->createTestRole('role_campus_instructor', [
            'attendance.record.mark',
            'attendance.record.finalize',
            'attendance.reports.view',
        ]);

        // Assign role strictly at Campus A2 scope
        $authService->assignRole($userCampusB, $roleInstructor, InstitutionalScopeType::CAMPUS, $campusA2->id, [
            'organization_id' => $this->orgA->id,
        ]);

        Sanctum::actingAs($userCampusB);
        session(['active_organization_id' => $this->orgA->id]);

        // Attempting actions on Campus A (sessionA is at campusA) -> 403
        $responseMark = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/mark", [
            'records' => [['student_id' => $this->studentA->id, 'status' => 'PRESENT']],
        ]);
        $responseMark->assertForbidden();

        $responseFinalize = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/finalize");
        $responseFinalize->assertForbidden();

        $responseReports = $this->getJson("/api/v1/uniops/academics/reports/defaulters/{$this->deliveryA->id}");
        $responseReports->assertForbidden();
    }

    public function test_assigned_faculty_with_correct_campus_scope_is_allowed(): void
    {
        $authService = app(InstitutionalAuthorizationService::class);

        $facultyUser = User::factory()->create([
            'email' => 'assigned.faculty@uniops.test',
            'role' => 'instructor',
        ]);
        $facultyUser->organizations()->attach($this->orgA->id);

        // Set faculty as the conductor of sessionA
        $this->sessionA->update(['conducted_by_user_id' => $facultyUser->id]);

        $roleInstructor = $this->createTestRole('role_assigned_inst', [
            'attendance.record.mark',
        ]);

        // Assign scoped role at session's campus
        $authService->assignRole($facultyUser, $roleInstructor, InstitutionalScopeType::CAMPUS, $this->sessionA->campus_id, [
            'organization_id' => $this->orgA->id,
        ]);

        Sanctum::actingAs($facultyUser);
        session(['active_organization_id' => $this->orgA->id]);

        $response = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/mark", [
            'records' => [['student_id' => $this->studentA->id, 'status' => 'PRESENT']],
        ]);
        $response->assertOk();
    }

    public function test_unassigned_faculty_on_same_campus_is_denied(): void
    {
        $authService = app(InstitutionalAuthorizationService::class);

        $unassignedFaculty = User::factory()->create([
            'email' => 'unassigned.faculty@uniops.test',
            'role' => 'instructor',
        ]);
        $unassignedFaculty->organizations()->attach($this->orgA->id);

        // Ensure sessionA is conducted by someone else
        $this->sessionA->update(['conducted_by_user_id' => $this->userA->id]);

        $roleInstructor = $this->createTestRole('role_unassigned_inst', [
            'attendance.record.mark',
        ]);

        // Scoped to same campus, but NOT assigned as faculty
        $authService->assignRole($unassignedFaculty, $roleInstructor, InstitutionalScopeType::CAMPUS, $this->sessionA->campus_id, [
            'organization_id' => $this->orgA->id,
        ]);

        Sanctum::actingAs($unassignedFaculty);
        session(['active_organization_id' => $this->orgA->id]);

        $response = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/mark", [
            'records' => [['student_id' => $this->studentA->id, 'status' => 'PRESENT']],
        ]);
        $response->assertForbidden();
    }

    public function test_academic_administrator_with_scoped_override_can_manage_sessions(): void
    {
        $authService = app(InstitutionalAuthorizationService::class);

        $adminUser = User::factory()->create([
            'email' => 'scoped.acad.admin@uniops.test',
            'role' => 'staff',
        ]);
        $adminUser->organizations()->attach($this->orgA->id);

        $roleAdmin = $this->createTestRole('role_scoped_acad_admin', [
            'attendance.session.manage',
            'attendance.record.mark',
            'attendance.record.finalize',
        ]);

        // Assign scoped role at session's campus
        $authService->assignRole($adminUser, $roleAdmin, InstitutionalScopeType::CAMPUS, $this->sessionA->campus_id, [
            'organization_id' => $this->orgA->id,
        ]);

        Sanctum::actingAs($adminUser);
        session(['active_organization_id' => $this->orgA->id]);

        // Academic administrator override allows marking and finalization
        $responseMark = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/mark", [
            'records' => [['student_id' => $this->studentA->id, 'status' => 'PRESENT']],
        ]);
        $responseMark->assertOk();

        $responseFinalize = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/finalize");
        $responseFinalize->assertOk();
    }

    public function test_super_admin_is_authoritatively_allowed(): void
    {
        $superAdmin = User::factory()->create([
            'email' => 'superadmin@uniops.test',
            'role' => 'super_admin',
        ]);
        $superAdmin->organizations()->attach($this->orgA->id);

        Sanctum::actingAs($superAdmin);
        session(['active_organization_id' => $this->orgA->id]);

        $responseMark = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/mark", [
            'records' => [['student_id' => $this->studentA->id, 'status' => 'PRESENT']],
        ]);
        $responseMark->assertOk();
    }

    public function test_tenant_b_cannot_mark_attendance_for_tenant_a_session(): void
    {
        Sanctum::actingAs($this->userB);
        session(['active_organization_id' => $this->orgB->id]);

        $response = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/mark", [
            'records' => [
                ['student_id' => $this->studentA->id, 'status' => 'PRESENT'],
            ],
        ]);

        $response->assertForbidden();
    }

    public function test_tenant_b_cannot_view_roster_or_finalize_tenant_a_session(): void
    {
        Sanctum::actingAs($this->userB);
        session(['active_organization_id' => $this->orgB->id]);

        $responseRoster = $this->getJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/roster");
        $responseRoster->assertForbidden();

        $responseFinalize = $this->postJson("/api/v1/uniops/academics/sessions/{$this->sessionA->id}/finalize");
        $responseFinalize->assertForbidden();
    }

    public function test_tenant_b_cannot_view_tenant_a_defaulters(): void
    {
        Sanctum::actingAs($this->userB);
        session(['active_organization_id' => $this->orgB->id]);

        $response = $this->getJson("/api/v1/uniops/academics/reports/defaulters/{$this->deliveryA->id}");
        $response->assertForbidden();
    }

    public function test_student_can_view_own_attendance_overview(): void
    {
        $studentUser = User::factory()->create([
            'email' => 'alice.student@test.edu',
            'role' => 'student',
            'type' => 'student',
        ]);
        $studentUser->organizations()->attach($this->orgA->id);

        $this->studentA->update(['user_id' => $studentUser->id]);

        Sanctum::actingAs($studentUser);
        session(['active_organization_id' => $this->orgA->id]);

        $response = $this->getJson('/api/v1/uniops/academics/student/overview');
        $response->assertOk();
        $response->assertJsonStructure([
            'student',
            'overall_percentage',
            'total_conducted',
            'total_attended',
            'courses',
        ]);
    }
}
