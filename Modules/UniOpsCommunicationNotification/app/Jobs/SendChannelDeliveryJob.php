<?php

namespace Modules\UniOpsCommunicationNotification\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\UniOpsCommunicationNotification\Contracts\CommunicationChannelInterface;
use Modules\UniOpsCommunicationNotification\Enums\DeliveryStatus;
use Modules\UniOpsCommunicationNotification\Enums\DispatchStatus;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\Models\CommDeliveryAttempt;
use Modules\UniOpsCommunicationNotification\Services\PlaceholderResolver;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;
use Throwable;

class SendChannelDeliveryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly int $deliveryId
    ) {}

    public function handle(PlaceholderResolver $resolver): void
    {
        $delivery = CommDelivery::with('dispatch')->find($this->deliveryId);

        if (! $delivery) {
            return;
        }

        // Idempotency: Skip if already successfully delivered or cancelled/suppressed
        if (in_array($delivery->status, [
            DeliveryStatus::DELIVERED->value,
            DeliveryStatus::SUPPRESSED->value,
            DeliveryStatus::CANCELLED->value,
        ], true)) {
            return;
        }

        $channelName = $delivery->channel;
        $channelService = app("uniops.communication.channel.{$channelName}");

        if (! ($channelService instanceof CommunicationChannelInterface)) {
            $delivery->update([
                'status' => DeliveryStatus::FAILED->value,
                'error_category' => 'unsupported_channel',
                'error_message' => "No communication channel handler registered for [{$channelName}].",
                'failed_at' => now(),
            ]);

            return;
        }

        $delivery->update([
            'status' => DeliveryStatus::SENDING->value,
            'attempts_count' => $delivery->attempts_count + 1,
            'last_attempt_at' => now(),
        ]);

        $rendered = new RenderedMessage(
            subject: $delivery->rendered_subject,
            body: $delivery->rendered_body,
            actionUrl: $delivery->metadata['action_url'] ?? null,
            metadata: $delivery->metadata ?? []
        );

        try {
            $result = $channelService->send($delivery, $rendered);

            CommDeliveryAttempt::create([
                'delivery_id' => $delivery->id,
                'attempt_number' => $delivery->attempts_count,
                'provider' => $result->provider,
                'provider_message_id' => $result->providerMessageId,
                'status' => $result->status->value,
                'http_status_code' => $result->httpStatusCode,
                'error_category' => $result->errorCategory,
                'error_message' => $result->errorMessage,
                'response_payload' => $resolver->redactSensitiveData($result->responsePayload),
                'created_at' => now(),
            ]);

            $delivery->update([
                'status' => $result->status->value,
                'delivered_at' => $result->status === DeliveryStatus::DELIVERED ? now() : null,
                'failed_at' => $result->status === DeliveryStatus::FAILED ? now() : null,
                'error_category' => $result->errorCategory,
                'error_message' => $result->errorMessage,
            ]);

            $this->updateDispatchStatus($delivery);

            // Handle transient retry
            if ($result->status === DeliveryStatus::FAILED && $result->errorCategory === 'transient' && $this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 60);
            }
        } catch (Throwable $e) {
            CommDeliveryAttempt::create([
                'delivery_id' => $delivery->id,
                'attempt_number' => $delivery->attempts_count,
                'provider' => 'channel_exception',
                'status' => DeliveryStatus::FAILED->value,
                'http_status_code' => 500,
                'error_category' => 'transient',
                'error_message' => $e->getMessage(),
                'response_payload' => ['exception' => get_class($e)],
                'created_at' => now(),
            ]);

            $delivery->update([
                'status' => DeliveryStatus::FAILED->value,
                'error_category' => 'transient',
                'error_message' => $e->getMessage(),
                'failed_at' => now(),
            ]);

            $this->updateDispatchStatus($delivery);

            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 60);
            }
        }
    }

    protected function updateDispatchStatus(CommDelivery $delivery): void
    {
        $dispatch = $delivery->dispatch;
        if (! $dispatch) {
            return;
        }

        $allDeliveries = $dispatch->deliveries()->get();
        $allDelivered = $allDeliveries->every(fn ($d) => in_array($d->status, [DeliveryStatus::DELIVERED->value, DeliveryStatus::SENT->value, DeliveryStatus::SUPPRESSED->value], true));
        $allFailed = $allDeliveries->every(fn ($d) => $d->status === DeliveryStatus::FAILED->value);

        if ($allDelivered) {
            $dispatch->update(['status' => DispatchStatus::COMPLETED->value]);
        } elseif ($allFailed) {
            $dispatch->update(['status' => DispatchStatus::FAILED->value]);
        } else {
            $dispatch->update(['status' => DispatchStatus::PARTIAL->value]);
        }
    }
}
