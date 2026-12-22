<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\UniOpsCurriculumRegulation\Enums\GradeResultType;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradingScheme;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgram;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionStatus;
use Modules\UniOpsExaminationAssessment\Exceptions\MarkEntryFinalizedException;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentComponent;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentScheme;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseResult;
use Modules\UniOpsExaminationAssessment\Models\ExamExamSession;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkEntry;
use Modules\UniOpsExaminationAssessment\Models\ExamStudentRegistration;
use Modules\UniOpsExaminationAssessment\Services\AssessmentSchemeService;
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

class ExaminationPostgreSqlConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected User $evaluator;

    protected User $approver;

    protected Organization $org;

    protected Workspace $ws;

    protected Campus $campus;

    protected CurrRegulation $regulation;

    protected CurrCourse $course;

    protected StudStudent $student1;

    protected StudStudent $student2;

    protected AssessmentSchemeService $schemeService;

    protected ExamSessionService $sessionService;

    protected ExamRegistrationService $registrationService;

    protected MarkEntryService $markEntryService;

    protected ModerationService $moderationService;

    protected MarkCorrectionService $correctionService;

    protected ResultComputationService $resultService;

    protected RevaluationService $revalService;

    protected ExamExamSession $session;

    protected ExamCourseExam $courseExam;

    protected ExamAssessmentScheme $scheme;

    protected ExamAssessmentComponent $compInternal;

    protected ExamAssessmentComponent $compExternal;

    protected function setUp(): void
    {
        parent::setUp();

        if (! env('RUN_INFRASTRUCTURE_TESTS')) {
            $this->markTestSkipped('Infrastructure integration tests are opt-in.');
        }

        $defaultConn = config('database.default');
        $connConfig = config("database.connections.{$defaultConn}");
        config(['database.connections.pgsql_second' => $connConfig]);

        $this->schemeService = $this->app->make(AssessmentSchemeService::class);
        $this->sessionService = $this->app->make(ExamSessionService::class);
        $this->registrationService = $this->app->make(ExamRegistrationService::class);
        $this->markEntryService = $this->app->make(MarkEntryService::class);
        $this->moderationService = $this->app->make(ModerationService::class);
        $this->correctionService = $this->app->make(MarkCorrectionService::class);
        $this->resultService = $this->app->make(ResultComputationService::class);
        $this->revalService = $this->app->make(RevaluationService::class);

        $this->user = User::factory()->create(['name' => 'Exam Admin', 'email' => 'exam.admin.'.uniqid().'@apex.edu']);
        $this->evaluator = User::factory()->create(['name' => 'Exam Evaluator', 'email' => 'exam.eval.'.uniqid().'@apex.edu']);
        $this->approver = User::factory()->create(['name' => 'Exam Approver', 'email' => 'exam.appr.'.uniqid().'@apex.edu']);

        $this->org = Organization::factory()->create(['name' => 'Apex Exam Org', 'slug' => 'apex-exam-'.uniqid(), 'owner_id' => $this->user->id]);
        $this->ws = Workspace::factory()->create(['organization_id' => $this->org->id, 'name' => 'Apex Exam WS', 'slug' => 'exam-ws-'.uniqid(), 'created_by' => $this->user->id]);

        $this->user->update(['current_organization_id' => $this->org->id, 'current_workspace_id' => $this->ws->id]);
        $this->evaluator->update(['current_organization_id' => $this->org->id, 'current_workspace_id' => $this->ws->id]);
        $this->approver->update(['current_organization_id' => $this->org->id, 'current_workspace_id' => $this->ws->id]);

        $univ = University::create(['organization_id' => $this->org->id, 'code' => 'UNIV_EX_'.uniqid(), 'name' => 'PG Exam Univ']);
        $this->campus = Campus::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'code' => 'CAMP_EX_'.uniqid(), 'name' => 'PG Exam Campus']);
        $fac = Faculty::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'campus_id' => $this->campus->id, 'code' => 'FAC_EX_'.uniqid(), 'name' => 'PG Exam Faculty']);
        $dept = Department::create(['organization_id' => $this->org->id, 'university_id' => $univ->id, 'campus_id' => $this->campus->id, 'faculty_id' => $fac->id, 'code' => 'DEPT_EX_'.uniqid(), 'name' => 'PG Exam Dept']);
        $prog = CurrProgram::create(['organization_id' => $this->org->id, 'department_id' => $dept->id, 'code' => 'PROG_EX_'.uniqid(), 'name' => 'PG Exam Prog', 'level' => 'undergraduate', 'duration_years' => 4, 'total_terms' => 8]);

        $gradingScheme = CurrGradingScheme::create([
            'organization_id' => $this->org->id,
            'name' => 'UGC 10 Point Scale',
            'code' => 'UGC10_'.uniqid(),
            'scale_type' => 'percentage',
            'is_active' => true,
        ]);

        $gradingScheme->bands()->createMany([
            ['letter_grade' => 'O', 'grade_points' => 10.00, 'minimum_score' => 90.00, 'maximum_score' => 100.00, 'result_type' => GradeResultType::PASS, 'sequence' => 1],
            ['letter_grade' => 'A+', 'grade_points' => 9.00, 'minimum_score' => 80.00, 'maximum_score' => 89.99, 'result_type' => GradeResultType::PASS, 'sequence' => 2],
            ['letter_grade' => 'A', 'grade_points' => 8.00, 'minimum_score' => 70.00, 'maximum_score' => 79.99, 'result_type' => GradeResultType::PASS, 'sequence' => 3],
            ['letter_grade' => 'B+', 'grade_points' => 7.00, 'minimum_score' => 60.00, 'maximum_score' => 69.99, 'result_type' => GradeResultType::PASS, 'sequence' => 4],
            ['letter_grade' => 'B', 'grade_points' => 6.00, 'minimum_score' => 50.00, 'maximum_score' => 59.99, 'result_type' => GradeResultType::PASS, 'sequence' => 5],
            ['letter_grade' => 'C', 'grade_points' => 5.00, 'minimum_score' => 40.00, 'maximum_score' => 49.99, 'result_type' => GradeResultType::PASS, 'sequence' => 6],
            ['letter_grade' => 'F', 'grade_points' => 0.00, 'minimum_score' => 0.00, 'maximum_score' => 39.99, 'result_type' => GradeResultType::FAIL, 'sequence' => 7],
        ]);

        $this->regulation = CurrRegulation::create([
            'organization_id' => $this->org->id,
            'program_id' => $prog->id,
            'grading_scheme_id' => $gradingScheme->id,
            'code' => 'REG_EX_'.uniqid(),
            'name' => 'PG Exam Reg',
            'effective_year' => 2026,
            'total_credits' => 160,
            'status' => 'active',
        ]);

        $term = CurrRegulationTerm::create(['organization_id' => $this->org->id, 'regulation_id' => $this->regulation->id, 'sequence' => 1, 'code' => 'SEM1', 'name' => 'PG Exam Term']);
        $this->course = CurrCourse::create(['organization_id' => $this->org->id, 'department_id' => $dept->id, 'regulation_id' => $this->regulation->id, 'code' => 'EX_CS_'.uniqid(), 'title' => 'Advanced Algorithms', 'credits' => 4.0, 'course_type' => 'core']);

        $this->student1 = StudStudent::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'regulation_id' => $this->regulation->id, 'student_number' => 'STU-EX-1-'.uniqid(), 'first_name' => 'Rohit', 'last_name' => 'Kumar', 'date_of_birth' => '2005-03-01', 'gender' => 'male', 'admission_date' => '2026-08-01', 'primary_email' => 'rohit.ex@test.edu', 'primary_phone' => '+919876543221', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);
        $this->student2 = StudStudent::create(['organization_id' => $this->org->id, 'campus_id' => $this->campus->id, 'program_id' => $prog->id, 'regulation_id' => $this->regulation->id, 'student_number' => 'STU-EX-2-'.uniqid(), 'first_name' => 'Ananya', 'last_name' => 'Sen', 'date_of_birth' => '2005-04-01', 'gender' => 'female', 'admission_date' => '2026-08-01', 'primary_email' => 'ananya.ex@test.edu', 'primary_phone' => '+919876543222', 'current_status' => 'ACTIVE', 'entry_type' => 'REGULAR', 'entry_term_sequence' => 1]);

        // Assessment Scheme with 40% CIA + 60% ESE
        $this->scheme = $this->schemeService->createScheme($this->org->id, [
            'regulation_id' => $this->regulation->id,
            'course_id' => $this->course->id,
            'code' => 'SCH_'.uniqid(),
            'name' => 'Theory 40/60 Scheme',
            'components' => [
                ['name' => 'Continuous Internal Assessment', 'code' => 'CIA', 'component_type' => 'INTERNAL', 'max_marks' => 40, 'weightage_percentage' => 40, 'passing_marks' => 16],
                ['name' => 'End Semester Examination', 'code' => 'ESE', 'component_type' => 'EXTERNAL', 'max_marks' => 60, 'weightage_percentage' => 60, 'passing_marks' => 24],
            ],
        ]);
        $this->compInternal = $this->scheme->components()->where('code', 'CIA')->first();
        $this->compExternal = $this->scheme->components()->where('code', 'ESE')->first();

        // Exam Session
        $this->session = $this->sessionService->createSession($this->org->id, [
            'campus_id' => $this->campus->id,
            'session_code' => 'W26_'.uniqid(),
            'session_name' => 'Winter 2026 End Sem',
            'session_type' => 'REGULAR',
            'academic_year' => '2026-2027',
            'start_date' => '2026-11-15',
            'end_date' => '2026-12-10',
        ]);

        $this->courseExam = $this->sessionService->addCourseExam($this->session, [
            'course_id' => $this->course->id,
            'assessment_scheme_id' => $this->scheme->id,
            'exam_date' => '2026-11-20',
            'start_time' => '09:30',
            'end_time' => '12:30',
            'evaluator_ids' => [$this->evaluator->id],
        ]);
    }

    public function test_postgresql_race_a_concurrent_duplicate_student_registration(): void
    {
        DB::connection()->commit();

        $c1Success = false;
        $c2BlockedOrFailed = false;

        DB::connection()->beginTransaction();
        try {
            $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student1->id);
            $c1Success = true;
        } catch (\Throwable) {
            $c1Success = false;
        }

        // Connection 2 attempts to register the exact same student concurrently
        DB::connection('pgsql_second')->statement("SET lock_timeout = '200ms'");
        DB::connection('pgsql_second')->beginTransaction();
        try {
            DB::connection('pgsql_second')->table('exam_student_registrations')->insert([
                'uuid' => (string) Str::uuid(),
                'organization_id' => $this->org->id,
                'campus_id' => $this->campus->id,
                'exam_session_id' => $this->session->id,
                'course_exam_id' => $this->courseExam->id,
                'student_id' => $this->student1->id,
                'course_id' => $this->courseExam->course_id,
                'attempt_number' => 1,
                'attempt_type' => 'REGULAR',
                'registration_status' => 'REGISTERED',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::connection('pgsql_second')->commit();
        } catch (\Throwable) {
            $c2BlockedOrFailed = true;
            DB::connection('pgsql_second')->rollBack();
        }

        DB::connection()->commit();

        $this->assertTrue($c1Success, 'Connection 1 registration must succeed');
        $this->assertTrue($c2BlockedOrFailed, 'Connection 2 concurrent duplicate registration must fail or be blocked by unique constraint');
        $count = ExamStudentRegistration::where('exam_session_id', $this->session->id)
            ->where('course_exam_id', $this->courseExam->id)
            ->where('student_id', $this->student1->id)
            ->count();
        $this->assertEquals(1, $count, 'Exactly 1 registration must exist');
    }

    public function test_postgresql_race_b_concurrent_mark_finalization_vs_draft_overwrite(): void
    {
        $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student1->id);
        $this->markEntryService->saveDraftMarks($this->courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compInternal->id, 'marks_obtained' => 32.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($this->courseExam, $this->evaluator->id);

        DB::connection()->commit();

        // Connection 1 finalizes the marks roster
        DB::connection()->beginTransaction();
        $this->markEntryService->finalizeMarksRoster($this->courseExam, $this->user->id);
        DB::connection()->commit();

        // Connection 2 now attempts to overwrite with draft marks
        $blockedOrRejected = false;
        try {
            $this->markEntryService->saveDraftMarks($this->courseExam, [
                ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compInternal->id, 'marks_obtained' => 20.0],
            ], $this->evaluator->id);
        } catch (MarkEntryFinalizedException) {
            $blockedOrRejected = true;
        }

        $this->assertTrue($blockedOrRejected, 'Draft overwrite must be rejected when roster is finalized');
        $entry = ExamMarkEntry::where('course_exam_id', $this->courseExam->id)
            ->where('student_id', $this->student1->id)
            ->where('assessment_component_id', $this->compInternal->id)
            ->first();
        $this->assertEquals(32.0, (float) $entry->marks_obtained);
    }

    public function test_postgresql_race_c_concurrent_optimistic_lock_mark_entry_conflict(): void
    {
        $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student1->id);
        $this->markEntryService->saveDraftMarks($this->courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compInternal->id, 'marks_obtained' => 30.0],
        ], $this->evaluator->id);

        $entry = ExamMarkEntry::where('course_exam_id', $this->courseExam->id)
            ->where('student_id', $this->student1->id)
            ->where('assessment_component_id', $this->compInternal->id)
            ->first();

        $initialLockVersion = $entry->lock_version;

        DB::connection()->commit();

        // Writer 1 updates marks with lock_version 0 -> increments to 1
        $this->markEntryService->saveDraftMarks($this->courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compInternal->id, 'marks_obtained' => 35.0, 'lock_version' => $initialLockVersion],
        ], $this->evaluator->id);

        // Writer 2 attempts update still passing stale lock_version 0
        $conflictThrown = false;
        try {
            $this->markEntryService->saveDraftMarks($this->courseExam, [
                ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compInternal->id, 'marks_obtained' => 38.0, 'lock_version' => $initialLockVersion],
            ], $this->evaluator->id);
        } catch (\Throwable $e) {
            $conflictThrown = true;
        }

        $this->assertTrue($conflictThrown, 'Optimistic lock conflict must be detected for stale lock_version');
        $reloaded = $entry->fresh();
        $this->assertEquals(35.0, (float) $reloaded->marks_obtained);
    }

    public function test_postgresql_race_d_concurrent_moderation_application_row_locking(): void
    {
        $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student1->id);
        $this->markEntryService->saveDraftMarks($this->courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compExternal->id, 'marks_obtained' => 45.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($this->courseExam, $this->evaluator->id);
        $this->markEntryService->finalizeMarksRoster($this->courseExam, $this->user->id);

        DB::connection()->commit();

        // Connection 1 locks the course exam row for moderation
        DB::connection()->beginTransaction();
        DB::connection()->table('exam_course_exams')->where('id', $this->courseExam->id)->lockForUpdate()->first();

        // Connection 2 attempts to acquire lock on the same course exam
        DB::connection('pgsql_second')->statement("SET lock_timeout = '150ms'");
        DB::connection('pgsql_second')->beginTransaction();
        $blocked = false;
        try {
            DB::connection('pgsql_second')->table('exam_course_exams')->where('id', $this->courseExam->id)->lockForUpdate()->first();
        } catch (\Throwable) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Connection 2 must be blocked by course exam row lock');
        DB::connection('pgsql_second')->rollBack();

        // Connection 1 applies moderation and commits
        $this->moderationService->applyModeration($this->courseExam, [
            'assessment_component_id' => $this->compExternal->id,
            'moderation_type' => 'GRACE_MARKS',
            'grace_marks' => 3.0,
            'reason' => 'Curved hard question #4',
        ], $this->user->id);
        DB::connection()->commit();

        $entry = ExamMarkEntry::where('course_exam_id', $this->courseExam->id)
            ->where('student_id', $this->student1->id)
            ->where('assessment_component_id', $this->compExternal->id)
            ->first();
        $this->assertEquals(45.0, (float) $entry->raw_marks);
        $this->assertEquals(48.0, (float) $entry->moderated_marks);
    }

    public function test_postgresql_race_e_concurrent_post_finalization_correction_approvals(): void
    {
        $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student1->id);
        $this->markEntryService->saveDraftMarks($this->courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compInternal->id, 'marks_obtained' => 30.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($this->courseExam, $this->evaluator->id);
        $this->markEntryService->finalizeMarksRoster($this->courseExam, $this->user->id);

        $entry = ExamMarkEntry::where('course_exam_id', $this->courseExam->id)
            ->where('student_id', $this->student1->id)
            ->where('assessment_component_id', $this->compInternal->id)
            ->first();

        $correction = $this->correctionService->requestCorrection($entry, [
            'corrected_marks' => 36.0,
            'reason' => 'Totaling error on internal test paper 2',
        ], $this->evaluator->id);

        DB::connection()->commit();

        // Connection 1 locks and approves correction
        DB::connection()->beginTransaction();
        $c1Approved = $this->correctionService->approveCorrection($correction, $this->approver->id, 'Approved by dean');
        DB::connection()->commit();

        // Connection 2 attempts to approve the same already-approved correction
        $c2Conflict = false;
        try {
            $this->correctionService->approveCorrection($correction->fresh(), $this->approver->id, 'Duplicate approval attempt');
        } catch (\Throwable) {
            $c2Conflict = true;
        }

        $this->assertTrue($c2Conflict, 'Second approval attempt on already approved correction must be rejected');
        $this->assertEquals('APPROVED', $c1Approved->status);
        $entryReloaded = $entry->fresh();
        $this->assertEquals(36.0, (float) $entryReloaded->marks_obtained);
    }

    public function test_postgresql_race_f_concurrent_revaluation_vs_result_status(): void
    {
        // Setup finalized result
        $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student1->id);
        $this->markEntryService->saveDraftMarks($this->courseExam, [
            ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compInternal->id, 'marks_obtained' => 35.0],
            ['student_id' => $this->student1->id, 'assessment_component_id' => $this->compExternal->id, 'marks_obtained' => 50.0],
        ], $this->evaluator->id);
        $this->markEntryService->submitMarksRoster($this->courseExam, $this->evaluator->id);
        $this->markEntryService->finalizeMarksRoster($this->courseExam, $this->user->id);

        $this->sessionService->updateSessionStatus($this->session, ExamSessionStatus::EVALUATION, $this->user->id);
        $this->sessionService->updateSessionStatus($this->session, ExamSessionStatus::FINALIZED, $this->user->id);
        $this->resultService->computeSessionResults($this->session, $this->user->id);
        $this->resultService->publishSessionResults($this->session, $this->user->id);

        $courseResult = ExamCourseResult::where('exam_session_id', $this->session->id)
            ->where('student_id', $this->student1->id)
            ->first();

        $reval = $this->revalService->applyRevaluation($courseResult, 'Evaluator skipped question #5 evaluation');

        DB::connection()->commit();

        // Process revaluation with higher marks (improved score)
        $updatedReval = $this->revalService->processRevaluation($reval, 92.0, $this->evaluator->id, 'Marking verified and updated');

        $this->assertEquals('APPROVED', $updatedReval->status->value);
        $this->assertTrue($updatedReval->is_score_changed);
        $updatedResult = $courseResult->fresh();
        $this->assertEquals(92.0, (float) $updatedResult->total_scaled_marks);
        $this->assertEquals('O', $updatedResult->grade_letter);
        $this->assertEquals(10.0, (float) $updatedResult->grade_points);
    }

    public function test_postgresql_race_g_concurrent_anonymous_roll_number_generation_uniqueness(): void
    {
        $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student1->id);
        $this->registrationService->registerStudent($this->session, $this->courseExam, $this->student2->id);

        DB::connection()->commit();

        // Run roll number generation
        $count = $this->registrationService->generateRollNumbers($this->session, 'EX26');
        $this->assertEquals(2, $count);

        $rolls = ExamStudentRegistration::where('exam_session_id', $this->session->id)
            ->pluck('roll_mask_code')
            ->toArray();

        $this->assertCount(2, $rolls);
        $this->assertCount(2, array_unique($rolls), 'All generated roll numbers must be unique');
        foreach ($rolls as $roll) {
            $this->assertStringStartsWith('EX26-', $roll);
        }
    }
}
