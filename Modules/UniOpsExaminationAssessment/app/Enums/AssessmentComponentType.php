<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum AssessmentComponentType: string
{
    case INTERNAL = 'INTERNAL';
    case EXTERNAL = 'EXTERNAL';
    case CONTINUOUS = 'CONTINUOUS';
    case PRACTICAL = 'PRACTICAL';
    case VIVA = 'VIVA';
    case PROJECT = 'PROJECT';
}
