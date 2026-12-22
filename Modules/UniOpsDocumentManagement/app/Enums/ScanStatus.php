<?php

namespace Modules\UniOpsDocumentManagement\Enums;

enum ScanStatus: string
{
    case NOT_SCANNED = 'not_scanned';
    case CLEAN = 'clean';
    case INFECTED = 'infected';
    case SCAN_FAILED = 'scan_failed';
}
