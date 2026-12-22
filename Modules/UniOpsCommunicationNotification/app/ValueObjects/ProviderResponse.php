<?php

namespace Modules\UniOpsCommunicationNotification\ValueObjects;

class ProviderResponse
{
    public function __construct(
        public readonly bool $success,
        public readonly ?string $messageId = null,
        public readonly ?int $statusCode = null,
        public readonly ?string $errorCategory = null,
        public readonly ?string $errorMessage = null,
        public readonly array $rawPayload = []
    ) {}

    public static function success(?string $messageId = null, ?int $statusCode = 200, array $rawPayload = []): self
    {
        return new self(
            success: true,
            messageId: $messageId,
            statusCode: $statusCode,
            rawPayload: $rawPayload
        );
    }

    public static function failure(string $errorMessage, ?string $errorCategory = 'transient', ?int $statusCode = null, array $rawPayload = []): self
    {
        return new self(
            success: false,
            messageId: null,
            statusCode: $statusCode,
            errorCategory: $errorCategory,
            errorMessage: $errorMessage,
            rawPayload: $rawPayload
        );
    }
}
