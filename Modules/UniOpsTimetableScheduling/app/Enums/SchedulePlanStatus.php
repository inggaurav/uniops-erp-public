<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum SchedulePlanStatus: string
{
    case DRAFT = 'DRAFT';
    case VALIDATED = 'VALIDATED';
    case APPROVED = 'APPROVED';
    case PUBLISHED = 'PUBLISHED';
    case SUPERSEDED = 'SUPERSEDED';
    case ARCHIVED = 'ARCHIVED';

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::DRAFT => in_array($target, [self::VALIDATED, self::ARCHIVED], true),
            self::VALIDATED => in_array($target, [self::APPROVED, self::DRAFT, self::ARCHIVED], true),
            self::APPROVED => in_array($target, [self::PUBLISHED, self::DRAFT, self::ARCHIVED], true),
            self::PUBLISHED => in_array($target, [self::SUPERSEDED, self::ARCHIVED], true),
            self::SUPERSEDED => in_array($target, [self::ARCHIVED], true),
            self::ARCHIVED => false,
        };
    }

    public function isImmutable(): bool
    {
        return in_array($this, [self::PUBLISHED, self::SUPERSEDED, self::ARCHIVED], true);
    }
}
