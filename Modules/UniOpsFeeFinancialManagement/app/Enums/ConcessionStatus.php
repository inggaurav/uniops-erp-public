<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum ConcessionStatus: string
{
    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case CANCELLED = 'CANCELLED';
}
