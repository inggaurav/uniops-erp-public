<?php

namespace Modules\UniOpsCommunicationNotification\ValueObjects;

use Modules\UniOpsCommunicationNotification\Enums\DispatchStatus;

class DispatchResult
{
    /**
     * @param  array<string, DeliveryResult>  $deliveries
     */
    public function __construct(
        public readonly int $dispatchId,
        public readonly string $uuid,
        public readonly DispatchStatus $status,
        public readonly array $deliveries = [],
        public readonly bool $isDuplicate = false,
        public readonly ?string $message = null
    ) {}
}
