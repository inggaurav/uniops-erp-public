<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum AddressType: string
{
    case CURRENT = 'CURRENT';
    case PERMANENT = 'PERMANENT';
    case CORRESPONDENCE = 'CORRESPONDENCE';
}
