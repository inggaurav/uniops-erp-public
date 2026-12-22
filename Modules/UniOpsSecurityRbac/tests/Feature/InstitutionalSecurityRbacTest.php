<?php

namespace Modules\UniOpsSecurityRbac\Tests\Feature;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsInstitutionalHierarchy\Services\InstitutionalHierarchyService;
use Modules\UniOpsSecurityRbac\Contracts\NoDuesDisciplinaryGateContract;
use Modules\UniOpsSecurityRbac\Enums\InstitutionalScopeType;
use Modules\UniOpsSecurityRbac\Http\Middleware\EnsureScopedPermission;
use Modules\UniOpsSecurityRbac\Http\Middleware\RevalidateInstitutionalContext;
use Modules\UniOpsSecurityRbac\Models\RbacAuditEvent;
use Modules\UniOpsSecurityRbac\Services\InstitutionalAuthorizationService;
use Modules\UniOpsSecurityRbac\Services\PermissionRegistry;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InstitutionalSecurityRbacTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Organization $orgA;

    protected Organization $orgB;

    protected Workspace $workspaceA1;

    protected Workspace $workspaceA2;

    protected Workspace $workspaceB1;

    protected University $universityA;

    protected University $universityB;

    protected Campus $campusA1;

    protected Campus $campusA2;

    protected Campus $campusB1;

    protected Faculty $facultyA1Eng;

    protected Faculty $facultyA1Sci;

    protected Faculty $facultyB1Eng;

    protected Department $deptA1Cs;

    protected Department $deptA1Mech;

    protected Department $deptB1Cs;

    protected Role $roleChancellor;

    protected Role $roleCampusDirector;

    protected Role $roleFacultyDean;

    protected Role $roleDepartmentHead;

    protected Role $roleAdmissionsCounselor;

    protected InstitutionalAuthorizationService $authService;

    protected PermissionRegistry $permissionRegistry;

    protected function setUp(): void
    {
        parent::setUp();

        $this->authService = app(InstitutionalAuthorizationService::class);
        $this->permissionRegistry = app(PermissionRegistry::class);
        $this->permissionRegistry->registerDefaultPermissions();

        // 1. Create Base Users & Tenancy
        $this->owner = User::create([
            'name' => 'Chancellor Owner',
            'email' => 'owner@trust.edu',
            'password' => bcrypt('password123'),
        ]);

        $this->orgA = Organization::create(['name' => 'Apex Education Trust', 'slug' => 'apex-trust', 'owner_id' => $this->owner->id]);
        $this->orgB = Organization::create(['name' => 'Zenith Global Trust', 'slug' => 'zenith-trust', 'owner_id' => $this->owner->id]);

        $this->workspaceA1 = Workspace::create(['organization_id' => $this->orgA->id, 'name' => 'Apex City Campus Workspace', 'slug' => 'apex-city-ws', 'created_by' => $this->owner->id]);
        $this->workspaceA2 = Workspace::create(['organization_id' => $this->orgA->id, 'name' => 'Apex North Campus Workspace', 'slug' => 'apex-north-ws', 'created_by' => $this->owner->id]);
        $this->workspaceB1 = Workspace::create(['organization_id' => $this->orgB->id, 'name' => 'Zenith Main Workspace', 'slug' => 'zenith-main-ws', 'created_by' => $this->owner->id]);

        // 2. Build Institutional Hierarchy (Module 01 integration)
        $hService = app(InstitutionalHierarchyService::class);

        $this->universityA = $hService->createUniversity([
            'organization_id' => $this->orgA->id,
            'name' => 'Apex Global University',
            'code' => 'AGU',
        ]);

        $this->universityB = $hService->createUniversity([
            'organization_id' => $this->orgB->id,
            'name' => 'Zenith Premier University',
            'code' => 'ZPU',
        ]);

        $this->campusA1 = $hService->createCampus($this->universityA, [
            'workspace_id' => $this->workspaceA1->id,
            'name' => 'Apex City Campus',
            'code' => 'ACC',
        ]);

        $this->campusA2 = $hService->createCampus($this->universityA, [
            'workspace_id' => $this->workspaceA2->id,
            'name' => 'Apex North Campus',
            'code' => 'ANC',
        ]);

        $this->campusB1 = $hService->createCampus($this->universityB, [
            'workspace_id' => $this->workspaceB1->id,
            'name' => 'Zenith Main Campus',
            'code' => 'ZMC',
        ]);

        $this->facultyA1Eng = $hService->createFaculty($this->campusA1, [
            'name' => 'Faculty of Engineering & Technology',
            'code' => 'FOET',
        ]);

        $this->facultyA1Sci = $hService->createFaculty($this->campusA1, [
            'name' => 'Faculty of Science',
            'code' => 'FOS',
        ]);

        $this->facultyB1Eng = $hService->createFaculty($this->campusB1, [
            'name' => 'Zenith School of Engineering',
            'code' => 'ZSOE',
        ]);

        $this->deptA1Cs = $hService->createDepartment($this->facultyA1Eng, [
            'name' => 'Computer Science and Engineering',
            'code' => 'CSE',
        ]);

        $this->deptA1Mech = $hService->createDepartment($this->facultyA1Eng, [
            'name' => 'Mechanical Engineering',
            'code' => 'MECH',
        ]);

        $this->deptB1Cs = $hService->createDepartment($this->facultyB1Eng, [
            'name' => 'Computer Science (Zenith)',
            'code' => 'ZCSE',
        ]);

        // 3. Create Core Roles & Attach Permissions
        $this->roleChancellor = Role::create(['name' => 'trust-chancellor', 'display_name' => 'Trust Chancellor', 'is_system' => true]);
        $this->roleCampusDirector = Role::create(['name' => 'campus-director', 'display_name' => 'Campus Director', 'is_system' => true]);
        $this->roleFacultyDean = Role::create(['name' => 'faculty-dean', 'display_name' => 'Faculty Dean', 'is_system' => true]);
        $this->roleDepartmentHead = Role::create(['name' => 'department-head', 'display_name' => 'Department Head', 'is_system' => true]);
        $this->roleAdmissionsCounselor = Role::create(['name' => 'admissions-counsellor', 'display_name' => 'Admissions Counselor', 'is_system' => true]);

        $this->attachPermissions($this->roleChancellor, ['institution.view', 'institution.manage', 'campus.view', 'campus.manage', 'campus.switch', 'faculty.view', 'faculty.manage', 'department.view', 'department.manage', 'students.view', 'students.create']);
        $this->attachPermissions($this->roleCampusDirector, ['campus.view', 'campus.manage', 'campus.switch', 'faculty.view', 'faculty.manage', 'department.view', 'department.manage', 'students.view', 'admissions.view', 'admissions.manage']);
        $this->attachPermissions($this->roleFacultyDean, ['faculty.view', 'faculty.manage', 'department.view', 'department.manage', 'students.view', 'examinations.manage']);
        $this->attachPermissions($this->roleDepartmentHead, ['department.view', 'department.manage', 'students.view', 'examinations.manage']);
        $this->attachPermissions($this->roleAdmissionsCounselor, ['admissions.view', 'admissions.manage', 'students.view']);
    }

    private function attachPermissions(Role $role, array $permissionNames): void
    {
        $permIds = Permission::whereIn('name', $permissionNames)->pluck('id')->all();
        $role->permissions()->syncWithoutDetaching($permIds);
    }

    private function createUser(string $email, string $name = 'Test User'): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password123'),
            'role' => 'user',
        ]);
    }

    // ==========================================
    // 1. BASE PERMISSION & TWO-AXIS LOGIC
    // ==========================================

    public function test_user_with_permission_and_matching_scope_succeeds(): void
    {
        $user = $this->createUser('dean.eng@apex.edu');
        $this->authService->assignRole($user, $this->roleFacultyDean, InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id);

        $this->assertTrue($this->authService->canAt($user, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id));
        $this->assertTrue($this->authService->can($user, 'faculty.manage', $this->facultyA1Eng));
    }

    public function test_user_without_permission_fails(): void
    {
        $user = $this->createUser('counselor@apex.edu');
        $this->authService->assignRole($user, $this->roleAdmissionsCounselor, InstitutionalScopeType::CAMPUS, $this->campusA1->id);

        // Admissions counselor does not have faculty.manage
        $this->assertFalse($this->authService->canAt($user, 'faculty.manage', InstitutionalScopeType::CAMPUS, $this->campusA1->id));
    }

    public function test_user_with_permission_but_wrong_scope_fails(): void
    {
        $user = $this->createUser('dean.eng@apex.edu');
        $this->authService->assignRole($user, $this->roleFacultyDean, InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id);

        // Dean has faculty.manage, but only for Faculty A1 Eng, NOT for Faculty A1 Science or Faculty B1
        $this->assertFalse($this->authService->canAt($user, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyA1Sci->id));
        $this->assertFalse($this->authService->canAt($user, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyB1Eng->id));
    }

    // ==========================================
    // 2. CAMPUS HIERARCHICAL SCOPE INHERITANCE
    // ==========================================

    public function test_campus_director_can_access_own_campus_and_child_faculties_and_departments(): void
    {
        $director = $this->createUser('director.city@apex.edu');
        $this->authService->assignRole($director, $this->roleCampusDirector, InstitutionalScopeType::CAMPUS, $this->campusA1->id);

        // 1. Own campus
        $this->assertTrue($this->authService->canAt($director, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusA1->id));
        // 2. Child faculty in own campus
        $this->assertTrue($this->authService->canAt($director, 'faculty.view', InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id));
        $this->assertTrue($this->authService->canAt($director, 'faculty.view', InstitutionalScopeType::FACULTY, $this->facultyA1Sci->id));
        // 3. Child department in own campus
        $this->assertTrue($this->authService->canAt($director, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));
        $this->assertTrue($this->authService->canAt($director, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Mech->id));

        // 4. CANNOT access another campus
        $this->assertFalse($this->authService->canAt($director, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusA2->id));
        $this->assertFalse($this->authService->canAt($director, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusB1->id));
        // 5. CANNOT access department in another campus
        $this->assertFalse($this->authService->canAt($director, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptB1Cs->id));
    }

    // ==========================================
    // 3. FACULTY HIERARCHICAL SCOPE INHERITANCE
    // ==========================================

    public function test_faculty_dean_can_access_own_faculty_and_child_departments(): void
    {
        $dean = $this->createUser('dean.foet@apex.edu');
        $this->authService->assignRole($dean, $this->roleFacultyDean, InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id);

        // Own faculty
        $this->assertTrue($this->authService->canAt($dean, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id));
        // Child departments inside own faculty
        $this->assertTrue($this->authService->canAt($dean, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));
        $this->assertTrue($this->authService->canAt($dean, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Mech->id));

        // CANNOT access parent campus
        $this->assertFalse($this->authService->canAt($dean, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusA1->id));
        // CANNOT access another faculty
        $this->assertFalse($this->authService->canAt($dean, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyA1Sci->id));
        $this->assertFalse($this->authService->canAt($dean, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyB1Eng->id));
    }

    // ==========================================
    // 4. DEPARTMENT SCOPE ISOLATION
    // ==========================================

    public function test_department_head_can_access_own_department_only(): void
    {
        $hod = $this->createUser('hod.cs@apex.edu');
        $this->authService->assignRole($hod, $this->roleDepartmentHead, InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id);

        // Own department
        $this->assertTrue($this->authService->canAt($hod, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));

        // CANNOT access sibling department in same faculty
        $this->assertFalse($this->authService->canAt($hod, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Mech->id));
        // CANNOT access parent faculty
        $this->assertFalse($this->authService->canAt($hod, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id));
        // CANNOT access foreign university department
        $this->assertFalse($this->authService->canAt($hod, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptB1Cs->id));
    }

    // ==========================================
    // 5. UNIVERSITY SCOPE INHERITANCE & CROSS-TENANT ISOLATION
    // ==========================================

    public function test_university_role_inherits_downward_to_all_campuses_and_departments(): void
    {
        $chancellor = $this->createUser('chancellor@apex.edu');
        $this->authService->assignRole($chancellor, $this->roleChancellor, InstitutionalScopeType::UNIVERSITY, $this->universityA->id);

        // Inherits to all University A campuses
        $this->assertTrue($this->authService->canAt($chancellor, 'campus.view', InstitutionalScopeType::CAMPUS, $this->campusA1->id));
        $this->assertTrue($this->authService->canAt($chancellor, 'campus.view', InstitutionalScopeType::CAMPUS, $this->campusA2->id));
        $this->assertTrue($this->authService->canAt($chancellor, 'faculty.view', InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id));
        $this->assertTrue($this->authService->canAt($chancellor, 'department.view', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));

        // CANNOT access University B or its child campuses
        $this->assertFalse($this->authService->canAt($chancellor, 'campus.view', InstitutionalScopeType::CAMPUS, $this->campusB1->id));
        $this->assertFalse($this->authService->canAt($chancellor, 'department.view', InstitutionalScopeType::DEPARTMENT, $this->deptB1Cs->id));
    }

    // ==========================================
    // 6. ROLE ASSIGNMENT LIFECYCLE (INACTIVE, EXPIRED, FUTURE)
    // ==========================================

    public function test_inactive_and_expired_and_future_assignments_fail(): void
    {
        $user = $this->createUser('temp.hod@apex.edu');

        // 1. Inactive Assignment
        $assignment = $this->authService->assignRole(
            $user,
            $this->roleDepartmentHead,
            InstitutionalScopeType::DEPARTMENT,
            $this->deptA1Cs->id,
            ['is_active' => false]
        );
        $this->assertFalse($this->authService->canAt($user, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));

        // 2. Expired Assignment (yesterday)
        $assignment->update([
            'is_active' => true,
            'expires_at' => Carbon::now()->subDay(),
        ]);
        $this->authService->clearUserPermissionCache($user);
        $this->assertFalse($this->authService->canAt($user, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));

        // 3. Future Assignment (starts tomorrow)
        $assignment->update([
            'is_active' => true,
            'starts_at' => Carbon::now()->addDay(),
            'expires_at' => Carbon::now()->addMonth(),
        ]);
        $this->authService->clearUserPermissionCache($user);
        $this->assertFalse($this->authService->canAt($user, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));

        // 4. Valid Active Assignment (starts now, expires next month)
        $assignment->update([
            'starts_at' => Carbon::now()->subHour(),
            'expires_at' => Carbon::now()->addMonth(),
        ]);
        $this->authService->clearUserPermissionCache($user);
        $this->assertTrue($this->authService->canAt($user, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id));
    }

    public function test_revoked_role_assignment_stops_working_immediately(): void
    {
        $user = $this->createUser('dean.revoke@apex.edu');
        $this->authService->assignRole($user, $this->roleFacultyDean, InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id);

        $this->assertTrue($this->authService->canAt($user, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id));

        // Revoke
        $this->authService->revokeRole($user, $this->roleFacultyDean, InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id);

        $this->assertFalse($this->authService->canAt($user, 'faculty.manage', InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id));
    }

    // ==========================================
    // 7. CLIENT MANIPULATION & IDOR PROTECTION
    // ==========================================

    public function test_modified_client_parameters_cannot_escalate_authority(): void
    {
        $user = $this->createUser('counselor.acc@apex.edu');
        $this->authService->assignRole($user, $this->roleAdmissionsCounselor, InstitutionalScopeType::CAMPUS, $this->campusA1->id);

        // Route param indicates campus A2, user only has campus A1
        $middleware = app(EnsureScopedPermission::class);
        $request = Request::create('/api/campuses/999/admissions', 'GET');
        $request->setUserResolver(fn () => $user);

        $this->expectException(HttpException::class);
        $middleware->handle($request, fn () => response('OK'), 'admissions.view', 'CAMPUS', $this->campusA2->id);
    }

    // ==========================================
    // 8. CAMPUS SWITCHING & WORKSPACE DERIVATION
    // ==========================================

    public function test_campus_switch_derives_workspace_server_side_and_verifies_authorization(): void
    {
        $user = $this->createUser('multicampus.director@apex.edu');
        $this->authService->assignRole($user, $this->roleCampusDirector, InstitutionalScopeType::CAMPUS, $this->campusA1->id);

        // 1. Authorized switch to Campus A1
        $campus = $this->authService->switchCampusContext($user, $this->campusA1->id);
        $this->assertSame($this->campusA1->id, $campus->id);
        $this->assertSame($this->campusA1->id, session('active_campus_id'));
        $this->assertSame($this->workspaceA1->id, session('active_workspace_id'));

        // Proves WorkspaceMembership was provisioned server-side
        $this->assertDatabaseHas('workspace_memberships', [
            'workspace_id' => $this->workspaceA1->id,
            'user_id' => $user->id,
        ]);

        // 2. Unauthorized switch to Campus B1 fails with AuthorizationException
        $this->expectException(AuthorizationException::class);
        $this->authService->switchCampusContext($user, $this->campusB1->id);
    }

    // ==========================================
    // 9. MULTI-ROLE CONTEXT SWITCHING
    // ==========================================

    public function test_user_can_hold_multiple_roles_and_switch_context_safely(): void
    {
        $user = $this->createUser('prof.smith@apex.edu');

        $assign1 = $this->authService->assignRole($user, $this->roleFacultyDean, InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id);
        $assign2 = $this->authService->assignRole($user, $this->roleDepartmentHead, InstitutionalScopeType::DEPARTMENT, $this->deptA1Cs->id);

        // Switch to Assignment 1 (Dean)
        $switched = $this->authService->switchRoleContext($user, $assign1->id);
        $this->assertSame($assign1->id, session('active_role_assignment_id'));

        // Cannot switch to another user's assignment
        $otherUser = $this->createUser('other@apex.edu');
        $otherAssign = $this->authService->assignRole($otherUser, $this->roleCampusDirector, InstitutionalScopeType::CAMPUS, $this->campusB1->id);

        $this->expectException(AuthorizationException::class);
        $this->authService->switchRoleContext($user, $otherAssign->id);
    }

    // ==========================================
    // 10. CONTINUOUS REQUEST CONTEXT REVALIDATION
    // ==========================================

    public function test_revoked_or_expired_role_is_invalidated_by_middleware(): void
    {
        $user = $this->createUser('stale.user@apex.edu');
        $assignment = $this->authService->assignRole($user, $this->roleFacultyDean, InstitutionalScopeType::FACULTY, $this->facultyA1Eng->id);

        // Establish session context
        session(['active_role_assignment_id' => $assignment->id]);

        // Revoke assignment in database
        $assignment->delete();

        // Run middleware
        $middleware = app(RevalidateInstitutionalContext::class);
        $request = Request::create('/dashboard', 'GET');
        $request->setUserResolver(fn () => $user);

        $middleware->handle($request, fn () => response('OK'));

        // Context must be wiped from session
        $this->assertNull(session('active_role_assignment_id'));
    }

    // ==========================================
    // 11. PERMISSION CACHE ISOLATION
    // ==========================================

    public function test_permission_cache_does_not_leak_between_users_or_campuses(): void
    {
        $userA = $this->createUser('userA@apex.edu');
        $userB = $this->createUser('userB@apex.edu');

        $this->authService->assignRole($userA, $this->roleCampusDirector, InstitutionalScopeType::CAMPUS, $this->campusA1->id);
        $this->authService->assignRole($userB, $this->roleCampusDirector, InstitutionalScopeType::CAMPUS, $this->campusA2->id);

        // User A has permission at Campus A1, but NOT Campus A2
        $this->assertTrue($this->authService->canAt($userA, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusA1->id));
        $this->assertFalse($this->authService->canAt($userA, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusA2->id));

        // User B has permission at Campus A2, but NOT Campus A1
        $this->assertTrue($this->authService->canAt($userB, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusA2->id));
        $this->assertFalse($this->authService->canAt($userB, 'campus.manage', InstitutionalScopeType::CAMPUS, $this->campusA1->id));
    }

    // ==========================================
    // 12. SUPER ADMIN TRUSTED BYPASS
    // ==========================================

    public function test_super_admin_bypasses_all_scopes_and_cannot_be_spoofed(): void
    {
        $superAdmin = User::create([
            'name' => 'System Root Admin',
            'email' => 'root@system.edu',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
        ]);

        $regularUser = $this->createUser('imposter@apex.edu');

        // Legitimate super admin succeeds everywhere without explicit assignment
        $this->assertTrue($this->authService->canAt($superAdmin, 'institution.manage', InstitutionalScopeType::UNIVERSITY, $this->universityB->id));
        $this->assertTrue($this->authService->canAt($superAdmin, 'department.manage', InstitutionalScopeType::DEPARTMENT, $this->deptB1Cs->id));

        // Client spoofing fails
        $this->assertFalse($this->authService->isSuperAdmin($regularUser));
    }

    // ==========================================
    // 13. DYNAMIC EXTENSIBLE PERMISSION REGISTRY
    // ==========================================

    public function test_future_module_permission_registration_and_collision_detection(): void
    {
        $registry = app(PermissionRegistry::class);

        // 1. Module 'uniops-hostel-management' registers permissions
        $registry->register('uniops-hostel-management', [
            ['name' => 'hostel.view', 'display_name' => 'View Hostels'],
            ['name' => 'hostel.allocate', 'display_name' => 'Allocate Rooms'],
        ]);

        $this->assertDatabaseHas('rbac_permission_registrations', [
            'module' => 'uniops-hostel-management',
            'permission_name' => 'hostel.view',
        ]);

        $this->assertDatabaseHas('permissions', [
            'name' => 'hostel.view',
        ]);

        // 2. Same module can re-register idempotently
        $registry->register('uniops-hostel-management', [
            ['name' => 'hostel.view', 'display_name' => 'View Hostels (Updated)'],
        ]);

        $this->assertDatabaseHas('rbac_permission_registrations', [
            'module' => 'uniops-hostel-management',
            'display_name' => 'View Hostels (Updated)',
        ]);

        // 3. Rogue module attempting to collide on existing permission is rejected
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Permission collision: 'hostel.view' is already registered by module 'uniops-hostel-management'.");

        $registry->register('rogue-plugin', [
            ['name' => 'hostel.view', 'display_name' => 'Hijacked Permission'],
        ]);
    }

    // ==========================================
    // 14. SECURITY AUDIT LOGGING
    // ==========================================

    public function test_security_events_are_persisted_with_redacted_secrets(): void
    {
        $admin = $this->createUser('admin@apex.edu');
        $targetUser = $this->createUser('target@apex.edu');

        $this->actingAs($admin);

        // Assign role
        $this->authService->assignRole(
            $targetUser,
            $this->roleDepartmentHead,
            InstitutionalScopeType::DEPARTMENT,
            $this->deptA1Cs->id,
            ['metadata' => ['password' => 'secret_token', 'department' => 'CSE']]
        );

        $this->assertDatabaseHas('rbac_audit_events', [
            'action' => 'role.assigned',
            'target_id' => (string) $targetUser->id,
            'scope_type' => 'DEPARTMENT',
            'scope_id' => $this->deptA1Cs->id,
        ]);

        $event = RbacAuditEvent::where('action', 'role.assigned')->latest('created_at')->first();
        $this->assertNotNull($event);
        // Secrets must be redacted
        $this->assertStringNotContainsString('secret_token', json_encode($event->metadata));
    }

    // ==========================================
    // 15. NO-DUES DISCIPLINARY GATE INTEGRATION
    // ==========================================

    public function test_no_dues_disciplinary_contributor_evaluates_student_clearance(): void
    {
        $gate = app(NoDuesDisciplinaryGateContract::class);

        $cleanStudent = (object) [
            'id' => 101,
            'has_disciplinary_hold' => false,
            'disciplinary_status' => 'good_standing',
        ];

        $sanctionedStudent = (object) [
            'id' => 102,
            'has_disciplinary_hold' => true,
            'disciplinary_status' => 'suspended',
        ];

        $this->assertTrue($gate->isDisciplinaryCleared($cleanStudent));
        $this->assertFalse($gate->isDisciplinaryCleared($sanctionedStudent));
        $this->assertNotEmpty($gate->getActiveDisciplinaryHolds($sanctionedStudent));
    }
}
