<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Services;

use Modules\UniOpsTimetableScheduling\Enums\AvailabilityType;
use Modules\UniOpsTimetableScheduling\Exceptions\TimetableValidationException;
use Modules\UniOpsTimetableScheduling\Models\TtResourceAvailability;
use Modules\UniOpsTimetableScheduling\Models\TtTeachingResource;

class AvailabilityService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function setAvailability(TtTeachingResource $resource, array $data): TtResourceAvailability
    {
        $dayOfWeek = (int) ($data['day_of_week'] ?? 1);
        $startTime = $data['start_time'] ?? null;
        $endTime = $data['end_time'] ?? null;

        if (! $startTime || ! $endTime || strtotime((string) $startTime) >= strtotime((string) $endTime)) {
            throw new TimetableValidationException('start_time must be strictly before end_time.');
        }

        $type = $data['availability_type'] ?? AvailabilityType::AVAILABLE->value;
        if (is_string($type)) {
            $type = AvailabilityType::from($type);
        }

        return TtResourceAvailability::query()->create([
            'teaching_resource_id' => $resource->id,
            'day_of_week' => $dayOfWeek,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'availability_type' => $type,
            'effective_date' => $data['effective_date'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'campus_id' => $data['campus_id'] ?? $resource->campus_id,
        ]);
    }
}
