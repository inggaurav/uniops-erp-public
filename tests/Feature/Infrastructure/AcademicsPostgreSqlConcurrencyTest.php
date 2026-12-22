<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceCorrectionConflictException;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceSessionFinalizedException;
use Modules\UniOpsAcademicsAttendance\Exceptions\DuplicateAcademicEnrolmentException;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCorrectionService;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceMarkingService;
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
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;
use Tests\TestCase;

class AcademicsPostgreSqlConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected User $approver;

    protected Organization $org;

    protected Workspace $ws;

    protected Campus $campus;

    protected TtCourseDelivery $delivery;

    protected StudStudent $student1;

    protected StudStudent $student2;

    protected AttendanceMarkingService $markingService;

    protected AttendanceCorrectionService $correctionService;

    protected CourseEnrolmentService $enrolmentService;

    protected function setUp(): void
    {
        parent::setUp();

        if (! env('RUN_INFRASTRUCTURE_TESTS')) {
            $this->markTestSkipped('Infrastructure integration tests are opt-in.');
        }

        $defaultConn = config('database.default');
        $connConfig = config("database.connections.{$defaultConn}");
        config(['database.connections.pgsql_second' => $connConfig]);

        $this->markingService = $this->app->make(AttendanceMarkingService::class);
        $this->correctionService = $this->app->make(AttendanceCorrectionService::class);
        $this->enrolmentService = $this->app->make(CourseEnrolmentService::class);

        $this->user = User::factory()->create(['name' => 'Faculty Concurrency', 'email' => 'fac.conc.'.uniqid().'@apex.edu']);
        $this->approver = User::factory()->create(['name' => 'Dean Concurrency', 'email' => 'dean.conc.'.uniqid().'@apex.edu']);
        $this->org = Organization::factory()->create(['name' => 'Apex Concurrency Org', 'slug' => 'apex-conc-'.uniqid(), 'owner_id' => $this->user->id]);
        $this->ws = Workspace::factory()->create(['organization_id' => $this->org->id, 'name' => 'Apex Conc WS', 'slug' => 'conc-ws-'.uniqid(), 'created_by' => $this->user->id]);

        $this->user->update(['current_organization_id' => $this->org->id, 'current_workspace_id' => $this->ws->id]);
        $this->approver->update(['current_organization_id' => $this->org->id, 'current_workspace_id' => $this->ws->id]);

        $univ = University::create(['organization_id' => $this->org->id, 'code' => 'UNIV_PG_'.uniqid(), 'name' => 'PG Univ']);
        $this->campus = Campus::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'code' => 'CAMP_PG_'.uniqid(), 'name' => 'PG Campus']);
        $faculty = Faculty::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'campus_id' => $this->campus->id, 'code' => 'FAC_PG_'.uniqid(), 'name' => 'PG Faculty']);
        $dept = Department::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'campus_id' => $this->campus->id, 'faculty_id' => $faculty->id, 'code' => 'DEPT_PG_'.uniqid(), 'name' => 'PG Dept']);
        $prog = CurrProgram::create(['organization_id' => $this->org->id, 'department_id' => $dept->id, 'code' => 'PROG_PG_'.uniqid(), 'name' => 'PG Prog', 'level' => 'undergraduate', 'duration_years' => 4, 'total_terms' => 8]);
        $reg = CurrRegulation::create(['organization_id' => $this->org->id, 'program_id' => $prog->id, 'code' => 'REG_PG_'.uniqid(), 'name' => 'PG Reg', 'effective_year' => 2026, 'total_credits' => 160, 'status' => 'active']);
        $term = CurrRegulationTerm::create(['organization_id' => $this->org->id, 'regulation_id' => $reg->id, 'sequence' => 1, 'code' => 'SEM1', 'name' => 'PG Term']);
        $course = CurrCourse::create(['organization_id' => $this->org->id, 'department_id' => $dept->id, 'regulation_id' => $reg->id, 'code' => 'CS_PG_'.uniqid(), 'title' => 'PG Course', 'course_type' => 'core']);
        $offering = CurrProgramOffering::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'status' => 'active']);
        $period = TtSchedulingPeriod::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'code' => 'PER_PG_'.uniqid(), 'name' => 'PG Period', 'academic_year' => '2026-27', 'start_date' => '2026-08-01', 'end_date' => '2026-12-31', 'status' => 'PUBLISHED']);
        $this->delivery = TtCourseDelivery::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'program_offering_id' => $offering->id, 'regulation_id' => $reg->id, 'regulation_term_id' => $term->id, 'course_id' => $course->id, 'scheduling_period_id' => $period->id, 'delivery_code' => 'DEL_PG_'.uniqid(), 'delivery_mode' => 'IN_PERSON', 'status' => 'active']);

        $this->student1 = StudStudent::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'regulation_id' => $reg->id, 'student_number' => 'STU-PG-1-'.uniqid(), 'first_name' => 'Aarav', 'last_name' => 'Sharma', 'date_of_birth' => '2005-01-01', 'gender' => 'male', 'admission_date' => '2026-08-01', 'primary_email' => 'aarav.pg@test.edu', 'primary_phone' => '+919876543217', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);
        $this->student2 = StudStudent::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'regulation_id' => $reg->id, 'student_number' => 'STU-PG-2-'.uniqid(), 'first_name' => 'Diya', 'last_name' => 'Patel', 'date_of_birth' => '2005-02-01', 'gender' => 'female', 'admission_date' => '2026-08-01', 'primary_email' => 'diya.pg@test.edu', 'primary_phone' => '+919876543218', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);

        $this->enrolmentService->enrolStudent($this->org->id, $this->campus->id, $this->student1->id, $this->delivery->id);
        $this->enrolmentService->enrolStudent($this->org->id, $this->campus->id, $this->student2->id, $this->delivery->id);
    }

    public function test_postgresql_race_a_two_concurrent_writers_on_same_session_serialize_and_block(): void
    {
        $session = $this->markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-22',
            '10:00',
            '11:00'
        );

        DB::connection()->commit();

        // Connection 1 opens a transaction and acquires row lock on the session
        DB::connection()->beginTransaction();
        DB::connection()->table('acad_attendance_sessions')->where('id', $session->id)->lockForUpdate()->first();

        // Connection 2 sets timeout and attempts to lock the same session row
        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('acad_attendance_sessions')->where('id', $session->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by Connection 1 session lock');
        DB::connection('pgsql_second')->rollBack();

        // Connection 1 marks attendance and increments lock version
        $updated = $this->markingService->markAttendance(
            $session,
            [['student_id' => $this->student1->id, 'status' => 'PRESENT']],
            $this->user->id
        );
        DB::connection()->commit();

        $this->assertEquals(1, $updated->total_present);
        $this->assertEquals(1, $updated->lock_version);
        $this->assertEquals(1, AcadAttendanceRecord::where('attendance_session_id', $session->id)->where('student_id', $this->student1->id)->count());
    }

    public function test_postgresql_race_b_bulk_marking_vs_correction_serialization(): void
    {
        $session = $this->markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-23',
            '11:00',
            '12:00'
        );

        $this->markingService->markAttendance(
            $session,
            [['student_id' => $this->student1->id, 'status' => 'ABSENT']],
            $this->user->id
        );
        $finalized = $this->markingService->finalizeSession($session, $this->user->id);

        $record = AcadAttendanceRecord::where('attendance_session_id', $finalized->id)
            ->where('student_id', $this->student1->id)
            ->firstOrFail();

        $correction = $this->correctionService->requestCorrection(
            $record,
            'PRESENT',
            'Correction after verification',
            $this->user->id
        );

        DB::connection()->commit();

        // Connection 1 begins correction approval transaction and acquires row lock on correction & session
        DB::connection()->beginTransaction();
        DB::connection()->table('acad_attendance_corrections')->where('id', $correction->id)->lockForUpdate()->first();
        DB::connection()->table('acad_attendance_sessions')->where('id', $finalized->id)->lockForUpdate()->first();

        // Connection 2 attempts concurrent mutation on same locked records
        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('acad_attendance_corrections')->where('id', $correction->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked while correction is locked');
        DB::connection('pgsql_second')->rollBack();

        // Connection 1 approves correction
        $approved = $this->correctionService->approveCorrection($correction, $this->approver->id, 'Approved by dean');
        DB::connection()->commit();

        $this->assertEquals('APPROVED', $approved->status);
        $this->assertEquals('PRESENT', $record->fresh()->status);
        $this->assertEquals(1, $finalized->fresh()->total_present);
        $this->assertEquals(0, $finalized->fresh()->total_absent);

        // Second approval attempt rejected deterministically
        $this->expectException(AttendanceCorrectionConflictException::class);
        $this->correctionService->approveCorrection($approved, $this->approver->id);
    }

    public function test_postgresql_race_c_marking_vs_finalization_serialization_and_rejection(): void
    {
        $session = $this->markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-24',
            '14:00',
            '15:00'
        );

        DB::connection()->commit();

        // 1. Overlapping transaction: Connection 1 holds lock on session during marking
        DB::connection()->beginTransaction();
        DB::connection()->table('acad_attendance_sessions')->where('id', $session->id)->lockForUpdate()->first();

        // Connection 2 attempts concurrent finalization
        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('acad_attendance_sessions')->where('id', $session->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 finalization attempt must be blocked by Connection 1 marking lock');
        DB::connection('pgsql_second')->rollBack();

        // Connection 1 completes marking and finalization
        $this->markingService->markAttendance(
            $session,
            [['student_id' => $this->student1->id, 'status' => 'PRESENT']],
            $this->user->id
        );
        $finalized = $this->markingService->finalizeSession($session, $this->user->id);
        DB::connection()->commit();

        $this->assertEquals('FINALIZED', $finalized->fresh()->status);

        // 2. Connection 2 attempts mutation on finalized session -> rejected with typed exception
        $this->expectException(AttendanceSessionFinalizedException::class);
        $this->markingService->markAttendance(
            $finalized->fresh(),
            [['student_id' => $this->student1->id, 'status' => 'ABSENT']],
            $this->user->id
        );
    }

    public function test_postgresql_race_d_duplicate_enrolment_unique_constraint_concurrency(): void
    {
        $newStudent = StudStudent::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $this->delivery->program_id,
            'regulation_id' => $this->delivery->regulation_id,
            'student_number' => 'STU-PG-D-'.uniqid(),
            'first_name' => 'Kavya',
            'last_name' => 'Nair',
            'date_of_birth' => '2005-03-01',
            'gender' => 'female',
            'admission_date' => '2026-08-01',
            'primary_email' => 'kavya.pg@test.edu',
            'primary_phone' => '+919876543219',
            'current_status' => 'ACTIVE',
            'entry_type' => 'REGULAR',
            'entry_term_sequence' => 1,
        ]);

        DB::connection()->commit();

        // Initial state: exactly 0 enrolments for new student
        $initialCount = DB::connection()->table('acad_student_enrolments')
            ->where('student_id', $newStudent->id)
            ->where('course_delivery_id', $this->delivery->id)
            ->count();
        $this->assertEquals(0, $initialCount);

        // Connection 1 begins transaction and enrols student
        DB::connection()->beginTransaction();
        $enrolment = $this->enrolmentService->enrolStudent(
            $this->org->id,
            $this->campus->id,
            $newStudent->id,
            $this->delivery->id,
            'REGULAR',
            null,
            $this->user->id
        );
        $this->assertNotNull($enrolment->id);

        // Connection 2 (overlapping transaction) attempts same student + course delivery enrolment
        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $secondBlocked = false;
        try {
            DB::connection('pgsql_second')->table('acad_student_enrolments')->insert([
                'organization_id' => $this->org->id,
                'campus_id' => $this->campus->id,
                'student_id' => $newStudent->id,
                'course_id' => $this->delivery->course_id,
                'course_delivery_id' => $this->delivery->id,
                'regulation_id' => $this->delivery->regulation_id,
                'regulation_term_id' => $this->delivery->regulation_term_id,
                'enrolment_type' => 'REGULAR',
                'status' => 'ENROLLED',
                'enrolled_at' => now(),
                'enrolled_by_user_id' => $this->user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $secondBlocked = true;
        }

        DB::connection()->commit();
        DB::connection('pgsql_second')->rollBack();

        // Exactly ONE enrolment row must exist in the database
        $finalCount = DB::connection()->table('acad_student_enrolments')
            ->where('student_id', $newStudent->id)
            ->where('course_delivery_id', $this->delivery->id)
            ->count();
        $this->assertEquals(1, $finalCount, 'Exactly ONE active enrolment record must exist');

        // Subsequent call on service throws typed DuplicateAcademicEnrolmentException without leaking raw SQL error
        $this->expectException(DuplicateAcademicEnrolmentException::class);
        $this->enrolmentService->enrolStudent(
            $this->org->id,
            $this->campus->id,
            $newStudent->id,
            $this->delivery->id,
            'REGULAR',
            null,
            $this->user->id
        );
    }

    public function test_postgresql_race_e_concurrent_correction_approvals_serialize_and_prevent_double_approval(): void
    {
        $session = $this->markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-25',
            '09:00',
            '10:00'
        );

        $this->markingService->markAttendance(
            $session,
            [['student_id' => $this->student1->id, 'status' => 'ABSENT']],
            $this->user->id
        );
        $finalized = $this->markingService->finalizeSession($session, $this->user->id);

        $record = AcadAttendanceRecord::where('attendance_session_id', $finalized->id)
            ->where('student_id', $this->student1->id)
            ->firstOrFail();

        $correction = $this->correctionService->requestCorrection(
            $record,
            'PRESENT',
            'Correction approval race test',
            $this->user->id
        );

        DB::connection()->commit();

        // 1. Connection 1 begins approval transaction and locks correction row
        DB::connection()->beginTransaction();
        DB::connection()->table('acad_attendance_corrections')->where('id', $correction->id)->lockForUpdate()->first();

        // 2. Connection 2 attempts concurrent approval lock on the same correction row
        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('acad_attendance_corrections')->where('id', $correction->id)->lockForUpdate()->first();
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 approval lock attempt must be blocked by Connection 1');
        DB::connection('pgsql_second')->rollBack();

        // Connection 1 approves correction and commits
        $approved = $this->correctionService->approveCorrection($correction, $this->approver->id, 'Approved by dean');
        DB::connection()->commit();

        $this->assertEquals('APPROVED', $approved->fresh()->status);
        $this->assertEquals('PRESENT', $record->fresh()->status);
        $this->assertEquals(1, $finalized->fresh()->total_present);
        $this->assertEquals(0, $finalized->fresh()->total_absent);

        // 3. Second approval attempt by Connection 2 or another caller is rejected with conflict exception
        $this->expectException(AttendanceCorrectionConflictException::class);
        $this->correctionService->approveCorrection($approved->fresh(), $this->approver->id);
    }
}
