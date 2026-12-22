<?php

namespace Modules\UniOpsStudentLifecycle\Services;

class StudentNumberGenerator
{
    public function __construct(
        protected NumberSequenceService $sequenceService = new NumberSequenceService
    ) {}

    /**
     * Generate a concurrency-safe unique student registration/enrollment number.
     * Pattern: {YEAR}{PROGRAM_CODE:6}{SEQUENCE:5}
     */
    public function generate(int $organizationId, string $programCode, ?int $year = null): string
    {
        $year = $year ?? (int) date('Y');
        $rawCleanCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $programCode));
        $displayCode = substr($rawCleanCode, 0, 6);

        $seq = $this->sequenceService->getNextValue($organizationId, 'STUDENT', $rawCleanCode, $year);

        return sprintf('%d%s%05d', $year, $displayCode, $seq);
    }
}
