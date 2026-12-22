<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum SchedulingPeriodStatus: string
{
    case DRAFT = 'DRAFT';
    case OPEN = 'OPEN';
    case LOCKED = 'LOCKED';
    case PUBLISHED = 'PUBLISHED';
    case ARCHIVED = 'ARCHIVED';

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::DRAFT => in_array($target, [self::OPEN, self::ARCHIVED], true),
            self::OPEN => in_array($target, [self::LOCKED, self::DRAFT, self::ARCHIVED], true),
            self::LOCKED => in_array($target, [self::PUBLISHED, self::OPEN, self::ARCHIVED], true),
            self::PUBLISHED => in_array($target, [self::ARCHIVED], true),
            self::ARCHIVED => false,
        };
    }
}
