<?php

namespace Modules\UniOpsStudentLifecycle\Services;

class OfferNumberGenerator
{
    public function __construct(
        protected NumberSequenceService $sequenceService = new NumberSequenceService
    ) {}

    /**
     * Generate a concurrency-safe unique offer number.
     * Pattern: OFF-{YEAR}-{SEQUENCE:6}
     */
    public function generate(int $organizationId, ?int $year = null): string
    {
        $year = $year ?? (int) date('Y');
        $seq = $this->sequenceService->getNextValue($organizationId, 'OFFER', '', $year);

        return sprintf('OFF-%d-%06d', $year, $seq);
    }
}
