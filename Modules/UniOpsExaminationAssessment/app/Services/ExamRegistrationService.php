<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsExaminationAssessment\Enums\ExamAttemptType;
use Modules\UniOpsExaminationAssessment\Enums\ExamRegistrationStatus;
use Modules\UniOpsExaminationAssessment\Exceptions\DuplicateExamRegistrationException;
use Modules\UniOpsExaminationAssessment\Exceptions\ExamSessionFinalizedException;
use Modules\UniOpsExaminationAssessment\Models\ExamCourseExam;
use Modules\UniOpsExaminationAssessment\Models\ExamExamSession;
use Modules\UniOpsExaminationAssessment\Models\ExamStudentRegistration;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;

class ExamRegistrationService
{
    public function registerStudent(
        ExamExamSession|int $session,
        ExamCourseExam|int $courseExam,
        int $studentId,
        string|ExamAttemptType $attemptType = 'REGULAR',
        ?int $campusId = null,
        ?int $organizationId = null
    ): ExamStudentRegistration {
        $sessObj = $session instanceof ExamExamSession ? $session : ExamExamSession::findOrFail($session);
        $examObj = $courseExam instanceof ExamCourseExam ? $courseExam : ExamCourseExam::findOrFail($courseExam);

        if ($sessObj->status->value === 'FINALIZED' || $sessObj->status->value === 'PUBLISHED') {
            throw new ExamSessionFinalizedException('Cannot register student in a finalized or published exam session.');
        }

        $orgId = $organizationId ?? (int) $sessObj->organization_id;
        $campId = $campusId ?? (int) $sessObj->campus_id;

        $attemptEnum = $attemptType instanceof ExamAttemptType
            ? $attemptType
            : ExamAttemptType::from(strtoupper((string) $attemptType));

        return DB::transaction(function () use (
            $orgId,
            $campId,
            $sessObj,
            $examObj,
            $studentId,
            $attemptEnum
        ) {
            // Check existing registration
            $existing = ExamStudentRegistration::where('exam_session_id', $sessObj->id)
                ->where('course_exam_id', $examObj->id)
                ->where('student_id', $studentId)
                ->first();

            if ($existing) {
                throw new DuplicateExamRegistrationException("Student ID {$studentId} is already registered for this course exam.");
            }

            $priorAttempts = ExamStudentRegistration::where('organization_id', $orgId)
                ->where('course_id', $examObj->course_id)
                ->where('student_id', $studentId)
                ->count();

            $attemptNumber = $priorAttempts + 1;
            $student = StudStudent::find($studentId);

            try {
                return ExamStudentRegistration::create([
                    'organization_id' => $orgId,
                    'campus_id' => $campId,
                    'exam_session_id' => $sessObj->id,
                    'course_exam_id' => $examObj->id,
                    'student_id' => $studentId,
                    'course_id' => $examObj->course_id,
                    'course_delivery_id' => $examObj->course_delivery_id,
                    'regulation_id' => $examObj->regulation_id ?? ($student?->regulation_id),
                    'regulation_term_id' => $examObj->regulation_term_id,
                    'attempt_number' => $attemptNumber,
                    'attempt_type' => $attemptEnum,
                    'registration_status' => ExamRegistrationStatus::REGISTERED,
                    'roll_mask_code' => null,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                throw new DuplicateExamRegistrationException("Concurrent duplicate registration caught: {$e->getMessage()}", 0, $e);
            }
        });
    }

    public function generateRollNumbers(ExamExamSession|int $session, string $prefix = 'EX'): int
    {
        $sessObj = $session instanceof ExamExamSession ? $session : ExamExamSession::findOrFail($session);

        return DB::transaction(function () use ($sessObj, $prefix) {
            $registrations = ExamStudentRegistration::where('exam_session_id', $sessObj->id)
                ->whereNull('roll_mask_code')
                ->lockForUpdate()
                ->get();

            $seq = 1;
            foreach ($registrations as $reg) {
                $roll = sprintf('%s-%s-%05d', $prefix, $sessObj->session_code, $seq++);
                $reg->update(['roll_mask_code' => $roll]);
            }

            return $registrations->count();
        });
    }

    public function generateHallTickets(ExamExamSession|int $session): int
    {
        $sessObj = $session instanceof ExamExamSession ? $session : ExamExamSession::findOrFail($session);

        return DB::transaction(function () use ($sessObj) {
            $registrations = ExamStudentRegistration::where('exam_session_id', $sessObj->id)
                ->lockForUpdate()
                ->get();

            $count = 0;
            foreach ($registrations as $reg) {
                if (empty($reg->roll_mask_code)) {
                    $reg->roll_mask_code = sprintf('EX-%06d-%02d', $reg->student_id, $reg->attempt_number);
                    $reg->save();
                }
                $count++;
            }

            return $count;
        });
    }
}
