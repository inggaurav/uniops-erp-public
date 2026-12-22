<?php

namespace Modules\UniOpsCommunicationNotification\ValueObjects;

class BatchDispatchResult
{
    /**
     * @param  array<DispatchResult>  $results
     */
    public function __construct(
        public readonly int $totalCount,
        public readonly int $successCount,
        public readonly int $failedCount,
        public readonly array $results = []
    ) {}
}
