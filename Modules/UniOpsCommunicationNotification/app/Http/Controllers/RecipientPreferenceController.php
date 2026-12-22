<?php

namespace Modules\UniOpsCommunicationNotification\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsCommunicationNotification\Models\CommRecipientPreference;
use Modules\UniOpsCommunicationNotification\Services\PreferenceManager;

class RecipientPreferenceController extends Controller
{
    public function __construct(
        protected PreferenceManager $preferenceManager
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $recipientId = (string) $user->id;
        $recipientType = 'user';

        $preferences = CommRecipientPreference::where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->get();

        return response()->json([
            'preferences' => $preferences,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'channel' => 'required|string|in:email,sms,in_app,push,whatsapp',
            'category' => 'nullable|string',
            'is_enabled' => 'required|boolean',
        ]);

        $user = $request->user();
        $recipientId = (string) $user->id;
        $recipientType = 'user';
        $category = $validated['category'] ?? 'all';

        $this->preferenceManager->setPreference(
            recipientType: $recipientType,
            recipientId: $recipientId,
            channel: $validated['channel'],
            enabled: (bool) $validated['is_enabled'],
            category: $category,
            orgId: $user->current_organization_id ?? null,
            workspaceId: $user->current_workspace_id ?? null,
            userId: $user->id,
            ip: $request->ip()
        );

        return response()->json([
            'message' => 'Notification preferences updated successfully.',
            'channel' => $validated['channel'],
            'is_enabled' => (bool) $validated['is_enabled'],
        ]);
    }
}
