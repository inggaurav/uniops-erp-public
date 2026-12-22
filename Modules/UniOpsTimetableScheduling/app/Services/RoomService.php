<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsInstitutionalHierarchy\Models\Campus;
use Modules\UniOpsTimetableScheduling\Enums\RoomType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableSecurityException;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtRoom;
use Modules\UniOpsTimetableScheduling\Models\TtScheduledSession;

class RoomService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(int $organizationId, int $campusId, array $data): TtRoom
    {
        $campus = Campus::query()->find($campusId);
        if (! $campus || (int) $campus->organization_id !== $organizationId) {
            throw new TimetableSecurityException('Campus does not belong to the authenticated organization.');
        }

        $capacity = (int) ($data['capacity'] ?? 0);
        if ($capacity < 0) {
            throw new TimetableValidationException('Room capacity cannot be negative.');
        }

        $roomType = $data['room_type'] ?? RoomType::LECTURE_ROOM->value;
        if (is_string($roomType)) {
            $roomType = RoomType::from($roomType);
        }

        $room = TtRoom::query()->create([
            'organization_id' => $organizationId,
            'campus_id' => $campusId,
            'university_id' => $campus->university_id,
            'building' => $data['building'] ?? null,
            'floor' => $data['floor'] ?? null,
            'code' => $data['code'],
            'name' => $data['name'],
            'room_type' => $roomType,
            'capacity' => $capacity,
            'is_accessible' => (bool) ($data['is_accessible'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'metadata' => $data['metadata'] ?? null,
        ]);

        if (! empty($data['feature_ids'])) {
            $room->features()->sync($data['feature_ids']);
        }

        return $room;
    }

    public function delete(TtRoom $room): void
    {
        // Guard against hard-deleting rooms referenced by published schedule plans
        $hasPublishedSessions = TtScheduledSession::query()
            ->where('room_id', $room->id)
            ->whereHas('schedulePlan', function ($q) {
                $q->whereIn('status', ['PUBLISHED', 'SUPERSEDED']);
            })
            ->exists();

        if ($hasPublishedSessions) {
            // Cannot hard-delete; deactivate or soft-delete only
            $room->is_active = false;
            $room->save();
            $room->delete(); // Soft delete preserves historical references

            return;
        }

        $room->delete();
    }
}
