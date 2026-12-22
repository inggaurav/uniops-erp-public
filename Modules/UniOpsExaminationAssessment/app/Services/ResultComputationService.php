<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradeBand;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradingScheme;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsExaminationAssessment\Contracts\AssessmentOutcomeContract;
use Modules\UniOpsExaminationAssessment\Contracts\FinalizedCourseResultContract;
use Modules\UniOpsExaminationAssessment\Enums\CourseResultStatus;
use Modules\UniOpsExaminationAssessment\Enums\ExamSessionStatus;
use Modules\UniOpsExaminationAssessment\Events\ResultFinalized;
use Modules\UniOpsExaminationAssessment\Events\ResultPublished;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseResult;
use Modules\UniOpsExaminationAssessment\Models\ExamExamSession;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkEntry;
use Modules\UniOpsExaminationAssessment\Models\ExamStudentRegistration;

class ResultComputationService implements AssessmentOutcomeContract, FinalizedCourseResultContract
{
    public function __construct(
        protected AssessmentSchemeService $schemeService
    ) {}

    public function computeCourseResult(ExamStudentRegistration $registration): ExamCourseResult
    {
        return DB::transaction(function () use ($registration) {
            $course = CurrCourse::findOrFail($registration->course_id);
            $markEntries = $registration->markEntries()->with('component')->get();

            $totalInternal = 0.0;
            $totalExternal = 0.0;
            $totalWeightedMarks = 0.0;
            $hasSpecialFailure = false;
            $specialStatus = null;
            $failedMandatory = false;

            foreach ($markEntries as $entry) {
                $comp = $entry->component;
                if (! $comp) {
                    continue;
                }

                $maxMarks = (float) $comp->max_marks;
                $weight = (float) ($comp->weightage ?? 0.0);
                $score = (float) ($entry->final_score ?? 0.0);

                if ($entry->special_status && $entry->special_status->value !== 'PRESENT') {
                    $hasSpecialFailure = true;
                    $specialStatus = $entry->special_status->value;
                }

                if ($comp->min_pass_marks !== null && $score < (float) $comp->min_pass_marks) {
                    $failedMandatory = true;
                }

                $weightedComponentScore = $maxMarks > 0 ? ($score / $maxMarks) * $weight : 0.0;

                if ($comp->component_type && ($comp->component_type->value === 'INTERNAL' || $comp->component_type->value === 'CONTINUOUS')) {
                    $totalInternal += $score;
                } else {
                    $totalExternal += $score;
                }

                $totalWeightedMarks += $weightedComponentScore;
            }

            $percentage = round($totalWeightedMarks, 2);
            $resultStatus = CourseResultStatus::PASS;
            if ($hasSpecialFailure) {
                $resultStatus = $specialStatus === 'ABSENT' ? CourseResultStatus::ABSENT : CourseResultStatus::WITHHELD;
            } elseif ($failedMandatory || $percentage < 40.00) {
                $resultStatus = CourseResultStatus::FAIL;
            }

            // Grade Mapping via CurrGradingScheme & CurrGradeBand
            $reg = CurrRegulation::find($registration->regulation_id);
            $gradingScheme = $reg && $reg->grading_scheme_id
                ? CurrGradingScheme::find($reg->grading_scheme_id)
                : CurrGradingScheme::where('organization_id', $registration->organization_id)->first();

            $gradeBand = null;
            if ($gradingScheme) {
                $gradeBand = CurrGradeBand::where('scheme_id', $gradingScheme->id)
                    ->where('minimum_score', '<=', $percentage)
                    ->where('maximum_score', '>=', $percentage)
                    ->orderByDesc('minimum_score')
                    ->first();
            }

            $letterGrade = $resultStatus === CourseResultStatus::PASS && $gradeBand ? $gradeBand->letter_grade : 'F';
            $gradePoints = $resultStatus === CourseResultStatus::PASS && $gradeBand ? (float) $gradeBand->grade_points : 0.00;
            $creditsEarned = $resultStatus === CourseResultStatus::PASS ? (float) ($course->credits ?? 4.0) : 0.00;

            return ExamCourseResult::updateOrCreate(
                ['student_registration_id' => $registration->id],
                [
                    'organization_id' => $registration->organization_id,
                    'campus_id' => $registration->campus_id,
                    'exam_session_id' => $registration->exam_session_id,
                    'student_id' => $registration->student_id,
                    'course_id' => $registration->course_id,
                    'course_delivery_id' => $registration->course_delivery_id,
                    'regulation_id' => $registration->regulation_id,
                    'regulation_term_id' => $registration->regulation_term_id,
                    'attempt_number' => $registration->attempt_number,
                    'total_internal_marks' => round($totalInternal, 2),
                    'total_external_marks' => round($totalExternal, 2),
                    'total_marks' => $percentage,
                    'total_max_marks' => 100.00,
                    'percentage' => $percentage,
                    'grade_band_id' => $gradeBand?->id,
                    'letter_grade' => $letterGrade,
                    'grade_points' => $gradePoints,
                    'credits_earned' => $creditsEarned,
                    'result_status' => $resultStatus,
                    'is_finalized' => true,
                    'finalized_at' => now(),
                ]
            );
        });
    }

