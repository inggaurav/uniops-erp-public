<?php

namespace Modules\UniOpsStudentLifecycle\Enums;

enum ReviewDecision: string
{
    case APPROVE = 'APPROVE';
    case REJECT = 'REJECT';
    case RETURN_FOR_INFORMATION = 'RETURN_FOR_INFORMATION';
    case MANUAL_REVIEW = 'MANUAL_REVIEW';
    case ELIGIBLE = 'ELIGIBLE';
    case INELIGIBLE = 'INELIGIBLE';
}
