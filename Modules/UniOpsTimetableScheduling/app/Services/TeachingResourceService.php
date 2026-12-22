<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;

class TeachingResourceService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $organizationId, int $campusId, array $data): TtTeachingResource
    {
        $campus = Campus::query()->find($campusId);
        if (! $campus || (int) $campus->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Campus does not belong to the authenticated organization.');
        }

        return TtTeachingResource::query()->create([
            'organization_id' => $organizationId,
            'campus_id' => $campusId,
            'user_id' => $data['user_id'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'max_daily_sessions' => isset($data['max_daily_sessions']) ? (int) $data['max_daily_sessions'] : null,
            'max_consecutive_slots' => isset($data['max_consecutive_slots']) ? (int) $data['max_consecutive_slots'] : null,
            'max_weekly_minutes' => isset($data['max_weekly_minutes']) ? (int) $data['max_weekly_minutes'] : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'metadata' => $data['metadata'] ?? null,
        ]);
    }
}
