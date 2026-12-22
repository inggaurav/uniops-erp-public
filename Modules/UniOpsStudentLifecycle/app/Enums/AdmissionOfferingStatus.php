<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum AdmissionOfferingStatus: string
{
    case OPEN = 'OPEN';
    case CLOSED = 'CLOSED';
    case SUSPENDED = 'SUSPENDED';
}
