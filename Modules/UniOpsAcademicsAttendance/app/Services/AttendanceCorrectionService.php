<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceCorrectionApprovedEvent;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceCorrectionConflictException;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceValidationException;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceCorrection;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;

class AttendanceCorrectionService
{
    /**
     * Submit an audited attendance correction request for a finalized or conducted session.
     */
    public function requestCorrection(
        AcadAttendanceRecord $record,
        string $newStatus,
        string $reason,
        int $requesterUserId
    ): AcadAttendanceCorrection {
        $newStatus = strtoupper($newStatus);
        if (! in_array($newStatus, ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED'], true)) {
            throw new AttendanceValidationException("Invalid attendance status: {$newStatus}");
        }

        if ($record->status === $newStatus) {
            throw new AttendanceValidationException("New status must differ from current status ({$record->status}).");
        }

        // Check for existing pending correction on this record
        $existingPending = AcadAttendanceCorrection::query()
            ->where('attendance_record_id', $record->id)
            ->where('status', 'PENDING')
            ->first();

        if ($existingPending) {
            throw new AttendanceCorrectionConflictException('A pending correction request already exists for this attendance record.');
        }

        return AcadAttendanceCorrection::create([
            'organization_id' => $record->organization_id,
            'attendance_record_id' => $record->id,
            'attendance_session_id' => $record->attendance_session_id,
            'student_id' => $record->student_id,
            'old_status' => $record->status,
            'new_status' => $newStatus,
            'reason' => $reason,
            'requested_by_user_id' => $requesterUserId,
            'status' => 'PENDING',
        ]);
    }

    /**
     * Approve a correction request, apply new status to attendance record, and update session counters.
     */
    public function approveCorrection(
        AcadAttendanceCorrection $correction,
        int $approverUserId,
        ?string $reviewNotes = null
    ): AcadAttendanceCorrection {
        return DB::transaction(function () use ($correction, $approverUserId, $reviewNotes) {
            $freshCorrection = AcadAttendanceCorrection::query()
                ->where('id', $correction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($freshCorrection->status !== 'PENDING') {
                throw new AttendanceCorrectionConflictException("Correction request has already been {$freshCorrection->status}.");
            }

            // Maker-checker invariant: Requester cannot approve their own correction
            if ($freshCorrection->requested_by_user_id === $approverUserId) {
                throw new AttendanceCorrectionConflictException('Maker-checker violation: Requester cannot approve their own correction request.');
            }

            $record = AcadAttendanceRecord::query()
                ->where('id', $freshCorrection->attendance_record_id)
                ->lockForUpdate()
                ->firstOrFail();

            $record->update([
                'status' => $freshCorrection->new_status,
                'remarks' => trim(($record->remarks ?? '')." [Corrected from {$freshCorrection->old_status}]"),
            ]);

            $freshCorrection->update([
                'status' => 'APPROVED',
                'approved_by_user_id' => $approverUserId,
                'reviewed_at' => now(),
                'review_notes' => $reviewNotes,
            ]);

            // Recalculate session counters
            $session = AcadAttendanceSession::query()
                ->where('id', $freshCorrection->attendance_session_id)
                ->lockForUpdate()
                ->firstOrFail();

            $counts = AcadAttendanceRecord::query()
                ->where('attendance_session_id', $session->id)
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'PRESENT' THEN 1 ELSE 0 END) as present_count,
                    SUM(CASE WHEN status = 'ABSENT' THEN 1 ELSE 0 END) as absent_count,
                    SUM(CASE WHEN status = 'LATE' THEN 1 ELSE 0 END) as late_count,
                    SUM(CASE WHEN status = 'EXCUSED' THEN 1 ELSE 0 END) as excused_count
                ")
                ->first();

            $session->update([
                'total_present' => (int) ($counts->present_count ?? 0),
                'total_absent' => (int) ($counts->absent_count ?? 0),
                'total_late' => (int) ($counts->late_count ?? 0),
                'total_excused' => (int) ($counts->excused_count ?? 0),
                'lock_version' => $session->lock_version + 1,
            ]);

            AttendanceCorrectionApprovedEvent::dispatch($freshCorrection, $approverUserId);

            return $freshCorrection->fresh();
        });
    }

    /**
     * Reject a correction request.
     */
    public function rejectCorrection(
        AcadAttendanceCorrection $correction,
        int $approverUserId,
        ?string $reviewNotes = null
    ): AcadAttendanceCorrection {
        return DB::transaction(function () use ($correction, $approverUserId, $reviewNotes) {
            $freshCorrection = AcadAttendanceCorrection::query()
                ->where('id', $correction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($freshCorrection->status !== 'PENDING') {
                throw new AttendanceCorrectionConflictException("Correction request has already been {$freshCorrection->status}.");
            }

            // Maker-checker invariant: Requester cannot reject their own correction
            if ($freshCorrection->requested_by_user_id === $approverUserId) {
                throw new AttendanceCorrectionConflictException('Maker-checker violation: Requester cannot reject their own correction request.');
            }

            $freshCorrection->update([
                'status' => 'REJECTED',
                'approved_by_user_id' => $approverUserId,
                'reviewed_at' => now(),
                'review_notes' => $reviewNotes,
            ]);

            return $freshCorrection->fresh();
        });
    }
}
