<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssessmentMarksFinalized
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $courseExamId,
        public readonly int $finalizedByUserId
    ) {}
}
