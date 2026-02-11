<?php

namespace Modules\RealtimeMsg\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\RealtimeMsg\Services\MessagingService;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Message;

class MessageController extends Controller
{
    public function __construct(
        protected MessagingService $messagingService
    ) {}

    /**
     * 获取会话消息列表
     */
    public function index(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $beforeId = $request->input('before_id');
        $afterId = $request->input('after_id');
        $limit = $request->input('limit', config('realtimemsg.message_page_size', 20));

        $messages = $this->messagingService->getMessages($conversation, $beforeId, $afterId, $limit);

        return success($messages);
    }

    /**
     * 发送消息
     */
    public function store(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $request->validate([
            'type' => 'required|string|in:' . implode(',', config('realtimemsg.message_types', ['text'])),
            'content' => 'nullable|string',
            'metadata' => 'nullable|array',
            'reply_to_id' => 'nullable|integer|exists:rtm_messages,id',
            'mentions' => 'nullable|array',
        ]);

        $user = $request->user();

        // 检查用户是否是会话参与者
        $participant = $conversation->getParticipant($user);
        if (!$participant) {
            return error('您不是该会话的参与者', null, 403);
        }

        $message = $this->messagingService->send(
            $conversation,
            $user,
            $request->input('type'),
            $request->input('content'),
            $request->input('metadata', []),
            $request->input('reply_to_id'),
            $request->input('mentions')
        );

        return success($message);
    }

    /**
     * 撤回消息
     */
    public function revoke(Request $request, int $id): JsonResponse
    {
        $message = Message::find($id);

        if (!$message) {
            return error('消息不存在', null, 404);
        }

        $user = $request->user();
        $timeout = config('realtimemsg.revoke_timeout', 120);

        $result = $this->messagingService->revoke($message, $user, $timeout);

        if (!$result) {
            return error('撤回失败，可能已超过撤回时限');
        }

        return success(null, '撤回成功');
    }

    /**
     * 标记会话已读
     */
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $user = $request->user();
        $messageId = $request->input('message_id');

        $this->messagingService->markAsRead($conversation, $user, $messageId);

        return success(null, '标记成功');
    }

    /**
     * 标记所有会话已读
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = $request->user();

        $count = $this->messagingService->markAllAsRead($user);

        return success(['count' => $count], '标记成功');
    }

    /**
     * 搜索消息
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'keyword' => 'required|string|min:1',
            'conversation_id' => 'nullable|integer',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $user = $request->user();
        $keyword = $request->input('keyword');
        $conversationId = $request->input('conversation_id');
        $limit = $request->input('limit', 20);

        $messages = $this->messagingService->searchMessages($user, $keyword, $conversationId, $limit);

        return success($messages);
    }
}
