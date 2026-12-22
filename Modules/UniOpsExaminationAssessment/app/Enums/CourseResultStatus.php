<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum CourseResultStatus: string
{
    case PASS = 'PASS';
    case FAIL = 'FAIL';
    case BACKLOG = 'BACKLOG';
    case ABSENT = 'ABSENT';
    case WITHHELD = 'WITHHELD';
}
