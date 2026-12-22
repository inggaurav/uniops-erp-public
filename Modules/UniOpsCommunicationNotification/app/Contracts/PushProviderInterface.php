<?php

namespace Modules\UniOpsCommunicationNotification\Contracts;

use Modules\UniOpsCommunicationNotification\ValueObjects\ProviderResponse;

interface PushProviderInterface
{
    public function providerName(): string;

    public function sendPush(string $token, string $title, string $body, array $data = []): ProviderResponse;
}
