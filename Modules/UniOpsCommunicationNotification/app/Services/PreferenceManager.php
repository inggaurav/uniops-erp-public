<?php

namespace Modules\UniOpsCommunicationNotification\Services;

use Illuminate\Support\Facades\DB;
use Modules\UniOpsCommunicationNotification\Contracts\RecipientContract;
use Modules\UniOpsCommunicationNotification\Models\CommPreferenceAudit;
use Modules\UniOpsCommunicationNotification\Models\CommRecipientPreference;
use Modules\UniOpsCommunicationNotification\Models\CommTemplate;

class PreferenceManager
{
    public function isChannelEnabled(
        string $recipientType,
        string $recipientId,
        string $channel,
        string $category = 'all',
        ?int $orgId = null
    ): bool {
        $pref = CommRecipientPreference::where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->where('channel', $channel)
            ->where(function ($query) use ($category) {
                $query->where('category', $category)
                    ->orWhere('category', 'all');
            })
            ->where(function ($query) use ($orgId) {
                if ($orgId !== null) {
                    $query->where('organization_id', $orgId)
                        ->orWhereNull('organization_id');
                }
            })
            ->orderByDesc('category')
            ->first();

        return $pref ? (bool) $pref->is_enabled : true;
    }

    public function setPreference(
        string $recipientType,
        string $recipientId,
        string $channel,
        bool $enabled,
        string $category = 'all',
        ?int $orgId = null,
        ?int $workspaceId = null,
        ?int $userId = null,
        ?string $ip = null
    ): void {
        DB::transaction(function () use ($recipientType, $recipientId, $channel, $enabled, $category, $orgId, $workspaceId, $userId, $ip) {
            $existing = CommRecipientPreference::where('recipient_type', $recipientType)
                ->where('recipient_id', $recipientId)
                ->where('channel', $channel)
                ->where('category', $category)
                ->where('organization_id', $orgId)
                ->first();

            $oldValue = $existing ? (bool) $existing->is_enabled : true;

            CommRecipientPreference::updateOrCreate(
                [
                    'recipient_type' => $recipientType,
                    'recipient_id' => $recipientId,
                    'channel' => $channel,
                    'category' => $category,
                    'organization_id' => $orgId,
                ],
                [
                    'workspace_id' => $workspaceId,
                    'is_enabled' => $enabled,
                ]
            );

            CommPreferenceAudit::create([
                'organization_id' => $orgId,
                'recipient_type' => $recipientType,
                'recipient_id' => $recipientId,
                'channel' => $channel,
                'category' => $category,
                'old_value' => $oldValue,
                'new_value' => $enabled,
                'changed_by_user_id' => $userId,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Evaluates which channels are allowed, which are suppressed, and which mandatory overrides occurred.
     *
     * @return array{
     *     allowed: array<string>,
     *     suppressed: array<string, string>,
     *     mandatory_overrides: array<string>
     * }
     */
    public function evaluateDispatch(
        RecipientContract $recipient,
        CommTemplate $template,
        array $requestedChannels,
        bool $isMandatory = false,
        ?int $orgId = null
    ): array {
        $allowed = [];
        $suppressed = [];
        $mandatoryOverrides = [];

        $recipientId = $recipient->getRecipientId() ?? $recipient->getEmail() ?? $recipient->getPhone() ?? 'unknown';
        $category = $template->metadata['category'] ?? 'all';
        $isCritical = $isMandatory || $template->is_critical;

        foreach ($requestedChannels as $channel) {
            $channelName = is_object($channel) && method_exists($channel, 'value') ? $channel->value : (string) $channel;

            $isEnabled = $this->isChannelEnabled(
                $recipient->getRecipientType(),
                $recipientId,
                $channelName,
                $category,
                $orgId
            );

            if ($isEnabled) {
                $allowed[] = $channelName;
            } elseif ($isCritical) {
                $allowed[] = $channelName;
                $mandatoryOverrides[] = $channelName;
            } else {
                $suppressed[$channelName] = "User opted out of [{$channelName}] notifications for category [{$category}].";
            }
        }

        return [
            'allowed' => array_values(array_unique($allowed)),
            'suppressed' => $suppressed,
            'mandatory_overrides' => array_values(array_unique($mandatoryOverrides)),
        ];
    }
}
