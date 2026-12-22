<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AssessmentMarksSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly int $courseExamId,
        public readonly int $assessmentComponentId,
        public readonly int $evaluatorUserId,
        public readonly int $totalEntries
    ) {}
}
