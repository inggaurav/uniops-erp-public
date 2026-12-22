<?php

namespace Modules\UniOpsCommunicationNotification\Services\Channels;

use Illuminate\Support\Facades\Mail;
use Modules\UniOpsCommunicationNotification\Contracts\CommunicationChannelInterface;
use Modules\UniOpsCommunicationNotification\Enums\CommunicationChannelType;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\ValueObjects\DeliveryResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;
use Throwable;

class EmailChannel implements CommunicationChannelInterface
{
    public function channelName(): string
    {
        return CommunicationChannelType::EMAIL->value;
    }

    public function send(CommDelivery $delivery, RenderedMessage $rendered): DeliveryResult
    {
        $destination = $delivery->destination;

        if (empty($destination) || ! filter_var($destination, FILTER_VALIDATE_EMAIL)) {
            return DeliveryResult::failed(
                provider: 'laravel_mail',
                errorMessage: "Invalid email destination: [{$destination}]",
                errorCategory: 'permanent',
                httpStatusCode: 400
            );
        }

        try {
            Mail::send([], [], function ($message) use ($destination, $rendered) {
                $message->to($destination)
                    ->subject($rendered->subject ?? 'UniOps Notification')
                    ->html($rendered->body);
            });

            return DeliveryResult::sent(
                provider: config('mail.default', 'smtp'),
                providerMessageId: 'email_'.bin2hex(random_bytes(8)),
                httpStatusCode: 200,
                payload: ['status' => 'sent', 'to' => $destination]
            );
        } catch (Throwable $e) {
            return DeliveryResult::failed(
                provider: config('mail.default', 'smtp'),
                errorMessage: $e->getMessage(),
                errorCategory: 'transient',
                httpStatusCode: 500,
                payload: ['exception' => get_class($e)]
            );
        }
    }
}
