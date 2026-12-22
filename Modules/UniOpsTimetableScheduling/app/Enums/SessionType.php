<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum SessionType: string
{
    case LECTURE = 'LECTURE';
    case TUTORIAL = 'TUTORIAL';
    case PRACTICAL = 'PRACTICAL';
    case LAB = 'LAB';
    case STUDIO = 'STUDIO';
    case WORKSHOP = 'WORKSHOP';
    case SEMINAR = 'SEMINAR';
    case PROJECT = 'PROJECT';
    case OTHER = 'OTHER';

    public function isLabOrPractical(): bool
    {
        return in_array($this, [self::PRACTICAL, self::LAB, self::STUDIO, self::WORKSHOP], true);
    }
}
