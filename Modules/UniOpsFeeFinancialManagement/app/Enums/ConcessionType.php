<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum ConcessionType: string
{
    case MERIT = 'MERIT';
    case RESERVATION = 'RESERVATION';
    case SIBLING = 'SIBLING';
    case STAFF_WARD = 'STAFF_WARD';
    case NEED_BASED = 'NEED_BASED';
    case EXTERNAL_SCHOLARSHIP = 'EXTERNAL_SCHOLARSHIP';
    case SPECIAL_DISCOUNT = 'SPECIAL_DISCOUNT';
}
