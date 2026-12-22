<?php

namespace Modules\UniOpsCommunicationNotification\Services\Channels;

use Modules\UniOpsCommunicationNotification\Contracts\CommunicationChannelInterface;
use Modules\UniOpsCommunicationNotification\Contracts\SmsProviderInterface;
use Modules\UniOpsCommunicationNotification\Enums\CommunicationChannelType;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\ValueObjects\DeliveryResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;

class SmsChannel implements CommunicationChannelInterface
{
    public function __construct(
        protected SmsProviderInterface $provider
    ) {}

    public function channelName(): string
    {
        return CommunicationChannelType::SMS->value;
    }

    public function send(CommDelivery $delivery, RenderedMessage $rendered): DeliveryResult
    {
        $destination = $delivery->destination;

        if (empty($destination)) {
            return DeliveryResult::failed(
                provider: $this->provider->providerName(),
                errorMessage: 'No destination phone number provided for SMS.',
                errorCategory: 'permanent',
                httpStatusCode: 400
            );
        }

        $response = $this->provider->sendSms(
            to: $destination,
            message: $rendered->body,
            metadata: $delivery->metadata ?? []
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
            errorMessage: $response->errorMessage ?? 'SMS delivery failed.',
            errorCategory: $response->errorCategory ?? 'transient',
            httpStatusCode: $response->statusCode,
            payload: $response->rawPayload
        );
    }
}
