<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsTimetableScheduling\Enums\RoomType;
use Modules\UniOpsTimetableScheduling\Enums\SessionType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtCourseDelivery;
use Modules\UniOpsTimetableScheduling\Models\TtSessionRequirement;

class SessionRequirementService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(TtCourseDelivery $delivery, array $data): TtSessionRequirement
    {
        $sessionType = $data['session_type'] ?? SessionType::LECTURE->value;
        if (is_string($sessionType)) {
            $sessionType = SessionType::from($sessionType);
        }

        $duration = (int) ($data['duration_minutes'] ?? 50);
        if ($duration <= 0) {
            throw new TimetableValidationException('duration_minutes must be positive.');
        }

        $occurrences = (int) ($data['occurrences_per_week'] ?? 1);
        if ($occurrences <= 0) {
            throw new TimetableValidationException('occurrences_per_week must be positive.');
        }

        $requiredRoomType = $data['required_room_type'] ?? null;
        if (is_string($requiredRoomType)) {
            $requiredRoomType = RoomType::from($requiredRoomType);
        }

        return TtSessionRequirement::query()->create([
            'course_delivery_id' => $delivery->id,
            'session_type' => $sessionType,
            'duration_minutes' => $duration,
            'occurrences_per_week' => $occurrences,
            'required_room_type' => $requiredRoomType,
            'required_features' => $data['required_features'] ?? null,
        ]);
    }
}
