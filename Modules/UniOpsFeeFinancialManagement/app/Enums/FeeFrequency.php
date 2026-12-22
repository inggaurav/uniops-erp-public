<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum FeeFrequency: string
{
    case ONE_TIME = 'ONE_TIME';
    case PER_SEMESTER = 'PER_SEMESTER';
    case ANNUAL = 'ANNUAL';
}
