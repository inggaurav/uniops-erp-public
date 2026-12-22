<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsCurriculumRegulation\Models\CurrCourse;
use Modules\UniOpsCurriculumRegulation\Models\CurrProgramOffering;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulation;
use Modules\UniOpsCurriculumRegulation\Models\CurrRegulationTerm;
use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\DeliveryMode;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;

class CourseDeliveryService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $organizationId, int $campusId, array $data): TtCourseDelivery
    {
        $campus = Campus::query()->find($campusId);
        if (! $campus || (int) $campus->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Campus does not belong to the authenticated organization.');
        }

        $schedulingPeriod = TtSchedulingPeriod::query()->find($data['scheduling_period_id'] ?? null);
        if (! $schedulingPeriod || (int) $schedulingPeriod->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Scheduling period does not belong to the authenticated organization.');
        }
        if ((int) $schedulingPeriod->campus_id !== $campusId) {
            throw new TimetableValidationException('Scheduling period campus mismatch.');
        }

        $programOfferingId = (int) ($data['program_offering_id'] ?? 0);
        $programOffering = CurrProgramOffering::query()->find($programOfferingId);
        if (! $programOffering) {
            throw new TimetableValidationException('Program offering not found.');
        }
        if ((int) $programOffering->campus_id !== $campusId) {
            throw new TimetableValidationException('Program offering campus does not match delivery campus.');
        }

        $programId = (int) ($data['program_id'] ?? 0);
        if ((int) $programOffering->program_id !== $programId) {
            throw new TimetableValidationException('Program offering does not belong to the given program.');
        }

        $regulationId = (int) ($data['regulation_id'] ?? 0);
        $regulation = CurrRegulation::query()->find($regulationId);
        if (! $regulation || (int) $regulation->program_id !== $programId) {
            throw new TimetableValidationException('Regulation does not belong to the given program.');
        }

        $regulationTermId = (int) ($data['regulation_term_id'] ?? 0);
        $regulationTerm = CurrRegulationTerm::query()->find($regulationTermId);
        if (! $regulationTerm || (int) $regulationTerm->regulation_id !== $regulationId) {
            throw new TimetableValidationException('Regulation term does not belong to the given regulation.');
        }

        $courseId = (int) ($data['course_id'] ?? 0);
        $course = CurrCourse::query()->find($courseId);
        if (! $course || (int) $course->regulation_id !== $regulationId) {
            throw new TimetableValidationException('Course does not belong to the given regulation.');
        }

        $deliveryMode = $data['delivery_mode'] ?? DeliveryMode::IN_PERSON->value;
        if (is_string($deliveryMode)) {
            $deliveryMode = DeliveryMode::from($deliveryMode);
        }

        return TtCourseDelivery::query()->create([
            'organization_id' => $organizationId,
            'campus_id' => $campusId,
            'program_id' => $programId,
            'program_offering_id' => $programOfferingId,
            'regulation_id' => $regulationId,
            'regulation_term_id' => $regulationTermId,
            'course_id' => $courseId,
            'scheduling_period_id' => $schedulingPeriod->id,
            'delivery_code' => $data['delivery_code'] ?? ($course->code.'-'.($data['section_code'] ?? 'A')),
            'section_code' => $data['section_code'] ?? 'A',
            'expected_strength' => (int) ($data['expected_strength'] ?? 0),
            'delivery_mode' => $deliveryMode,
            'status' => 'ACTIVE',
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    public function delete(TtCourseDelivery $delivery): void
    {
        $hasPublishedSessions = TtScheduledSession::query()
            ->where('course_delivery_id', $delivery->id)
            ->whereHas('schedulePlan', function ($q) {
                $q->whereIn('status', ['PUBLISHED', 'SUPERSEDED']);
            })
            ->exists();

        if ($hasPublishedSessions) {
            // Soft delete to preserve historical timetable integrity
            $delivery->status = 'ARCHIVED';
            $delivery->save();
            $delivery->delete();

            return;
        }

        $delivery->delete();
    }
}
