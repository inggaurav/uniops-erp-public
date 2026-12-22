<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradeBand;
use Modules\UniOpsCurriculumRegulation\Models\CurrGradingScheme;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsExaminationAssessment\Enums\CourseResultStatus;
use Modules\UniOpsExaminationAssessment\Enums\RevaluationStatus;
use Modules\UniOpsExaminationAssessment\Exceptions\RevaluationConflictException;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseResult;
use Modules\UniOpsExaminationAssessment\Models\ExamRevaluation;

class RevaluationService
{
    public function applyRevaluation(
        ExamCourseResult $result,
        string $reason,
        ?string $feeTransactionId = null
    ): ExamRevaluation {
        if (! $result->is_published) {
            throw new RevaluationConflictException('Cannot request revaluation on unpublished results.');
        }

        return ExamRevaluation::create([
            'organization_id' => $result->organization_id,
            'campus_id' => $result->campus_id,
            'course_result_id' => $result->id,
            'student_id' => $result->student_id,
            'course_id' => $result->course_id,
            'original_marks' => $result->total_marks,
            'original_grade' => $result->letter_grade,
            'reason' => $reason,
            'status' => RevaluationStatus::REQUESTED,
        ]);
    }

    public function processRevaluation(
        ExamRevaluation $revaluation,
        float $revisedMarks,
        int $evaluatorUserId,
        ?string $remarks = null
    ): ExamRevaluation {
        return DB::transaction(function () use ($revaluation, $revisedMarks, $evaluatorUserId, $remarks) {
            /** @var ExamRevaluation $locked */
            $locked = ExamRevaluation::where('id', $revaluation->id)->lockForUpdate()->firstOrFail();
            $result = $locked->courseResult()->lockForUpdate()->firstOrFail();

            $reg = CurrRegulation::find($result->regulation_id);
            $gradingScheme = $reg && $reg->grading_scheme_id
                ? CurrGradingScheme::find($reg->grading_scheme_id)
                : CurrGradingScheme::where('organization_id', $result->organization_id)->first();

            $gradeBand = null;
            if ($gradingScheme) {
                $gradeBand = CurrGradeBand::where('scheme_id', $gradingScheme->id)
                    ->where('minimum_score', '<=', $revisedMarks)
                    ->where('maximum_score', '>=', $revisedMarks)
                    ->orderByDesc('minimum_score')
                    ->first();
            }

            $newGrade = $gradeBand ? $gradeBand->letter_grade : 'F';
            $newPoints = $gradeBand ? (float) $gradeBand->grade_points : 0.00;

            $isScoreImproved = $revisedMarks > (float) $locked->original_marks;

            $locked->update([
                'revalued_marks' => $revisedMarks,
                'revalued_grade' => $newGrade,
                'assigned_evaluator_id' => $evaluatorUserId,
                'approved_by_user_id' => $evaluatorUserId,
                'status' => RevaluationStatus::APPROVED,
                'remarks' => $remarks,
                'reviewed_at' => now(),
            ]);

            if ($isScoreImproved) {
                $passed = $revisedMarks >= 40.00;
                $result->update([
                    'total_marks' => $revisedMarks,
                    'percentage' => $revisedMarks,
                    'letter_grade' => $newGrade,
                    'grade_points' => $newPoints,
                    'result_status' => $passed ? CourseResultStatus::PASS : CourseResultStatus::FAIL,
                    'lock_version' => $result->lock_version + 1,
                ]);
            }

            return $locked;
        });
    }
}
