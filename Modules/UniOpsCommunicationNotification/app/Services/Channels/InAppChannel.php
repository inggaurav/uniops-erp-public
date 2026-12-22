<?php

namespace Modules\UniOpsCommunicationNotification\Services\Channels;

use Modules\UniOpsCommunicationNotification\Contracts\CommunicationChannelInterface;
use Modules\UniOpsCommunicationNotification\Enums\CommunicationChannelType;
use Modules\UniOpsCommunicationNotification\Models\CommDelivery;
use Modules\UniOpsCommunicationNotification\Models\CommInAppNotification;
use Modules\UniOpsCommunicationNotification\ValueObjects\DeliveryResult;
use Modules\UniOpsCommunicationNotification\ValueObjects\RenderedMessage;
use Throwable;

class InAppChannel implements CommunicationChannelInterface
{
    public function channelName(): string
    {
        return CommunicationChannelType::IN_APP->value;
    }

    public function send(CommDelivery $delivery, RenderedMessage $rendered): DeliveryResult
    {
        $dispatch = $delivery->dispatch;
        $userId = $dispatch?->created_by_id ?? ($dispatch?->recipient_id ? (int) $dispatch->recipient_id : null);

        // If user_id is passed in metadata or recipient_id
        if (isset($delivery->metadata['user_id'])) {
            $userId = (int) $delivery->metadata['user_id'];
        }

        if (empty($userId)) {
            return DeliveryResult::failed(
                provider: 'database_in_app',
                errorMessage: 'No target user ID could be resolved for in-app notification.',
                errorCategory: 'permanent',
                httpStatusCode: 400
            );
        }

        try {
            $notification = CommInAppNotification::create([
                'user_id' => $userId,
                'dispatch_id' => $dispatch?->id,
                'delivery_id' => $delivery->id,
                'title' => $rendered->subject ?? 'New Notification',
                'body' => $rendered->body,
                'category' => $delivery->metadata['category'] ?? 'general',
                'related_entity_type' => $delivery->metadata['related_entity_type'] ?? null,
                'related_entity_id' => $delivery->metadata['related_entity_id'] ?? null,
                'action_url' => $rendered->actionUrl,
                'metadata' => $rendered->metadata,
                'organization_id' => $dispatch?->organization_id,
                'workspace_id' => $dispatch?->workspace_id,
            ]);

            return DeliveryResult::delivered(
                provider: 'database_in_app',
                providerMessageId: (string) $notification->uuid,
                httpStatusCode: 200,
                payload: ['notification_uuid' => $notification->uuid]
            );
        } catch (Throwable $e) {
            return DeliveryResult::failed(
                provider: 'database_in_app',
                errorMessage: $e->getMessage(),
                errorCategory: 'transient',
                httpStatusCode: 500
            );
        }
    }
}
