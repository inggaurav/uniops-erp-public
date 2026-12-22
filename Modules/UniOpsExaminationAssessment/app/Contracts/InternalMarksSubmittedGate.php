<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Contracts;

interface InternalMarksSubmittedGate
{
    /**
     * Checks if all required continuous internal assessment marks for a student in a term/session are locked and submitted.
     */
    public function areInternalMarksSubmitted(int $organizationId, int $studentId, int $termId): bool;
}
