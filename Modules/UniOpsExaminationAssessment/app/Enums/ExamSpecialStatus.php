<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum ExamSpecialStatus: string
{
    case PRESENT = 'PRESENT';
    case ABSENT = 'ABSENT';
    case WITHHELD = 'WITHHELD';
    case MALPRACTICE = 'MALPRACTICE';
    case INCOMPLETE = 'INCOMPLETE';
    case NOT_APPLICABLE = 'NOT_APPLICABLE';
}
