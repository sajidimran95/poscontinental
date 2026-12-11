<?php

namespace App\Http\Controllers\Api\SaleV1;

use App\Http\Controllers\Controller;
use App\Models\ChatChannel;
use App\Models\User;
use App\Services\TeamChatService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Team Chat for the Sales App (/api/v1/sale/chat/*). Same channels, DMs and
 * messages as the web Team Chat; reps can always read and send.
 */
class ChatController extends Controller
{
    public function __construct(protected TeamChatService $chat) {}

    protected function canView(User $user): bool
    {
        return $user->isSalesRep() || $user->canAccessFeature('team.chat', 'view');
    }

    protected function canSend(User $user): bool
    {
        return $user->isSalesRep() || $user->canAccessFeature('team.chat', 'edit');
    }

    protected function channel(User $user, int $id): ChatChannel
    {
        return ChatChannel::query()->where('company_id', $user->company_id)->findOrFail($id);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canView($user), 403, 'Team chat is not enabled for your role.');

        return ApiResponse::success([
            'channels' => $this->chat->listForUser($user)->values()->all(),
            'users' => $this->chat->companyUsers($user),
            'me_id' => (int) $user->id,
        ]);
    }

    public function unread(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canView($user), 403);

        return ApiResponse::success($this->chat->unreadSummary($user));
    }

    public function messages(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canView($user), 403);
        $channel = $this->channel($user, $id);

        if ($request->filled('after')) {
            $rows = $this->chat->messagesAfter($channel, $user, $request->integer('after'));
            if ($rows !== []) {
                $this->chat->markRead($channel, $user, (int) last($rows)['id']);
            }

            return ApiResponse::success(['messages' => $rows, 'next_cursor' => null, 'latest_id' => $rows ? (int) last($rows)['id'] : $request->integer('after')]);
        }

        $payload = $this->chat->messages($channel, $user, $request->integer('before') ?: null, $request->integer('limit') ?: 50);
        if (! $request->filled('before') && $payload['latest_id']) {
            $this->chat->markRead($channel, $user, (int) $payload['latest_id']);
        }

        return ApiResponse::success($payload);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canSend($user), 403);
        $channel = $this->channel($user, $id);
        $data = $request->validate([
            'body' => 'nullable|string|max:8000',
            'files' => 'nullable|array|max:5',
            'files.*' => 'file|max:10240|mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt,zip',
        ]);
        $files = $request->file('files', []) ?: [];
        if (! is_array($files)) {
            $files = [$files];
        }

        // Push to the other members is sent from the ChatMessage "created" hook.
        $message = $this->chat->send($channel, $user, (string) ($data['body'] ?? ''), array_values($files));

        return ApiResponse::created($this->chat->serializeMessage($message, 'api'));
    }

    public function dm(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canSend($user), 403);
        $data = $request->validate(['user_id' => 'required|integer']);
        $channel = $this->chat->getOrCreateDm($user, (int) $data['user_id']);

        return ApiResponse::success(['id' => $channel->id, 'type' => $channel->type]);
    }

    public function createGroup(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canManageTeamChatChannels(), 403, 'You do not have permission to create group chats.');
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer',
        ]);
        $channel = $this->chat->createChannel($user, $data['name']);
        foreach ($data['user_ids'] ?? [] as $uid) {
            try {
                $this->chat->addMember($channel, $user, (int) $uid);
            } catch (\Throwable) {
                // already a member / other company
            }
        }

        return ApiResponse::created(['id' => $channel->id, 'name' => $channel->name, 'type' => $channel->type]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->canView($user), 403);
        $this->chat->markRead($this->channel($user, $id), $user, $request->integer('message_id') ?: null);

        return ApiResponse::success(null);
    }
}
