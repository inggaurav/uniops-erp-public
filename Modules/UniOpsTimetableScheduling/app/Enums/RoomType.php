<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum RoomType: string
{
    case LECTURE_ROOM = 'LECTURE_ROOM';
    case LAB = 'LAB';
    case COMPUTER_LAB = 'COMPUTER_LAB';
    case SEMINAR_ROOM = 'SEMINAR_ROOM';
    case STUDIO = 'STUDIO';
    case WORKSHOP = 'WORKSHOP';
    case AUDITORIUM = 'AUDITORIUM';
    case OTHER = 'OTHER';

    public function isLabType(): bool
    {
        return in_array($this, [self::LAB, self::COMPUTER_LAB, self::STUDIO, self::WORKSHOP], true);
    }

    public function isCompatibleWith(SessionType $sessionType): bool
    {
        if ($sessionType->isLabOrPractical()) {
            return $this->isLabType();
        }

        return true;
    }
}
