<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsExaminationAssessment\Models\ExamAssessmentComponent;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkEntry;
use Modules\UniOpsExaminationAssessment\Models\ExamModeration;

class ModerationService
{
    public function applyModeration(
        ExamCourseExam $courseExam,
        array $data,
        int $moderatorUserId
    ): ExamModeration {
        return DB::transaction(function () use ($courseExam, $data, $moderatorUserId) {
            $lockedExam = ExamCourseExam::where('id', $courseExam->id)->lockForUpdate()->firstOrFail();
            $compId = (int) $data['assessment_component_id'];
            $component = ExamAssessmentComponent::findOrFail($compId);

            $modType = strtoupper((string) ($data['moderation_type'] ?? 'GRACE_MARKS'));
            $graceMarks = (float) ($data['grace_marks'] ?? 0.0);
            $scalingFactor = (float) ($data['scaling_factor'] ?? 1.0);

            $delta = $graceMarks;

            // Fetch mark entries for component
            $entries = ExamMarkEntry::where('course_exam_id', $lockedExam->id)
                ->where('assessment_component_id', $compId)
                ->lockForUpdate()
                ->get();

            foreach ($entries as $entry) {
                if ($entry->raw_score === null) {
                    continue;
                }

                $raw = (float) $entry->raw_score;
                $newScore = $raw;

                if ($modType === 'GRACE_MARKS') {
                    $newScore = min($raw + $graceMarks, (float) $component->max_marks);
                } elseif ($modType === 'SCALING') {
                    $newScore = min($raw * $scalingFactor, (float) $component->max_marks);
                }

                // Preserve raw_score, set moderated_score and final_score
                $entry->update([
                    'moderated_score' => $newScore,
                    'final_score' => $newScore,
                ]);
            }

            return ExamModeration::create([
                'organization_id' => $lockedExam->organization_id,
                'campus_id' => $lockedExam->campus_id,
                'exam_session_id' => $lockedExam->exam_session_id,
                'course_exam_id' => $lockedExam->id,
                'assessment_component_id' => $compId,
                'scaling_delta' => $delta,
                'reason' => (string) $data['reason'],
                'moderator_user_id' => $moderatorUserId,
                'status' => 'APPLIED',
                'applied_at' => now(),
            ]);
        });
    }
}
