<?php

namespace Modules\UniOpsCommunicationNotification\ValueObjects;

use Modules\UniOpsCommunicationNotification\Enums\DeliveryStatus;

class DeliveryResult
{
    public function __construct(
        public readonly DeliveryStatus $status,
        public readonly string $provider,
        public readonly ?string $providerMessageId = null,
        public readonly ?int $httpStatusCode = null,
        public readonly ?string $errorCategory = null,
        public readonly ?string $errorMessage = null,
        public readonly array $responsePayload = []
    ) {}

    public static function sent(string $provider, ?string $providerMessageId = null, ?int $httpStatusCode = 200, array $payload = []): self
    {
        return new self(
            status: DeliveryStatus::SENT,
            provider: $provider,
            providerMessageId: $providerMessageId,
            httpStatusCode: $httpStatusCode,
            responsePayload: $payload
        );
    }

    public static function delivered(string $provider, ?string $providerMessageId = null, ?int $httpStatusCode = 200, array $payload = []): self
    {
        return new self(
            status: DeliveryStatus::DELIVERED,
            provider: $provider,
            providerMessageId: $providerMessageId,
            httpStatusCode: $httpStatusCode,
            responsePayload: $payload
        );
    }

    public static function failed(string $provider, string $errorMessage, string $errorCategory = 'transient', ?int $httpStatusCode = null, array $payload = []): self
    {
        return new self(
            status: DeliveryStatus::FAILED,
            provider: $provider,
            httpStatusCode: $httpStatusCode,
            errorCategory: $errorCategory,
            errorMessage: $errorMessage,
            responsePayload: $payload
        );
    }

    public static function suppressed(string $provider, string $reason): self
    {
        return new self(
            status: DeliveryStatus::SUPPRESSED,
            provider: $provider,
            errorCategory: 'opt_out',
            errorMessage: $reason
        );
    }
}
