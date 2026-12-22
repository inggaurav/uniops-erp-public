<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum RevaluationStatus: string
{
    case REQUESTED = 'REQUESTED';
    case ASSIGNED = 'ASSIGNED';
    case EVALUATED = 'EVALUATED';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
}
