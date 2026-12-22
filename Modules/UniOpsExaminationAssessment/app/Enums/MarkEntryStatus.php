<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Enums;

enum MarkEntryStatus: string
{
    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case VERIFIED = 'VERIFIED';
    case FINALIZED = 'FINALIZED';
}
