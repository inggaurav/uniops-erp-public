<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum InvoiceStatus: string
{
    case DRAFT = 'DRAFT';
    case ISSUED = 'ISSUED';
    case PARTIAL = 'PARTIAL';
    case PAID = 'PAID';
    case CANCELLED = 'CANCELLED';
}
