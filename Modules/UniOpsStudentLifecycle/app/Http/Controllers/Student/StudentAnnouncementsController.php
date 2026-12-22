<?php

declare(strict_types=1);

namespace Modules\UniOpsStudentLifecycle\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\UniOpsCommunicationNotification\Models\CommInAppNotification;

class StudentAnnouncementsController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = $request->user()->id;

        $notifications = CommInAppNotification::where('user_id', $userId)
            ->latest()
            ->paginate(30);

        $unreadCount = CommInAppNotification::where('user_id', $userId)
            ->whereNull('read_at')
            ->count();

        return Inertia::render('Student/MyAnnouncements', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }

    public function markRead(Request $request, string $uuid): RedirectResponse
    {
        $notification = CommInAppNotification::where('user_id', $request->user()->id)
            ->where('uuid', $uuid)
            ->firstOrFail();

        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return redirect()->back();
    }
}
