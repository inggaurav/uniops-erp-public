<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum CourseExamStatus: string
{
    case SCHEDULED = 'SCHEDULED';
    case CONDUCTED = 'CONDUCTED';
    case EVALUATING = 'EVALUATING';
    case EVALUATED = 'EVALUATED';
    case FINALIZED = 'FINALIZED';
}
