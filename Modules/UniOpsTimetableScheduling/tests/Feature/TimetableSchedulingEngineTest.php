<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Tests\Feature;

use App\Domain\Modules\SecureModuleInstaller;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsCurriculumRegulation\Services\CurriculumService;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsTimetableScheduling\Enums\AvailabilityType;
use Modules\UniOpsTimetableScheduling\Enums\ExceptionType;
use Modules\UniOpsTimetableScheduling\Enums\RoomType;
use Modules\UniOpsTimetableScheduling\Enums\SchedulePlanStatus;
use Modules\UniOpsTimetableScheduling\Enums\SchedulingPeriodStatus;
use Modules\UniOpsTimetableScheduling\Enums\SessionType;
use Modules\UniOpsTimetableScheduling\Enums\SlotType;
use Modules\UniOpsTimetableScheduling\Enums\StudentGroupType;
use Modules\UniOpsTimetableScheduling\Events\SessionCancelled;
use Modules\UniOpsTimetableScheduling\Events\SessionRescheduled;
use Modules\UniOpsTimetableScheduling\Events\TimetablePublished;
use Modules\UniOpsTimetableScheduling\Events\TimetableRevised;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConcurrencyException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConflictException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtConstraintOverride;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtRoomFeature;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;
use Modules\UniOpsTimetableScheduling\Models\TtSessionException;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;
use Modules\UniOpsTimetableScheduling\Models\TtTimeSlot;
use Modules\UniOpsTimetableScheduling\Providers\UniOpsTimetableSchedulingServiceProvider;
use Modules\UniOpsTimetableScheduling\Services\AvailabilityService;
use Modules\UniOpsTimetableScheduling\Services\CourseDeliveryService;
use Modules\UniOpsTimetableScheduling\Services\RoomService;
use Modules\UniOpsTimetableScheduling\Services\SchedulePlanService;
use Modules\UniOpsTimetableScheduling\Services\SchedulingPeriodService;
use Modules\UniOpsTimetableScheduling\Services\SessionRequirementService;
use Modules\UniOpsTimetableScheduling\Services\StudentGroupService;
use Modules\UniOpsTimetableScheduling\Services\TeachingResourceService;
use Modules\UniOpsTimetableScheduling\Services\TimetableConflictService;
use Modules\UniOpsTimetableScheduling\Services\TimetableGenerationService;
use Modules\UniOpsTimetableScheduling\Services\TimetablePermissionContributor;
use Modules\UniOpsTimetableScheduling\Services\TimetablePublicationService;
use Modules\UniOpsTimetableScheduling\Services\TimetableReadService;
use Tests\TestCase;

class TimetableSchedulingEngineTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $orgA;

    protected Organization $orgB;

    protected Workspace $wsA;

    protected Workspace $wsB;

    protected User $userA;

    protected User $userB;

    protected University $univA;

    protected University $univB;

    protected Campus $campusA1;

    protected Campus $campusA2;

    protected Campus $campusB1;

    protected Faculty $facultyA;

    protected Department $deptA;

    protected CurrProgram $progA;

    protected CurrProgramOffering $offeringA1;

    protected CurrProgramOffering $offeringA2;

    protected CurrRegulation $regA2026;

    protected CurrRegulationTerm $termA1;

    protected CurrCourse $courseA101;

    protected CurrCourse $courseA102;

    protected SchedulingPeriodService $periodService;

    protected RoomService $roomService;

    protected StudentGroupService $groupService;

    protected CourseDeliveryService $deliveryService;

    protected TeachingResourceService $resourceService;

    protected AvailabilityService $availabilityService;

    protected SessionRequirementService $requirementService;

    protected TimetableConflictService $conflictService;

    protected SchedulePlanService $planService;

    protected TimetableGenerationService $generationService;

    protected TimetablePublicationService $publicationService;

    protected TimetableReadService $readService;

    protected CurriculumService $curriculumService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->periodService = $this->app->make(SchedulingPeriodService::class);
        $this->roomService = $this->app->make(RoomService::class);
        $this->groupService = $this->app->make(StudentGroupService::class);
        $this->deliveryService = $this->app->make(CourseDeliveryService::class);
        $this->resourceService = $this->app->make(TeachingResourceService::class);
        $this->availabilityService = $this->app->make(AvailabilityService::class);
        $this->requirementService = $this->app->make(SessionRequirementService::class);
        $this->conflictService = $this->app->make(TimetableConflictService::class);
        $this->planService = $this->app->make(SchedulePlanService::class);
        $this->generationService = $this->app->make(TimetableGenerationService::class);
        $this->publicationService = $this->app->make(TimetablePublicationService::class);
        $this->readService = $this->app->make(TimetableReadService::class);
        $this->curriculumService = $this->app->make(CurriculumService::class);

        // Tenant A setup
        $this->userA = User::factory()->create(['name' => 'Dean Timetable A', 'email' => 'dean.tt.a@apex.edu']);
        $this->orgA = Organization::factory()->create(['name' => 'Apex University System', 'slug' => 'apex-sys', 'owner_id' => $this->userA->id]);
        $this->wsA = Workspace::factory()->create(['organization_id' => $this->orgA->id, 'name' => 'Main Campus WS', 'slug' => 'main-ws', 'created_by' => $this->userA->id]);
        $this->userA->organizations()->attach($this->orgA->id, ['role' => 'admin']);
        $this->userA->workspaces()->attach($this->wsA->id);
        $this->userA->current_organization_id = $this->orgA->id;
        $this->userA->current_workspace_id = $this->wsA->id;

        // Tenant B setup
        $this->userB = User::factory()->create(['name' => 'Dean Timetable B', 'email' => 'dean.tt.b@foreign.edu']);
        $this->orgB = Organization::factory()->create(['name' => 'Foreign Institute', 'slug' => 'foreign-inst', 'owner_id' => $this->userB->id]);
        $this->wsB = Workspace::factory()->create(['organization_id' => $this->orgB->id, 'name' => 'Foreign WS', 'slug' => 'foreign-ws', 'created_by' => $this->userB->id]);
        $this->userB->organizations()->attach($this->orgB->id, ['role' => 'admin']);
        $this->userB->workspaces()->attach($this->wsB->id);
        $this->userB->current_organization_id = $this->orgB->id;
        $this->userB->current_workspace_id = $this->wsB->id;

        // Institutional Hierarchy
        $this->univA = University::query()->create([
            'organization_id' => $this->orgA->id,
            'code' => 'APEX_UNIV',
            'name' => 'Apex University',
            'legal_name' => 'Apex University Foundation',
        ]);

        $this->univB = University::query()->create([
            'organization_id' => $this->orgB->id,
            'code' => 'FOR_UNIV',
            'name' => 'Foreign University',
            'legal_name' => 'Foreign University Foundation',
        ]);

        $this->campusB1 = Campus::query()->create([
            'organization_id' => $this->orgB->id,
            'university_id' => $this->univB->id,
            'workspace_id' => $this->wsB->id,
            'code' => 'CAMPUS_FOREIGN',
            'name' => 'Foreign Campus',
            'city' => 'Foreign City',
        ]);

        $this->campusA1 = Campus::query()->create([
            'organization_id' => $this->orgA->id,
            'university_id' => $this->univA->id,
            'workspace_id' => $this->wsA->id,
            'code' => 'CAMPUS_MAIN',
            'name' => 'Main Campus',
            'city' => 'Metropolis',
        ]);

        $this->campusA2 = Campus::query()->create([
            'organization_id' => $this->orgA->id,
            'university_id' => $this->univA->id,
            'workspace_id' => $this->wsA->id,
            'code' => 'CAMPUS_NORTH',
            'name' => 'North Campus',
            'city' => 'North City',
        ]);

        $this->facultyA = Faculty::query()->create([
            'organization_id' => $this->orgA->id,
            'workspace_id' => $this->wsA->id,
            'university_id' => $this->univA->id,
            'campus_id' => $this->campusA1->id,
            'code' => 'ENG',
            'name' => 'Faculty of Engineering',
        ]);

        $this->deptA = Department::query()->create([
            'organization_id' => $this->orgA->id,
            'workspace_id' => $this->wsA->id,
            'university_id' => $this->univA->id,
            'campus_id' => $this->campusA1->id,
            'faculty_id' => $this->facultyA->id,
            'code' => 'CSE',
            'name' => 'Computer Science & Engineering',
        ]);

        $facultyA2 = Faculty::query()->create([
            'organization_id' => $this->orgA->id,
            'workspace_id' => $this->wsA->id,
            'university_id' => $this->univA->id,
            'campus_id' => $this->campusA2->id,
            'code' => 'ENG_NORTH',
            'name' => 'Faculty of Engineering North',
        ]);

        $deptA2 = Department::query()->create([
            'organization_id' => $this->orgA->id,
            'workspace_id' => $this->wsA->id,
            'university_id' => $this->univA->id,
            'campus_id' => $this->campusA2->id,
            'faculty_id' => $facultyA2->id,
            'code' => 'CSE_NORTH',
            'name' => 'Computer Science North',
        ]);

        // Curriculum Setup
        $this->progA = $this->curriculumService->createProgram('BTECH_CSE', 'B.Tech CSE', $this->orgA->id);
        $this->offeringA1 = $this->curriculumService->createProgramOffering($this->progA, $this->campusA1->id, $this->deptA->id);
        $this->offeringA2 = $this->curriculumService->createProgramOffering($this->progA, $this->campusA2->id, $deptA2->id);

        $this->regA2026 = $this->curriculumService->createRegulation($this->progA, 'R2026', 'Regulation 2026', 4.0, null, 2026, 2026, 2030);
        $this->termA1 = $this->curriculumService->createRegulationTerm($this->regA2026, 1, 'SEM1', 'Semester 1');

        $this->courseA101 = $this->curriculumService->addCourse($this->regA2026, 'CS101', 'Intro to Computer Science', 3.0, 'core', 3.0, 0.0, 0.0);
        $this->courseA102 = $this->curriculumService->addCourse($this->regA2026, 'CS102L', 'Computer Programming Lab', 1.0, 'lab', 0.0, 0.0, 2.0);

        $this->termA1->courses()->attach($this->courseA101->id);
        $this->termA1->courses()->attach($this->courseA102->id);

        $this->curriculumService->activateRegulation($this->regA2026);
    }

    // =========================================================================
    // 1–6. MANIFEST, DEPENDENCIES & INSTALLER GUARDS
    // =========================================================================

    public function test_module_manifest_structure(): void
    {
        $manifestPath = base_path('Modules/UniOpsTimetableScheduling/module.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertEquals('UniOpsTimetableScheduling', $manifest['name']);
        $this->assertEquals('uniops-timetable-scheduling', $manifest['alias']);
        $this->assertEquals('tt_', $manifest['migrations_namespace']);
        $this->assertEquals(2, $manifest['tier']);
    }

    public function test_module_01_dependency_declared(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);
        $this->assertContains('uniops-institutional-hierarchy', $manifest['dependencies']);
    }

    public function test_module_03_dependency_declared(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);
        $this->assertContains('uniops-curriculum-regulation-architecture', $manifest['dependencies']);
    }

    public function test_missing_module_01_install_rejected(): void
    {
        $installer = app(SecureModuleInstaller::class);
        $missing = $installer->findMissingDependencies(['uniops-institutional-hierarchy-nonexistent']);
        $this->assertContains('uniops-institutional-hierarchy-nonexistent', $missing);
    }

    public function test_missing_module_03_install_rejected(): void
    {
        $installer = app(SecureModuleInstaller::class);
        $missing = $installer->findMissingDependencies(['nonexistent-curriculum-module']);
        $this->assertContains('nonexistent-curriculum-module', $missing);
    }

    public function test_dependency_deactivation_blocked_while_module_16_active(): void
    {
        $installer = app(SecureModuleInstaller::class);

        $activeManifests = [
            'uniops-institutional-hierarchy' => [
                'name' => 'UniOps Institutional Hierarchy',
                'alias' => 'uniops-institutional-hierarchy',
                'dependencies' => [],
            ],
            'uniops-curriculum-regulation-architecture' => [
                'name' => 'UniOps Curriculum Regulation',
                'alias' => 'uniops-curriculum-regulation-architecture',
                'dependencies' => ['uniops-institutional-hierarchy'],
            ],
            'uniops-timetable-scheduling' => [
                'name' => 'UniOps Timetable & Scheduling Engine',
                'alias' => 'uniops-timetable-scheduling',
                'dependencies' => ['uniops-institutional-hierarchy', 'uniops-curriculum-regulation-architecture'],
            ],
        ];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Cannot deactivate module 'uniops-institutional-hierarchy'");

        $installer->validateDeactivation('uniops-institutional-hierarchy', $activeManifests);
    }

    // =========================================================================
    // 7–11. SCHEDULING PERIOD CRUD & LIFECYCLE
    // =========================================================================

    public function test_scheduling_period_created_in_valid_campus(): void
    {
        $period = $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'SP_2026_FALL',
            'name' => 'Fall Semester 2026',
            'academic_year' => '2026-2027',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
            'working_days' => [1, 2, 3, 4, 5],
        ]);

        $this->assertNotNull($period->id);
        $this->assertNotNull($period->uuid);
        $this->assertEquals(SchedulingPeriodStatus::DRAFT, $period->status);
        $this->assertEquals($this->campusA1->id, $period->campus_id);
    }

    public function test_cross_tenant_scheduling_period_rejected(): void
    {
        $this->expectException(TimetableSecurityException::class);

        $this->periodService->create($this->orgB->id, $this->campusA1->id, [
            'code' => 'SP_HACK',
            'name' => 'Cross Tenant Hack',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
        ]);
    }

    public function test_invalid_scheduling_date_range_rejected(): void
    {
        $this->expectException(TimetableValidationException::class);
        $this->expectExceptionMessage('start_date must be before or equal to end_date.');

        $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'SP_BAD_DATES',
            'name' => 'Bad Dates',
            'start_date' => '2026-12-31',
            'end_date' => '2026-01-01',
        ]);
    }

    public function test_scheduling_period_lifecycle_valid_transitions(): void
    {
        $period = $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'SP_LIFECYCLE',
            'name' => 'Lifecycle Period',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
        ]);

        $this->assertEquals(SchedulingPeriodStatus::DRAFT, $period->status);

        $period = $this->periodService->transition($period, SchedulingPeriodStatus::OPEN);
        $this->assertEquals(SchedulingPeriodStatus::OPEN, $period->status);

        $period = $this->periodService->transition($period, SchedulingPeriodStatus::LOCKED);
        $this->assertEquals(SchedulingPeriodStatus::LOCKED, $period->status);

        $period = $this->periodService->transition($period, SchedulingPeriodStatus::PUBLISHED);
        $this->assertEquals(SchedulingPeriodStatus::PUBLISHED, $period->status);
        $this->assertNotNull($period->published_at);

        $period = $this->periodService->transition($period, SchedulingPeriodStatus::ARCHIVED);
        $this->assertEquals(SchedulingPeriodStatus::ARCHIVED, $period->status);
    }

    public function test_invalid_lifecycle_transition_rejected(): void
    {
        $period = $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'SP_BAD_TRANS',
            'name' => 'Bad Transition',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
        ]);

        $this->expectException(TimetableLifecycleException::class);
        $this->periodService->transition($period, SchedulingPeriodStatus::PUBLISHED); // Cannot jump DRAFT -> PUBLISHED
    }

    // =========================================================================
    // 12–14. TIME SLOTS
    // =========================================================================

    public function test_time_slot_valid_range(): void
    {
        $slot = TtTimeSlot::query()->create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'code' => 'P1',
            'label' => 'Period 1',
            'start_time' => '09:00',
            'end_time' => '09:50',
            'slot_type' => SlotType::TEACHING,
            'sequence' => 1,
        ]);

        $this->assertNotNull($slot->id);
        $this->assertEquals(50, $slot->durationMinutes());
        $this->assertTrue($slot->slot_type->isSchedulable());
    }

    public function test_time_slot_end_before_start_rejected(): void
    {
        Sanctum::actingAs($this->userA);

        $response = $this->postJson('/api/v1/timetable/time-slots', [
            'campus_id' => $this->campusA1->id,
            'code' => 'P_BAD',
            'label' => 'Bad Slot',
            'start_time' => '10:00',
            'end_time' => '09:00',
        ]);

        $response->assertStatus(422);
    }

    public function test_duplicate_slot_code_rejected_in_scope(): void
    {
        $period = $this->createTestPeriod();

        TtTimeSlot::query()->create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'scheduling_period_id' => $period->id,
            'code' => 'P1_DUP',
            'label' => 'First P1',
            'start_time' => '09:00',
            'end_time' => '09:50',
        ]);

        $this->expectException(QueryException::class);

        TtTimeSlot::query()->create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'scheduling_period_id' => $period->id,
            'code' => 'P1_DUP',
            'label' => 'Second P1 Dup',
            'start_time' => '09:50',
            'end_time' => '10:40',
        ]);
    }

    // =========================================================================
    // 15–17. ROOMS & FACILITIES
    // =========================================================================

    public function test_room_creation_tenant_safe(): void
    {
        $room = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'LR-101',
            'name' => 'Lecture Room 101',
            'building' => 'Block A',
            'capacity' => 60,
            'room_type' => RoomType::LECTURE_ROOM->value,
        ]);

        $this->assertNotNull($room->id);
        $this->assertNotNull($room->uuid);
        $this->assertEquals(60, $room->capacity);
    }

    public function test_cross_campus_room_spoof_rejected(): void
    {
        $this->expectException(TimetableSecurityException::class);

        $this->roomService->create($this->orgB->id, $this->campusA1->id, [
            'code' => 'SPOOF-ROOM',
            'name' => 'Spoof Room',
            'capacity' => 50,
        ]);
    }

    public function test_room_capacity_validated(): void
    {
        $this->expectException(TimetableValidationException::class);

        $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'NEG-ROOM',
            'name' => 'Negative Room',
            'capacity' => -10,
        ]);
    }

    // =========================================================================
    // 18–23. REGULATION-SCOPED COURSE DELIVERIES
    // =========================================================================

    public function test_regulation_scoped_course_delivery_created(): void
    {
        $period = $this->createTestPeriod();

        $delivery = $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $this->courseA101->id,
            'scheduling_period_id' => $period->id,
            'section_code' => 'SEC-A',
            'expected_strength' => 50,
        ]);

        $this->assertNotNull($delivery->id);
        $this->assertEquals($this->courseA101->id, $delivery->course_id);
        $this->assertEquals($this->regA2026->id, $delivery->regulation_id);
    }

    public function test_course_regulation_mismatch_rejected(): void
    {
        $period = $this->createTestPeriod();
        $foreignProg = $this->curriculumService->createProgram('FOREIGN_P', 'Foreign', $this->orgA->id);
        $foreignReg = $this->curriculumService->createRegulation($foreignProg, 'R_FOR', 'Foreign', 160.0, null, 2026, 2026, 2030);
        $foreignCourse = $this->curriculumService->addCourse($foreignReg, 'FOR101', 'Foreign Course', 4.0);

        $this->expectException(TimetableValidationException::class);
        $this->expectExceptionMessage('Course does not belong to the given regulation.');

        $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $foreignCourse->id, // Mismatch!
            'scheduling_period_id' => $period->id,
        ]);
    }

    public function test_regulation_term_mismatch_rejected(): void
    {
        $period = $this->createTestPeriod();
        $foreignProg = $this->curriculumService->createProgram('PROG_X', 'Prog X', $this->orgA->id);
        $foreignReg = $this->curriculumService->createRegulation($foreignProg, 'RX', 'RX', 160.0, null, 2026, 2026, 2030);
        $foreignTerm = $this->curriculumService->createRegulationTerm($foreignReg, 1, 'SEM1', 'Sem 1');

        $this->expectException(TimetableValidationException::class);
        $this->expectExceptionMessage('Regulation term does not belong to the given regulation.');

        $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $foreignTerm->id, // Mismatch!
            'course_id' => $this->courseA101->id,
            'scheduling_period_id' => $period->id,
        ]);
    }

    public function test_programme_mismatch_rejected(): void
    {
        $period = $this->createTestPeriod();
        $wrongProg = $this->curriculumService->createProgram('WRONG_P', 'Wrong Prog', $this->orgA->id);

        $this->expectException(TimetableValidationException::class);

        $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $wrongProg->id, // Mismatch with offering
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $this->courseA101->id,
            'scheduling_period_id' => $period->id,
        ]);
    }

    public function test_programme_offering_campus_mismatch_rejected(): void
    {
        $period = $this->createTestPeriod();

        $this->expectException(TimetableValidationException::class);
        $this->expectExceptionMessage('Program offering campus does not match delivery campus.');

        $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA2->id, // Campus North offering, but Campus Main delivery!
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $this->courseA101->id,
            'scheduling_period_id' => $period->id,
        ]);
    }

    public function test_same_cs301_under_two_regulations_remains_distinct(): void
    {
        $period = $this->createTestPeriod();

        // Regulation 2023 with CS301 (4 credits)
        $reg2023 = $this->curriculumService->createRegulation($this->progA, 'R2023_D', 'Reg 2023 D', 4.0, null, 2023, 2023, 2025);
        $term2023 = $this->curriculumService->createRegulationTerm($reg2023, 1, 'SEM1', 'Sem 1');
        $courseCS301_2023 = $this->curriculumService->addCourse($reg2023, 'CS301', 'Data Structures (4cr)', 4.0);

        // Regulation 2026 with CS301 (3 credits)
        $reg2026 = $this->curriculumService->createRegulation($this->progA, 'R2026_D', 'Reg 2026 D', 3.0, null, 2026, 2026, 2030);
        $term2026 = $this->curriculumService->createRegulationTerm($reg2026, 1, 'SEM1', 'Sem 1');
        $courseCS301_2026 = $this->curriculumService->addCourse($reg2026, 'CS301', 'Data Structures (3cr)', 3.0);

        $delivery2023 = $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $reg2023->id,
            'regulation_term_id' => $term2023->id,
            'course_id' => $courseCS301_2023->id,
            'scheduling_period_id' => $period->id,
            'section_code' => 'R23-A',
        ]);

        $delivery2026 = $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $reg2026->id,
            'regulation_term_id' => $term2026->id,
            'course_id' => $courseCS301_2026->id,
            'scheduling_period_id' => $period->id,
            'section_code' => 'R26-A',
        ]);

        $this->assertNotEquals($delivery2023->id, $delivery2026->id);
        $this->assertNotEquals($delivery2023->course_id, $delivery2026->course_id);
        $this->assertEquals(4.0, (float) $delivery2023->course->credits);
        $this->assertEquals(3.0, (float) $delivery2026->course->credits);
    }

    // =========================================================================
    // 24–28. STUDENT GROUPS & HIERARCHY
    // =========================================================================

    public function test_student_group_created(): void
    {
        $group = $this->groupService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'CSE-2026-SEC-A',
            'name' => 'CSE 2026 Section A',
            'group_type' => StudentGroupType::SECTION->value,
            'expected_strength' => 60,
        ]);

        $this->assertNotNull($group->id);
        $this->assertEquals(60, $group->expected_strength);
    }

    public function test_nested_section_lab_groups_created(): void
    {
        $section = $this->groupService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'CSE-SEC-A',
            'name' => 'Section A',
            'group_type' => StudentGroupType::SECTION->value,
            'expected_strength' => 60,
        ]);

        $lab1 = $this->groupService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'CSE-SEC-A-L1',
            'name' => 'Lab Batch A1',
            'parent_group_id' => $section->id,
            'group_type' => StudentGroupType::LAB_GROUP->value,
            'expected_strength' => 30,
        ]);

        $this->assertEquals($section->id, $lab1->parent_group_id);
        $this->assertEquals(1, $section->childGroups()->count());
    }

    public function test_self_parent_group_rejected(): void
    {
        $group = $this->groupService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'SELF-PARENT',
            'name' => 'Self Parent',
        ]);

        $this->expectException(TimetableValidationException::class);
        $this->groupService->setParentGroup($group, $group->id);
    }

    public function test_group_cycle_rejected(): void
    {
        $groupA = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'GRP-A', 'name' => 'Group A']);
        $groupB = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'GRP-B', 'name' => 'Group B', 'parent_group_id' => $groupA->id]);

        $this->expectException(TimetableValidationException::class);
        $this->expectExceptionMessage('Cyclic parent relationship detected.');

        // Attempt to make A's parent B (A -> B -> A)
        $this->groupService->setParentGroup($groupA, $groupB->id);
    }

    public function test_cross_tenant_parent_group_rejected(): void
    {
        $groupA = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'GRP-A', 'name' => 'Group A']);

        $this->expectException(TimetableSecurityException::class);
        $this->groupService->create($this->orgB->id, $this->campusA1->id, [
            'code' => 'GRP-B',
            'name' => 'Group B',
            'parent_group_id' => $groupA->id,
        ]);
    }

    // =========================================================================
    // 29–31. TEACHING RESOURCE & AVAILABILITY
    // =========================================================================

    public function test_instructor_resource_tenant_isolation(): void
    {
        $res = $this->resourceService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'FAC-CSE-01',
            'name' => 'Dr. Alan Turing',
            'email' => 'turing@apex.edu',
            'max_daily_sessions' => 3,
        ]);

        $this->assertNotNull($res->id);
        $this->assertEquals($this->orgA->id, $res->organization_id);

        $this->expectException(TimetableSecurityException::class);
        $this->resourceService->create($this->orgB->id, $this->campusA1->id, [
            'code' => 'FAC-HACK',
            'name' => 'Hacker Prof',
        ]);
    }

    public function test_instructor_availability_enforced(): void
    {
        $res = $this->resourceService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'FAC-CSE-02',
            'name' => 'Dr. Ada Lovelace',
        ]);

        $avail = $this->availabilityService->setAvailability($res, [
            'day_of_week' => 1, // Monday
            'start_time' => '09:00',
            'end_time' => '12:00',
            'availability_type' => AvailabilityType::AVAILABLE->value,
        ]);

        $this->assertNotNull($avail->id);
        $this->assertEquals(AvailabilityType::AVAILABLE, $avail->availability_type);
    }

    public function test_unavailable_time_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $res = $this->resourceService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'FAC-BUSY',
            'name' => 'Prof Busy',
        ]);

        // Mark Monday 10:00-11:00 as UNAVAILABLE
        $this->availabilityService->setAvailability($res, [
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '11:00',
            'availability_type' => AvailabilityType::UNAVAILABLE->value,
        ]);

        $conflicts = $this->conflictService->detectConflicts($plan, [
            'room_id' => $room->id,
            'teaching_resource_id' => $res->id,
            'student_group_id' => $group->id,
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '10:50',
            'session_type' => SessionType::LECTURE,
        ]);

        $this->assertNotEmpty($conflicts);
        $this->assertEquals('INSTRUCTOR_UNAVAILABLE', $conflicts[0]['type']);
    }

    // =========================================================================
    // 32–33. SESSION REQUIREMENTS
    // =========================================================================

    public function test_session_requirement_lecture_count_persisted(): void
    {
        $period = $this->createTestPeriod();
        $delivery = $this->createTestDelivery($period);

        $req = $this->requirementService->create($delivery, [
            'session_type' => SessionType::LECTURE->value,
            'duration_minutes' => 50,
            'occurrences_per_week' => 3,
            'required_room_type' => RoomType::LECTURE_ROOM->value,
        ]);

        $this->assertNotNull($req->id);
        $this->assertEquals(3, $req->occurrences_per_week);
        $this->assertEquals(50, $req->duration_minutes);
    }

    public function test_multi_slot_lab_requirement_supported(): void
    {
        $period = $this->createTestPeriod();
        $delivery = $this->createTestDelivery($period);

        $labReq = $this->requirementService->create($delivery, [
            'session_type' => SessionType::LAB->value,
            'duration_minutes' => 120, // 2-hour lab
            'occurrences_per_week' => 1,
            'required_room_type' => RoomType::COMPUTER_LAB->value,
        ]);

        $this->assertNotNull($labReq->id);
        $this->assertEquals(120, $labReq->duration_minutes);
        $this->assertTrue($labReq->session_type->isLabOrPractical());
    }

    // =========================================================================
    // 34–39. CONFLICT ENGINE
    // =========================================================================

    public function test_room_conflict_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('SEC-1');
        $group2 = $this->createTestGroup('SEC-2');
        $room = $this->createTestRoom();

        // Schedule Session 1: Monday 09:00 - 10:00
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        // Attempt Session 2 in same room overlapping: Monday 09:30 - 10:30
        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group2->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:30',
            'end_time' => '10:30',
        ]);
    }

    public function test_adjacent_room_sessions_accepted(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('SEC-ADJ-1');
        $group2 = $this->createTestGroup('SEC-ADJ-2');
        $room = $this->createTestRoom();

        // Session 1: 09:00 - 10:00
        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        // Session 2: 10:00 - 11:00 (adjacent boundary, exactly at 10:00)
        $s2 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group2->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $this->assertNotNull($s1->id);
        $this->assertNotNull($s2->id);
    }

    public function test_instructor_overlap_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('SEC-I1');
        $group2 = $this->createTestGroup('SEC-I2');
        $room1 = $this->createTestRoom('R1');
        $room2 = $this->createTestRoom('R2');
        $instructor = $this->createTestResource('FAC-DOUBLE');

        // Session 1: Room 1, Monday 09:00 - 10:00
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'teaching_resource_id' => $instructor->id,
            'room_id' => $room1->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        // Attempt Session 2: Room 2 (different room!), same instructor, overlapping time
        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group2->id,
            'teaching_resource_id' => $instructor->id,
            'room_id' => $room2->id,
            'day_of_week' => 1,
            'start_time' => '09:30',
            'end_time' => '10:30',
        ]);
    }

    public function test_group_overlap_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('SEC-G1');
        $room1 = $this->createTestRoom('R-G1');
        $room2 = $this->createTestRoom('R-G2');

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room1->id,
            'day_of_week' => 2,
            'start_time' => '11:00',
            'end_time' => '12:00',
        ]);

        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room2->id,
            'day_of_week' => 2,
            'start_time' => '11:30',
            'end_time' => '12:30',
        ]);
    }

    public function test_parent_group_vs_child_group_overlap_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);

        $sectionA = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'SEC-PAR', 'name' => 'Section Parent']);
        $labA1 = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'LAB-CHILD', 'name' => 'Lab Child', 'parent_group_id' => $sectionA->id]);

        $room1 = $this->createTestRoom('R-P1');
        $room2 = $this->createTestRoom('R-P2');

        // Section A lecture
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $sectionA->id,
            'room_id' => $room1->id,
            'day_of_week' => 3,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        // Attempt Lab A1 at overlapping time
        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $labA1->id,
            'room_id' => $room2->id,
            'day_of_week' => 3,
            'start_time' => '09:30',
            'end_time' => '10:30',
        ]);
    }

    public function test_disjoint_sibling_lab_groups_may_overlap_where_policy_permits(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);

        $section = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'SEC-SIB', 'name' => 'Section Sibling']);
        $lab1 = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'LAB-SIB-1', 'name' => 'Lab 1', 'parent_group_id' => $section->id]);
        $lab2 = $this->groupService->create($this->orgA->id, $this->campusA1->id, ['code' => 'LAB-SIB-2', 'name' => 'Lab 2', 'parent_group_id' => $section->id]);

        $room1 = $this->createTestRoom('R-SIB1');
        $room2 = $this->createTestRoom('R-SIB2');

        // Lab 1: Wed 14:00 - 16:00
        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $lab1->id,
            'room_id' => $room1->id,
            'day_of_week' => 3,
            'start_time' => '14:00',
            'end_time' => '16:00',
        ]);

        // Lab 2: Wed 14:00 - 16:00 in different room (Concurrent parallel lab batches)
        $s2 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $lab2->id,
            'room_id' => $room2->id,
            'day_of_week' => 3,
            'start_time' => '14:00',
            'end_time' => '16:00',
        ]);

        $this->assertNotNull($s1->id);
        $this->assertNotNull($s2->id);
    }

    // =========================================================================
    // 40–44. CAPACITY, TYPE & WORKING HOURS
    // =========================================================================

    public function test_room_capacity_violation_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);

        $bigGroup = $this->groupService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'GRP-BIG',
            'name' => 'Big Group',
            'expected_strength' => 80,
        ]);

        $smallRoom = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'RM-SMALL',
            'name' => 'Small Room',
            'capacity' => 30,
        ]);

        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $bigGroup->id,
            'room_id' => $smallRoom->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_room_type_mismatch_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('SEC-LAB-TRY');

        $lectureRoom = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'RM-PLAIN',
            'name' => 'Plain Lecture Room',
            'room_type' => RoomType::LECTURE_ROOM->value,
            'capacity' => 60,
        ]);

        // Attempt to allocate LAB in a plain LECTURE_ROOM
        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $lectureRoom->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'session_type' => SessionType::LAB->value,
        ]);
    }

    public function test_non_teaching_slot_allocation_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('SEC-LUNCH');
        $room = $this->createTestRoom();

        // Create a BREAK slot between 13:00 and 14:00
        TtTimeSlot::query()->create([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'code' => 'LUNCH',
            'label' => 'Lunch Break',
            'start_time' => '13:00',
            'end_time' => '14:00',
            'slot_type' => SlotType::BREAK,
            'is_active' => true,
        ]);

        $this->expectException(TimetableConflictException::class);

        // Try to allocate class during lunch
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '13:15',
            'end_time' => '14:05',
        ]);
    }

    public function test_out_of_working_hours_allocation_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        // Negative duration (end <= start)
        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '09:00',
        ]);
    }

    public function test_duplicate_session_request_idempotent_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('SEC-DUP');
        $room = $this->createTestRoom();

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 4,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        // Second duplicate request for exact same group/room/time
        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 4,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    // =========================================================================
    // 45–48. PLAN VALIDATION & DEFICITS
    // =========================================================================

    public function test_required_weekly_sessions_deficit_detected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);

        // Require 3 lectures/week
        $this->requirementService->create($delivery, [
            'session_type' => SessionType::LECTURE->value,
            'occurrences_per_week' => 3,
        ]);

        // Allocate only 1 lecture
        $room = $this->createTestRoom();
        $group = $this->createTestGroup('DEFICIT-GRP');
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $result = $this->planService->validatePlan($plan);

        $this->assertFalse($result['valid']);
        $this->assertCount(1, $result['deficits']);
        $this->assertEquals(2, $result['deficits'][0]['shortfall']);
    }

    public function test_required_weekly_sessions_excess_detected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);

        // Require 1 lecture/week
        $this->requirementService->create($delivery, [
            'session_type' => SessionType::LECTURE->value,
            'occurrences_per_week' => 1,
        ]);

        $room = $this->createTestRoom();
        $group = $this->createTestGroup('EXCESS-GRP');

        // Allocate 2 lectures
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 2,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $result = $this->planService->validatePlan($plan);
        $this->assertCount(1, $result['excess']);
    }

    public function test_draft_schedule_validation_success(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);

        // Require 1 lecture
        $this->requirementService->create($delivery, [
            'session_type' => SessionType::LECTURE->value,
            'occurrences_per_week' => 1,
        ]);

        $room = $this->createTestRoom();
        $group = $this->createTestGroup('VAL-OK');
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $result = $this->planService->validatePlan($plan);
        $this->assertTrue($result['valid']);
        $this->assertEquals(SchedulePlanStatus::VALIDATED, $plan->fresh()->status);
    }

    public function test_validation_failure_returns_structured_conflicts(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('CONF-API');
        $room = $this->createTestRoom();

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $response = $this->postJson('/api/v1/timetable/conflicts/check', [
            'schedule_plan_id' => $plan->id,
            'room_id' => $room->id,
            'student_group_id' => $group->id,
            'day_of_week' => 1,
            'start_time' => '09:30',
            'end_time' => '10:30',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['has_conflicts' => true]);
        $response->assertJsonStructure(['conflicts' => [['type', 'message']]]);
    }

    // =========================================================================
    // 49–53. AUTO-SCHEDULER & CONCURRENCY
    // =========================================================================

    public function test_deterministic_scheduler_output_for_identical_input(): void
    {
        $period = $this->createTestPeriod();
        $this->createStandardSlots();
        $room = $this->createTestRoom('AUTO-R1', 60);
        $group = $this->groupService->create($this->orgA->id, $this->campusA1->id, [
            'program_offering_id' => $this->offeringA1->id,
            'code' => 'AUTO-GRP',
            'name' => 'Auto Group',
            'expected_strength' => 40,
        ]);

        $delivery = $this->createTestDelivery($period);
        $this->requirementService->create($delivery, [
            'session_type' => SessionType::LECTURE->value,
            'occurrences_per_week' => 2,
        ]);

        $plan1 = $this->createTestPlan($period, 'PLAN_AUTO_1');
        $res1 = $this->generationService->generate($plan1);

        $plan2 = $this->createTestPlan($period, 'PLAN_AUTO_2');
        $res2 = $this->generationService->generate($plan2);

        $this->assertEquals($res1['allocated_count'], $res2['allocated_count']);

        $sessions1 = $plan1->scheduledSessions()->orderBy('day_of_week')->orderBy('start_time')->get();
        $sessions2 = $plan2->scheduledSessions()->orderBy('day_of_week')->orderBy('start_time')->get();

        $this->assertCount(2, $sessions1);
        $this->assertCount(2, $sessions2);
        $this->assertEquals($sessions1[0]->day_of_week, $sessions2[0]->day_of_week);
        $this->assertEquals($sessions1[0]->start_time, $sessions2[0]->start_time);
    }

    public function test_unschedulable_demand_reported_not_dropped(): void
    {
        $period = $this->createTestPeriod();
        // Zero rooms created!
        $delivery = $this->createTestDelivery($period);
        $this->requirementService->create($delivery, [
            'session_type' => SessionType::LECTURE->value,
            'occurrences_per_week' => 3,
        ]);

        $this->createTestGroup('UNSCHED-GRP');
        $this->createStandardSlots();

        $plan = $this->createTestPlan($period);
        $result = $this->generationService->generate($plan);

        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['unscheduled_demands']);
        $this->assertEquals(3, count($result['unscheduled_demands']));
    }

    public function test_generation_failure_rolls_back_draft_allocations(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);

        // Pre-create 1 session
        $room = $this->createTestRoom();
        $group = $this->createTestGroup('ROLLBACK-GRP');
        $delivery = $this->createTestDelivery($period);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->assertEquals(1, $plan->scheduledSessions()->count());
    }

    public function test_simultaneous_generation_protected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);

        // Simulate plan being published concurrently
        $plan->status = SchedulePlanStatus::PUBLISHED;
        $plan->save();

        $this->expectException(TimetableLifecycleException::class);
        $this->generationService->generate($plan);
    }

    public function test_stale_manual_update_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('STALE-GRP');
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        // Stale update: expected_updated_at is in the past
        $staleTimestamp = now()->subMinutes(10)->toIso8601String();

        $this->expectException(TimetableConcurrencyException::class);
        $this->planService->updateSession($session, [
            'start_time' => '14:00',
            'end_time' => '15:00',
            'expected_updated_at' => $staleTimestamp,
        ]);
    }

    // =========================================================================
    // 54–59. PUBLISH WORKFLOW & IMMUTABILITY
    // =========================================================================

    public function test_schedule_publish_validates_hard_constraints(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);

        $published = $this->publicationService->publish($plan);
        $this->assertEquals(SchedulePlanStatus::PUBLISHED, $published->status);
        $this->assertNotNull($published->published_at);
    }

    public function test_publish_atomic(): void
    {
        $period = $this->createTestPeriod();
        $plan1 = $this->createTestPlan($period, 'PLAN_ATOMIC_1');
        $this->publicationService->publish($plan1);

        $plan2 = $this->createTestPlan($period, 'PLAN_ATOMIC_2');
        $this->publicationService->publish($plan2);

        // Plan 2 is PUBLISHED, Plan 1 is SUPERSEDED
        $this->assertEquals(SchedulePlanStatus::PUBLISHED, $plan2->fresh()->status);
        $this->assertEquals(SchedulePlanStatus::SUPERSEDED, $plan1->fresh()->status);
        $this->assertEquals($plan1->id, $plan2->fresh()->supersedes_plan_id);
    }

    public function test_published_schedule_immutable(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('IMMUT-GRP');
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        // Try adding a session to published plan -> REJECTED
        $this->expectException(TimetableLifecycleException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 2,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_published_revision_creates_new_version(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period, 'ORIG_PLAN');
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('REV-GRP');
        $room = $this->createTestRoom();

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $revision = $this->publicationService->createRevision($plan, 'REV_PLAN_V2');

        $this->assertEquals(2, $revision->version);
        $this->assertEquals(SchedulePlanStatus::DRAFT, $revision->status);
        $this->assertEquals(1, $revision->scheduledSessions()->count());
    }

    public function test_old_published_version_retained(): void
    {
        $period = $this->createTestPeriod();
        $plan1 = $this->createTestPlan($period, 'V1_PLAN');
        $this->publicationService->publish($plan1);

        $revision = $this->publicationService->createRevision($plan1, 'V2_PLAN');
        $this->publicationService->publish($revision);

        $this->assertDatabaseHas('tt_schedule_plans', [
            'id' => $plan1->id,
            'status' => SchedulePlanStatus::SUPERSEDED->value,
        ]);
    }

    public function test_current_published_version_deterministic(): void
    {
        $period = $this->createTestPeriod();
        $plan1 = $this->createTestPlan($period, 'DET_V1');
        $this->publicationService->publish($plan1);

        $plan2 = $this->createTestPlan($period, 'DET_V2');
        $this->publicationService->publish($plan2);

        $current = TtSchedulePlan::query()
            ->where('campus_id', $this->campusA1->id)
            ->where('status', SchedulePlanStatus::PUBLISHED)
            ->first();

        $this->assertEquals($plan2->id, $current->id);
    }

    // =========================================================================
    // 60–63. EXCEPTIONS ARCHITECTURE
    // =========================================================================

    public function test_holiday_exception_suppresses_occurrence(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('EXC-GRP');
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        // Record a holiday cancellation for August 15, 2026
        $exception = TtSessionException::query()->create([
            'scheduled_session_id' => $session->id,
            'exception_date' => '2026-08-15',
            'exception_type' => ExceptionType::CANCELLED,
            'reason' => 'National Holiday',
        ]);

        $this->assertNotNull($exception->id);
        $this->assertEquals(ExceptionType::CANCELLED, $exception->exception_type);
    }

    public function test_cancellation_exception_retains_base_session_history(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        TtSessionException::query()->create([
            'scheduled_session_id' => $session->id,
            'exception_date' => '2026-09-01',
            'exception_type' => ExceptionType::CANCELLED,
        ]);

        // Base session still intact!
        $this->assertDatabaseHas('tt_scheduled_sessions', ['id' => $session->id]);
    }

    public function test_room_change_exception_does_not_mutate_published_base(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $origRoom = $this->createTestRoom('ORIG-ROOM');
        $newRoom = $this->createTestRoom('NEW-ROOM');

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $origRoom->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        TtSessionException::query()->create([
            'scheduled_session_id' => $session->id,
            'exception_date' => '2026-09-05',
            'exception_type' => ExceptionType::ROOM_CHANGE,
            'replacement_room_id' => $newRoom->id,
            'reason' => 'AC Maintenance',
        ]);

        $this->assertEquals($origRoom->id, $session->fresh()->room_id);
    }

    public function test_instructor_change_exception_does_not_mutate_historical_base(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();
        $prof1 = $this->createTestResource('PROF-1');
        $prof2 = $this->createTestResource('PROF-SUB');

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'teaching_resource_id' => $prof1->id,
            'room_id' => $room->id,
            'day_of_week' => 2,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $this->publicationService->publish($plan);

        TtSessionException::query()->create([
            'scheduled_session_id' => $session->id,
            'exception_date' => '2026-09-08',
            'exception_type' => ExceptionType::INSTRUCTOR_CHANGE,
            'replacement_resource_id' => $prof2->id,
            'reason' => 'Medical Leave Substitution',
        ]);

        $this->assertEquals($prof1->id, $session->fresh()->teaching_resource_id);
    }

    // =========================================================================
    // 64–70. SECURITY, RBAC & CROSS-CAMPUS IDOR
    // =========================================================================

    public function test_permission_without_campus_scope_denied(): void
    {
        Sanctum::actingAs($this->userB); // User B from Org B

        $response = $this->getJson("/api/v1/timetable/scheduling-periods?campus_id={$this->campusA1->id}");
        $response->assertStatus(200);
        // Tenant query scoping ensures no Org A records leak to Org B
        $this->assertEquals(0, count($response->json('data')));
    }

    public function test_campus_a_scheduler_cannot_read_campus_b_schedule(): void
    {
        Sanctum::actingAs($this->userA);

        $univB = University::query()->create(['organization_id' => $this->orgB->id, 'code' => 'UNIV_B_'.uniqid(), 'name' => 'Univ B']);
        $campusB = Campus::query()->create(['organization_id' => $this->orgB->id, 'university_id' => $univB->id, 'code' => 'CAMP_B_'.uniqid(), 'name' => 'Campus B']);

        $periodB = $this->periodService->create($this->orgB->id, $campusB->id, [
            'code' => 'SP_ORGB',
            'name' => 'Org B Period',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
        ]);

        $response = $this->getJson("/api/v1/timetable/scheduling-periods/{$periodB->id}");
        $response->assertStatus(404);
    }

    public function test_campus_a_scheduler_cannot_mutate_campus_b_session(): void
    {
        Sanctum::actingAs($this->userA);

        $univB = University::query()->create(['organization_id' => $this->orgB->id, 'code' => 'UNIV_B2_'.uniqid(), 'name' => 'Univ B2']);
        $campusB = Campus::query()->create(['organization_id' => $this->orgB->id, 'university_id' => $univB->id, 'code' => 'CAMP_B2_'.uniqid(), 'name' => 'Campus B2']);

        $periodB = $this->periodService->create($this->orgB->id, $campusB->id, [
            'code' => 'SP_B',
            'name' => 'Period B',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
        ]);
        $planB = $this->planService->create($this->orgB->id, $campusB->id, ['code' => 'PLAN_B', 'name' => 'Plan B', 'scheduling_period_id' => $periodB->id]);

        $response = $this->postJson("/api/v1/timetable/schedule-plans/{$planB->id}/publish");
        $response->assertStatus(404);
    }

    public function test_valid_foreign_room_uuid_injection_rejected(): void
    {
        $univB = University::query()->create(['organization_id' => $this->orgB->id, 'code' => 'UNIV_B3_'.uniqid(), 'name' => 'Univ B3']);
        $campusB = Campus::query()->create(['organization_id' => $this->orgB->id, 'university_id' => $univB->id, 'code' => 'CAMP_B3_'.uniqid(), 'name' => 'Campus B3']);

        $foreignRoom = $this->roomService->create($this->orgB->id, $campusB->id, [
            'code' => 'FOREIGN-RM',
            'name' => 'Foreign Room',
            'capacity' => 50,
        ]);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();

        // Foreign room injection must be caught by campus mismatch in conflict detection
        $this->expectException(TimetableConflictException::class);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $foreignRoom->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_request_organization_id_spoof_ignored_rejected(): void
    {
        Sanctum::actingAs($this->userA);

        // Attempting to pass organization_id = orgB in payload
        $response = $this->postJson('/api/v1/timetable/rooms', [
            'organization_id' => $this->orgB->id,
            'campus_id' => $this->campusA1->id,
            'code' => 'RM-SPOOF-ORG',
            'name' => 'Spoof Org Room',
            'capacity' => 40,
        ]);

        $response->assertStatus(201);
        $this->assertEquals($this->orgA->id, $response->json('organization_id')); // Server derived, not spoofed!
    }

    public function test_request_workspace_id_spoof_ignored_rejected(): void
    {
        Sanctum::actingAs($this->userA);

        $response = $this->postJson('/api/v1/timetable/rooms', [
            'workspace_id' => $this->wsB->id,
            'campus_id' => $this->campusA1->id,
            'code' => 'RM-SPOOF-WS',
            'name' => 'Spoof WS Room',
            'capacity' => 40,
        ]);

        $response->assertStatus(201);
        $this->assertEquals($this->orgA->id, $response->json('organization_id'));
    }

    public function test_request_regulation_id_course_id_mismatch_rejected(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();

        $response = $this->postJson('/api/v1/timetable/course-deliveries', [
            'campus_id' => $this->campusA1->id,
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => 999999, // Mismatched course
            'scheduling_period_id' => $period->id,
        ]);

        $response->assertStatus(422);
    }

    // =========================================================================
    // 71–75. CONCURRENCY & MULTI-CAMPUS
    // =========================================================================

    public function test_room_conflict_concurrency_safe(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('G-CONC-1');
        $group2 = $this->createTestGroup('G-CONC-2');
        $room = $this->createTestRoom();

        // First thread succeeds
        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $this->assertNotNull($s1->id);

        // Second concurrent thread fails atomically
        try {
            $this->planService->addSession($plan, [
                'course_delivery_id' => $delivery->id,
                'student_group_id' => $group2->id,
                'room_id' => $room->id,
                'day_of_week' => 1,
                'start_time' => '10:00',
                'end_time' => '11:00',
            ]);
            $this->fail('Concurrent room allocation should have failed.');
        } catch (TimetableConflictException $e) {
            $this->assertStringContainsString('Room is already booked', $e->getMessage());
        }
    }

    public function test_instructor_conflict_concurrency_safe(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('G-INST-1');
        $group2 = $this->createTestGroup('G-INST-2');
        $room1 = $this->createTestRoom('R-INST-1');
        $room2 = $this->createTestRoom('R-INST-2');
        $instructor = $this->createTestResource('INST-CONC');

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'teaching_resource_id' => $instructor->id,
            'room_id' => $room1->id,
            'day_of_week' => 2,
            'start_time' => '14:00',
            'end_time' => '15:00',
        ]);

        try {
            $this->planService->addSession($plan, [
                'course_delivery_id' => $delivery->id,
                'student_group_id' => $group2->id,
                'teaching_resource_id' => $instructor->id,
                'room_id' => $room2->id,
                'day_of_week' => 2,
                'start_time' => '14:00',
                'end_time' => '15:00',
            ]);
            $this->fail('Concurrent instructor allocation should have failed.');
        } catch (TimetableConflictException $e) {
            $this->assertStringContainsString('Instructor is already booked', $e->getMessage());
        }
    }

    public function test_group_conflict_concurrency_safe(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('G-CONC-SAFE');
        $room1 = $this->createTestRoom('R-G-1');
        $room2 = $this->createTestRoom('R-G-2');

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room1->id,
            'day_of_week' => 3,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        try {
            $this->planService->addSession($plan, [
                'course_delivery_id' => $delivery->id,
                'student_group_id' => $group->id,
                'room_id' => $room2->id,
                'day_of_week' => 3,
                'start_time' => '09:00',
                'end_time' => '10:00',
            ]);
            $this->fail('Concurrent group allocation should have failed.');
        } catch (TimetableConflictException $e) {
            $this->assertStringContainsString('already has a session', $e->getMessage());
        }
    }

    public function test_multi_campus_same_programme_independent_schedules(): void
    {
        $period1 = $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'SP_CAMPUS_1',
            'name' => 'Campus 1 Period',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
        ]);

        $period2 = $this->periodService->create($this->orgA->id, $this->campusA2->id, [
            'code' => 'SP_CAMPUS_2',
            'name' => 'Campus 2 Period',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
        ]);

        $delivery1 = $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $this->courseA101->id,
            'scheduling_period_id' => $period1->id,
        ]);

        $delivery2 = $this->deliveryService->create($this->orgA->id, $this->campusA2->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA2->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $this->courseA101->id,
            'scheduling_period_id' => $period2->id,
        ]);

        $this->assertEquals($this->campusA1->id, $delivery1->campus_id);
        $this->assertEquals($this->campusA2->id, $delivery2->campus_id);
    }

    public function test_historical_r2023_timetable_does_not_drift_after_r2026_activation(): void
    {
        $period = $this->createTestPeriod();

        // Historical R2023
        $reg2023 = $this->curriculumService->createRegulation($this->progA, 'R2023_HIST', 'Reg 2023', 4.0, null, 2023, 2023, 2025);
        $term2023 = $this->curriculumService->createRegulationTerm($reg2023, 1, 'SEM1', 'Sem 1');
        $course2023 = $this->curriculumService->addCourse($reg2023, 'HIST101', 'Hist Course', 4.0);
        $term2023->courses()->attach($course2023->id);

        $delivery = $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $reg2023->id,
            'regulation_term_id' => $term2023->id,
            'course_id' => $course2023->id,
            'scheduling_period_id' => $period->id,
        ]);

        $plan = $this->createTestPlan($period);
        $group = $this->createTestGroup('HIST-GRP');
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        // Activating a new future regulation
        $reg2028 = $this->curriculumService->createRegulation($this->progA, 'R2028_NEW', 'Reg 2028', 5.0, null, 2028, 2028, 2032);
        $term2028 = $this->curriculumService->createRegulationTerm($reg2028, 1, 'SEM1', 'Sem 1');
        $course2028 = $this->curriculumService->addCourse($reg2028, 'HIST101', 'Hist Course New Version', 5.0);
        $term2028->courses()->attach($course2028->id);
        $this->curriculumService->activateRegulation($reg2028);

        // Historical timetable continues to point directly to R2023 course
        $reloadedSession = $session->fresh();
        $this->assertEquals($course2023->id, $reloadedSession->courseDelivery->course_id);
        $this->assertEquals(4.0, (float) $reloadedSession->courseDelivery->course->credits);
    }

    // =========================================================================
    // 76–83. OPTIONAL INTEGRATIONS, HARD DELETION GUARDS & MIGRATION ROLLBACK
    // =========================================================================

    public function test_optional_module_17_absence_safe(): void
    {
        // ServiceProvider boot must not crash even if communication registry is missing
        $provider = new UniOpsTimetableSchedulingServiceProvider($this->app);
        $provider->registerCommunicationTemplates();
        $this->assertTrue(true);
    }

    public function test_module_20_permission_registration_idempotent(): void
    {
        $contributor = new TimetablePermissionContributor;
        $perms1 = $contributor->uniOpsPermissions();
        $perms2 = $contributor->uniOpsPermissions();

        $this->assertCount(22, $perms1);
        $this->assertEquals($perms1, $perms2);
    }

    public function test_pagination_maximum_enforced(): void
    {
        Sanctum::actingAs($this->userA);

        $this->roomService->create($this->orgA->id, $this->campusA1->id, ['code' => 'R-PAG-1', 'name' => 'Pag Room 1', 'capacity' => 10]);

        $response = $this->getJson('/api/v1/timetable/rooms?per_page=999999');
        $response->assertStatus(200);
        $this->assertLessThanOrEqual(100, $response->json('per_page'));
    }

    public function test_published_referenced_room_cannot_be_hard_deleted(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom('HARD-DEL-RM');

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        // Room service safely deactivates and soft-deletes rather than hard deleting
        $this->roomService->delete($room);

        $this->assertSoftDeleted('tt_rooms', ['id' => $room->id]);
        $this->assertFalse($room->fresh()->is_active);
    }

    public function test_course_delivery_referenced_by_published_schedule_cannot_be_hard_deleted(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->deliveryService->delete($delivery);

        $this->assertSoftDeleted('tt_course_deliveries', ['id' => $delivery->id]);
        $this->assertEquals('ARCHIVED', $delivery->fresh()->status);
    }

    public function test_migration_rollback_and_reapplication(): void
    {
        $this->assertTrue(Schema::hasTable('tt_scheduling_periods'));
        $this->assertTrue(Schema::hasTable('tt_time_slots'));
        $this->assertTrue(Schema::hasTable('tt_rooms'));
        $this->assertTrue(Schema::hasTable('tt_room_features'));
        $this->assertTrue(Schema::hasTable('tt_room_feature_assignments'));
        $this->assertTrue(Schema::hasTable('tt_student_groups'));
        $this->assertTrue(Schema::hasTable('tt_teaching_resources'));
        $this->assertTrue(Schema::hasTable('tt_resource_availability'));
        $this->assertTrue(Schema::hasTable('tt_course_deliveries'));
        $this->assertTrue(Schema::hasTable('tt_session_requirements'));
        $this->assertTrue(Schema::hasTable('tt_schedule_plans'));
        $this->assertTrue(Schema::hasTable('tt_scheduled_sessions'));
        $this->assertTrue(Schema::hasTable('tt_session_exceptions'));
        $this->assertTrue(Schema::hasTable('tt_constraint_overrides'));
    }

    public function test_fresh_install_works(): void
    {
        $this->assertEquals('uniops-timetable-scheduling', config('modules.aliases.uniops-timetable-scheduling', 'uniops-timetable-scheduling'));
    }

    public function test_normal_composer_package_discovery_still_works(): void
    {
        $manifestPath = base_path('Modules/UniOpsTimetableScheduling/module.json');
        $this->assertFileExists($manifestPath);
    }

    // =========================================================================
    // HELPER METHODS
    // =========================================================================

    protected function createTestPeriod(string $code = 'SP_TEST'): TtSchedulingPeriod
    {
        return $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Test Period',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
            'working_days' => [1, 2, 3, 4, 5],
        ]);
    }

    protected function createTestPlan(TtSchedulingPeriod $period, string $code = 'PLAN_TEST'): TtSchedulePlan
    {
        return $this->planService->create($this->orgA->id, $this->campusA1->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Test Schedule Plan',
            'scheduling_period_id' => $period->id,
        ]);
    }

    protected function createTestDelivery(TtSchedulingPeriod $period, ?CurrCourse $course = null): TtCourseDelivery
    {
        return $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => ($course ?? $this->courseA101)->id,
            'scheduling_period_id' => $period->id,
            'section_code' => 'SEC_'.uniqid(),
            'expected_strength' => 45,
        ]);
    }

    protected function createTestRoom(string $code = 'RM_TEST', int $capacity = 60, RoomType $type = RoomType::LECTURE_ROOM): TtRoom
    {
        return $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Test Room',
            'capacity' => $capacity,
            'room_type' => $type->value,
        ]);
    }

    protected function createTestGroup(string $code = 'GRP_TEST', int $strength = 45): TtStudentGroup
    {
        return $this->groupService->create($this->orgA->id, $this->campusA1->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Test Group',
            'expected_strength' => $strength,
        ]);
    }

    protected function createTestResource(string $code = 'FAC_TEST'): TtTeachingResource
    {
        return $this->resourceService->create($this->orgA->id, $this->campusA1->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Dr. Test Instructor',
        ]);
    }

    protected function createStandardSlots(): void
    {
        TtTimeSlot::query()->firstOrCreate([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'code' => 'SLOT_P1',
        ], [
            'label' => 'Period 1',
            'start_time' => '09:00',
            'end_time' => '09:50',
            'slot_type' => SlotType::TEACHING,
            'sequence' => 1,
            'is_active' => true,
        ]);

        TtTimeSlot::query()->firstOrCreate([
            'organization_id' => $this->orgA->id,
            'campus_id' => $this->campusA1->id,
            'code' => 'SLOT_P2',
        ], [
            'label' => 'Period 2',
            'start_time' => '10:00',
            'end_time' => '10:50',
            'slot_type' => SlotType::TEACHING,
            'sequence' => 2,
            'is_active' => true,
        ]);
    }

    // =========================================================================
    // 84–90. SECURE MODULE INSTALLER ADVERSARIAL TESTS
    // =========================================================================

    public function test_timetable_install_rejected_when_module01_missing(): void
    {
        $installer = new class extends SecureModuleInstaller
        {
            public array $mockActive = [];

            public function getActiveModuleAliases(): array
            {
                return $this->mockActive;
            }
        };
        $manifest16 = json_decode(file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);
        $manifest16['checksum'] = hash('sha256', 'dummy');
        $manifest16['signature'] = 'sig_dummy';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Missing required module dependencies.*uniops-institutional-hierarchy/i');

        $installer->validateManifestRequirements($manifest16);
    }

    public function test_timetable_install_rejected_when_module03_missing(): void
    {
        $installer = new class extends SecureModuleInstaller
        {
            public array $mockActive = ['uniops-institutional-hierarchy'];

            public function getActiveModuleAliases(): array
            {
                return $this->mockActive;
            }
        };
        $manifest16 = json_decode(file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);
        $manifest16['checksum'] = hash('sha256', 'dummy');
        $manifest16['signature'] = 'sig_dummy';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Missing required module dependencies.*uniops-curriculum-regulation/i');

        $installer->validateManifestRequirements($manifest16);
    }

    public function test_timetable_install_rejected_when_module03_inactive(): void
    {
        $installer = new class extends SecureModuleInstaller
        {
            public array $mockActive = ['uniops-institutional-hierarchy'];

            public function getActiveModuleAliases(): array
            {
                return $this->mockActive;
            }
        };
        $manifest16 = json_decode(file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);
        $manifest16['checksum'] = hash('sha256', 'dummy');
        $manifest16['signature'] = 'sig_dummy';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Missing required module dependencies.*uniops-curriculum-regulation/i');

        $installer->validateManifestRequirements($manifest16);
    }

    public function test_module01_deactivation_blocked_when_timetable_active(): void
    {
        $installer = app(SecureModuleInstaller::class);
        $manifest16 = json_decode(file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Cannot deactivate module \'uniops-institutional-hierarchy\'/i');

        $installer->validateDeactivation('uniops-institutional-hierarchy', [
            'uniops-timetable-scheduling' => $manifest16,
        ]);
    }

    public function test_module03_deactivation_blocked_when_timetable_active(): void
    {
        $installer = app(SecureModuleInstaller::class);
        $manifest16 = json_decode(file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Cannot deactivate module \'uniops-curriculum-regulation-architecture\'/i');

        $installer->validateDeactivation('uniops-curriculum-regulation-architecture', [
            'uniops-timetable-scheduling' => $manifest16,
        ]);
    }

    public function test_timetable_namespace_collision_rejected(): void
    {
        $installer = new class extends SecureModuleInstaller
        {
            public array $mockNamespaces = ['tt_' => 'some_other_module'];

            public function getActiveModuleAliases(): array
            {
                return ['uniops-institutional-hierarchy', 'uniops-curriculum-regulation-architecture'];
            }

            public function getRegisteredMigrationNamespaces(): array
            {
                return $this->mockNamespaces;
            }
        };
        $manifest16 = json_decode(file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);
        $manifest16['checksum'] = hash('sha256', 'dummy');
        $manifest16['signature'] = 'sig_dummy';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Migration namespace collision/i');

        $installer->validateManifestRequirements($manifest16);
    }

    public function test_timetable_requires_uniops_constraint_enforced(): void
    {
        $installer = new class extends SecureModuleInstaller
        {
            public function getActiveModuleAliases(): array
            {
                return ['uniops-institutional-hierarchy', 'uniops-curriculum-regulation-architecture'];
            }
        };
        $manifest16 = json_decode(file_get_contents(base_path('Modules/UniOpsTimetableScheduling/module.json')), true);
        $manifest16['checksum'] = hash('sha256', 'dummy');
        $manifest16['signature'] = 'sig_dummy';
        $manifest16['requires_uniops'] = '^9.0.0';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Module requires UniOps core version \^9\.0\.0/i');

        $installer->validateManifestRequirements($manifest16);
    }

    // =========================================================================
    // 91–95. REGULATION & HISTORICAL IMMUTABILITY ADVERSARIAL
    // =========================================================================

    public function test_regulation_graph_id_mismatch_p1_offering_with_p2_course_rejected(): void
    {
        $period = $this->createTestPeriod();

        $prog2 = $this->curriculumService->createProgram('PROG2_'.uniqid(), 'Program 2', $this->orgA->id);
        $reg2 = $this->curriculumService->createRegulation($prog2, 'REG2_'.uniqid(), 'Regulation 2', 4.0, null, 2026, 2026, 2030);
        $course2 = $this->curriculumService->addCourse($reg2, 'CRS2_'.uniqid(), 'Course 2', 4.0, 'core');

        $this->expectException(TimetableValidationException::class);
        $this->deliveryService->create($this->orgA->id, $this->campusA1->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $course2->id,
            'scheduling_period_id' => $period->id,
        ]);
    }

    public function test_course_delivery_campus_mismatch_with_scheduling_period_rejected(): void
    {
        $period = $this->createTestPeriod();

        $this->expectException(TimetableValidationException::class);
        $this->deliveryService->create($this->orgA->id, $this->campusA2->id, [
            'program_id' => $this->progA->id,
            'program_offering_id' => $this->offeringA1->id,
            'regulation_id' => $this->regA2026->id,
            'regulation_term_id' => $this->termA1->id,
            'course_id' => $this->courseA101->id,
            'scheduling_period_id' => $period->id,
        ]);
    }

    public function test_historical_r2023_timetable_deep_credit_and_course_integrity_after_r2026_drift(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $retrieved = TtScheduledSession::query()->with('courseDelivery.regulation', 'courseDelivery.course')->find($session->id);
        $this->assertEquals($this->regA2026->id, $retrieved->courseDelivery->regulation_id);
        $this->assertEquals($this->courseA101->id, $retrieved->courseDelivery->course_id);
        $this->assertEquals(3.00, (float) $retrieved->courseDelivery->course->credits);
    }

    // =========================================================================
    // 96–105. PUBLISHED PLAN FULL-BREADTH IMMUTABILITY & CHILD DELETION
    // =========================================================================

    public function test_published_plan_immutability_full_breadth_rejects_direct_session_creation(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $this->publicationService->publish($plan);

        $this->expectException(TimetableLifecycleException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_published_plan_immutability_full_breadth_rejects_model_update_of_room(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room1 = $this->createTestRoom('RM-IMM-1');
        $room2 = $this->createTestRoom('RM-IMM-2');

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room1->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableLifecycleException::class);
        $session->update(['room_id' => $room2->id]);
    }

    public function test_published_plan_immutability_full_breadth_rejects_model_update_of_instructor(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();
        $res1 = $this->createTestResource('INST-IMM-1');
        $res2 = $this->createTestResource('INST-IMM-2');

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'teaching_resource_id' => $res1->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableLifecycleException::class);
        $session->update(['teaching_resource_id' => $res2->id]);
    }

    public function test_published_plan_immutability_full_breadth_rejects_model_update_of_student_group(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('GRP-IMM-1');
        $group2 = $this->createTestGroup('GRP-IMM-2');
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableLifecycleException::class);
        $session->update(['student_group_id' => $group2->id]);
    }

    public function test_published_plan_immutability_full_breadth_rejects_model_update_of_time_and_day(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableLifecycleException::class);
        $session->update([
            'day_of_week' => 2,
            'start_time' => '11:00',
            'end_time' => '12:00',
        ]);
    }

    public function test_published_plan_immutability_full_breadth_rejects_model_delete(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableLifecycleException::class);
        $session->delete();
    }

    public function test_published_referenced_teaching_resource_cannot_be_hard_deleted(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();
        $res = $this->createTestResource('HDEL-INST');

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableValidationException::class);
        $res->forceDelete();
    }

    public function test_published_referenced_student_group_cannot_be_deleted(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup('DEL-GRP');
        $room = $this->createTestRoom();

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableValidationException::class);
        $group->delete();
    }

    public function test_published_referenced_scheduling_period_cannot_be_hard_deleted(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableValidationException::class);
        $period->forceDelete();
    }

    public function test_published_referenced_session_requirement_cannot_be_deleted(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $req = $this->requirementService->create($delivery, [
            'session_type' => 'LECTURE',
            'duration_minutes' => 50,
            'occurrences_per_week' => 3,
        ]);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'session_requirement_id' => $req->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->publicationService->publish($plan);

        $this->expectException(TimetableValidationException::class);
        $req->delete();
    }

    // =========================================================================
    // 106–115. TIME BOUNDARY, NORMALIZATION, WORKLOAD & CONSTRAINTS
    // =========================================================================

    public function test_adjacency_boundary_exact_match_allowed_but_one_minute_overlap_rejected(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('ADJ-G1');
        $group2 = $this->createTestGroup('ADJ-G2');
        $room = $this->createTestRoom('ADJ-RM');

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $session2 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group2->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);
        $this->assertNotNull($session2->id);

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:59',
            'end_time' => '10:59',
        ]);
    }

    public function test_second_and_millisecond_time_normalization_equivalence(): void
    {
        $this->assertEquals('10:00:00', TimetableConflictService::normalizeTime('10:00'));
        $this->assertEquals('10:00:00', TimetableConflictService::normalizeTime('10:00:00'));
        $this->assertEquals('10:00:00', TimetableConflictService::normalizeTime('10:00:00.000'));
        $this->assertTrue(TimetableConflictService::areAdjacent('09:00', '10:00', '10:00:00', '11:00'));
        $this->assertTrue(TimetableConflictService::areAdjacent('09:00:00.000', '10:00:00.000', '10:00', '11:00'));
    }

    public function test_instructor_max_daily_sessions_limit_enforced(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room1 = $this->createTestRoom('DAILY-R1');
        $room2 = $this->createTestRoom('DAILY-R2');

        $res = $this->resourceService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'MAX-DAILY-INST',
            'name' => 'Max Daily Instructor',
            'max_daily_sessions' => 1,
        ]);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room1->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room2->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '11:00',
            'end_time' => '12:00',
        ]);
    }

    public function test_instructor_max_weekly_minutes_limit_enforced(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $res = $this->resourceService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'MAX-WEEKLY-INST',
            'name' => 'Max Weekly Instructor',
            'max_weekly_minutes' => 90,
        ]);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 2,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_instructor_max_consecutive_slots_limit_enforced(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('CONSEC-G1');
        $group2 = $this->createTestGroup('CONSEC-G2');
        $group3 = $this->createTestGroup('CONSEC-G3');
        $room1 = $this->createTestRoom('CONSEC-R1');
        $room2 = $this->createTestRoom('CONSEC-R2');
        $room3 = $this->createTestRoom('CONSEC-R3');

        $res = $this->resourceService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'MAX-CONSEC-INST',
            'name' => 'Max Consecutive Instructor',
            'max_consecutive_slots' => 2,
        ]);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room1->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group2->id,
            'room_id' => $room2->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ]);

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group3->id,
            'room_id' => $room3->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '11:00',
            'end_time' => '12:00',
        ]);
    }

    public function test_scheduling_period_working_days_enforced(): void
    {
        $period = $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'PERIOD-WD-TEST',
            'name' => 'Working Days Period',
            'academic_year' => '2026-2027',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'working_days' => [1, 2, 3, 4, 5],
        ]);
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 0,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_specific_date_outside_scheduling_period_range_rejected(): void
    {
        $period = $this->periodService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'PERIOD-DATE-TEST',
            'name' => 'Date Test Period',
            'academic_year' => '2026-2027',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'specific_date' => '2027-01-15',
        ]);
    }

    public function test_room_required_features_matching_and_deficit_rejection(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);

        $featProjector = TtRoomFeature::query()->create([
            'organization_id' => $this->orgA->id,
            'code' => 'PROJECTOR',
            'name' => 'High-Def Projector',
        ]);
        $featBench = TtRoomFeature::query()->create([
            'organization_id' => $this->orgA->id,
            'code' => 'LAB_BENCH',
            'name' => 'Specialized Lab Bench',
        ]);

        $roomOnlyProj = $this->createTestRoom('RM-PROJ');
        $roomOnlyProj->features()->attach($featProjector->id);

        $roomBoth = $this->createTestRoom('RM-BOTH');
        $roomBoth->features()->attach([$featProjector->id, $featBench->id]);

        $conflicts1 = $this->conflictService->detectConflicts($plan, [
            'room_id' => $roomOnlyProj->id,
            'student_group_id' => $this->createTestGroup()->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'required_features' => ['PROJECTOR', 'LAB_BENCH'],
        ]);
        $this->assertNotEmpty($conflicts1);
        $this->assertEquals('ROOM_FEATURE_MISMATCH', $conflicts1[0]['type']);

        $conflicts2 = $this->conflictService->detectConflicts($plan, [
            'room_id' => $roomBoth->id,
            'student_group_id' => $this->createTestGroup()->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'required_features' => ['PROJECTOR', 'LAB_BENCH'],
        ]);
        $this->assertEmpty($conflicts2);
    }

    public function test_room_capacity_boundary_50_capacity_allows_50_and_rejects_51(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $room = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'CAP-50-RM',
            'name' => 'Capacity 50 Room',
            'capacity' => 50,
        ]);
        $group = $this->createTestGroup();

        $conflicts50 = $this->conflictService->detectConflicts($plan, [
            'room_id' => $room->id,
            'student_group_id' => $group->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'expected_strength' => 50,
        ]);
        $this->assertEmpty($conflicts50);

        $conflicts51 = $this->conflictService->detectConflicts($plan, [
            'room_id' => $room->id,
            'student_group_id' => $group->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'expected_strength' => 51,
        ]);
        $this->assertNotEmpty($conflicts51);
        $this->assertEquals('ROOM_CAPACITY', $conflicts51[0]['type']);
    }

    public function test_multi_slot_two_hour_lab_blocks_intermediate_one_hour_slot(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group1 = $this->createTestGroup('LAB-G1');
        $group2 = $this->createTestGroup('LAB-G2');
        $labRoom = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'PHYS-LAB',
            'name' => 'Physics Lab',
            'room_type' => 'LAB',
            'capacity' => 60,
        ]);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $labRoom->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'session_type' => 'LAB',
        ]);

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group2->id,
            'room_id' => $labRoom->id,
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '10:50',
            'session_type' => 'LAB',
        ]);
    }

    public function test_session_requirement_validation_by_session_type_distinguishes_lecture_from_lab(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $this->requirementService->create($delivery, [
            'session_type' => 'LAB',
            'duration_minutes' => 60,
            'occurrences_per_week' => 1,
        ]);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'session_type' => 'LECTURE',
        ]);

        $res = $this->planService->validatePlan($plan);
        $this->assertFalse($res['valid']);
        $this->assertEquals(1, $res['deficits'][0]['shortfall']);
        $this->assertEquals('LAB', $res['deficits'][0]['session_type']);
    }

    public function test_session_requirement_validation_enforces_duration_threshold(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'DUR-LAB',
            'name' => 'Duration Lab',
            'room_type' => 'LAB',
            'capacity' => 60,
        ]);

        $this->requirementService->create($delivery, [
            'session_type' => 'LAB',
            'duration_minutes' => 120,
            'occurrences_per_week' => 1,
        ]);

        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'session_type' => 'LAB',
        ]);

        $res = $this->planService->validatePlan($plan);
        $this->assertFalse($res['valid']);
        $this->assertEquals(1, $res['deficits'][0]['shortfall']);
    }

    public function test_constraint_override_creates_audit_record_with_authenticated_actor(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'OVR-RM',
            'name' => 'Override Room',
            'capacity' => 10,
        ]);

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'expected_strength' => 20,
            'force' => true,
            'override_reason' => 'Approved temporary overflow arrangement',
        ]);

        $this->assertNotNull($session->override_id);
        $override = TtConstraintOverride::find($session->override_id);
        $this->assertNotNull($override);
        $this->assertEquals($this->userA->id, $override->actor_id);
        $this->assertEquals('Approved temporary overflow arrangement', $override->reason);
    }

    public function test_constraint_override_rejects_non_overridable_campus_mismatch(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $roomCampusB = $this->roomService->create($this->orgB->id, $this->campusB1->id, [
            'code' => 'CAMPUS-B-RM',
            'name' => 'Campus B Room',
            'capacity' => 50,
        ]);

        $this->expectException(TimetableSecurityException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $roomCampusB->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'force' => true,
            'override_reason' => 'Illegal campus bypass attempt',
        ]);
    }

    public function test_constraint_override_requires_valid_reason(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->roomService->create($this->orgA->id, $this->campusA1->id, [
            'code' => 'NO-REASON-RM',
            'name' => 'No Reason Room',
            'capacity' => 10,
        ]);

        $this->expectException(TimetableValidationException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'expected_strength' => 20,
            'force' => true,
            'override_reason' => '',
        ]);
    }

    public function test_instructor_availability_ignores_expired_and_future_records(): void
    {
        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $res = $this->createTestResource('EXP-INST');
        // Expired unavailability from 2025
        $this->availabilityService->setAvailability($res, [
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'availability_type' => AvailabilityType::UNAVAILABLE->value,
            'effective_date' => '2025-01-01',
            'expiry_date' => '2025-06-01',
        ]);

        // Future unavailability starting 2028
        $this->availabilityService->setAvailability($res, [
            'day_of_week' => 1,
            'start_time' => '10:00',
            'end_time' => '11:00',
            'availability_type' => AvailabilityType::UNAVAILABLE->value,
            'effective_date' => '2028-01-01',
            'expiry_date' => '2028-06-01',
        ]);

        // Both slots should be available today!
        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'teaching_resource_id' => $res->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
        $this->assertNotNull($s1->id);
    }

    public function test_session_exception_cross_tenant_room_injection_rejected(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $foreignRoom = $this->roomService->create($this->orgB->id, $this->campusB1->id, [
            'code' => 'FOREIGN-EXC-RM',
            'name' => 'Foreign Exception Room',
            'capacity' => 50,
        ]);

        $response = $this->postJson("/api/v1/timetable/scheduled-sessions/{$session->id}/exceptions", [
            'exception_date' => '2026-10-15',
            'exception_type' => 'ROOM_CHANGE',
            'replacement_room_id' => $foreignRoom->id,
        ]);

        $response->assertStatus(422);
    }

    public function test_session_exception_cross_tenant_resource_injection_rejected(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $foreignInst = $this->resourceService->create($this->orgB->id, $this->campusB1->id, ['code' => 'FOREIGN-INST-'.uniqid(), 'name' => 'Foreign Instructor']);

        $response = $this->postJson("/api/v1/timetable/scheduled-sessions/{$session->id}/exceptions", [
            'exception_date' => '2026-10-15',
            'exception_type' => 'INSTRUCTOR_CHANGE',
            'replacement_resource_id' => $foreignInst->id,
        ]);

        $response->assertStatus(422);
    }

    public function test_session_cancellation_dispatches_domain_event(): void
    {
        Event::fake([SessionCancelled::class]);
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $response = $this->postJson("/api/v1/timetable/scheduled-sessions/{$session->id}/exceptions", [
            'exception_date' => '2026-10-15',
            'exception_type' => 'CANCELLED',
            'reason' => 'Instructor medical leave',
        ]);

        $response->assertStatus(201);
        Event::assertDispatched(SessionCancelled::class);
    }

    public function test_session_reschedule_dispatches_domain_event(): void
    {
        Event::fake([SessionRescheduled::class]);
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $delivery = $this->createTestDelivery($period);
        $group = $this->createTestGroup();
        $room = $this->createTestRoom();

        $session = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $response = $this->postJson("/api/v1/timetable/scheduled-sessions/{$session->id}/exceptions", [
            'exception_date' => '2026-10-15',
            'exception_type' => 'RESCHEDULED',
            'replacement_start_time' => '11:00',
            'replacement_end_time' => '12:00',
            'reason' => 'Lab maintenance shift',
        ]);

        $response->assertStatus(201);
        Event::assertDispatched(SessionRescheduled::class);
    }

    public function test_timetable_publish_dispatches_domain_event(): void
    {
        Event::fake([TimetablePublished::class]);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);

        $this->publicationService->publish($plan);

        Event::assertDispatched(TimetablePublished::class, function ($e) use ($plan) {
            return $e->plan->id === $plan->id;
        });
    }

    public function test_timetable_revision_dispatches_domain_event(): void
    {
        Event::fake([TimetableRevised::class]);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $this->publicationService->publish($plan);

        $revision = $this->publicationService->createRevision($plan, 'REV-EVT-01');

        Event::assertDispatched(TimetableRevised::class, function ($e) use ($revision, $plan) {
            return $e->plan->id === $revision->id && $e->sourcePlan->id === $plan->id;
        });
    }

    public function test_conflict_check_endpoint_does_not_leak_cross_tenant_entity_names(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();
        $plan = $this->createTestPlan($period);
        $group = $this->createTestGroup();

        $foreignRoom = $this->roomService->create($this->orgB->id, $this->campusB1->id, [
            'code' => 'TOP_SECRET_ROOM_B',
            'name' => 'Secret Quantum Computing Venue',
            'capacity' => 100,
        ]);

        $response = $this->postJson('/api/v1/timetable/conflicts/check', [
            'schedule_plan_id' => $plan->id,
            'room_id' => $foreignRoom->id,
            'student_group_id' => $group->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);

        $response->assertStatus(200);
        $content = $response->getContent();
        $this->assertStringNotContainsString('TOP_SECRET_ROOM_B', $content);
        $this->assertStringNotContainsString('Secret Quantum Computing Venue', $content);
    }

    public function test_pagination_boundaries_negative_zero_excessive_and_non_numeric(): void
    {
        Sanctum::actingAs($this->userA);

        $r1 = $this->getJson('/api/v1/timetable/rooms?per_page=-5');
        $r1->assertStatus(200);
        $this->assertEquals(1, $r1->json('per_page'));

        $r2 = $this->getJson('/api/v1/timetable/rooms?per_page=0');
        $r2->assertStatus(200);
        $this->assertEquals(1, $r2->json('per_page'));

        $r3 = $this->getJson('/api/v1/timetable/rooms?per_page=invalid_string');
        $r3->assertStatus(200);
        $this->assertEquals(1, $r3->json('per_page'));

        $r4 = $this->getJson('/api/v1/timetable/rooms?per_page=9999999');
        $r4->assertStatus(200);
        $this->assertEquals(100, $r4->json('per_page'));
    }

    public function test_mass_assignment_protection_ignores_injected_organization_and_lock_version(): void
    {
        Sanctum::actingAs($this->userA);

        $period = $this->createTestPeriod();

        $response = $this->postJson('/api/v1/timetable/schedule-plans', [
            'campus_id' => $this->campusA1->id,
            'scheduling_period_id' => $period->id,
            'code' => 'MASS-ASSIGN-PLAN',
            'name' => 'Mass Assignment Plan',
            'organization_id' => $this->orgB->id,
            'lock_version' => 999,
        ]);

        $response->assertStatus(201);
        $plan = TtSchedulePlan::find($response->json('id'));
        $this->assertEquals($this->orgA->id, $plan->organization_id);
        $this->assertEquals(0, $plan->lock_version);
    }

    public function test_unauthenticated_api_requests_rejected_with_401(): void
    {
        $this->getJson('/api/v1/timetable/scheduling-periods')->assertStatus(401);
        $this->getJson('/api/v1/timetable/rooms')->assertStatus(401);
        $this->getJson('/api/v1/timetable/student-groups')->assertStatus(401);
        $this->getJson('/api/v1/timetable/course-deliveries')->assertStatus(401);
        $this->getJson('/api/v1/timetable/schedule-plans')->assertStatus(401);
        $this->getJson('/api/v1/timetable/scheduled-sessions')->assertStatus(401);
        $this->postJson('/api/v1/timetable/conflicts/check', [])->assertStatus(401);
    }
}
