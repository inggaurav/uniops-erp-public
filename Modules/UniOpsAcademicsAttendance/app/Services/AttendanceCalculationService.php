<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Services;

use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceRecord;
use Modules\UniOpsAcademicsAttendance\Models\AcadAttendanceSession;
use Modules\UniOpsAcademicsAttendance\Models\AcadStudentEnrolment;
use Modules\UniOpsAcademicsAttendance\Models\AcadThresholdPolicy;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class AttendanceCalculationService
{
    /**
     * Authoritative calculation of a student's attendance in a single course delivery.
     * Denominator rule: Countable sessions are strictly those in status 'CONDUCTED' or 'FINALIZED'.
     * Cancelled and future scheduled sessions are excluded.
     */
    public function calculateStudentCourseAttendance(
        int $studentId,
        int $courseDeliveryId,
        ?AcadThresholdPolicy $policy = null
    ): array {
        $delivery = TtCourseDelivery::findOrFail($courseDeliveryId);

        if (! $policy) {
            $policy = AcadThresholdPolicy::query()
                ->where('organization_id', $delivery->organization_id)
                ->where(function ($q) use ($delivery) {
                    $q->where('campus_id', $delivery->campus_id)
                        ->orWhereNull('campus_id');
                })
                ->where('is_active', true)
                ->orderByRaw('campus_id IS NOT NULL DESC')
                ->first();
        }

        $minThreshold = $policy && $policy->min_attendance_percentage !== null ? (float) $policy->min_attendance_percentage : 75.00;
        $lateRatio = $policy && isset($policy->metadata['late_to_absent_ratio']) ? (float) $policy->metadata['late_to_absent_ratio'] : 0.0;

        // Total countable sessions conducted for this course delivery
        $countableSessionIds = AcadAttendanceSession::query()
            ->where('course_delivery_id', $courseDeliveryId)
            ->whereIn('status', ['CONDUCTED', 'FINALIZED'])
            ->pluck('id')
            ->toArray();

        $totalConducted = count($countableSessionIds);

        if ($totalConducted === 0) {
            return [
                'course_delivery_id' => $courseDeliveryId,
                'student_id' => $studentId,
                'total_conducted' => 0,
                'attended_sessions' => 0,
                'present_count' => 0,
                'absent_count' => 0,
                'late_count' => 0,
                'excused_count' => 0,
                'percentage' => 100.00,
                'min_required_percentage' => $minThreshold,
                'is_defaulter' => false,
                'needed_classes_to_clear' => 0,
                'margin_classes_allowed_to_miss' => 0,
            ];
        }

        // Student's records across these countable sessions
        $recordCounts = AcadAttendanceRecord::query()
            ->whereIn('attendance_session_id', $countableSessionIds)
            ->where('student_id', $studentId)
            ->selectRaw("
                SUM(CASE WHEN status = 'PRESENT' THEN 1 ELSE 0 END) as present_count,
                SUM(CASE WHEN status = 'ABSENT' THEN 1 ELSE 0 END) as absent_count,
                SUM(CASE WHEN status = 'LATE' THEN 1 ELSE 0 END) as late_count,
                SUM(CASE WHEN status = 'EXCUSED' THEN 1 ELSE 0 END) as excused_count
            ")
            ->first();

        $present = (int) ($recordCounts->present_count ?? 0);
        $absent = (int) ($recordCounts->absent_count ?? 0);
        $late = (int) ($recordCounts->late_count ?? 0);
        $excused = (int) ($recordCounts->excused_count ?? 0);

        // Effective attended calculation:
        // Present counts as 1.0
        // Excused counts as 1.0 (approved institutional duty / sick)
        // Late penalty: late_ratio lates = 1 absent
        $latePenaltyAbsents = $lateRatio > 0 ? (int) floor($late / $lateRatio) : 0;
        $effectiveAttended = $present + $excused + ($late - $latePenaltyAbsents);

        $percentage = round(($effectiveAttended / $totalConducted) * 100, 2);
        if ($percentage > 100.0) {
            $percentage = 100.0;
        }

        $isDefaulter = $percentage < $minThreshold;

        // Calculate needed classes or margin allowed to miss to stay above threshold
        $neededClasses = 0;
        $marginClasses = 0;

        if ($isDefaulter) {
            // (attended + N) / (conducted + N) >= threshold / 100
            // attended + N >= (threshold/100)*conducted + (threshold/100)*N
            // N * (1 - threshold/100) >= (threshold/100)*conducted - attended
            $reqFrac = $minThreshold / 100.0;
            if ($reqFrac < 1.0) {
                $num = ($reqFrac * $totalConducted) - $effectiveAttended;
                $den = 1.0 - $reqFrac;
                $neededClasses = (int) max(1, ceil($num / $den));
            }
        } else {
            // How many consecutive classes can student miss:
            // attended / (conducted + M) >= threshold / 100
            // conducted + M <= attended / (threshold/100)
            // M <= (attended / reqFrac) - conducted
            $reqFrac = $minThreshold / 100.0;
            if ($reqFrac > 0) {
                $maxPossibleConducted = floor($effectiveAttended / $reqFrac);
                $marginClasses = (int) max(0, $maxPossibleConducted - $totalConducted);
            }
        }

        return [
            'course_delivery_id' => $courseDeliveryId,
            'student_id' => $studentId,
            'total_conducted' => $totalConducted,
            'attended_sessions' => $effectiveAttended,
            'present_count' => $present,
            'absent_count' => $absent,
            'late_count' => $late,
            'excused_count' => $excused,
            'percentage' => $percentage,
            'min_required_percentage' => $minThreshold,
            'is_defaulter' => $isDefaulter,
            'needed_classes_to_clear' => $neededClasses,
            'margin_classes_allowed_to_miss' => $marginClasses,
        ];
    }

    /**
     * Term-wide attendance summary across all enrolled courses for a student.
     */
    public function calculateStudentTermSummary(int $studentId, int $regulationTermId): array
    {
        $enrolments = AcadStudentEnrolment::query()
            ->with(['course', 'courseDelivery'])
            ->where('student_id', $studentId)
            ->where('regulation_term_id', $regulationTermId)
            ->where('status', 'ENROLLED')
            ->get();

        $courseSummaries = [];
        $totalConductedAll = 0;
        $totalAttendedAll = 0;
        $defaulterCourseCount = 0;

        foreach ($enrolments as $enrolment) {
            $summary = $this->calculateStudentCourseAttendance($studentId, $enrolment->course_delivery_id);
            $summary['course_code'] = $enrolment->course?->code ?? 'N/A';
            $summary['course_name'] = $enrolment->course?->name ?? 'N/A';
            $summary['delivery_code'] = $enrolment->courseDelivery?->delivery_code ?? 'N/A';

            $courseSummaries[] = $summary;
            $totalConductedAll += $summary['total_conducted'];
            $totalAttendedAll += $summary['attended_sessions'];
            if ($summary['is_defaulter']) {
                $defaulterCourseCount++;
            }
        }

        $overallPercentage = $totalConductedAll > 0
            ? round(($totalAttendedAll / $totalConductedAll) * 100, 2)
            : 100.00;

        return [
            'student_id' => $studentId,
            'regulation_term_id' => $regulationTermId,
            'total_courses' => $enrolments->count(),
            'total_conducted' => $totalConductedAll,
            'total_attended' => $totalAttendedAll,
            'overall_percentage' => $overallPercentage,
            'defaulter_course_count' => $defaulterCourseCount,
            'courses' => $courseSummaries,
        ];
    }

    /**
     * Get list of defaulters for a course delivery.
     */
    public function getCourseDefaulterList(int $courseDeliveryId, ?float $threshold = null): array
    {
        $enrolments = AcadStudentEnrolment::query()
            ->with('student')
            ->where('course_delivery_id', $courseDeliveryId)
            ->where('status', 'ENROLLED')
            ->get();

        $defaulters = [];

        foreach ($enrolments as $enrolment) {
            $calc = $this->calculateStudentCourseAttendance($enrolment->student_id, $courseDeliveryId);
            $cutoff = $threshold ?? $calc['min_required_percentage'];

            if ($calc['percentage'] < $cutoff) {
                $defaulters[] = [
                    'student_id' => $enrolment->student_id,
                    'student_number' => $enrolment->student?->student_number,
                    'full_name' => $enrolment->student?->full_name,
                    'total_conducted' => $calc['total_conducted'],
                    'attended_sessions' => $calc['attended_sessions'],
                    'percentage' => $calc['percentage'],
                    'needed_classes' => $calc['needed_classes_to_clear'],
                ];
            }
        }

        return $defaulters;
    }
}
