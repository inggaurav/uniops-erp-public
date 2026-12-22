<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\UniOpsAcademicsAttendance\Models\AcadThresholdPolicy;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCalculationService;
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

class AttendanceCalculationPrecisionTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected Campus $campus;

    protected User $user;

    protected TtCourseDelivery $delivery;

    protected StudStudent $student;

    protected function setUp(): void
    {
        parent::setUp();
        (new DatabaseSeeder)->run();

        $this->user = User::factory()->create([
            'email' => 'calc.tester@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
        ]);

        $this->org = Organization::factory()->create([
            'name' => 'Math Institute',
            'slug' => 'math-inst-'.uniqid(),
            'owner_id' => $this->user->id,
            'is_active' => true,
        ]);

        $univ = University::create([
            'organization_id' => $this->org->id,
            'code' => 'MATH-U',
            'name' => 'Math Univ',
            'is_active' => true,
        ]);

        $this->campus = Campus::create([
            'organization_id' => $this->org->id,
            'university_id' => $univ->id,
            'code' => 'MATH-MAIN',
            'name' => 'Main Campus',
            'is_active' => true,
        ]);

        $faculty = Faculty::create([
            'organization_id' => $this->org->id,
            'university_id' => $univ->id,
            'campus_id' => $this->campus->id,
            'code' => 'SCI',
            'name' => 'Science',
            'is_active' => true,
        ]);

        $dept = Department::create([
            'organization_id' => $this->org->id,
            'university_id' => $univ->id,
            'campus_id' => $this->campus->id,
            'faculty_id' => $faculty->id,
            'code' => 'MATH-DEPT',
            'name' => 'Mathematics',
            'is_active' => true,
        ]);

        $prog = CurrProgram::create([
            'organization_id' => $this->org->id,
            'department_id' => $dept->id,
            'code' => 'BSC-MATH',
            'name' => 'BSc Mathematics',
            'level' => 'undergraduate',
            'duration_years' => 3,
            'total_terms' => 6,
            'is_active' => true,
        ]);

        $reg = CurrRegulation::create([
            'organization_id' => $this->org->id,
            'program_id' => $prog->id,
            'code' => 'R2026-MATH',
            'name' => 'Regulation 2026',
            'effective_year' => 2026,
            'total_credits' => 120,
            'status' => 'active',
            'is_active' => true,
        ]);

        $term = CurrRegulationTerm::create([
            'organization_id' => $this->org->id,
            'regulation_id' => $reg->id,
            'sequence' => 1,
            'name' => 'Semester 1',
            'code' => 'SEM1',
        ]);

        $course = CurrCourse::create([
            'organization_id' => $this->org->id,
            'department_id' => $dept->id,
            'regulation_id' => $reg->id,
            'code' => 'MTH101',
            'title' => 'Calculus & Linear Algebra',
            'course_type' => 'core',
            'lecture_hours' => 4,
            'credits' => 4,
            'is_active' => true,
        ]);

        $offering = CurrProgramOffering::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $prog->id,
            'status' => 'active',
        ]);

        $period = TtSchedulingPeriod::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'code' => 'AY-2026-MTH',
            'name' => 'AY 2026',
            'academic_year' => '2026-27',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-31',
            'status' => 'PUBLISHED',
        ]);

        $this->delivery = TtCourseDelivery::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $prog->id,
            'program_offering_id' => $offering->id,
            'regulation_id' => $reg->id,
            'regulation_term_id' => $term->id,
            'course_id' => $course->id,
            'scheduling_period_id' => $period->id,
            'delivery_code' => 'MTH101-SEC-A',
            'section_code' => 'SEC-A',
            'expected_strength' => 40,
            'delivery_mode' => 'IN_PERSON',
            'status' => 'active',
        ]);

        $this->student = StudStudent::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $prog->id,
            'regulation_id' => $reg->id,
            'student_number' => 'STU-MTH-01',
            'first_name' => 'Rohan',
            'last_name' => 'Verma',
            'date_of_birth' => '2005-03-01',
            'gender' => 'male',
            'admission_date' => '2026-08-01',
            'primary_email' => 'rohan@test.edu',
            'primary_phone' => '+919876543212',
            'current_status' => 'ACTIVE',
            'entry_type' => 'REGULAR',
            'entry_term_sequence' => 1,
        ]);

        app(CourseEnrolmentService::class)->enrolStudent(
            $this->org->id,
            $this->campus->id,
            $this->student->id,
            $this->delivery->id
        );

        AcadThresholdPolicy::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'name' => 'Strict 75% Rule',
            'min_attendance_percentage' => 75.00,
            'warning_threshold' => 80.00,
            'metadata' => ['late_to_absent_ratio' => 3.00], // 3 lates = 1 absent
            'is_active' => true,
        ]);
    }

    public function test_zero_conducted_sessions_returns_clean_default(): void
    {
        $calcService = app(AttendanceCalculationService::class);
        $result = $calcService->calculateStudentCourseAttendance($this->student->id, $this->delivery->id);

        $this->assertEquals(0, $result['total_conducted']);
        $this->assertEquals(0, $result['attended_sessions']);
        $this->assertEquals(100.00, $result['percentage']);
        $this->assertFalse($result['is_defaulter']);
    }

    public function test_odd_denominator_and_late_penalty_precision(): void
    {
        $markingService = app(AttendanceMarkingService::class);

        // 7 total conducted sessions:
        // 4 PRESENT, 3 LATE (3 lates = 1 absent penalty, so 2 net attended from lates) -> Total attended = 4 + 2 = 6
        // Percentage = 6 / 7 = 85.71%
        for ($i = 1; $i <= 7; $i++) {
            $session = $markingService->getOrCreateSession(
                $this->org->id,
                $this->campus->id,
                $this->delivery->id,
                sprintf('2026-09-%02d', $i),
                '09:00',
                '10:00'
            );

            $status = ($i <= 4) ? 'PRESENT' : 'LATE';

            $markingService->markAttendance(
                $session,
                [['student_id' => $this->student->id, 'status' => $status]],
                $this->user->id
            );

            $markingService->finalizeSession($session, $this->user->id);
        }

        $calcService = app(AttendanceCalculationService::class);
        $result = $calcService->calculateStudentCourseAttendance($this->student->id, $this->delivery->id);

        $this->assertEquals(7, $result['total_conducted']);
        $this->assertEquals(4, $result['present_count']);
        $this->assertEquals(3, $result['late_count']);
        $this->assertEquals(6, $result['attended_sessions']);
        $this->assertEquals(85.71, $result['percentage']);
        $this->assertFalse($result['is_defaulter']);
    }

    public function test_cancelled_and_scheduled_unconducted_sessions_excluded_from_denominator(): void
    {
        $markingService = app(AttendanceMarkingService::class);

        // Session 1: Conducted & finalized (PRESENT)
        $s1 = $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-01',
            '09:00',
            '10:00'
        );
        $markingService->markAttendance($s1, [['student_id' => $this->student->id, 'status' => 'PRESENT']], $this->user->id);
        $markingService->finalizeSession($s1, $this->user->id);

        // Session 2: Scheduled in future (not conducted)
        $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-20',
            '09:00',
            '10:00'
        );

        // Session 3: Cancelled due to holiday
        $s3 = $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-05',
            '09:00',
            '10:00'
        );
        $s3->update(['status' => 'CANCELLED']);

        $calcService = app(AttendanceCalculationService::class);
        $result = $calcService->calculateStudentCourseAttendance($this->student->id, $this->delivery->id);

        // Only session 1 is countable
        $this->assertEquals(1, $result['total_conducted']);
        $this->assertEquals(1, $result['attended_sessions']);
        $this->assertEquals(100.00, $result['percentage']);
    }

    public function test_makeup_sessions_properly_counted(): void
    {
        $markingService = app(AttendanceMarkingService::class);

        // 1 regular session (ABSENT)
        $s1 = $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-01',
            '09:00',
            '10:00'
        );
        $markingService->markAttendance($s1, [['student_id' => $this->student->id, 'status' => 'ABSENT']], $this->user->id);
        $markingService->finalizeSession($s1, $this->user->id);

        // 1 extra/makeup session (PRESENT)
        $s2 = $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-02',
            '16:00',
            '17:00',
            null,
            null,
            null,
            'EXTRA_CLASS',
            $this->user->id,
            true,
            'Makeup class for Monday lecture'
        );
        $markingService->markAttendance($s2, [['student_id' => $this->student->id, 'status' => 'PRESENT']], $this->user->id);
        $markingService->finalizeSession($s2, $this->user->id);

        $calcService = app(AttendanceCalculationService::class);
        $result = $calcService->calculateStudentCourseAttendance($this->student->id, $this->delivery->id);

        $this->assertEquals(2, $result['total_conducted']);
        $this->assertEquals(1, $result['attended_sessions']);
        $this->assertEquals(50.00, $result['percentage']);
    }
}
