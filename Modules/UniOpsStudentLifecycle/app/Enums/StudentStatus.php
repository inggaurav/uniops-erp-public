<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum StudentStatus: string
{
    case PROVISIONAL = 'PROVISIONAL';
    case ACTIVE = 'ACTIVE';
    case ON_HOLD = 'ON_HOLD';
    case SUSPENDED = 'SUSPENDED';
    case WITHDRAWN = 'WITHDRAWN';
    case DISCONTINUED = 'DISCONTINUED';
    case GRADUATED = 'GRADUATED';
    case ALUMNI = 'ALUMNI';
    case DECEASED = 'DECEASED';
}