    public function computeSessionResults(ExamExamSession $session, int $userId): int
    {
        return DB::transaction(function () use ($session, $userId) {
            $registrations = ExamStudentRegistration::where('exam_session_id', $session->id)->get();
            $count = 0;

            foreach ($registrations as $reg) {
                $this->computeCourseResult($reg);
                $count++;
            }

            ResultFinalized::dispatch($session->id, $count, $userId);

            return $count;
        });
    }

    public function publishSessionResults(ExamExamSession $session, int $userId): int
    {
        return DB::transaction(function () use ($session, $userId) {
            $count = ExamCourseResult::where('exam_session_id', $session->id)->update([
                'is_published' => true,
                'published_at' => now(),
                'published_by_user_id' => $userId,
            ]);

            $session->update([
                'status' => ExamSessionStatus::PUBLISHED,
                'published_at' => now(),
                'published_by' => $userId,
            ]);

            ResultPublished::dispatch($session->id, $count, $userId);

            return $count;
        });
    }

    public function getFinalizedResultForStudent(int $organizationId, int $studentId, int $courseId): ?array
    {
        $res = ExamCourseResult::query()
            ->where('organization_id', $organizationId)
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->where('is_finalized', true)
            ->latest('attempt_number')
            ->first();

        if (! $res) {
            return null;
        }

        return [
            'total_marks' => (float) $res->total_marks,
            'percentage' => (float) $res->percentage,
            'letter_grade' => $res->letter_grade,
            'grade_points' => (float) $res->grade_points,
            'credits_earned' => (float) $res->credits_earned,
            'result_status' => $res->result_status instanceof CourseResultStatus ? $res->result_status->value : (string) $res->result_status,
            'attempt_number' => $res->attempt_number,
        ];
    }

    public function getStudentCumulativeCourseResults(int $organizationId, int $studentId): array
    {
        return ExamCourseResult::query()
            ->where('organization_id', $organizationId)
            ->where('student_id', $studentId)
            ->where('is_finalized', true)
            ->get()
            ->toArray();
    }

    public function isCourseCompleted(int $organizationId, int $studentId, int $courseId): bool
    {
        $res = $this->getFinalizedResultForStudent($organizationId, $studentId, $courseId);

        return $res && ($res['result_status'] === 'PASS' || $res['result_status'] === CourseResultStatus::PASS->value);
    }

    public function getCourseAssessmentComponents(int $regulationId, int $courseId): array
    {
        $scheme = $this->schemeService->getEffectiveScheme(0, $regulationId, $courseId);

        return $scheme ? $scheme->components->toArray() : [];
    }

    public function getStudentComponentScores(int $studentId, int $courseId, int $examSessionId): array
    {
        return ExamMarkEntry::query()
            ->where('student_id', $studentId)
            ->where('course_id', $courseId)
            ->where('exam_session_id', $examSessionId)
            ->get()
            ->toArray();
    }
}
