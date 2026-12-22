<?php

namespace Modules\UniOpsCommunicationNotification\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsCommunicationNotification\Enums\DeliveryStatus;
use Modules\UniOpsCommunicationNotification\Exceptions\CommunicationSecurityException;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\Models\CommDeliveryAttempt;

class WebhookProcessor
{
    public function __construct(
        protected PlaceholderResolver $resolver
    ) {}

    /**
     * Process incoming provider delivery receipts / bounce webhook.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: string, message: string, delivery_id?: int}
     *
     * @throws CommunicationSecurityException
     */
    public function processCallback(
        string $provider,
        array $payload,
        ?string $signature = null,
        ?string $timestamp = null,
        ?string $signingSecret = null
    ): array {
        // Validate signature if signing secret configured
        if ($signingSecret !== null) {
            $this->verifySignature($payload, $signature, $timestamp, $signingSecret);
        }

        $providerMessageId = $payload['message_id'] ?? ($payload['provider_message_id'] ?? null);
        $statusStr = strtolower((string) ($payload['status'] ?? 'delivered'));

        if (empty($providerMessageId)) {
            return [
                'status' => 'ignored',
                'message' => 'No provider message_id found in payload.',
            ];
        }

        // Find delivery attempt or delivery by provider_message_id
        $attempt = CommDeliveryAttempt::where('provider_message_id', $providerMessageId)->first();
        $delivery = $attempt ? $attempt->delivery : CommDelivery::where('metadata->provider_message_id', $providerMessageId)->first();

        if (! $delivery) {
            return [
                'status' => 'not_found',
                'message' => "No delivery found matching provider message ID [{$providerMessageId}].",
            ];
        }

        $newStatus = match ($statusStr) {
            'delivered', 'success', 'sent' => DeliveryStatus::DELIVERED,
            'bounced', 'bounce' => DeliveryStatus::BOUNCED,
            'failed', 'error', 'rejected', 'undelivered' => DeliveryStatus::FAILED,
            default => DeliveryStatus::DELIVERED,
        };

        // Idempotent check
        if ($delivery->status === $newStatus->value) {
            return [
                'status' => 'idempotent',
                'message' => 'Delivery status is already up-to-date.',
                'delivery_id' => $delivery->id,
            ];
        }

        DB::transaction(function () use ($delivery, $newStatus, $provider, $providerMessageId, $payload) {
            $delivery->status = $newStatus->value;
            if ($newStatus === DeliveryStatus::DELIVERED) {
                $delivery->delivered_at = now();
            } elseif ($newStatus === DeliveryStatus::FAILED || $newStatus === DeliveryStatus::BOUNCED) {
                $delivery->failed_at = now();
                $delivery->error_category = $payload['error_category'] ?? 'provider_bounce';
                $delivery->error_message = $payload['error_message'] ?? 'Provider reported bounce or delivery failure.';
            }
            $delivery->save();

            CommDeliveryAttempt::create([
                'delivery_id' => $delivery->id,
                'attempt_number' => $delivery->attempts_count + 1,
                'provider' => $provider,
                'provider_message_id' => $providerMessageId,
                'status' => $newStatus->value,
                'http_status_code' => $payload['code'] ?? 200,
                'error_category' => $delivery->error_category,
                'error_message' => $delivery->error_message,
                'response_payload' => $this->resolver->redactSensitiveData($payload),
                'created_at' => now(),
            ]);
        });

        return [
            'status' => 'updated',
            'message' => "Delivery status updated to [{$newStatus->value}].",
            'delivery_id' => $delivery->id,
        ];
    }

    protected function verifySignature(
        array $payload,
        ?string $signature,
        ?string $timestamp,
        string $signingSecret
    ): void {
        if (empty($signature)) {
            throw new CommunicationSecurityException('Missing required webhook signature.');
        }

        if ($timestamp !== null) {
            $time = (int) $timestamp;
            // Reject callbacks older than 10 minutes or more than 5 minutes in future (replay protection)
            if (abs(time() - $time) > 600) {
                throw new CommunicationSecurityException('Webhook timestamp is expired or invalid (possible replay attack).');
            }
        }

        $expectedSig = hash_hmac(
            'sha256',
            ($timestamp ? "{$timestamp}." : '').json_encode($payload),
            $signingSecret
        );

        if (! hash_equals($expectedSig, $signature)) {
            throw new CommunicationSecurityException('Invalid webhook signature.');
        }
    }
}
