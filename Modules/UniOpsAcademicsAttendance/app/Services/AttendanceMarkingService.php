<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceFinalizedEvent;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceMarkedEvent;
use Modules\UniOpsAcademicsAttendance\Events\AttendanceThresholdBreachedEvent;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceSessionFinalizedException;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceValidationException;
use Modules\UniOpsAcademicsAttendance\Exceptions\CrossTenantAcademicException;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;
use Modules\UniOpsAcademicsAttendance\Models\AcadStudentEnrolment;
use Modules\UniOpsAcademicsAttendance\Models\AcadThresholdPolicy;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class AttendanceMarkingService
{
    public function __construct(
        protected AttendanceCalculationService $calculationService
    ) {}

    /**
     * Get or create an attendance session for a class.
     */
    public function getOrCreateSession(
        int $organizationId,
        int $campusId,
        int $courseDeliveryId,
        string $sessionDate,
        string $startTime,
        string $endTime,
        ?int $scheduledSessionId = null,
        ?int $teachingResourceId = null,
        ?int $roomId = null,
        string $sessionType = 'LECTURE',
        ?int $conductedByUserId = null,
        bool $isMakeup = false,
        ?string $sessionTopic = null
    ): AcadAttendanceSession {
        return DB::transaction(function () use (
            $organizationId,
            $campusId,
            $courseDeliveryId,
            $sessionDate,
            $startTime,
            $endTime,
            $scheduledSessionId,
            $teachingResourceId,
            $roomId,
            $sessionType,
            $conductedByUserId,
            $isMakeup,
            $sessionTopic
        ) {
            $delivery = TtCourseDelivery::query()
                ->where('id', $courseDeliveryId)
                ->first();

            if (! $delivery || $delivery->organization_id !== $organizationId) {
                throw new CrossTenantAcademicException("Course delivery {$courseDeliveryId} does not belong to organization {$organizationId}.");
            }

            $query = AcadAttendanceSession::query()
                ->where('organization_id', $organizationId)
                ->where('course_delivery_id', $courseDeliveryId)
                ->whereDate('session_date', $sessionDate)
                ->where('start_time', $startTime);

            if ($scheduledSessionId) {
                $query->where('scheduled_session_id', $scheduledSessionId);
            }

            $session = $query->first();

            if (! $session) {
                // Count active enrolled students
                $enrolledCount = AcadStudentEnrolment::query()
                    ->where('organization_id', $organizationId)
                    ->where('course_delivery_id', $courseDeliveryId)
                    ->where('status', 'ENROLLED')
                    ->count();

                $session = AcadAttendanceSession::create([
                    'organization_id' => $organizationId,
                    'campus_id' => $campusId,
                    'course_delivery_id' => $courseDeliveryId,
                    'scheduled_session_id' => $scheduledSessionId,
                    'teaching_resource_id' => $teachingResourceId,
                    'room_id' => $roomId,
                    'session_date' => $sessionDate,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'session_type' => $sessionType,
                    'session_topic' => $sessionTopic,
                    'conducted_by_user_id' => $conductedByUserId,
                    'status' => 'SCHEDULED',
                    'total_enrolled' => $enrolledCount,
                    'is_makeup' => $isMakeup,
                    'lock_version' => 0,
                ]);
            }

            return $session;
        });
    }

    /**
     * Mark attendance records for a session in bulk.
     * Records array format: [ ['student_id' => 12, 'status' => 'PRESENT', 'remarks' => null], ... ]
     */
    public function markAttendance(
        AcadAttendanceSession $session,
        array $records,
        int $actorUserId,
        string $entryMode = 'MANUAL'
    ): AcadAttendanceSession {
        return DB::transaction(function () use ($session, $records, $actorUserId, $entryMode) {
            // Lock session row for update
            $freshSession = AcadAttendanceSession::query()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($freshSession->isFinalized()) {
                throw new AttendanceSessionFinalizedException('Cannot directly modify attendance for a FINALIZED session. Submit a correction request instead.');
            }

            // Map all active enrolments for quick lookup
            $enrolments = AcadStudentEnrolment::query()
                ->where('organization_id', $freshSession->organization_id)
                ->where('course_delivery_id', $freshSession->course_delivery_id)
                ->where('status', 'ENROLLED')
                ->get()
                ->keyBy('student_id');

            $markedCount = 0;

            foreach ($records as $rec) {
                $studentId = (int) ($rec['student_id'] ?? 0);
                $status = strtoupper((string) ($rec['status'] ?? 'PRESENT'));
                $remarks = $rec['remarks'] ?? null;

                if (! in_array($status, ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED'], true)) {
                    throw new AttendanceValidationException("Invalid attendance status: {$status}");
                }

                $enrolment = $enrolments->get($studentId);
                if (! $enrolment) {
                    throw new AttendanceValidationException("Student {$studentId} is not enrolled in course delivery {$freshSession->course_delivery_id}.");
                }

                AcadAttendanceRecord::updateOrCreate(
                    [
                        'attendance_session_id' => $freshSession->id,
                        'student_id' => $studentId,
                    ],
                    [
                        'organization_id' => $freshSession->organization_id,
                        'course_enrolment_id' => $enrolment->id,
                        'status' => $status,
                        'marked_by_user_id' => $actorUserId,
                        'remarks' => $remarks,
                        'entry_mode' => $entryMode,
                    ]
                );

                $markedCount++;
            }

            // Recalculate summary counters
            $counts = AcadAttendanceRecord::query()
                ->where('attendance_session_id', $freshSession->id)
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'PRESENT' THEN 1 ELSE 0 END) as present_count,
                    SUM(CASE WHEN status = 'ABSENT' THEN 1 ELSE 0 END) as absent_count,
                    SUM(CASE WHEN status = 'LATE' THEN 1 ELSE 0 END) as late_count,
                    SUM(CASE WHEN status = 'EXCUSED' THEN 1 ELSE 0 END) as excused_count
                ")
                ->first();

            $freshSession->update([
                'status' => 'CONDUCTED',
                'total_enrolled' => $enrolments->count(),
                'total_present' => (int) ($counts->present_count ?? 0),
                'total_absent' => (int) ($counts->absent_count ?? 0),
                'total_late' => (int) ($counts->late_count ?? 0),
                'total_excused' => (int) ($counts->excused_count ?? 0),
                'conducted_by_user_id' => $actorUserId,
                'lock_version' => $freshSession->lock_version + 1,
            ]);

            AttendanceMarkedEvent::dispatch($freshSession, $markedCount, $actorUserId);

            return $freshSession->fresh();
        });
    }

    /**
     * Finalize an attendance session, locking it from direct modification.
     */
    public function finalizeSession(AcadAttendanceSession $session, int $actorUserId): AcadAttendanceSession
    {
        return DB::transaction(function () use ($session, $actorUserId) {
            $freshSession = AcadAttendanceSession::query()
                ->where('id', $session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($freshSession->isFinalized()) {
                throw new AttendanceSessionFinalizedException('Attendance session is already finalized.');
            }

            $freshSession->update([
                'status' => 'FINALIZED',
                'finalized_at' => now(),
                'finalized_by' => $actorUserId,
                'lock_version' => $freshSession->lock_version + 1,
            ]);

            AttendanceFinalizedEvent::dispatch($freshSession, $actorUserId);

            // Check threshold breaches for students marked absent in this session
            $this->checkThresholdBreaches($freshSession);

            return $freshSession->fresh();
        });
    }

    /**
     * Check threshold policy and dispatch warning events if needed.
     */
    protected function checkThresholdBreaches(AcadAttendanceSession $session): void
    {
        $policy = AcadThresholdPolicy::query()
            ->where('organization_id', $session->organization_id)
            ->where('is_active', true)
            ->first();

        if (! $policy || $policy->min_attendance_percentage === null) {
            return;
        }

        $minThreshold = (float) $policy->min_attendance_percentage;
        $warningThreshold = $policy->warning_threshold !== null ? (float) $policy->warning_threshold : null;

        $absentStudentIds = AcadAttendanceRecord::query()
            ->where('attendance_session_id', $session->id)
            ->whereIn('status', ['ABSENT', 'LATE'])
            ->pluck('student_id')
            ->toArray();

        foreach ($absentStudentIds as $studentId) {
            $calc = $this->calculationService->calculateStudentCourseAttendance($studentId, $session->course_delivery_id, $policy);
            if ($calc['percentage'] < $minThreshold) {
                $student = StudStudent::find($studentId);
                $delivery = TtCourseDelivery::find($session->course_delivery_id);
                if ($student && $delivery) {
                    AttendanceThresholdBreachedEvent::dispatch(
                        $student,
                        $delivery,
                        $calc['percentage'],
                        $minThreshold,
                        'DEFAULTER'
                    );
                }
            } elseif ($warningThreshold !== null && $calc['percentage'] < $warningThreshold) {
                $student = StudStudent::find($studentId);
                $delivery = TtCourseDelivery::find($session->course_delivery_id);
                if ($student && $delivery) {
                    AttendanceThresholdBreachedEvent::dispatch(
                        $student,
                        $delivery,
                        $calc['percentage'],
                        $warningThreshold,
                        'WARNING'
                    );
                }
            }
        }
    }
}
