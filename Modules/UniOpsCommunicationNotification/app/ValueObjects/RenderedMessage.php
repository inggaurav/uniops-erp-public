<?php

namespace Modules\UniOpsCommunicationNotification\ValueObjects;

class RenderedMessage
{
    public function __construct(
        public readonly ?string $subject,
        public readonly string $body,
        public readonly ?string $actionUrl = null,
        public readonly array $metadata = []
    ) {}
}
