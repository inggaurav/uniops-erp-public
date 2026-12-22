<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum DomicileTier: string
{
    case ALL = 'ALL';
    case STATE = 'STATE';
    case OTHER_STATE = 'OTHER_STATE';
    case NRI = 'NRI';
    case INTERNATIONAL = 'INTERNATIONAL';
}
