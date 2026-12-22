<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceCorrectionApprovedEvent;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceFinalizedEvent;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceMarkedEvent;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceThresholdBreachedEvent;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceSessionFinalizedException;
use Modules\UniOpsAcademicsAttendance\Exceptions\DuplicateAcademicEnrolmentException;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Models\AcadStudentEnrolment;
use Modules\UniOpsAcademicsAttendance\Models\AcadThresholdPolicy;
use Modules\UniOpsAcademicsAttendance\Services\AttendanceCalculationService;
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

class AcademicsAttendanceEngineTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;

    protected Workspace $ws;

    protected User $user;

    protected Campus $campus;

    protected CurrRegulation $regulation;

    protected CurrRegulationTerm $term;

    protected CurrCourse $course;

    protected TtCourseDelivery $delivery;

    protected StudStudent $student1;

    protected StudStudent $student2;

    protected function setUp(): void
    {
        parent::setUp();
        (new DatabaseSeeder)->run();

        $this->user = User::factory()->create([
            'email' => 'faculty.lead@uniops.test',
            'role' => 'super_admin',
            'type' => 'company',
        ]);

        $this->org = Organization::factory()->create([
            'name' => 'Apex University Group',
            'slug' => 'apex-univ-'.uniqid(),
            'owner_id' => $this->user->id,
            'is_active' => true,
        ]);

        $this->ws = Workspace::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Main Campus Workspace',
            'slug' => 'main-campus-'.uniqid(),
            'is_active' => true,
        ]);

        $this->user->update([
            'current_organization_id' => $this->org->id,
            'current_workspace_id' => $this->ws->id,
        ]);

        $this->user->organizations()->attach($this->org->id, ['role' => 'owner']);
        $adminRole = Role::where('name', 'workspace-admin')->first();
        if ($adminRole) {
            $this->user->workspaces()->attach($this->ws->id, ['role_id' => $adminRole->id]);
        }
        $this->entitleWorkspaceModules($this->org, $this->ws, $this->user, ['uniops-academics-attendance']);

        $univ = University::create([
            'organization_id' => $this->org->id,
            'code' => 'APEX-U',
            'name' => 'Apex University',
            'is_active' => true,
        ]);

        $this->campus = Campus::create([
            'organization_id' => $this->org->id,
            'university_id' => $univ->id,
            'code' => 'APEX-MAIN',
            'name' => 'Apex Main Campus',
            'is_active' => true,
        ]);

        $faculty = Faculty::create([
            'organization_id' => $this->org->id,
            'university_id' => $univ->id,
            'campus_id' => $this->campus->id,
            'code' => 'FOE',
            'name' => 'Faculty of Engineering',
            'is_active' => true,
        ]);

        $dept = Department::create([
            'organization_id' => $this->org->id,
            'university_id' => $univ->id,
            'campus_id' => $this->campus->id,
            'faculty_id' => $faculty->id,
            'code' => 'CSE',
            'name' => 'Computer Science & Engineering',
            'is_active' => true,
        ]);

        $program = CurrProgram::create([
            'organization_id' => $this->org->id,
            'department_id' => $dept->id,
            'code' => 'BTECH-CSE',
            'name' => 'Bachelor of Technology in Computer Science',
            'level' => 'undergraduate',
            'duration_years' => 4,
            'total_terms' => 8,
            'is_active' => true,
        ]);

        $this->regulation = CurrRegulation::create([
            'organization_id' => $this->org->id,
            'program_id' => $program->id,
            'code' => 'R2026',
            'name' => 'Regulation 2026',
            'effective_year' => 2026,
            'total_credits' => 160,
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->term = CurrRegulationTerm::create([
            'organization_id' => $this->org->id,
            'regulation_id' => $this->regulation->id,
            'sequence' => 1,
            'name' => 'Semester 1',
            'code' => 'SEM1',
        ]);

        $this->course = CurrCourse::create([
            'organization_id' => $this->org->id,
            'department_id' => $dept->id,
            'regulation_id' => $this->regulation->id,
            'code' => 'CS101',
            'title' => 'Data Structures & Algorithms',
            'course_type' => 'core',
            'lecture_hours' => 3,
            'credits' => 4,
            'is_active' => true,
        ]);

        $offering = CurrProgramOffering::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $program->id,
            'status' => 'active',
        ]);

        $period = TtSchedulingPeriod::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'code' => 'AY-2026-FALL',
            'name' => 'Fall 2026 Term',
            'academic_year' => '2026-27',
            'start_date' => '2026-08-01',
            'end_date' => '2026-12-31',
            'status' => 'PUBLISHED',
        ]);

        $this->delivery = TtCourseDelivery::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $program->id,
            'program_offering_id' => $offering->id,
            'regulation_id' => $this->regulation->id,
            'regulation_term_id' => $this->term->id,
            'course_id' => $this->course->id,
            'scheduling_period_id' => $period->id,
            'delivery_code' => 'CS101-SEC-A',
            'section_code' => 'SEC-A',
            'expected_strength' => 60,
            'delivery_mode' => 'IN_PERSON',
            'status' => 'active',
        ]);

        $this->student1 = StudStudent::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $program->id,
            'regulation_id' => $this->regulation->id,
            'student_number' => 'STU-2026-0001',
            'first_name' => 'Aarav',
            'last_name' => 'Sharma',
            'date_of_birth' => '2005-01-01',
            'gender' => 'male',
            'admission_date' => '2026-08-01',
            'primary_email' => 'aarav.sharma@test.edu',
            'primary_phone' => '+919876543210',
            'current_status' => 'ACTIVE',
            'entry_type' => 'REGULAR',
            'entry_term_sequence' => 1,
        ]);

        $this->student2 = StudStudent::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $program->id,
            'regulation_id' => $this->regulation->id,
            'student_number' => 'STU-2026-0002',
            'first_name' => 'Diya',
            'last_name' => 'Patel',
            'date_of_birth' => '2005-02-01',
            'gender' => 'female',
            'admission_date' => '2026-08-01',
            'primary_email' => 'diya.patel@test.edu',
            'primary_phone' => '+919876543211',
            'current_status' => 'ACTIVE',
            'entry_type' => 'REGULAR',
            'entry_term_sequence' => 1,
        ]);

        AcadThresholdPolicy::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'name' => 'Standard 75% Rule',
            'min_attendance_percentage' => 75.00,
            'warning_threshold' => 80.00,
            'metadata' => ['late_to_absent_ratio' => 3.00],
            'is_active' => true,
        ]);
    }

    public function test_student_course_enrolment_lifecycle(): void
    {
        $service = app(CourseEnrolmentService::class);

        // Enrol student 1
        $enrolment = $service->enrolStudent(
            $this->org->id,
            $this->campus->id,
            $this->student1->id,
            $this->delivery->id,
            'REGULAR'
        );

        $this->assertDatabaseHas('acad_student_enrolments', [
            'id' => $enrolment->id,
            'student_id' => $this->student1->id,
            'course_delivery_id' => $this->delivery->id,
            'course_id' => $this->course->id,
            'regulation_id' => $this->regulation->id,
            'regulation_term_id' => $this->term->id,
            'status' => 'ENROLLED',
        ]);

        // Duplicate enrolment attempt throws exception
        $this->expectException(DuplicateAcademicEnrolmentException::class);
        $service->enrolStudent(
            $this->org->id,
            $this->campus->id,
            $this->student1->id,
            $this->delivery->id
        );
    }

    public function test_batch_enrolment_and_drop_lifecycle(): void
    {
        $service = app(CourseEnrolmentService::class);

        $batch = $service->batchEnrol(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            [$this->student1->id, $this->student2->id]
        );

        $this->assertEquals(2, $batch['enrolled_count']);
        $this->assertEquals(0, $batch['skipped_count']);

        $enrolment1 = AcadStudentEnrolment::where('student_id', $this->student1->id)->first();
        $service->dropEnrolment($enrolment1, 'Student course schedule conflict');

        $this->assertEquals('DROPPED', $enrolment1->fresh()->status);
        $this->assertNotNull($enrolment1->fresh()->dropped_at);
        $this->assertEquals('Student course schedule conflict', $enrolment1->fresh()->metadata['drop_reason']);
    }

    public function test_attendance_session_marking_and_counters_aggregation(): void
    {
        Event::fake([AttendanceMarkedEvent::class]);

        $enrolService = app(CourseEnrolmentService::class);
        $enrolService->batchEnrol(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            [$this->student1->id, $this->student2->id]
        );

        $markingService = app(AttendanceMarkingService::class);

        $session = $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-10',
            '09:00',
            '10:00',
            null,
            null,
            null,
            'LECTURE',
            $this->user->id,
            false,
            'Introduction to Binary Search Trees'
        );

        $this->assertEquals(2, $session->total_enrolled);
        $this->assertEquals('SCHEDULED', $session->status);

        // Mark student 1 PRESENT, student 2 ABSENT
        $updatedSession = $markingService->markAttendance(
            $session,
            [
                ['student_id' => $this->student1->id, 'status' => 'PRESENT'],
                ['student_id' => $this->student2->id, 'status' => 'ABSENT', 'remarks' => 'Unexcused'],
            ],
            $this->user->id
        );

        $this->assertEquals('CONDUCTED', $updatedSession->status);
        $this->assertEquals(1, $updatedSession->total_present);
        $this->assertEquals(1, $updatedSession->total_absent);
        $this->assertEquals(0, $updatedSession->total_late);

        $this->assertDatabaseHas('acad_attendance_records', [
            'attendance_session_id' => $session->id,
            'student_id' => $this->student1->id,
            'status' => 'PRESENT',
        ]);

        $this->assertDatabaseHas('acad_attendance_records', [
            'attendance_session_id' => $session->id,
            'student_id' => $this->student2->id,
            'status' => 'ABSENT',
            'remarks' => 'Unexcused',
        ]);

        Event::assertDispatched(AttendanceMarkedEvent::class);
    }

    public function test_finalized_session_locks_direct_mutation(): void
    {
        Event::fake([AttendanceFinalizedEvent::class, AttendanceThresholdBreachedEvent::class]);

        $enrolService = app(CourseEnrolmentService::class);
        $enrolService->batchEnrol(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            [$this->student1->id]
        );

        $markingService = app(AttendanceMarkingService::class);
        $session = $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-11',
            '10:00',
            '11:00'
        );

        $markingService->markAttendance(
            $session,
            [['student_id' => $this->student1->id, 'status' => 'PRESENT']],
            $this->user->id
        );

        $finalized = $markingService->finalizeSession($session, $this->user->id);
        $this->assertEquals('FINALIZED', $finalized->status);
        $this->assertNotNull($finalized->finalized_at);

        Event::assertDispatched(AttendanceFinalizedEvent::class);

        // Direct marking on finalized session must throw AttendanceSessionFinalizedException
        $this->expectException(AttendanceSessionFinalizedException::class);
        $markingService->markAttendance(
            $finalized,
            [['student_id' => $this->student1->id, 'status' => 'ABSENT']],
            $this->user->id
        );
    }

    public function test_audited_post_finalization_correction_workflow(): void
    {
        Event::fake([AttendanceCorrectionApprovedEvent::class]);

        $enrolService = app(CourseEnrolmentService::class);
        $enrolService->batchEnrol(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            [$this->student1->id]
        );

        $markingService = app(AttendanceMarkingService::class);
        $session = $markingService->getOrCreateSession(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            '2026-09-12',
            '11:00',
            '12:00'
        );

        $markingService->markAttendance(
            $session,
            [['student_id' => $this->student1->id, 'status' => 'ABSENT']],
            $this->user->id
        );

        $finalized = $markingService->finalizeSession($session, $this->user->id);
        $this->assertEquals(1, $finalized->total_absent);
        $this->assertEquals(0, $finalized->total_present);

        $record = AcadAttendanceRecord::where('attendance_session_id', $finalized->id)
            ->where('student_id', $this->student1->id)
            ->firstOrFail();

        $correctionService = app(AttendanceCorrectionService::class);
        $correction = $correctionService->requestCorrection(
            $record,
            'PRESENT',
            'Student was seated in lab backrow and verified by TA roster sheet.',
            $this->user->id
        );

        $this->assertEquals('PENDING', $correction->status);
        $this->assertEquals('ABSENT', $correction->old_status);
        $this->assertEquals('PRESENT', $correction->new_status);

        // Approve correction with distinct approver user (maker-checker)
        $approver = User::factory()->create([
            'email' => 'approver@uniops.test',
        ]);
        $approver->organizations()->attach($this->org->id, ['role' => 'admin']);
        $approved = $correctionService->approveCorrection($correction, $approver->id, 'TA signed verification attached.');

        $this->assertEquals('APPROVED', $approved->status);
        $this->assertEquals('PRESENT', $record->fresh()->status);
        $this->assertStringContainsString('[Corrected from ABSENT]', $record->fresh()->remarks);

        // Session totals must be updated
        $this->assertEquals(1, $finalized->fresh()->total_present);
        $this->assertEquals(0, $finalized->fresh()->total_absent);

        Event::assertDispatched(AttendanceCorrectionApprovedEvent::class);
    }

    public function test_attendance_calculation_and_defaulter_margin_analysis(): void
    {
        $enrolService = app(CourseEnrolmentService::class);
        $enrolService->batchEnrol(
            $this->org->id,
            $this->campus->id,
            $this->delivery->id,
            [$this->student1->id, $this->student2->id]
        );

        $markingService = app(AttendanceMarkingService::class);

        // Conduct 10 sessions:
        // student 1 attends 8 (80%) -> eligible (>= 75%)
        // student 2 attends 6 (60%) -> defaulter (< 75%)
        for ($i = 1; $i <= 10; $i++) {
            $date = sprintf('2026-09-%02d', $i);
            $session = $markingService->getOrCreateSession(
                $this->org->id,
                $this->campus->id,
                $this->delivery->id,
                $date,
                '09:00',
                '10:00'
            );

            $s1Status = ($i <= 8) ? 'PRESENT' : 'ABSENT';
            $s2Status = ($i <= 6) ? 'PRESENT' : 'ABSENT';

            $markingService->markAttendance(
                $session,
                [
                    ['student_id' => $this->student1->id, 'status' => $s1Status],
                    ['student_id' => $this->student2->id, 'status' => $s2Status],
                ],
                $this->user->id
            );

            $markingService->finalizeSession($session, $this->user->id);
        }

        $calcService = app(AttendanceCalculationService::class);

        // Student 1 metrics
        $s1 = $calcService->calculateStudentCourseAttendance($this->student1->id, $this->delivery->id);
        $this->assertEquals(10, $s1['total_conducted']);
        $this->assertEquals(8, $s1['attended_sessions']);
        $this->assertEquals(80.00, $s1['percentage']);
        $this->assertFalse($s1['is_defaulter']);
        $this->assertGreaterThanOrEqual(0, $s1['margin_classes_allowed_to_miss']);

        // Student 2 metrics
        $s2 = $calcService->calculateStudentCourseAttendance($this->student2->id, $this->delivery->id);
        $this->assertEquals(10, $s2['total_conducted']);
        $this->assertEquals(6, $s2['attended_sessions']);
        $this->assertEquals(60.00, $s2['percentage']);
        $this->assertTrue($s2['is_defaulter']);
        $this->assertGreaterThan(0, $s2['needed_classes_to_clear']);

        // Defaulter list check
        $defaulters = $calcService->getCourseDefaulterList($this->delivery->id);
        $this->assertCount(1, $defaulters);
        $this->assertEquals($this->student2->id, $defaulters[0]['student_id']);
    }

    public function test_web_routes_and_controllers_render_valid_inertia_pages(): void
    {
        $sessionData = [
            'active_organization_id' => $this->org->id,
            'current_organization_id' => $this->org->id,
            'current_workspace_id' => $this->ws->id,
        ];

        // Enrolments Index
        $resEnrol = $this->actingAs($this->user)->withSession($sessionData)->get('/academics/enrolments');
        $resEnrol->assertOk();
        $resEnrol->assertInertia(fn ($page) => $page->component('Academics/Enrolments/Index'));

        // Sessions Index
        $resSessions = $this->actingAs($this->user)->withSession($sessionData)->get('/academics/sessions');
        $resSessions->assertOk();
        $resSessions->assertInertia(fn ($page) => $page->component('Academics/Faculty/Index'));

        // Reports Index
        $resReports = $this->actingAs($this->user)->withSession($sessionData)->get('/academics/reports');
        $resReports->assertOk();
        $resReports->assertInertia(fn ($page) => $page->component('Academics/Reports/AttendanceSummary'));
    }
}
