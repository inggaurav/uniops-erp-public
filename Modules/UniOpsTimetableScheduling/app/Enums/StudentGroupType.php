<?php

declare(strict_types=1);

namespace Modules\UniOpsTimetableScheduling\Enums;

enum StudentGroupType: string
{
    case COHORT = 'COHORT';
    case SECTION = 'SECTION';
    case BATCH = 'BATCH';
    case LAB_GROUP = 'LAB_GROUP';
    case ELECTIVE_GROUP = 'ELECTIVE_GROUP';
}
