<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        // Unread across every page, so badges stay correct beyond the first 20.
        return response()->json(array_merge($page->toArray(), [
            'unread_count' => AppNotification::query()
                ->where('user_id', $request->user()->id)
                ->where('is_read', false)
                ->count(),
        ]));
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $n = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();
        $n->update(['is_read' => true, 'read_at' => now()]);

        return response()->json(['read' => true]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $marked = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        if ($marked > 0) {
            AuditLogger::record(
                action: 'notifications.read_all',
                user: $request->user(),
                entity: AppNotification::class,
                payload: ['marked' => $marked],
                request: $request,
            );
        }

        $items = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json(array_merge($items->toArray(), ['unread_count' => 0]));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $notification = AppNotification::query()
            ->where('user_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();
        $notification->delete();

        AuditLogger::record(
            action: 'notifications.delete',
            user: $request->user(),
            entity: $notification,
            entityId: $id,
            payload: ['type' => (string) $notification->type],
            request: $request,
            subject: (string) $notification->title,
            // Clearing one's own notice is housekeeping, not something to flag.
            eventType: 'info',
        );

        return response()->json(['deleted' => true]);
    }
}
