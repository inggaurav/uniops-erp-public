<?php

declare(strict_types=1);

namespace Modules\UniOpsFeeFinancialManagement\Enums;

enum FeeStructureStatus: string
{
    case DRAFT = 'DRAFT';
    case ACTIVE = 'ACTIVE';
    case ARCHIVED = 'ARCHIVED';
}
