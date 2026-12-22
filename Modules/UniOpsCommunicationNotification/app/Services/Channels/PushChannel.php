<?php

namespace Modules\UniOpsCommunicationNotification\Services\Channels;

use Modules\UniOpsCommunicationNotification\Contracts\CommunicationChannelInterface;
use Modules\UniOpsCommunicationNotification\Contracts\PushProviderInterface;
use Modules\UniOpsCommunicationNotification\Enums\CommunicationChannelType;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\ValueObjects\DeliveryResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;

class PushChannel implements CommunicationChannelInterface
{
    public function __construct(
        protected PushProviderInterface $provider
    ) {}

    public function channelName(): string
    {
        return CommunicationChannelType::PUSH->value;
    }

    public function send(CommDelivery $delivery, RenderedMessage $rendered): DeliveryResult
    {
        $token = $delivery->destination;

        if (empty($token)) {
            return DeliveryResult::failed(
                provider: $this->provider->providerName(),
                errorMessage: 'No destination device push token provided.',
                errorCategory: 'permanent',
                httpStatusCode: 400
            );
        }

        $response = $this->provider->sendPush(
            token: $token,
            title: $rendered->subject ?? 'UniOps Notification',
            body: $rendered->body,
            data: array_merge($delivery->metadata ?? [], [
                'action_url' => $rendered->actionUrl,
            ])
        );

        if ($response->success) {
            return DeliveryResult::sent(
                provider: $this->provider->providerName(),
                providerMessageId: $response->messageId,
                httpStatusCode: $response->statusCode ?? 200,
                payload: $response->rawPayload
            );
        }

        return DeliveryResult::failed(
            provider: $this->provider->providerName(),
            errorMessage: $response->errorMessage ?? 'Push notification failed.',
            errorCategory: $response->errorCategory ?? 'transient',
            httpStatusCode: $response->statusCode,
            payload: $response->rawPayload
        );
    }
}
