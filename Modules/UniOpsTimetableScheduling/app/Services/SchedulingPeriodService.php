<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\SchedulingPeriodStatus;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableLifecycleException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtSchedulingPeriod;

class SchedulingPeriodService
{
    /**
     * Create a new scheduling period.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(int $organizationId, int $campusId, array $data): TtSchedulingPeriod
    {
        $campus = Campus::query()->find($campusId);
        if (! $campus || (int) $campus->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Campus does not belong to the authenticated organization.');
        }

        if (isset($data['university_id']) && (int) $data['university_id'] !== (int) $campus->university_id) {
            throw new TimetableValidationException('University does not match the campus university.');
        }

        $startDate = $data['start_date'] ?? null;
        $endDate = $data['end_date'] ?? null;
        if (! $startDate || ! $endDate || strtotime((string) $startDate) > strtotime((string) $endDate)) {
            throw new TimetableValidationException('start_date must be before or equal to end_date.');
        }

        return TtSchedulingPeriod::query()->create([
            'organization_id' => $organizationId,
            'campus_id' => $campusId,
            'university_id' => $campus->university_id,
            'code' => $data['code'],
            'name' => $data['name'],
            'academic_year' => $data['academic_year'] ?? date('Y'),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => SchedulingPeriodStatus::DRAFT,
            'timezone' => $data['timezone'] ?? 'Asia/Kolkata',
            'working_days' => $data['working_days'] ?? [1, 2, 3, 4, 5],
            'created_by' => $data['created_by'] ?? null,
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    /**
     * Transition the lifecycle status of a scheduling period.
     */
    public function transition(TtSchedulingPeriod $period, SchedulingPeriodStatus $targetStatus): TtSchedulingPeriod
    {
        if (! $period->status->canTransitionTo($targetStatus)) {
            throw new TimetableLifecycleException(
                "Cannot transition scheduling period from {$period->status->value} to {$targetStatus->value}."
            );
        }

        $period->status = $targetStatus;
        if ($targetStatus === SchedulingPeriodStatus::PUBLISHED && ! $period->published_at) {
            $period->published_at = now();
        }
        $period->save();

        return $period;
    }

    public function delete(TtSchedulingPeriod $period): void
    {
        if ($period->status === SchedulingPeriodStatus::PUBLISHED) {
            throw new TimetableLifecycleException('Cannot delete a published scheduling period.');
        }

        $period->delete();
    }
}
