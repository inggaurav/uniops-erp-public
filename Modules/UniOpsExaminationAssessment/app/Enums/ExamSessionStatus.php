<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum ExamSessionStatus: string
{
    case DRAFT = 'DRAFT';
    case SCHEDULED = 'SCHEDULED';
    case REGISTRATION_OPEN = 'REGISTRATION_OPEN';
    case IN_PROGRESS = 'IN_PROGRESS';
    case EVALUATION = 'EVALUATION';
    case FINALIZED = 'FINALIZED';
    case PUBLISHED = 'PUBLISHED';
}
