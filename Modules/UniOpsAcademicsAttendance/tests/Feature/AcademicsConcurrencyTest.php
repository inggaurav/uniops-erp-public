<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceCorrectionConflictException;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceSessionFinalizedException;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceValidationException;
use Modules\UniOpsAcademicsAttendance\Exceptions\DuplicateAcademicEnrolmentException;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;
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

class AcademicsConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected Campus $campus;

    protected User $user;

    protected TtCourseDelivery $delivery;

    protected StudStudent $student;

    protected AcadAttendanceSession $session;

    protected function setUp(): void
    {
        parent::setUp();
        (new DatabaseSeeder)->run();

        $this->user = User::factory()->create([
            'email' => 'concurrency.tester@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
        ]);

        $this->org = Organization::factory()->create([
            'name' => 'Concurrency Univ',
            'slug' => 'conc-univ-'.uniqid(),
            'owner_id' => $this->user->id,
            'is_active' => true,
        ]);

        $univ = University::create(['organization_id' => $this->org->id, 'code' => 'CU', 'name' => 'CU']);
        $this->campus = Campus::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'code' => 'CC', 'name' => 'CC']);
        $faculty = Faculty::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'campus_id' => $this->campus->id, 'code' => 'CF', 'name' => 'CF']);
        $dept = Department::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'campus_id' => $this->campus->id, 'faculty_id' => $faculty->id, 'code' => 'CD', 'name' => 'CD']);
        $prog = CurrProgram::create(['organization_id' => $this->org->id, 'department_id' => $dept->id, 'code' => 'CP', 'name' => 'CP', 'level' => 'undergraduate', 'duration_years' => 4, 'total_terms' => 8]);
        $reg = CurrRegulation::create(['organization_id' => $this->org->id, 'program_id' => $prog->id, 'code' => 'CR', 'name' => 'CR', 'effective_year' => 2026, 'total_credits' => 160]);
        $term = CurrRegulationTerm::create([
            'organization_id' => $this->org->id,
            'regulation_id' => $reg->id,
            'sequence' => 1,
            'name' => 'CT',
            'code' => 'SEM1',
        ]);
        $course = CurrCourse::create(['organization_id' => $this->org->id, 'department_id' => $dept->id, 'regulation_id' => $reg->id, 'code' => 'CC101', 'title' => 'CC101', 'course_type' => 'core']);
        $offering = CurrProgramOffering::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'status' => 'active']);
        $period = TtSchedulingPeriod::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'code' => 'CP1', 'name' => 'CP1', 'academic_year' => '2026-27', 'start_date' => '2026-08-01', 'end_date' => '2026-12-31', 'status' => 'PUBLISHED']);
        $this->delivery = TtCourseDelivery::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'program_offering_id' => $offering->id, 'regulation_id' => $reg->id, 'regulation_term_id' => $term->id, 'course_id' => $course->id, 'scheduling_period_id' => $period->id, 'delivery_code' => 'CDEL1', 'delivery_mode' => 'IN_PERSON', 'status' => 'active']);
        $this->student = StudStudent::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'regulation_id' => $reg->id, 'student_number' => 'STU-CONC-1', 'first_name' => 'John', 'last_name' => 'Doe', 'date_of_birth' => '2005-01-01', 'gender' => 'male', 'admission_date' => '2026-08-01', 'primary_email' => 'john@test.edu', 'primary_phone' => '+919876543213', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);

        app(CourseEnrolmentService::class)->enrolStudent($this->org->id, $this->campus->id, $this->student->id, $this->delivery->id);

        $this->session = app(AttendanceMarkingService::class)->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-18',
            '10:00',
            '11:00'
        );
    }

    public function test_double_finalization_is_atomic_and_second_call_rejected(): void
    {
        $markingService = app(AttendanceMarkingService::class);

        $markingService->markAttendance(
            $this->session,
            [['student_id' => $this->student->id, 'status' => 'PRESENT']],
            $this->user->id
        );

        // First finalization succeeds
        $first = $markingService->finalizeSession($this->session, $this->user->id);
        $this->assertEquals('FINALIZED', $first->status);

        // Second finalization throws AttendanceSessionFinalizedException
        $this->expectException(AttendanceSessionFinalizedException::class);
        $this->expectExceptionMessage('Attendance session is already finalized.');

        $markingService->finalizeSession($this->session, $this->user->id);
    }

    public function test_marking_vs_finalization_race_rejects_mutation_after_finalized(): void
    {
        $markingService = app(AttendanceMarkingService::class);

        $markingService->markAttendance(
            $this->session,
            [['student_id' => $this->student->id, 'status' => 'PRESENT']],
            $this->user->id
        );

        $finalized = $markingService->finalizeSession($this->session, $this->user->id);
        $this->assertEquals('FINALIZED', $finalized->status);

        $this->expectException(AttendanceSessionFinalizedException::class);
        $markingService->markAttendance(
            $finalized,
            [['student_id' => $this->student->id, 'status' => 'ABSENT']],
            $this->user->id
        );
    }

    public function test_duplicate_enrolment_race_caught_by_guard(): void
    {
        $enrolService = app(CourseEnrolmentService::class);

        // Student is already enrolled from setUp
        $this->expectException(DuplicateAcademicEnrolmentException::class);
        $enrolService->enrolStudent(
            $this->org->id,
            $this->campus->id,
            $this->student->id,
            $this->delivery->id
        );
    }

    public function test_bulk_marking_atomicity_rolls_back_entire_batch_on_invalid_student(): void
    {
        $markingService = app(AttendanceMarkingService::class);
        $foreignStudentId = 999999;

        $this->expectException(AttendanceValidationException::class);

        try {
            $markingService->markAttendance(
                $this->session,
                [
                    ['student_id' => $this->student->id, 'status' => 'PRESENT'],
                    ['student_id' => $foreignStudentId, 'status' => 'PRESENT'],
                ],
                $this->user->id
            );
        } finally {
            // Assert that NO partial record was created for student 1
            $this->assertEquals(0, AcadAttendanceRecord::where('attendance_session_id', $this->session->id)->count());
        }
    }

    public function test_maker_checker_invariant_prevents_self_approval_and_rejection(): void
    {
        $markingService = app(AttendanceMarkingService::class);
        $markingService->markAttendance(
            $this->session,
            [['student_id' => $this->student->id, 'status' => 'ABSENT']],
            $this->user->id
        );
        $finalized = $markingService->finalizeSession($this->session, $this->user->id);

        $record = AcadAttendanceRecord::where('attendance_session_id', $finalized->id)->firstOrFail();
        $correctionService = app(AttendanceCorrectionService::class);

        $correction = $correctionService->requestCorrection(
            $record,
            'PRESENT',
            'Mistake in roll call sheet',
            $this->user->id
        );

        // Requester attempting to approve own correction throws AttendanceCorrectionConflictException
        $this->expectException(AttendanceCorrectionConflictException::class);
        $this->expectExceptionMessage('Maker-checker violation');
        $correctionService->approveCorrection($correction, $this->user->id);
    }

    public function test_concurrent_correction_conflict_prevents_duplicate_pending_requests(): void
    {
        $markingService = app(AttendanceMarkingService::class);
        $markingService->markAttendance(
            $this->session,
            [['student_id' => $this->student->id, 'status' => 'ABSENT']],
            $this->user->id
        );
        $finalized = $markingService->finalizeSession($this->session, $this->user->id);

        $record = AcadAttendanceRecord::where('attendance_session_id', $finalized->id)->firstOrFail();
        $correctionService = app(AttendanceCorrectionService::class);

        $correctionService->requestCorrection(
            $record,
            'PRESENT',
            'First correction request',
            $this->user->id
        );

        // Second pending correction request on same record is rejected
        $this->expectException(AttendanceCorrectionConflictException::class);
        $this->expectExceptionMessage('A pending correction request already exists');
        $correctionService->requestCorrection(
            $record,
            'EXCUSED',
            'Second concurrent correction attempt',
            $this->user->id
        );
    }

    public function test_session_optimistic_locking_increments_lock_version(): void
    {
        $markingService = app(AttendanceMarkingService::class);
        $this->assertEquals(0, $this->session->lock_version);

        $updated = $markingService->markAttendance(
            $this->session,
            [['student_id' => $this->student->id, 'status' => 'PRESENT']],
            $this->user->id
        );
        $this->assertEquals(1, $updated->lock_version);

        $finalized = $markingService->finalizeSession($updated, $this->user->id);
        $this->assertEquals(2, $finalized->lock_version);
    }
}
