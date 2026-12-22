<?php

declare(strict_types=1);

namespace Modules\UniOpsExaminationAssessment\Contracts;

interface StudentExamEligibilityContract
{
    public function evaluateEligibility(int $studentId, int $courseExamId): array;

    public function getEligibilityStatus(int $studentId, int $examSessionId): array;
}
