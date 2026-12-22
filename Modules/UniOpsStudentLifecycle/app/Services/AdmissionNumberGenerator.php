<?php

namespace Modules\UniOpsStudentLifecycle\Services;

class AdmissionNumberGenerator
{
    public function __construct(
        protected NumberSequenceService $sequenceService = new NumberSequenceService
    ) {}

    /**
     * Generate a concurrency-safe unique admission number.
     * Pattern: ADM-{YEAR}-{SEQUENCE:6}
     */
    public function generate(int $organizationId, ?int $year = null): string
    {
        $year = $year ?? (int) date('Y');
        $seq = $this->sequenceService->getNextValue($organizationId, 'ADMISSION', '', $year);

        return sprintf('ADM-%d-%06d', $year, $seq);
    }
}
