<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum AvailabilityType: string
{
    case AVAILABLE = 'AVAILABLE';
    case UNAVAILABLE = 'UNAVAILABLE';
    case PREFERRED = 'PREFERRED';
    case AVOID = 'AVOID';

    public function isBlocked(): bool
    {
        return $this === self::UNAVAILABLE;
    }
}
