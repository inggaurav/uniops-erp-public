<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum ExamSessionType: string
{
    case REGULAR = 'REGULAR';
    case SUPPLEMENTARY = 'SUPPLEMENTARY';
    case SPECIAL = 'SPECIAL';
}
