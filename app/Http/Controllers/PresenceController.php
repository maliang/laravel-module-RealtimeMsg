<?php

namespace Modules\RealtimeMsg\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\RealtimeMsg\Services\PresenceService;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Events\TypingStarted;

class PresenceController extends Controller
{
    public function __construct(
        protected PresenceService $presenceService
    ) {}

    /**
     * 心跳 - 更新在线状态
     */
    public function heartbeat(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->presenceService->heartbeat($user);

        return success(null, 'ok');
    }

    /**
     * 设置正在输入状态
     */
    public function typing(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $user = $request->user();

        // 检查用户是否是会话参与者
        $participant = $conversation->getParticipant($user);
        if (!$participant) {
            return error('您不是该会话的参与者', null, 403);
        }

        $this->presenceService->setTyping($id, $user);

        // 广播正在输入事件
        broadcast(new TypingStarted($id, [
            'id' => $user->getMessageableId(),
            'type' => $user->getMessageableType(),
            'name' => $user->getMessageableName(),
        ]))->toOthers();

        return success(null, 'ok');
    }

    /**
     * 批量获取用户在线状态
     */
    public function online(Request $request): JsonResponse
    {
        $request->validate([
            'users' => 'required|array',
            'users.*.type' => 'required|string',
            'users.*.id' => 'required|integer',
        ]);

        $usersData = $request->input('users');
        $users = [];

        foreach ($usersData as $userData) {
            $userClass = $userData['type'];
            $user = $userClass::find($userData['id']);
            if ($user) {
                $users[] = $user;
            }
        }

        $status = $this->presenceService->getOnlineStatus($users);

        return success($status);
    }
}
