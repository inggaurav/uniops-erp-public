<?php

namespace Modules\UniOpsCommunicationNotification\Services\Providers;

use Modules\UniOpsCommunicationNotification\Contracts\PushProviderInterface;
use Modules\UniOpsCommunicationNotification\ValueObjects\ProviderResponse;

class NullPushProvider implements PushProviderInterface
{
    public function providerName(): string
    {
        return 'unconfigured_push_provider';
    }

    public function sendPush(string $token, string $title, string $body, array $data = []): ProviderResponse
    {
        return ProviderResponse::failure(
            errorMessage: 'No active push provider configured for the institution.',
            errorCategory: 'unconfigured_provider',
            statusCode: 503
        );
    }
}
