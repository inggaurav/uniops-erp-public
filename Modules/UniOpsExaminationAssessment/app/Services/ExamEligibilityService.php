<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Modules\UniOpsExaminationAssessment\Contracts\StudentExamEligibilityContract;
use Modules\UniOpsExaminationAssessment\Exceptions\ExamEligibilityException;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Models\ExamStudentRegistration;
use Modules\UniOpsStudentLifecycle\Enums\StudentStatus;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class ExamEligibilityService implements StudentExamEligibilityContract
{
    public function evaluateEligibility(int $studentId, int $courseExamId): array
    {
        $courseExam = ExamCourseExam::find($courseExamId);
        $student = StudStudent::find($studentId);

        if (! $student) {
            return [
                'eligible' => false,
                'reasons' => ['STUDENT_NOT_FOUND' => 'Student record not found.'],
            ];
        }

        $reasons = [];

        // 1. Enrollment and Disciplinary Status
        $statusVal = $student->current_status instanceof StudentStatus
            ? $student->current_status->value
            : (string) $student->current_status;

        if ($statusVal !== 'ACTIVE') {
            $reasons['STATUS_INACTIVE'] = "Student status is {$statusVal}. Active status required.";
        }

        // 2. Attendance Threshold Check via Academics Module if bound
        $attendanceThreshold = 75.0; // Standard 75% minimum
        if ($courseExam && app()->bound('uniops.academics.attendance')) {
            try {
                $calcService = app('uniops.academics.attendance');
                if (method_exists($calcService, 'calculateStudentAttendance')) {
                    $pct = $calcService->calculateStudentAttendance((int) $student->organization_id, $studentId, (int) $courseExam->course_id);
                    if ($pct < $attendanceThreshold) {
                        $reasons['ATTENDANCE_SHORTAGE'] = "Course attendance is {$pct}%, minimum required is {$attendanceThreshold}%.";
                    }
                }
            } catch (\Throwable) {
                // Fallback safe
            }
        }

        return [
            'eligible' => empty($reasons),
            'student_id' => $studentId,
            'course_exam_id' => $courseExamId,
            'reasons' => $reasons,
        ];
    }

    public function checkEligibility(
        int $organizationId,
        int $campusId,
        int $studentId,
        int $courseId,
        int $examSessionId
    ): array {
        $exam = ExamCourseExam::where('exam_session_id', $examSessionId)
            ->where('course_id', $courseId)
            ->first();

        return $this->evaluateEligibility($studentId, $exam ? $exam->id : 0);
    }

    public function getEligibilityStatus(int $studentId, int $examSessionId): array
    {
        $registrations = ExamStudentRegistration::where('exam_session_id', $examSessionId)
            ->where('student_id', $studentId)
            ->get();

        $statuses = [];
        foreach ($registrations as $reg) {
            $statuses[$reg->course_id] = $this->evaluateEligibility($studentId, (int) $reg->course_exam_id);
        }

        return $statuses;
    }

    public function assertEligible(int $studentId, int $courseExamId): void
    {
        $result = $this->evaluateEligibility($studentId, $courseExamId);
        if (! $result['eligible']) {
            $msg = implode('; ', array_values($result['reasons']));
            throw new ExamEligibilityException("Student ID {$studentId} is not eligible for examination: {$msg}");
        }
    }
}
