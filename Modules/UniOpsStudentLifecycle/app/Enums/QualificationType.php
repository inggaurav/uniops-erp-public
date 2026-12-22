<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum QualificationType: string
{
    case CLASS_10 = 'CLASS_10';
    case CLASS_12 = 'CLASS_12';
    case DIPLOMA = 'DIPLOMA';
    case BACHELORS = 'BACHELORS';
    case MASTERS = 'MASTERS';
    case OTHER = 'OTHER';
}
