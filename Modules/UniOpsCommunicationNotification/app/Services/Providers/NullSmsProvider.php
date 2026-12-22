<?php

namespace Modules\UniOpsCommunicationNotification\Services\Providers;

use Modules\UniOpsCommunicationNotification\Contracts\SmsProviderInterface;
use Modules\UniOpsCommunicationNotification\ValueObjects\ProviderResponse;

class NullSmsProvider implements SmsProviderInterface
{
    public function providerName(): string
    {
        return 'unconfigured_sms_provider';
    }

    public function sendSms(string $to, string $message, array $metadata = []): ProviderResponse
    {
        return ProviderResponse::failure(
            errorMessage: 'No active SMS provider configured for the institution.',
            errorCategory: 'unconfigured_provider',
            statusCode: 503
        );
    }
}
