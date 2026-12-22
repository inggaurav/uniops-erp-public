<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum ExamAttemptType: string
{
    case REGULAR = 'REGULAR';
    case BACKLOG = 'BACKLOG';
    case REPEAT = 'REPEAT';
    case IMPROVEMENT = 'IMPROVEMENT';
}
