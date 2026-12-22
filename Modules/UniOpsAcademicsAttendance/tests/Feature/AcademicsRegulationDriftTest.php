<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

class AcademicsRegulationDriftTest extends TestCase
{
    use RefreshDatabase;

    public function test_historical_term_attendance_and_enrolment_remains_intact_when_new_regulation_active(): void
    {
        (new DatabaseSeeder)->run();

        $user = User::factory()->create([
            'email' => 'drift.tester@uniops.test',
            'role' => 'company_admin',
            'type' => 'company',
        ]);

        $org = Organization::factory()->create([
            'name' => 'Drift Test Univ',
            'slug' => 'drift-univ-'.uniqid(),
            'owner_id' => $user->id,
            'is_active' => true,
        ]);

        $univ = University::create(['organization_id' => $org->id, 'code' => 'DU', 'name' => 'DU']);
        $campus = Campus::create(['organization_id' => $org->id, 'university_id' => $univ->id, 'code' => 'DC', 'name' => 'DC']);
        $faculty = Faculty::create(['organization_id' => $org->id, 'university_id' => $univ->id, 'campus_id' => $campus->id, 'code' => 'DF', 'name' => 'DF']);
        $dept = Department::create(['organization_id' => $org->id, 'university_id' => $univ->id, 'campus_id' => $campus->id, 'faculty_id' => $faculty->id, 'code' => 'DD', 'name' => 'DD']);
        $prog = CurrProgram::create(['organization_id' => $org->id, 'department_id' => $dept->id, 'code' => 'DP', 'name' => 'DP', 'level' => 'undergraduate', 'duration_years' => 4, 'total_terms' => 8]);

        // Historical Regulation R2023
        $reg2023 = CurrRegulation::create(['organization_id' => $org->id, 'program_id' => $prog->id, 'code' => 'R2023', 'name' => 'Regulation 2023', 'effective_year' => 2023, 'total_credits' => 160, 'status' => 'active']);
        $term2023 = CurrRegulationTerm::create([
            'organization_id' => $org->id,
            'regulation_id' => $reg2023->id,
            'sequence' => 1,
            'name' => 'Sem 1',
            'code' => 'SEM1',
        ]);
        $course2023 = CurrCourse::create(['organization_id' => $org->id, 'department_id' => $dept->id, 'regulation_id' => $reg2023->id, 'code' => 'CS100', 'title' => 'Intro CS', 'course_type' => 'core']);
        $offering2023 = CurrProgramOffering::create(['organization_id' => $org->id, 'campus_id' => $campus->id, 'program_id' => $prog->id, 'status' => 'active']);
        $period2023 = TtSchedulingPeriod::create(['organization_id' => $org->id, 'campus_id' => $campus->id, 'code' => 'AY-2023', 'name' => 'AY 2023', 'academic_year' => '2023-24', 'start_date' => '2023-08-01', 'end_date' => '2023-12-31', 'status' => 'PUBLISHED']);
        $delivery2023 = TtCourseDelivery::create(['organization_id' => $org->id, 'campus_id' => $campus->id, 'program_id' => $prog->id, 'program_offering_id' => $offering2023->id, 'regulation_id' => $reg2023->id, 'regulation_term_id' => $term2023->id, 'course_id' => $course2023->id, 'scheduling_period_id' => $period2023->id, 'delivery_code' => 'DELIV-2023', 'delivery_mode' => 'IN_PERSON', 'status' => 'active']);

        $student = StudStudent::create(['organization_id' => $org->id, 'campus_id' => $campus->id, 'program_id' => $prog->id, 'regulation_id' => $reg2023->id, 'student_number' => 'STU-2023', 'first_name' => 'Old', 'last_name' => 'Student', 'date_of_birth' => '2003-01-01', 'gender' => 'male', 'admission_date' => '2023-08-01', 'primary_email' => 'old@test.edu', 'primary_phone' => '+919876543216', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);

        $enrolment = app(CourseEnrolmentService::class)->enrolStudent($org->id, $campus->id, $student->id, $delivery2023->id);

        $markingService = app(AttendanceMarkingService::class);
        $session = $markingService->getOrCreateSession($org->id, $campus->id, $delivery2023->id, '2023-09-01', '09:00', '10:00');
        $markingService->markAttendance($session, [['student_id' => $student->id, 'status' => 'PRESENT']], $user->id);
        $markingService->finalizeSession($session, $user->id);

        // Compute baseline percentage under R2023
        $calcService = app(AttendanceCalculationService::class);
        $resBefore = $calcService->calculateStudentCourseAttendance($student->id, $delivery2023->id);
        $this->assertEquals(100.00, $resBefore['percentage']);

        // New Regulation R2026 is published and activated
        $reg2026 = CurrRegulation::create(['organization_id' => $org->id, 'program_id' => $prog->id, 'code' => 'R2026', 'name' => 'Regulation 2026', 'effective_year' => 2026, 'total_credits' => 160, 'status' => 'active']);

        // Historical student enrolment and calculation must not drift
        $resAfter = $calcService->calculateStudentCourseAttendance($student->id, $delivery2023->id);
        $this->assertEquals(100.00, $resAfter['percentage']);
        $this->assertEquals($reg2023->id, $enrolment->fresh()->regulation_id);
    }
}
