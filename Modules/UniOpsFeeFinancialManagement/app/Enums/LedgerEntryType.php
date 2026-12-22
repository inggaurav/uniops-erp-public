<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum LedgerEntryType: string
{
    case CHARGE = 'CHARGE';
    case PAYMENT = 'PAYMENT';
    case CONCESSION = 'CONCESSION';
    case REFUND = 'REFUND';
    case FINE = 'FINE';
    case ADJUSTMENT = 'ADJUSTMENT';
}
