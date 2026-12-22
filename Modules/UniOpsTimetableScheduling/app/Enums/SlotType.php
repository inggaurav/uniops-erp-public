<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum SlotType: string
{
    case TEACHING = 'TEACHING';
    case BREAK = 'BREAK';
    case RESERVED = 'RESERVED';
    case ASSEMBLY = 'ASSEMBLY';
    case FACULTY_MEETING = 'FACULTY_MEETING';

    public function isSchedulable(): bool
    {
        return $this === self::TEACHING;
    }
}
