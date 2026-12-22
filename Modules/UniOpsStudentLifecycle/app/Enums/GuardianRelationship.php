<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum GuardianRelationship: string
{
    case FATHER = 'FATHER';
    case MOTHER = 'MOTHER';
    case LEGAL_GUARDIAN = 'LEGAL_GUARDIAN';
    case OTHER = 'OTHER';
}
