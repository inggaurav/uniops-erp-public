<?php

namespace Modules\UniOpsCommunicationNotification\Services\Providers;

use Modules\UniOpsCommunicationNotification\Contracts\PushProviderInterface;
use Modules\UniOpsCommunicationNotification\ValueObjects\ProviderResponse;

class FakePushProvider implements PushProviderInterface
{
    /** @var array<array{token: string, title: string, body: string, data: array}> */
    public array $sentPushes = [];

    public ?string $forcedError = null;

    public function providerName(): string
    {
        return 'fake_push_provider';
    }

    public function sendPush(string $token, string $title, string $body, array $data = []): ProviderResponse
    {
        if ($this->forcedError !== null) {
            return ProviderResponse::failure(
                errorMessage: $this->forcedError,
                errorCategory: 'transient',
                statusCode: 500,
                rawPayload: ['error' => $this->forcedError]
            );
        }

        if (empty($token) || str_starts_with($token, 'invalid')) {
            return ProviderResponse::failure(
                errorMessage: 'Invalid or unregistered push token.',
                errorCategory: 'permanent',
                statusCode: 404,
                rawPayload: ['token' => $token]
            );
        }

        $messageId = 'push_'.bin2hex(random_bytes(8));

        $this->sentPushes[] = [
            'token' => $token,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'message_id' => $messageId,
        ];

        return ProviderResponse::success(
            messageId: $messageId,
            statusCode: 200,
            rawPayload: ['status' => 'sent', 'message_id' => $messageId]
        );
    }
}
