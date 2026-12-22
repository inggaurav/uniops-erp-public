<?php

namespace Modules\UniOpsCommunicationNotification\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\UniOpsCommunicationNotification\Models\CommInAppNotification;

class InAppNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $notifications = CommInAppNotification::where('user_id', $userId)
            ->where(function ($query) use ($request) {
                if ($request->has('organization_id')) {
                    $query->where('organization_id', (int) $request->get('organization_id'))
                        ->orWhereNull('organization_id');
                }
            })
            ->orderByDesc('created_at')
            ->paginate((int) $request->get('per_page', 20));

        $unreadCount = CommInAppNotification::where('user_id', $userId)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => $notifications->items(),
            'unread_count' => $unreadCount,
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    public function markAsRead(Request $request, string $uuid): JsonResponse
    {
        $userId = $request->user()->id;

        $notification = CommInAppNotification::where('uuid', $uuid)->first();

        if (! $notification) {
            return response()->json(['error' => 'Notification not found.'], 404);
        }

        // Strict IDOR protection: only owner can mark as read
        if ((int) $notification->user_id !== (int) $userId) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        $notification->markAsRead();

        return response()->json([
            'message' => 'Notification marked as read.',
            'read_at' => $notification->read_at,
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        CommInAppNotification::where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'All notifications marked as read.',
        ]);
    }
}
