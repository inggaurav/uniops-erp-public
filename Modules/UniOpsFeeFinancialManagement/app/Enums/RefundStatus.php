<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum RefundStatus: string
{
    case PENDING = 'PENDING';
    case APPROVED = 'APPROVED';
    case PROCESSED = 'PROCESSED';
    case REJECTED = 'REJECTED';
}
