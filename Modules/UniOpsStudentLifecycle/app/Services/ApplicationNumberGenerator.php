<?php

namespace Modules\UniOpsStudentLifecycle\Services;

class ApplicationNumberGenerator
{
    public function __construct(
        protected NumberSequenceService $sequenceService = new NumberSequenceService
    ) {}

    /**
     * Generate a concurrency-safe unique application number.
     * Pattern: APP-{YEAR}-{PREFIX}-{SEQUENCE:6}
     */
    public function generate(int $organizationId, string $programCode, ?int $year = null): string
    {
        $year = $year ?? (int) date('Y');
        $rawCleanCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $programCode));
        $displayCode = substr($rawCleanCode, 0, 8);

        $seq = $this->sequenceService->getNextValue($organizationId, 'APPLICATION', $rawCleanCode, $year);

        return sprintf('APP-%d-%s-%06d', $year, $displayCode, $seq);
    }
}
