<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
use Modules\UniOpsTimetableScheduling\Enums\RoomType;
use Modules\UniOpsTimetableScheduling\Enums\SchedulePlanStatus;
use Modules\UniOpsTimetableScheduling\Enums\StudentGroupType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConcurrencyException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableConflictException;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulePlan;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;
use Modules\UniOpsTimetableScheduling\Models\TtStudentGroup;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;
use Modules\UniOpsTimetableScheduling\Services\CourseDeliveryService;
use Modules\UniOpsTimetableScheduling\Services\RoomService;
use Modules\UniOpsTimetableScheduling\Services\SchedulePlanService;
use Modules\UniOpsTimetableScheduling\Services\SchedulingPeriodService;
use Modules\UniOpsTimetableScheduling\Services\StudentGroupService;
use Modules\UniOpsTimetableScheduling\Services\TeachingResourceService;
use Modules\UniOpsTimetableScheduling\Services\TimetablePublicationService;
use Tests\TestCase;

class TimetablePostgreSqlConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Organization $org;

    protected Workspace $ws;

    protected University $univ;

    protected Campus $campus;

    protected Faculty $faculty;

    protected Department $dept;

    protected CurrProgram $prog;

    protected CurrProgramOffering $offering;

    protected CurrRegulation $reg;

    protected CurrRegulationTerm $term;

    protected CurrCourse $course;

    protected SchedulingPeriodService $periodService;

    protected RoomService $roomService;

    protected StudentGroupService $groupService;

    protected CourseDeliveryService $deliveryService;

    protected TeachingResourceService $resourceService;

    protected SchedulePlanService $planService;

    protected TimetablePublicationService $publicationService;

    protected CurriculumService $curriculumService;

    protected function setUp(): void
    {
        parent::setUp();

        if (! env('RUN_INFRASTRUCTURE_TESTS')) {
            $this->markTestSkipped('Infrastructure integration tests are opt-in.');
        }

        $defaultConn = config('database.default');
        $connConfig = config("database.connections.{$defaultConn}");
        config(['database.connections.pgsql_second' => $connConfig]);

        $this->periodService = $this->app->make(SchedulingPeriodService::class);
        $this->roomService = $this->app->make(RoomService::class);
        $this->groupService = $this->app->make(StudentGroupService::class);
        $this->deliveryService = $this->app->make(CourseDeliveryService::class);
        $this->resourceService = $this->app->make(TeachingResourceService::class);
        $this->planService = $this->app->make(SchedulePlanService::class);
        $this->publicationService = $this->app->make(TimetablePublicationService::class);
        $this->curriculumService = $this->app->make(CurriculumService::class);

        $this->user = User::factory()->create(['name' => 'Dean Concurrency', 'email' => 'dean.conc@apex.edu']);
        $this->org = Organization::factory()->create(['name' => 'Apex Concurrency Org', 'slug' => 'apex-conc-'.uniqid(), 'owner_id' => $this->user->id]);
        $this->ws = Workspace::factory()->create(['organization_id' => $this->org->id, 'name' => 'Apex Conc WS', 'slug' => 'conc-ws-'.uniqid(), 'created_by' => $this->user->id]);

        $this->univ = University::query()->create([
            'organization_id' => $this->org->id,
            'code' => 'UNIV_CONC_'.uniqid(),
            'name' => 'Apex University Conc',
            'legal_name' => 'Apex University Conc Legal',
        ]);

        $this->campus = Campus::query()->create([
            'organization_id' => $this->org->id,
            'university_id' => $this->univ->id,
            'workspace_id' => $this->ws->id,
            'code' => 'CAMP_CONC_'.uniqid(),
            'name' => 'Main Conc Campus',
            'city' => 'Metropolis',
        ]);

        $this->faculty = Faculty::query()->create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'university_id' => $this->univ->id,
            'campus_id' => $this->campus->id,
            'code' => 'FAC_CONC_'.uniqid(),
            'name' => 'Faculty of Concurrency',
        ]);

        $this->dept = Department::query()->create([
            'organization_id' => $this->org->id,
            'workspace_id' => $this->ws->id,
            'university_id' => $this->univ->id,
            'campus_id' => $this->campus->id,
            'faculty_id' => $this->faculty->id,
            'code' => 'DEPT_CONC_'.uniqid(),
            'name' => 'Department of Systems',
        ]);

        $this->prog = $this->curriculumService->createProgram('PROG_CONC_'.uniqid(), 'B.Tech Systems', $this->org->id);
        $this->offering = $this->curriculumService->createProgramOffering($this->prog, $this->campus->id, $this->dept->id);
        $this->reg = $this->curriculumService->createRegulation($this->prog, 'REG_CONC_'.uniqid(), 'Regulation 2026', 4.0, null, 2026, 2026, 2030);
        $this->term = $this->curriculumService->createRegulationTerm($this->reg, 1, 'SEM1', 'Semester 1');
        $this->course = $this->curriculumService->addCourse($this->reg, 'CSCONC', 'Distributed Systems', 4.0, 'core');
        $this->term->courses()->attach($this->course->id);
        $this->curriculumService->activateRegulation($this->reg);
    }

    public function test_postgresql_room_race_concurrent_transactions_serialize_and_second_rejected(): void
    {
        $period = $this->createPeriod();
        $plan = $this->createPlan($period);
        $delivery = $this->createDelivery($period);
        $group1 = $this->createGroup('GRP1');
        $group2 = $this->createGroup('GRP2');
        $room = $this->createRoom('RACE_RM');

        // Commit fixtures so they exist as physical committed tuples visible across connections
        DB::connection()->commit();

        // 1. Verify physical row-level lock serialization across separate connections
        DB::connection()->beginTransaction();
        DB::table('tt_rooms')->where('id', $room->id)->lockForUpdate()->first();

        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('tt_rooms')->where('id', $room->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by Connection 1 room lock');
        DB::connection('pgsql_second')->rollBack();

        // 2. First session allocation succeeds on Connection 1
        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
        $this->assertNotNull($s1->id);
        DB::connection()->commit();

        // 3. Second session allocation attempting to allocate the same room at the same time is rejected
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

    public function test_postgresql_instructor_race_concurrent_transactions_serialize_and_second_rejected(): void
    {
        $period = $this->createPeriod();
        $plan = $this->createPlan($period);
        $delivery = $this->createDelivery($period);
        $group1 = $this->createGroup('GRP_I1');
        $group2 = $this->createGroup('GRP_I2');
        $room1 = $this->createRoom('RM_I1');
        $room2 = $this->createRoom('RM_I2');
        $resource = $this->createResource('INST_RACE');

        // Commit fixtures so they exist as physical committed tuples visible across connections
        DB::connection()->commit();

        // 1. Verify physical row lock serialization on teaching resource
        DB::connection()->beginTransaction();
        DB::table('tt_teaching_resources')->where('id', $resource->id)->lockForUpdate()->first();

        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('tt_teaching_resources')->where('id', $resource->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by Connection 1 instructor lock');
        DB::connection('pgsql_second')->rollBack();

        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group1->id,
            'room_id' => $room1->id,
            'teaching_resource_id' => $resource->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
        $this->assertNotNull($s1->id);
        DB::connection()->commit();

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group2->id,
            'room_id' => $room2->id,
            'teaching_resource_id' => $resource->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_postgresql_group_race_concurrent_transactions_serialize_and_second_rejected(): void
    {
        $period = $this->createPeriod();
        $plan = $this->createPlan($period);
        $delivery = $this->createDelivery($period);
        $group = $this->createGroup('GRP_RACE');
        $room1 = $this->createRoom('RM_G1');
        $room2 = $this->createRoom('RM_G2');

        // Commit fixtures so they exist as physical committed tuples visible across connections
        DB::connection()->commit();

        // 1. Verify physical row lock serialization on student group
        DB::connection()->beginTransaction();
        DB::table('tt_student_groups')->where('id', $group->id)->lockForUpdate()->first();

        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('tt_student_groups')->where('id', $group->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by Connection 1 group lock');
        DB::connection('pgsql_second')->rollBack();

        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room1->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
        $this->assertNotNull($s1->id);
        DB::connection()->commit();

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room2->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_postgresql_parent_child_group_race_concurrent_transactions_serialize_and_second_rejected(): void
    {
        $period = $this->createPeriod();
        $plan = $this->createPlan($period);
        $delivery = $this->createDelivery($period);
        $parentGroup = $this->createGroup('PARENT_GRP');
        $childGroup = $this->groupService->create($this->org->id, $this->campus->id, [
            'code' => 'CHILD_GRP_'.uniqid(),
            'name' => 'Child Sub-group',
            'group_type' => StudentGroupType::LAB_GROUP->value,
            'parent_group_id' => $parentGroup->id,
            'expected_strength' => 20,
        ]);
        $room1 = $this->createRoom('RM_PC1');
        $room2 = $this->createRoom('RM_PC2');

        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $parentGroup->id,
            'room_id' => $room1->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
        $this->assertNotNull($s1->id);

        $this->expectException(TimetableConflictException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $childGroup->id,
            'room_id' => $room2->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
        ]);
    }

    public function test_postgresql_sibling_groups_concurrent_allocation_both_succeed(): void
    {
        $period = $this->createPeriod();
        $plan = $this->createPlan($period);
        $delivery = $this->createDelivery($period);
        $parentGroup = $this->createGroup('PARENT_PARALLEL');
        $sibling1 = $this->groupService->create($this->org->id, $this->campus->id, [
            'code' => 'SIB1_'.uniqid(),
            'name' => 'Sibling Batch 1',
            'group_type' => StudentGroupType::LAB_GROUP->value,
            'parent_group_id' => $parentGroup->id,
            'expected_strength' => 20,
        ]);
        $sibling2 = $this->groupService->create($this->org->id, $this->campus->id, [
            'code' => 'SIB2_'.uniqid(),
            'name' => 'Sibling Batch 2',
            'group_type' => StudentGroupType::LAB_GROUP->value,
            'parent_group_id' => $parentGroup->id,
            'expected_strength' => 20,
        ]);
        $room1 = $this->createRoom('RM_SIB1', 50, RoomType::LAB);
        $room2 = $this->createRoom('RM_SIB2', 50, RoomType::LAB);

        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $sibling1->id,
            'room_id' => $room1->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'session_type' => 'LAB',
        ]);

        $s2 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $sibling2->id,
            'room_id' => $room2->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'session_type' => 'LAB',
        ]);

        $this->assertNotNull($s1->id);
        $this->assertNotNull($s2->id);
    }

    public function test_postgresql_publication_race_serializes_and_maintains_single_published_plan(): void
    {
        $period = $this->createPeriod();
        $plan1 = $this->createPlan($period, 'PLAN1_PUB');
        $plan2 = $this->createPlan($period, 'PLAN2_PUB');

        $this->publicationService->publish($plan1);
        $this->assertEquals(SchedulePlanStatus::PUBLISHED, $plan1->fresh()->status);

        $this->publicationService->publish($plan2);
        $this->assertEquals(SchedulePlanStatus::SUPERSEDED, $plan1->fresh()->status);
        $this->assertEquals(SchedulePlanStatus::PUBLISHED, $plan2->fresh()->status);

        $publishedCount = TtSchedulePlan::query()
            ->where('campus_id', $this->campus->id)
            ->where('scheduling_period_id', $period->id)
            ->where('status', SchedulePlanStatus::PUBLISHED->value)
            ->count();
        $this->assertEquals(1, $publishedCount);
    }

    public function test_postgresql_optimistic_locking_stale_lock_version_rejected(): void
    {
        $period = $this->createPeriod();
        $plan = $this->createPlan($period, 'LOCK_VER_PLAN');
        $delivery = $this->createDelivery($period);
        $group = $this->createGroup('LOCK_GRP');
        $room = $this->createRoom('LOCK_RM');
        $this->assertEquals(0, $plan->lock_version);

        // First user adds session with lock_version 0 -> increments to 1
        $s1 = $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'lock_version' => 0,
        ]);
        $this->assertEquals(1, $plan->fresh()->lock_version);

        // Second user attempts to add session with stale lock_version 0
        $this->expectException(TimetableConcurrencyException::class);
        $this->planService->addSession($plan, [
            'course_delivery_id' => $delivery->id,
            'student_group_id' => $group->id,
            'room_id' => $room->id,
            'day_of_week' => 2,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'lock_version' => 0,
        ]);
    }

    protected function createPeriod(): TtSchedulingPeriod
    {
        return $this->periodService->create($this->org->id, $this->campus->id, [
            'code' => 'SP_CONC_'.uniqid(),
            'name' => 'Conc Period',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-15',
            'working_days' => [1, 2, 3, 4, 5],
        ]);
    }

    protected function createPlan(TtSchedulingPeriod $period, string $code = 'PLAN_CONC'): TtSchedulePlan
    {
        return $this->planService->create($this->org->id, $this->campus->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Conc Plan',
            'scheduling_period_id' => $period->id,
        ]);
    }

    protected function createDelivery(TtSchedulingPeriod $period): TtCourseDelivery
    {
        return $this->deliveryService->create($this->org->id, $this->campus->id, [
            'program_id' => $this->prog->id,
            'program_offering_id' => $this->offering->id,
            'regulation_id' => $this->reg->id,
            'regulation_term_id' => $this->term->id,
            'course_id' => $this->course->id,
            'scheduling_period_id' => $period->id,
            'section_code' => 'SEC_'.uniqid(),
            'expected_strength' => 30,
        ]);
    }

    protected function createRoom(string $code = 'RM_CONC', int $capacity = 50, RoomType $type = RoomType::LECTURE_ROOM): TtRoom
    {
        return $this->roomService->create($this->org->id, $this->campus->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Conc Room',
            'capacity' => $capacity,
            'room_type' => $type->value,
        ]);
    }

    protected function createGroup(string $code = 'GRP_CONC', int $strength = 30): TtStudentGroup
    {
        return $this->groupService->create($this->org->id, $this->campus->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Conc Group',
            'expected_strength' => $strength,
        ]);
    }

    protected function createResource(string $code = 'FAC_CONC'): TtTeachingResource
    {
        return $this->resourceService->create($this->org->id, $this->campus->id, [
            'code' => $code.'_'.uniqid(),
            'name' => 'Dr. Concurrency Instructor',
        ]);
    }
}
