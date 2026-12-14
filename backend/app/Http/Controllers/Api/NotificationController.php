<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'after_id' => ['sometimes', 'integer', 'min:0'],
        ]);

        $query = $request->user()->appNotifications()->latest('notification_id');

        if (isset($data['after_id'])) {
            $query->where('notification_id', '>', $data['after_id']);
        }

        return response()->json([
            'data' => $query->limit(50)->get(),
            'unread_count' => $request->user()->appNotifications()->where('is_read', false)->count(),
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->appNotifications()->whereKey($id)->firstOrFail();
        $notification->update(['is_read' => true]);

        return response()->json(['data' => $notification]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->appNotifications()->where('is_read', false)->update(['is_read' => true]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function destroy(Request $request, string $id)
    {
        $request->user()->appNotifications()->whereKey($id)->firstOrFail()->delete();

        return response()->noContent();
    }
}
