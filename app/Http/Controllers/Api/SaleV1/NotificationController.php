<?php

namespace App\Http\Controllers\Api\SaleV1;

use App\Http\Controllers\Controller;
use App\Models\SalesAppDeviceToken;
use App\Models\SalesAppNotification;
use App\Models\User;
use App\Services\TeamChatService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sales App notifications:
 *  - POST   /device-token        register FCM token (push)
 *  - DELETE /device-token        remove token (logout)
 *  - GET    /notifications       feed (?after=id for polling)
 *  - POST   /notifications/read  mark read (ids[] or all)
 */
class NotificationController extends Controller
{
    public function registerToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'token' => 'required|string|max:512',
            'platform' => 'nullable|string|max:20',
        ]);

        SalesAppDeviceToken::query()->updateOrCreate(
            ['token' => $data['token']],
            [
                'company_id' => (int) $user->company_id,
                'user_id' => (int) $user->id,
                'platform' => $data['platform'] ?? null,
                'app' => 'sale',
                'last_seen_at' => now(),
            ]
        );

        return ApiResponse::success(['registered' => true]);
    }

    public function removeToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = (string) $request->input('token', '');
        SalesAppDeviceToken::query()
            ->where('user_id', $user->id)
            ->when($token !== '', fn ($q) => $q->where('token', $token))
            ->delete();

        return ApiResponse::success(null, 'Removed.');
    }

    public function index(Request $request, TeamChatService $chat): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $after = $request->integer('after');

        $rows = SalesAppNotification::query()
            ->where('user_id', $user->id)
            ->when($after > 0, fn ($q) => $q->where('id', '>', $after))
            ->orderByDesc('id')
            ->limit($after > 0 ? 50 : min(100, max(1, $request->integer('limit') ?: 50)))
            ->get();

        $unreadChat = 0;
        try {
            $unreadChat = (int) ($chat->unreadSummary($user)['unread'] ?? 0);
        } catch (\Throwable) {
        }

        return ApiResponse::success([
            'notifications' => $rows->map->toApi()->values()->all(),
            'unread' => SalesAppNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
            'unread_chat' => $unreadChat,
            'latest_id' => (int) (SalesAppNotification::query()->where('user_id', $user->id)->max('id') ?? 0),
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $ids = array_filter(array_map('intval', (array) $request->input('ids', [])));

        SalesAppNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->update(['read_at' => now()]);

        return ApiResponse::success(null);
    }
}
