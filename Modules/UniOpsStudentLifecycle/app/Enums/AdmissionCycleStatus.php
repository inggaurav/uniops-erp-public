<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum AdmissionCycleStatus: string
{
    case DRAFT = 'DRAFT';
    case OPEN = 'OPEN';
    case CLOSED = 'CLOSED';
    case PROCESSING = 'PROCESSING';
    case COMPLETED = 'COMPLETED';
    case ARCHIVED = 'ARCHIVED';
}
