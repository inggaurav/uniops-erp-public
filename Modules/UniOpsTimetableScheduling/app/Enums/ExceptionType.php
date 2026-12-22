<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum ExceptionType: string
{
    case CANCELLED = 'CANCELLED';
    case MAKEUP = 'MAKEUP';
    case ROOM_CHANGE = 'ROOM_CHANGE';
    case INSTRUCTOR_CHANGE = 'INSTRUCTOR_CHANGE';
    case RESCHEDULED = 'RESCHEDULED';
    case SPECIAL_SESSION = 'SPECIAL_SESSION';
}
