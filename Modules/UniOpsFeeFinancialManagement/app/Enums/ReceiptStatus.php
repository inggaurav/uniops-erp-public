<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum ReceiptStatus: string
{
    case ISSUED = 'ISSUED';
    case CANCELLED = 'CANCELLED';
}
