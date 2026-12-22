<?php

namespace Modules\UniOpsCommunicationNotification\Services;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Modules\UniOpsCommunicationNotification\Contracts\CommunicationDispatcherInterface;
use Modules\UniOpsCommunicationNotification\Contracts\RecipientContract;
use Modules\UniOpsCommunicationNotification\Enums\DeliveryStatus;
use Modules\UniOpsCommunicationNotification\Enums\DispatchStatus;
use Modules\UniOpsCommunicationNotification\Exceptions\CommunicationSecurityException;
use Modules\UniOpsCommunicationNotification\Jobs\SendChannelDeliveryJob;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\Models\CommDispatch;
use Modules\UniOpsCommunicationNotification\ValueObjects\BatchDispatchResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\DeliveryResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\DispatchResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\Recipient;

class CommunicationService implements CommunicationDispatcherInterface
{
    public function __construct(
        protected TemplateRegistry $templates,
        protected PreferenceManager $preferences,
        protected PlaceholderResolver $resolver
    ) {}

    public function send(
        string $templateKey,
        RecipientContract|array $recipient,
        array $mergeData = [],
        array $channels = [],
        ?string $idempotencyKey = null,
        bool $isMandatory = false,
        ?DateTimeInterface $scheduledAt = null,
        ?int $organizationId = null,
        ?int $workspaceId = null,
        bool $queue = true
    ): DispatchResult {
        $recipientObj = is_array($recipient) ? Recipient::fromArray($recipient) : $recipient;

        // Idempotency check: Look up existing dispatch in same organization
        if ($idempotencyKey !== null) {
            $existing = CommDispatch::where('idempotency_key', $idempotencyKey)
                ->where(function ($query) use ($organizationId) {
                    if ($organizationId !== null) {
                        $query->where('organization_id', $organizationId);
                    } else {
                        $query->whereNull('organization_id');
                    }
                })
                ->first();

            if ($existing) {
                return new DispatchResult(
                    dispatchId: $existing->id,
                    uuid: $existing->uuid,
                    status: DispatchStatus::from($existing->status),
                    isDuplicate: true,
                    message: "Dispatch request with idempotency key [{$idempotencyKey}] already processed."
                );
            }
        }

        $template = $this->templates->getTemplate($templateKey);

        // If no channels specified, find all channels available on template versions
        if (empty($channels)) {
            $channels = $template->versions()->pluck('channel')->unique()->all();
            if (empty($channels)) {
                $channels = ['email'];
            }
        }

        // Validate channels and preferences
        $prefEvaluation = $this->preferences->evaluateDispatch(
            $recipientObj,
            $template,
            $channels,
            $isMandatory,
            $organizationId
        );

        $allowedChannels = $prefEvaluation['allowed'];
        $suppressedMap = $prefEvaluation['suppressed'];
        $mandatoryOverrides = $prefEvaluation['mandatory_overrides'];

        if (empty($allowedChannels) && empty($suppressedMap)) {
            throw new CommunicationSecurityException("No valid delivery channels could be resolved for template [{$templateKey}].");
        }

        return DB::transaction(function () use (
            $template,
            $recipientObj,
            $mergeData,
            $allowedChannels,
            $suppressedMap,
            $mandatoryOverrides,
            $idempotencyKey,
            $isMandatory,
            $scheduledAt,
            $organizationId,
            $workspaceId,
            $queue
        ) {
            $dispatch = CommDispatch::create([
                'template_id' => $template->id,
                'template_key' => $template->key,
                'template_version' => 1,
                'recipient_type' => $recipientObj->getRecipientType(),
                'recipient_id' => $recipientObj->getRecipientId(),
                'recipient_email' => $recipientObj->getEmail(),
                'recipient_phone' => $recipientObj->getPhone(),
                'recipient_push_token' => $recipientObj->getPushToken(),
                'merge_data' => $this->resolver->redactSensitiveData($mergeData),
                'idempotency_key' => $idempotencyKey,
                'is_mandatory' => $isMandatory || ! empty($mandatoryOverrides),
                'status' => DispatchStatus::QUEUED->value,
                'scheduled_at' => $scheduledAt,
                'organization_id' => $organizationId,
                'workspace_id' => $workspaceId,
                'created_by_id' => auth()->id() ?? $recipientObj->getUserId(),
            ]);

            $deliveryResults = [];
            $deliveryJobsToDispatch = [];

            // Create delivery records for allowed channels
            foreach ($allowedChannels as $channel) {
                $version = $this->templates->resolveVersion(
                    $template,
                    $channel,
                    null,
                    $recipientObj->getPreferredLocale()
                );

                $rendered = $this->templates->render($template, $version, $mergeData);
                $destination = match ($channel) {
                    'email' => $recipientObj->getEmail(),
                    'sms' => $recipientObj->getPhone(),
                    'push' => $recipientObj->getPushToken(),
                    'in_app' => (string) ($recipientObj->getUserId() ?? $recipientObj->getRecipientId()),
                    default => $recipientObj->getEmail() ?? $recipientObj->getPhone(),
                };

                $metadata = array_merge($rendered->metadata, [
                    'locale' => $recipientObj->getPreferredLocale(),
                    'user_id' => $recipientObj->getUserId(),
                    'action_url' => $rendered->actionUrl,
                    'mandatory_override' => in_array($channel, $mandatoryOverrides, true),
                ]);

                $delivery = CommDelivery::create([
                    'dispatch_id' => $dispatch->id,
                    'channel' => $channel,
                    'status' => DeliveryStatus::QUEUED->value,
                    'destination' => $destination,
                    'rendered_subject' => $rendered->subject,
                    'rendered_body' => $rendered->body,
                    'attempts_count' => 0,
                    'metadata' => $metadata,
                ]);

                $deliveryJobsToDispatch[] = $delivery;
                $deliveryResults[$channel] = new DeliveryResult(
                    status: DeliveryStatus::QUEUED,
                    provider: 'pending',
                    responsePayload: ['delivery_uuid' => $delivery->uuid]
                );
            }

            // Create delivery records for suppressed channels
            foreach ($suppressedMap as $suppressedChannel => $reason) {
                $delivery = CommDelivery::create([
                    'dispatch_id' => $dispatch->id,
                    'channel' => $suppressedChannel,
                    'status' => DeliveryStatus::SUPPRESSED->value,
                    'error_category' => 'opt_out',
                    'error_message' => $reason,
                ]);

                $deliveryResults[$suppressedChannel] = DeliveryResult::suppressed('preference_manager', $reason);
            }

            // Queue or execute deliveries
            foreach ($deliveryJobsToDispatch as $delivery) {
                if ($queue) {
                    $job = new SendChannelDeliveryJob($delivery->id);
                    if ($scheduledAt !== null) {
                        $job->delay($scheduledAt);
                    }
                    dispatch($job);
                } else {
                    SendChannelDeliveryJob::dispatchSync($delivery->id);
                }
            }

            return new DispatchResult(
                dispatchId: $dispatch->id,
                uuid: $dispatch->uuid,
                status: DispatchStatus::QUEUED,
                deliveries: $deliveryResults
            );
        });
    }

    public function sendMany(
        string $templateKey,
        iterable $recipients,
        array $mergeData = [],
        array $channels = [],
        ?string $batchKey = null,
        bool $isMandatory = false,
        ?DateTimeInterface $scheduledAt = null,
        ?int $organizationId = null,
        ?int $workspaceId = null
    ): BatchDispatchResult {
        $results = [];
        $total = 0;
        $success = 0;
        $failed = 0;

        foreach ($recipients as $index => $recipient) {
            $total++;
            $idempotency = $batchKey !== null ? "{$batchKey}:rec:{$index}" : null;

            try {
                $result = $this->send(
                    templateKey: $templateKey,
                    recipient: $recipient,
                    mergeData: $mergeData,
                    channels: $channels,
                    idempotencyKey: $idempotency,
                    isMandatory: $isMandatory,
                    scheduledAt: $scheduledAt,
                    organizationId: $organizationId,
                    workspaceId: $workspaceId,
                    queue: true
                );

                $results[] = $result;
                $success++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        return new BatchDispatchResult(
            totalCount: $total,
            successCount: $success,
            failedCount: $failed,
            results: $results
        );
    }
}
