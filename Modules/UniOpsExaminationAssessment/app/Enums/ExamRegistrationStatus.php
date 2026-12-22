<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum ExamRegistrationStatus: string
{
    case REGISTERED = 'REGISTERED';
    case ELIGIBLE = 'ELIGIBLE';
    case INELIGIBLE = 'INELIGIBLE';
    case WITHDRAWN = 'WITHDRAWN';
}
