<?php

namespace Modules\UniOpsCommunicationNotification\Contracts;

use Modules\UniOpsCommunicationNotification\ValueObjects\ProviderResponse;

interface SmsProviderInterface
{
    public function providerName(): string;

    public function sendSms(string $to, string $message, array $metadata = []): ProviderResponse;
}
