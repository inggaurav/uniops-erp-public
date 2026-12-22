<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsExaminationAssessment\Events\MarkCorrectionApproved;
use Modules\UniOpsExaminationAssessment\Exceptions\InvalidMarkException;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkCorrection;
use Modules\UniOpsExaminationAssessment\Models\ExamMarkEntry;

class MarkCorrectionService
{
    public function requestCorrection(
        ExamMarkEntry $markEntry,
        array $data,
        int $requesterUserId
    ): ExamMarkCorrection {
        return ExamMarkCorrection::create([
            'organization_id' => $markEntry->organization_id,
            'campus_id' => $markEntry->campus_id,
            'mark_entry_id' => $markEntry->id,
            'student_id' => $markEntry->student_id,
            'course_id' => $markEntry->course_id,
            'assessment_component_id' => $markEntry->assessment_component_id,
            'old_score' => $markEntry->final_score,
            'new_score' => $data['corrected_marks'] ?? null,
            'old_special_status' => $markEntry->special_status?->value,
            'new_special_status' => $data['corrected_special_status'] ?? null,
            'reason' => $data['reason'],
            'requested_by_user_id' => $requesterUserId,
            'status' => 'REQUESTED',
        ]);
    }

    public function approveCorrection(
        ExamMarkCorrection $correction,
        int $approverUserId,
        ?string $reviewNotes = null
    ): ExamMarkCorrection {
        return DB::transaction(function () use ($correction, $approverUserId, $reviewNotes) {
            /** @var ExamMarkCorrection $locked */
            $locked = ExamMarkCorrection::where('id', $correction->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'APPROVED') {
                throw new InvalidMarkException('Mark correction request has already been approved.');
            }

            $entry = $locked->markEntry()->lockForUpdate()->firstOrFail();

            $newScore = $locked->new_score !== null ? (float) $locked->new_score : null;
            $entry->update([
                'final_score' => $newScore,
                'raw_score' => $newScore,
                'moderated_score' => null,
                'lock_version' => $entry->lock_version + 1,
            ]);

            $locked->update([
                'status' => 'APPROVED',
                'approved_by_user_id' => $approverUserId,
                'review_notes' => $reviewNotes,
                'reviewed_at' => now(),
            ]);

            $oldScore = $locked->old_score !== null ? (float) $locked->old_score : 0.0;
            MarkCorrectionApproved::dispatch($locked->id, $approverUserId, $oldScore, $newScore ?? 0.0);

            return $locked;
        });
    }

    public function rejectCorrection(
        ExamMarkCorrection $correction,
        int $approverUserId,
        string $rejectionReason
    ): ExamMarkCorrection {
        $correction->update([
            'status' => 'REJECTED',
            'approved_by_user_id' => $approverUserId,
            'review_notes' => $rejectionReason,
            'reviewed_at' => now(),
        ]);

        return $correction;
    }
}
