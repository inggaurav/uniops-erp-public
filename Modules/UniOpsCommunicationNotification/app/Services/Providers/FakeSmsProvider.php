<?php

namespace Modules\UniOpsCommunicationNotification\Services\Providers;

use Modules\UniOpsCommunicationNotification\Contracts\SmsProviderInterface;
use Modules\UniOpsCommunicationNotification\ValueObjects\ProviderResponse;

class FakeSmsProvider implements SmsProviderInterface
{
    /** @var array<array{to: string, message: string, metadata: array}> */
    public array $sentMessages = [];

    public ?string $forcedError = null;

    public ?string $forcedErrorCategory = 'transient';

    public function providerName(): string
    {
        return 'fake_sms_provider';
    }

    public function sendSms(string $to, string $message, array $metadata = []): ProviderResponse
    {
        if ($this->forcedError !== null) {
            return ProviderResponse::failure(
                errorMessage: $this->forcedError,
                errorCategory: $this->forcedErrorCategory,
                statusCode: 500,
                rawPayload: ['error' => $this->forcedError]
            );
        }

        // Validate basic phone format
        if (str_starts_with($to, 'invalid') || strlen($to) < 5) {
            return ProviderResponse::failure(
                errorMessage: 'Invalid phone number destination.',
                errorCategory: 'permanent',
                statusCode: 400,
                rawPayload: ['destination' => $to]
            );
        }

        $messageId = 'sms_'.bin2hex(random_bytes(8));

        $this->sentMessages[] = [
            'to' => $to,
            'message' => $message,
            'metadata' => $metadata,
            'message_id' => $messageId,
        ];

        return ProviderResponse::success(
            messageId: $messageId,
            statusCode: 200,
            rawPayload: ['status' => 'accepted', 'to' => $to]
        );
    }
}
