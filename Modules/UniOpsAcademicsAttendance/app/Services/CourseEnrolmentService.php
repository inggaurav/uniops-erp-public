<?php

declare(strict_types=1);

namespace Modules\UniOpsAcademicsAttendance\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsAcademicsAttendance\Exceptions\AttendanceValidationException;
use Modules\UniOpsAcademicsAttendance\Exceptions\CrossTenantAcademicException;
use Modules\UniOpsAcademicsAttendance\Exceptions\DuplicateAcademicEnrolmentException;
use Modules\UniOpsAcademicsAttendance\Models\AcadStudentEnrolment;
use Modules\UniOpsStudentLifecycle\Models\StudStudent;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;

class CourseEnrolmentService
{
    /**
     * Enrol a single student into a course delivery.
     */
    public function enrolStudent(
        int $organizationId,
        int $campusId,
        int $studentId,
        int $courseDeliveryId,
        string $enrolmentType = 'REGULAR',
        ?int $studentGroupId = null,
        ?int $createdBy = null
    ): AcadStudentEnrolment {
        return DB::transaction(function () use (
            $organizationId,
            $campusId,
            $studentId,
            $courseDeliveryId,
            $enrolmentType,
            $studentGroupId,
            $createdBy
        ) {
            $student = StudStudent::query()
                ->where('id', $studentId)
                ->first();

            if (! $student || $student->organization_id !== $organizationId) {
                throw new CrossTenantAcademicException("Student {$studentId} does not belong to organization {$organizationId}.");
            }

            $delivery = TtCourseDelivery::query()
                ->where('id', $courseDeliveryId)
                ->first();

            if (! $delivery || $delivery->organization_id !== $organizationId) {
                throw new CrossTenantAcademicException("Course delivery {$courseDeliveryId} does not belong to organization {$organizationId}.");
            }

            // Campus boundary check
            if ($delivery->campus_id !== $campusId) {
                throw new AttendanceValidationException("Course delivery campus ({$delivery->campus_id}) does not match enrolment campus ({$campusId}).");
            }

            // Check if already enrolled in this delivery
            $existing = AcadStudentEnrolment::query()
                ->where('organization_id', $organizationId)
                ->where('course_delivery_id', $courseDeliveryId)
                ->where('student_id', $studentId)
                ->first();

            if ($existing) {
                if ($existing->status === 'DROPPED' || $existing->status === 'WITHDRAWN') {
                    $existing->update([
                        'status' => 'ENROLLED',
                        'enrolment_type' => $enrolmentType,
                        'student_group_id' => $studentGroupId,
                        'dropped_at' => null,
                        'enrolled_at' => now(),
                    ]);

                    return $existing;
                }

                throw new DuplicateAcademicEnrolmentException("Student {$student->student_number} is already actively enrolled in course delivery {$delivery->delivery_code}.");
            }

            return AcadStudentEnrolment::create([
                'organization_id' => $organizationId,
                'campus_id' => $campusId,
                'student_id' => $studentId,
                'course_delivery_id' => $courseDeliveryId,
                'course_id' => $delivery->course_id,
                'regulation_id' => $delivery->regulation_id,
                'regulation_term_id' => $delivery->regulation_term_id,
                'student_group_id' => $studentGroupId,
                'enrolment_type' => $enrolmentType,
                'status' => 'ENROLLED',
                'enrolled_at' => now(),
                'created_by' => $createdBy,
            ]);
        });
    }

    /**
     * Batch enrol an array of student IDs or all students in a student group.
     */
    public function batchEnrol(
        int $organizationId,
        int $campusId,
        int $courseDeliveryId,
        array $studentIds,
        string $enrolmentType = 'REGULAR',
        ?int $studentGroupId = null,
        ?int $createdBy = null
    ): array {
        $enrolled = [];
        $skipped = [];

        foreach ($studentIds as $sId) {
            try {
                $enrolment = $this->enrolStudent(
                    $organizationId,
                    $campusId,
                    (int) $sId,
                    $courseDeliveryId,
                    $enrolmentType,
                    $studentGroupId,
                    $createdBy
                );
                $enrolled[] = $enrolment;
            } catch (\Throwable $e) {
                $skipped[] = [
                    'student_id' => $sId,
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return [
            'enrolled_count' => count($enrolled),
            'skipped_count' => count($skipped),
            'enrolments' => $enrolled,
            'skipped' => $skipped,
        ];
    }

    /**
     * Drop an enrolment.
     */
    public function dropEnrolment(AcadStudentEnrolment $enrolment, ?string $reason = null): AcadStudentEnrolment
    {
        $meta = $enrolment->metadata ?? [];
        if ($reason) {
            $meta['drop_reason'] = $reason;
        }

        $enrolment->update([
            'status' => 'DROPPED',
            'dropped_at' => now(),
            'metadata' => $meta,
        ]);

        return $enrolment;
    }

    /**
     * Withdraw an enrolment.
     */
    public function withdrawEnrolment(AcadStudentEnrolment $enrolment, ?string $reason = null): AcadStudentEnrolment
    {
        $meta = $enrolment->metadata ?? [];
        if ($reason) {
            $meta['withdraw_reason'] = $reason;
        }

        $enrolment->update([
            'status' => 'WITHDRAWN',
            'dropped_at' => now(),
            'metadata' => $meta,
        ]);

        return $enrolment;
    }
}
