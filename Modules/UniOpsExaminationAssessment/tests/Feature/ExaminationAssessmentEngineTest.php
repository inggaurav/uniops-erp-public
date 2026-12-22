<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Tests\Feature;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\UniOpsCurriculumRegulation\Enums\GradeResultType;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradingScheme;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsExaminationAssessment\Enums\CourseExamStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamRegistrationStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamSpecialStatus;
use Modules\UniOpsExaminationAssessment\Events\AssessmentMarksFinalized;
use Modules\UniOpsExaminationAssessment\Events\AssessmentMarksSubmitted;
use Modules\UniOpsExaminationAssessment\Events\MarkCorrectionApproved;
use Modules\UniOpsExaminationAssessment\Events\ResultFinalized;
use Modules\UniOpsExaminationAssessment\Events\ResultPublished;
use Modules\UniOpsExaminationAssessment\Exceptions\ExamSessionFinalizedException;
use Modules\UniOpsExaminationAssessment\Exceptions\InvalidMarkException;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseResult;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkEntry;
use Modules\UniOpsExaminationAssessment\Services\AssessmentSchemeService;
use Modules\UniOpsExaminationAssessment\Services\ExamEligibilityService;
use Modules\UniOpsExaminationAssessment\Services\ExamRegistrationService;
use Modules\UniOpsExaminationAssessment\Services\ExamSessionService;
use Modules\UniOpsExaminationAssessment\Services\MarkCorrectionService;
use Modules\UniOpsExaminationAssessment\Services\MarkEntryService;
use Modules\UniOpsExaminationAssessment\Services\ModerationService;
use Modules\UniOpsExaminationAssessment\Services\ResultComputationService;
use Modules\UniOpsExaminationAssessment\Services\RevaluationService;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsInstitutionalHierarchy\Models\Department;
use Modules\UniOpsInstitutionalHierarchy\Models\Faculty;
use Modules\UniOpsInstitutionalHierarchy\Models\University;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Tests\TestCase;

class ExaminationAssessmentEngineTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $evaluator;

    protected User $studentUser;

    protected Organization $org;

    protected Workspace $ws;

    protected Campus $campus;

    protected CurrRegulation $reg2026;

    protected CurrRegulation $reg2028;

    protected CurrCourse $course1;

    protected CurrCourse $course2;

    protected StudStudent $student1;

    protected StudStudent $student2;

    protected AssessmentSchemeService $schemeService;

    protected ExamSessionService $sessionService;

    protected ExamRegistrationService $registrationService;

    protected ExamEligibilityService $eligibilityService;

    protected MarkEntryService $markEntryService;

    protected ModerationService $moderationService;

    protected MarkCorrectionService $correctionService;

    protected ResultComputationService $resultService;

    protected RevaluationService $revaluationService;

    protected function setUp(): void
    {
        parent::setUp();
        (new DatabaseSeeder)->run();

        $this->schemeService = $this->app->make(AssessmentSchemeService::class);
        $this->sessionService = $this->app->make(ExamSessionService::class);
        $this->registrationService = $this->app->make(ExamRegistrationService::class);
        $this->eligibilityService = $this->app->make(ExamEligibilityService::class);
        $this->markEntryService = $this->app->make(MarkEntryService::class);
        $this->moderationService = $this->app->make(ModerationService::class);
        $this->correctionService = $this->app->make(MarkCorrectionService::class);
        $this->resultService = $this->app->make(ResultComputationService::class);
        $this->revaluationService = $this->app->make(RevaluationService::class);

        $this->admin = User::factory()->create([
            'email' => 'exam.dean@apex.test',
            'role' => 'super_admin',
            'type' => 'company',
        ]);

        $this->evaluator = User::factory()->create([
            'email' => 'evaluator.prof@apex.test',
            'role' => 'faculty',
            'type' => 'staff',
        ]);

        $this->org = Organization::factory()->create([
            'name' => 'Apex University Group',
            'slug' => 'apex-univ-'.uniqid(),
            'owner_id' => $this->admin->id,
            'is_active' => true,
        ]);

        $this->ws = Workspace::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Main Campus Workspace',
            'slug' => 'main-campus-'.uniqid(),
            'is_active' => true,
        ]);

        $this->admin->update([
            'current_organization_id' => $this->org->id,
            'current_workspace_id' => $this->ws->id,
        ]);
        $this->evaluator->update([
            'current_organization_id' => $this->org->id,
            'current_workspace_id' => $this->ws->id,
        ]);

        $this->admin->organizations()->attach($this->org->id, ['role' => 'owner']);
        $adminRole = Role::where('name', 'workspace-admin')->first();
        if ($adminRole) {
            $this->admin->workspaces()->attach($this->ws->id, ['role_id' => $adminRole->id]);
        }
        $this->entitleWorkspaceModules($this->org, $this->ws, $this->admin, ['uniops-examination-assessment']);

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

        // Grading Scale 1: Standard UGC 10-Point Scale for R2026
        $gradingScheme1 = CurrGradingScheme::create([
            'organization_id' => $this->org->id,
            'name' => 'UGC 10 Point Scale',
            'code' => 'UGC10_'.uniqid(),
            'scale_type' => 'percentage',
            'is_active' => true,
        ]);
        $gradingScheme1->bands()->createMany([
            ['letter_grade' => 'O', 'grade_points' => 10.00, 'minimum_score' => 90.00, 'maximum_score' => 100.00, 'result_type' => GradeResultType::PASS, 'sequence' => 1],
            ['letter_grade' => 'A+', 'grade_points' => 9.00, 'minimum_score' => 80.00, 'maximum_score' => 89.99, 'result_type' => GradeResultType::PASS, 'sequence' => 2],
            ['letter_grade' => 'A', 'grade_points' => 8.00, 'minimum_score' => 70.00, 'maximum_score' => 79.99, 'result_type' => GradeResultType::PASS, 'sequence' => 3],
            ['letter_grade' => 'B+', 'grade_points' => 7.00, 'minimum_score' => 60.00, 'maximum_score' => 69.99, 'result_type' => GradeResultType::PASS, 'sequence' => 4],
            ['letter_grade' => 'B', 'grade_points' => 6.00, 'minimum_score' => 50.00, 'maximum_score' => 59.99, 'result_type' => GradeResultType::PASS, 'sequence' => 5],
            ['letter_grade' => 'C', 'grade_points' => 5.00, 'minimum_score' => 40.00, 'maximum_score' => 49.99, 'result_type' => GradeResultType::PASS, 'sequence' => 6],
            ['letter_grade' => 'F', 'grade_points' => 0.00, 'minimum_score' => 0.00, 'maximum_score' => 39.99, 'result_type' => GradeResultType::FAIL, 'sequence' => 7],
        ]);

        // Grading Scale 2: Relative Grade Scale for R2028
        $gradingScheme2 = CurrGradingScheme::create([
            'organization_id' => $this->org->id,
            'name' => 'Relative Scale 2028',
            'code' => 'REL28_'.uniqid(),
            'scale_type' => 'percentage',
            'is_active' => true,
        ]);
        $gradingScheme2->bands()->createMany([
            ['letter_grade' => 'A*', 'grade_points' => 10.00, 'minimum_score' => 95.00, 'maximum_score' => 100.00, 'result_type' => GradeResultType::PASS, 'sequence' => 1],
            ['letter_grade' => 'A', 'grade_points' => 9.00, 'minimum_score' => 85.00, 'maximum_score' => 94.99, 'result_type' => GradeResultType::PASS, 'sequence' => 2],
            ['letter_grade' => 'B', 'grade_points' => 8.00, 'minimum_score' => 75.00, 'maximum_score' => 84.99, 'result_type' => GradeResultType::PASS, 'sequence' => 3],
            ['letter_grade' => 'F', 'grade_points' => 0.00, 'minimum_score' => 0.00, 'maximum_score' => 74.99, 'result_type' => GradeResultType::FAIL, 'sequence' => 4],
        ]);

        $this->reg2026 = CurrRegulation::create([
            'organization_id' => $this->org->id,
            'program_id' => $program->id,
            'grading_scheme_id' => $gradingScheme1->id,
            'code' => 'R2026',
            'name' => 'Regulation 2026',
            'effective_year' => 2026,
            'total_credits' => 160,
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->reg2028 = CurrRegulation::create([
            'organization_id' => $this->org->id,
            'program_id' => $program->id,
            'grading_scheme_id' => $gradingScheme2->id,
            'code' => 'R2028',
            'name' => 'Regulation 2028',
            'effective_year' => 2028,
            'total_credits' => 160,
            'status' => 'active',
            'is_active' => true,
        ]);

        $term = CurrRegulationTerm::create([
            'organization_id' => $this->org->id,
            'regulation_id' => $this->reg2026->id,
            'sequence' => 1,
            'code' => 'SEM1',
            'name' => 'Semester 1',
        ]);

        $this->course1 = CurrCourse::create([
            'organization_id' => $this->org->id,
            'department_id' => $dept->id,
            'regulation_id' => $this->reg2026->id,
            'code' => 'CS101',
            'title' => 'Data Structures and Algorithms',
            'credits' => 4.0,
            'course_type' => 'core',
        ]);

        $this->course2 = CurrCourse::create([
            'organization_id' => $this->org->id,
            'department_id' => $dept->id,
            'regulation_id' => $this->reg2028->id,
            'code' => 'CS201',
            'title' => 'Machine Learning Foundations',
            'credits' => 4.0,
            'course_type' => 'core',
        ]);

        $this->student1 = StudStudent::create([
            'organization_id' => $this->org->id,
            'campus_id' => $this->campus->id,
            'program_id' => $program->id,
            'regulation_id' => $this->reg2026->id,
            'student_number' => 'STU2026001',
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
            'regulation_id' => $this->reg2026->id,
            'student_number' => 'STU2026002',
            'first_name' => 'Priya',
            'last_name' => 'Nair',
            'date_of_birth' => '2005-02-02',
            'gender' => 'female',
            'admission_date' => '2026-08-01',
            'primary_email' => 'priya.nair@test.edu',
            'primary_phone' => '+919876543211',
            'current_status' => 'ACTIVE',
            'entry_type' => 'REGULAR',
            'entry_term_sequence' => 1,
        ]);

        $this->studentUser = User::factory()->create([
            'email' => 'aarav.sharma@test.edu',
            'role' => 'student',
            'type' => 'student',
        ]);
        $this->studentUser->update([
            'current_organization_id' => $this->org->id,
            'current_workspace_id' => $this->ws->id,
        ]);
        $this->student1->update(['user_id' => $this->studentUser->id]);
    }

    public function test_assessment_scheme_creation_and_100_percent_weightage_validation(): void
    {
        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'course_id' => $this->course1->id,
            'code' => 'SCH_CS101_R26',
            'name' => 'CS101 40/60 Scheme',
            'components' => [
                ['name' => 'Midterm Test', 'code' => 'MID', 'component_type' => 'INTERNAL', 'max_marks' => 30, 'weightage_percentage' => 30],
                ['name' => 'Quizzes & Assignments', 'code' => 'QUIZ', 'component_type' => 'CONTINUOUS', 'max_marks' => 10, 'weightage_percentage' => 10],
                ['name' => 'End Semester Exam', 'code' => 'ESE', 'component_type' => 'EXTERNAL', 'max_marks' => 60, 'weightage_percentage' => 60],
            ],
        ]);

        $this->assertEquals(3, $scheme->components()->count());
        $this->assertEquals(100.0, (float) $scheme->total_weightage);
        $this->assertTrue($scheme->is_active);

        // Validation error on invalid weightage total
        $this->expectException(InvalidMarkException::class);
        $this->schemeService->validateSchemeWeightage($this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'course_id' => $this->course1->id,
            'code' => 'SCH_BAD',
            'name' => 'Bad Scheme',
            'components' => [
                ['name' => 'Part A', 'code' => 'PA', 'component_type' => 'INTERNAL', 'max_marks' => 50, 'weightage_percentage' => 50],
            ],
        ]));
    }

    public function test_regulation_version_safety_and_grade_scale_drift_protection(): void
    {
        // R2026 uses UGC 10 Point Scale: 80% is A+ (9 points)
        // R2028 uses Relative Scale 2028: 80% is B (8 points)
        $band2026 = $this->reg2026->gradingScheme->bands()
            ->where('minimum_score', '<=', 80.0)
            ->where('maximum_score', '>=', 80.0)
            ->first();

        $band2028 = $this->reg2028->gradingScheme->bands()
            ->where('minimum_score', '<=', 80.0)
            ->where('maximum_score', '>=', 80.0)
            ->first();

        $this->assertEquals('A+', $band2026->letter_grade);
        $this->assertEquals(9.0, (float) $band2026->grade_points);

        $this->assertEquals('B', $band2028->letter_grade);
        $this->assertEquals(8.0, (float) $band2028->grade_points);
        $this->assertNotEquals($band2026->letter_grade, $band2028->letter_grade);
    }

    public function test_exam_session_lifecycle_and_transitions(): void
    {
        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'AUTUMN26',
            'session_name' => 'Autumn 2026 Regular Exams',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $this->assertEquals(ExamSessionStatus::DRAFT->value, $session->status->value);

        $scheduled = $this->sessionService->updateSessionStatus($session, ExamSessionStatus::SCHEDULED, $this->admin->id);
        $this->assertEquals(ExamSessionStatus::SCHEDULED->value, $scheduled->status->value);

        $regOpen = $this->sessionService->updateSessionStatus($scheduled, ExamSessionStatus::REGISTRATION_OPEN, $this->admin->id);
        $this->assertEquals(ExamSessionStatus::REGISTRATION_OPEN->value, $regOpen->status->value);

        $finalized = $this->sessionService->updateSessionStatus($regOpen, ExamSessionStatus::FINALIZED, $this->admin->id);
        $this->assertEquals(ExamSessionStatus::FINALIZED->value, $finalized->status->value);
        $this->assertNotNull($finalized->finalized_at);
        $this->assertEquals($this->admin->id, $finalized->finalized_by);

        // Modifying course exam in finalized session should throw exception
        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_TST',
            'name' => 'Test Scheme',
            'components' => [['name' => 'Theory', 'code' => 'TH', 'component_type' => 'EXTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100]],
        ]);

        $this->expectException(ExamSessionFinalizedException::class);
        $this->sessionService->addCourseExam($finalized, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-10',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);
    }

    public function test_student_registration_eligibility_and_roll_masking(): void
    {
        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_SESS_ELG',
            'session_name' => 'Eligibility Test Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_ELG',
            'name' => 'Eligibility Scheme',
            'components' => [['name' => 'ESE', 'code' => 'ESE', 'component_type' => 'EXTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100]],
        ]);

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '09:00',
            'end_time' => '12:00',
        ]);

        // Eligibility check
        $eligibility = $this->eligibilityService->evaluateEligibility(
            $this->org->id,
            $this->campus->id,
            $this->student1->id,
            $this->course1->id,
            $session->id
        );
        $this->assertTrue($eligibility['eligible']);

        // Register student
        $reg = $this->registrationService->registerStudent($session, $courseExam, $this->student1->id);
        $this->assertEquals(ExamRegistrationStatus::REGISTERED->value, $reg->status);

        // Generate Anonymous Roll Numbers & Hall Tickets
        $this->registrationService->generateRollNumbers($session, 'HALL26');
        $this->registrationService->generateHallTickets($session);

        $regReloaded = $reg->fresh();
        $this->assertNotNull($regReloaded->anonymous_roll_number);
        $this->assertTrue($regReloaded->is_hall_ticket_issued);
        $this->assertNotNull($regReloaded->hall_ticket_number);
    }

    public function test_mark_entry_special_statuses_submission_and_finalization(): void
    {
        Event::fake([
            AssessmentMarksSubmitted::class,
            AssessmentMarksFinalized::class,
        ]);

        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_MARKS_TEST',
            'session_name' => 'Marks Evaluation Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_MRK',
            'name' => 'Mark Entry Scheme',
            'components' => [
                ['name' => 'Theory', 'code' => 'TH', 'component_type' => 'EXTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100, 'passing_marks' => 40],
            ],
        ]);
        $comp = $scheme->components->first();

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
            'evaluator_ids' => [$this->evaluator->id],
        ]);

        $this->registrationService->registerStudent($session, $courseExam, $this->student1->id);
        $this->registrationService->registerStudent($session, $courseExam, $this->student2->id);

        // Save Draft: Student 1 has marks, Student 2 is ABSENT
        $drafts = $this->markEntryService->saveDraftMarks($courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $comp->id, 'marks_obtained' => 78.5],
            ['student_id' => $this->student2->id, 'assessment_component_id' => $comp->id, 'special_status' => ExamSpecialStatus::ABSENT->value],
        ], $this->evaluator->id);

        $this->assertCount(2, $drafts);
        $this->assertEquals(78.5, (float) $drafts[0]->marks_obtained);
        $this->assertEquals(ExamSpecialStatus::ABSENT->value, $drafts[1]->special_status->value);
        $this->assertEquals(0.0, (float) $drafts[1]->marks_obtained);

        // Submit roster
        $submittedCount = $this->markEntryService->submitMarksRoster($courseExam, $this->evaluator->id);
        $this->assertEquals(2, $submittedCount);
        Event::assertDispatched(AssessmentMarksSubmitted::class);

        // Finalize roster
        $finalizedCount = $this->markEntryService->finalizeMarksRoster($courseExam, $this->admin->id);
        $this->assertEquals(2, $finalizedCount);
        Event::assertDispatched(AssessmentMarksFinalized::class);

        $this->assertEquals(CourseExamStatus::FINALIZED->value, $courseExam->fresh()->status->value);
    }

    public function test_statistical_moderation_preserves_raw_scores(): void
    {
        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_MOD_TEST',
            'session_name' => 'Moderation Test Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_MOD',
            'name' => 'Moderation Scheme',
            'components' => [
                ['name' => 'External Theory', 'code' => 'EXT', 'component_type' => 'EXTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100, 'passing_marks' => 40],
            ],
        ]);
        $comp = $scheme->components->first();

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        $this->registrationService->registerStudent($session, $courseExam, $this->student1->id);

        $this->markEntryService->saveDraftMarks($courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $comp->id, 'marks_obtained' => 38.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($courseExam, $this->evaluator->id);
        $this->markEntryService->finalizeMarksRoster($courseExam, $this->admin->id);

        // Apply 2 grace marks moderation to help bridge passing mark of 40
        $moderation = $this->moderationService->applyModeration($courseExam, [
            'assessment_component_id' => $comp->id,
            'moderation_type' => 'GRACE_MARKS',
            'grace_marks' => 2.0,
            'reason' => 'Curved moderation for border cases',
        ], $this->admin->id);

        $this->assertNotNull($moderation->id);

        $entry = ExamMarkEntry::where('course_exam_id', $courseExam->id)
            ->where('student_id', $this->student1->id)
            ->first();

        // Raw mark preserved exactly at 38.0 without silent overwriting
        $this->assertEquals(38.0, (float) $entry->raw_marks);
        $this->assertEquals(40.0, (float) $entry->moderated_marks);
        $this->assertEquals(40.0, (float) $entry->marks_obtained);
    }

    public function test_post_finalization_mark_correction_maker_checker(): void
    {
        Event::fake([MarkCorrectionApproved::class]);

        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_CORR_TEST',
            'session_name' => 'Correction Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_CORR',
            'name' => 'Correction Scheme',
            'components' => [
                ['name' => 'Practical', 'code' => 'PR', 'component_type' => 'PRACTICAL', 'max_marks' => 50, 'weightage_percentage' => 100],
            ],
        ]);
        $comp = $scheme->components->first();

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '14:00',
            'end_time' => '17:00',
        ]);

        $this->registrationService->registerStudent($session, $courseExam, $this->student1->id);

        $this->markEntryService->saveDraftMarks($courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $comp->id, 'marks_obtained' => 40.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($courseExam, $this->evaluator->id);
        $this->markEntryService->finalizeMarksRoster($courseExam, $this->admin->id);

        $entry = ExamMarkEntry::where('course_exam_id', $courseExam->id)
            ->where('student_id', $this->student1->id)
            ->first();

        // Maker requests correction
        $correction = $this->correctionService->requestCorrection($entry, [
            'corrected_marks' => 45.0,
            'reason' => 'Viva marks were wrongly transcribed as 10 instead of 15',
        ], $this->evaluator->id);

        $this->assertEquals('REQUESTED', $correction->status);
        $this->assertEquals(40.0, (float) $correction->old_score);
        $this->assertEquals(45.0, (float) $correction->new_score);

        // Checker approves correction
        $approved = $this->correctionService->approveCorrection($correction, $this->admin->id, 'Verified lab record book');
        $this->assertEquals('APPROVED', $approved->status);
        Event::assertDispatched(MarkCorrectionApproved::class);

        $this->assertEquals(45.0, (float) $entry->fresh()->marks_obtained);
    }

    public function test_result_computation_grade_calculation_and_publication(): void
    {
        Event::fake([
            ResultFinalized::class,
            ResultPublished::class,
        ]);

        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_RES_TEST',
            'session_name' => 'Result Computation Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_RES',
            'name' => '40 CIA / 60 ESE Scheme',
            'components' => [
                ['name' => 'CIA', 'code' => 'CIA', 'component_type' => 'INTERNAL', 'max_marks' => 40, 'weightage_percentage' => 40, 'passing_marks' => 16],
                ['name' => 'ESE', 'code' => 'ESE', 'component_type' => 'EXTERNAL', 'max_marks' => 60, 'weightage_percentage' => 60, 'passing_marks' => 24],
            ],
        ]);
        $cia = $scheme->components()->where('code', 'CIA')->first();
        $ese = $scheme->components()->where('code', 'ESE')->first();

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        $this->registrationService->registerStudent($session, $courseExam, $this->student1->id);

        // Marks: CIA 36/40, ESE 54/60 => Total 90/100 (Grade 'O', Points 10.0)
        $this->markEntryService->saveDraftMarks($courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $cia->id, 'marks_obtained' => 36.0],
            ['student_id' => $this->student1->id, 'assessment_component_id' => $ese->id, 'marks_obtained' => 54.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($courseExam, $this->evaluator->id);
        $this->markEntryService->finalizeMarksRoster($courseExam, $this->admin->id);

        // Move session to EVALUATION then FINALIZED
        $this->sessionService->updateSessionStatus($session, ExamSessionStatus::EVALUATION, $this->admin->id);
        $this->sessionService->updateSessionStatus($session, ExamSessionStatus::FINALIZED, $this->admin->id);

        // Compute results
        $computed = $this->resultService->computeSessionResults($session, $this->admin->id);
        $this->assertEquals(1, $computed);
        Event::assertDispatched(ResultFinalized::class);

        $result = ExamCourseResult::where('exam_session_id', $session->id)
            ->where('student_id', $this->student1->id)
            ->first();

        $this->assertEquals(90.0, (float) $result->total_scaled_marks);
        $this->assertEquals('O', $result->grade_letter);
        $this->assertEquals(10.0, (float) $result->grade_points);
        $this->assertEquals(4.0, (float) $result->credits_earned);
        $this->assertTrue($result->is_pass);

        // Publish results
        $published = $this->resultService->publishSessionResults($session, $this->admin->id);
        $this->assertEquals(1, $published);
        Event::assertDispatched(ResultPublished::class);

        $this->assertTrue($result->fresh()->is_published);
        $this->assertEquals(ExamSessionStatus::PUBLISHED->value, $session->fresh()->status->value);
    }

    public function test_revaluation_process_and_score_improvement(): void
    {
        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_REVAL_TEST',
            'session_name' => 'Revaluation Test Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_REVAL',
            'name' => 'Reval Scheme',
            'components' => [
                ['name' => 'Theory', 'code' => 'TH', 'component_type' => 'EXTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100, 'passing_marks' => 40],
            ],
        ]);
        $comp = $scheme->components->first();

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        $this->registrationService->registerStudent($session, $courseExam, $this->student1->id);

        $this->markEntryService->saveDraftMarks($courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $comp->id, 'marks_obtained' => 65.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($courseExam, $this->evaluator->id);
        $this->markEntryService->finalizeMarksRoster($courseExam, $this->admin->id);

        $this->sessionService->updateSessionStatus($session, ExamSessionStatus::EVALUATION, $this->admin->id);
        $this->sessionService->updateSessionStatus($session, ExamSessionStatus::FINALIZED, $this->admin->id);
        $this->resultService->computeSessionResults($session, $this->admin->id);
        $this->resultService->publishSessionResults($session, $this->admin->id);

        $result = ExamCourseResult::where('exam_session_id', $session->id)
            ->where('student_id', $this->student1->id)
            ->first();
        $this->assertEquals('B+', $result->grade_letter); // 65% is B+ (7.0 points)

        // Student applies for revaluation
        $reval = $this->revaluationService->applyRevaluation($result, 'Re-evaluate Q2 and Q5', 'TXN-12345');
        $this->assertEquals('REQUESTED', $reval->status->value);

        // Case 1: Revaluation gives lower marks (60) -> Original marks preserved
        $revalLower = $this->revaluationService->processRevaluation($reval, 60.0, $this->evaluator->id, 'Score lower, retained');
        $this->assertFalse($revalLower->is_score_changed);
        $this->assertEquals(65.0, (float) $result->fresh()->total_scaled_marks);

        // Case 2: Revaluation gives higher marks (75) -> Score updated to A (8.0 points)
        $revalHigher = $this->revaluationService->processRevaluation($reval, 75.0, $this->evaluator->id, 'Score improved, revised');
        $this->assertTrue($revalHigher->is_score_changed);
        $updatedResult = $result->fresh();
        $this->assertEquals(75.0, (float) $updatedResult->total_scaled_marks);
        $this->assertEquals('A', $updatedResult->grade_letter);
        $this->assertEquals(8.0, (float) $updatedResult->grade_points);
    }

    public function test_cross_tenant_isolation(): void
    {
        $otherOrg = Organization::factory()->create(['name' => 'Other Tenant Org', 'slug' => 'other-'.uniqid()]);

        $schemeOther = $this->schemeService->createScheme($otherOrg->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_OTHER',
            'name' => 'Other Org Scheme',
            'components' => [['name' => 'C1', 'code' => 'C1', 'component_type' => 'INTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100]],
        ]);

        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'SESS_CROSS',
            'session_name' => 'Cross Tenant Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $this->actingAs($this->admin);
        $response = $this->postJson("/api/v1/uniops/exams/sessions/{$session->id}/courses", [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $schemeOther->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        $response->assertStatus(403);
    }

    public function test_evaluator_assignment_enforcement(): void
    {
        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_EVAL_TEST',
            'session_name' => 'Evaluator Enforcement Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_EVL',
            'name' => 'Evaluator Scheme',
            'components' => [['name' => 'Theory', 'code' => 'TH', 'component_type' => 'EXTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100]],
        ]);

        $unassignedEvaluator = User::factory()->create(['email' => 'unassigned@test.edu', 'role' => 'faculty', 'type' => 'staff']);
        $unassignedEvaluator->update(['current_organization_id' => $this->org->id, 'current_workspace_id' => $this->ws->id]);

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
            'evaluator_ids' => [$this->evaluator->id], // Only $this->evaluator is assigned
        ]);

        $this->actingAs($unassignedEvaluator);
        $response = $this->getJson("/api/v1/uniops/exams/course-exams/{$courseExam->id}/roster");

        $response->assertStatus(403);
    }

    public function test_student_cannot_view_unauthorized_hall_ticket_or_results(): void
    {
        $session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'EX_STU_SEC',
            'session_name' => 'Student Security Session',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->reg2026->id,
            'code' => 'SCH_SEC',
            'name' => 'Security Scheme',
            'components' => [['name' => 'Theory', 'code' => 'TH', 'component_type' => 'EXTERNAL', 'max_marks' => 100, 'weightage_percentage' => 100]],
        ]);

        $courseExam = $this->sessionService->addCourseExam($session, [
            'course_id' => $this->course1->id,
            'assessment_scheme_id' => $scheme->id,
            'exam_date' => '2026-11-15',
            'start_time' => '10:00',
            'end_time' => '13:00',
        ]);

        // Student 2 registers
        $reg2 = $this->registrationService->registerStudent($session, $courseExam, $this->student2->id);
        $this->registrationService->generateHallTickets($session);

        // Student 1 attempts to download Student 2's hall ticket -> must be 403 Forbidden
        $this->actingAs($this->studentUser);
        $response = $this->getJson("/api/v1/uniops/exams/student/hall-ticket/{$reg2->id}");
        $response->assertStatus(403);
    }
}
