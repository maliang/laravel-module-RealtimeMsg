<?php

namespace Modules\RealtimeMsg\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\RealtimeMsg\Services\ConversationService;
use Modules\RealtimeMsg\Models\Conversation;

class ConversationController extends Controller
{
    public function __construct(
        protected ConversationService $conversationService
    ) {}

    /**
     * 获取当前用户的会话列表
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $type = $request->input('type');
        $limit = $request->input('limit', config('realtimemsg.conversation_page_size', 20));

        $conversations = $this->conversationService->getUserConversations($user, $type, $limit);

        return success($conversations);
    }

    /**
     * 创建会话
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'type' => 'required|string|in:private,group',
            'participants' => 'required|array|min:1',
            'participants.*.type' => 'required|string',
            'participants.*.id' => 'required|integer',
            'name' => 'nullable|string|max:128',
            'avatar' => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        $type = $request->input('type');

        if ($type === 'private') {
            // 私聊：找到或创建
            $participantData = $request->input('participants.0');
            $participantClass = $participantData['type'];
            $participant = $participantClass::find($participantData['id']);

            if (!$participant) {
                return error('参与者不存在');
            }

            $conversation = $this->conversationService->findOrCreatePrivate($user, $participant);
        } else {
            // 群聊
            $conversation = $this->conversationService->createGroup(
                $user,
                $request->input('name', '群聊'),
                $request->input('participants', []),
                $request->input('avatar')
            );
        }

        return success($conversation->load('participants'));
    }

    /**
     * 获取会话详情
     */
    public function show(int $id): JsonResponse
    {
        $conversation = Conversation::with(['participants', 'lastMessage'])->find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        return success($conversation);
    }

    /**
     * 更新会话
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $request->validate([
            'name' => 'nullable|string|max:128',
            'avatar' => 'nullable|string|max:255',
        ]);

        $conversation->update($request->only(['name', 'avatar']));

        return success($conversation);
    }

    /**
     * 删除会话
     */
    public function destroy(int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $this->conversationService->delete($conversation);

        return success(null, '删除成功');
    }

    /**
     * 获取参与者列表
     */
    public function participants(int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $participants = $conversation->participants()->with('participantable')->whereNull('left_at')->get();

        return success($participants);
    }

    /**
     * 添加参与者
     */
    public function addParticipant(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $request->validate([
            'type' => 'required|string',
            'id' => 'required|integer',
            'role' => 'nullable|string|in:owner,admin,member',
        ]);

        $participantClass = $request->input('type');
        $participant = $participantClass::find($request->input('id'));

        if (!$participant) {
            return error('用户不存在');
        }

        $result = $this->conversationService->addParticipant(
            $conversation,
            $participant,
            $request->input('role', 'member')
        );

        return success($result);
    }

    /**
     * 移除参与者
     */
    public function removeParticipant(int $id, int $pid): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $participant = $conversation->participants()->find($pid);

        if (!$participant) {
            return error('参与者不存在', null, 404);
        }

        $this->conversationService->removeParticipant($conversation, $participant->participantable);

        return success(null, '移除成功');
    }

    /**
     * 更新当前用户的会话设置
     */
    public function updateSettings(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $participant = $conversation->getParticipant($user);

        if (!$participant) {
            return error('您不是该会话的参与者', null, 403);
        }

        $request->validate([
            'pinned' => 'nullable|boolean',
            'muted' => 'nullable|boolean',
            'muted_until' => 'nullable|date',
        ]);

        $this->conversationService->updateParticipantSettings($participant, $request->only(['pinned', 'muted', 'muted_until']));

        return success($participant);
    }
}
