<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum EntryType: string
{
    case REGULAR = 'REGULAR';
    case LATERAL_ENTRY = 'LATERAL_ENTRY';
    case TRANSFER = 'TRANSFER';
    case READMISSION = 'READMISSION';
}
