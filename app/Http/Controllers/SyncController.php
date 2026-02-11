<?php

namespace Modules\RealtimeMsg\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\RealtimeMsg\Services\SyncService;
use Modules\RealtimeMsg\Models\Conversation;

/**
 * SyncController - 消息漫游同步控制器
 * 
 * 提供多端消息同步的 API 接口
 */
class SyncController extends Controller
{
    public function __construct(
        protected SyncService $syncService
    ) {}

    /**
     * 注册设备
     * 
     * POST /rtm/sync/register
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'device_id' => 'required|string|max:64',
            'device_type' => 'nullable|string|in:ios,android,web,desktop',
            'device_name' => 'nullable|string|max:128',
        ]);

        $user = $request->user();
        $deviceId = $request->input('device_id');
        $deviceType = $request->input('device_type');
        $deviceName = $request->input('device_name');

        $cursor = $this->syncService->registerDevice($user, $deviceId, $deviceType, $deviceName);

        return success([
            'device_id' => $cursor->device_id,
            'device_type' => $cursor->device_type,
            'device_name' => $cursor->device_name,
            'last_sync_message_id' => $cursor->last_sync_message_id,
            'last_sync_at' => $cursor->last_sync_at?->toIso8601String(),
            'needs_full_sync' => $cursor->needsFullSync(),
        ]);
    }

    /**
     * 获取同步状态
     * 
     * GET /rtm/sync/status
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function status(Request $request): JsonResponse
    {
        $request->validate([
            'device_id' => 'required|string|max:64',
        ]);

        $user = $request->user();
        $deviceId = $request->input('device_id');

        $status = $this->syncService->getSyncStatus($user, $deviceId);

        return success($status);
    }

    /**
     * 全局增量同步 - 获取所有会话的新消息
     * 
     * GET /rtm/sync/global
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function syncGlobal(Request $request): JsonResponse
    {
        $request->validate([
            'device_id' => 'required|string|max:64',
            'since_message_id' => 'nullable|integer|min:0',
            'limit' => 'nullable|integer|min:1|max:500',
        ]);

        $user = $request->user();
        $deviceId = $request->input('device_id');
        $sinceMessageId = $request->input('since_message_id');
        $limit = $request->input('limit', config('realtimemsg.sync.global_limit', 100));

        $result = $this->syncService->syncGlobal($user, $deviceId, $sinceMessageId, $limit);

        return success([
            'messages' => $result['messages'],
            'cursor' => $result['cursor'],
            'has_more' => $result['has_more'],
        ]);
    }

    /**
     * 会话级同步 - 获取指定会话的新消息
     * 
     * GET /rtm/sync/conversation/{id}
     * 
     * @param Request $request
     * @param int $id 会话ID
     * @return JsonResponse
     */
    public function syncConversation(Request $request, int $id): JsonResponse
    {
        $conversation = Conversation::find($id);

        if (!$conversation) {
            return error('会话不存在', null, 404);
        }

        $request->validate([
            'device_id' => 'required|string|max:64',
            'since_message_id' => 'nullable|integer|min:0',
            'before_message_id' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $user = $request->user();

        // 检查用户是否是会话参与者
        $participant = $conversation->getParticipant($user);
        if (!$participant) {
            return error('您不是该会话的参与者', null, 403);
        }

        $deviceId = $request->input('device_id');
        $sinceMessageId = $request->input('since_message_id');
        $beforeMessageId = $request->input('before_message_id');
        $limit = $request->input('limit', config('realtimemsg.sync.conversation_limit', 50));

        $result = $this->syncService->syncConversation(
            $user,
            $deviceId,
            $conversation,
            $sinceMessageId,
            $beforeMessageId,
            $limit
        );

        return success([
            'messages' => $result['messages'],
            'cursor' => $result['cursor'],
            'has_more' => $result['has_more'],
        ]);
    }

    /**
     * 获取会话历史消息（向前翻页）
     * 
     * GET /rtm/sync/history/{id}
     * 
     * @param Request $request
     * @param int $id 会话ID
     * @return JsonResponse
     */
    public function history(Request $request, int $id): JsonResponse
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

        $request->validate([
            'before_message_id' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $beforeMessageId = $request->input('before_message_id');
        $limit = $request->input('limit', config('realtimemsg.sync.history_limit', 50));

        $result = $this->syncService->getHistory($conversation, $beforeMessageId, $limit);

        return success([
            'messages' => $result['messages'],
            'has_more' => $result['has_more'],
        ]);
    }

    /**
     * 获取各会话的未同步消息数
     * 
     * GET /rtm/sync/pending
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function pending(Request $request): JsonResponse
    {
        $request->validate([
            'device_id' => 'required|string|max:64',
        ]);

        $user = $request->user();
        $deviceId = $request->input('device_id');

        $counts = $this->syncService->getPendingCounts($user, $deviceId);

        return success([
            'pending_counts' => $counts,
            'total' => array_sum($counts),
        ]);
    }

    /**
     * 获取用户的所有设备
     * 
     * GET /rtm/sync/devices
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function devices(Request $request): JsonResponse
    {
        $user = $request->user();

        $devices = $this->syncService->getDevices($user);

        return success([
            'devices' => $devices,
            'count' => $devices->count(),
        ]);
    }

    /**
     * 注销设备
     * 
     * DELETE /rtm/sync/devices/{deviceId}
     * 
     * @param Request $request
     * @param string $deviceId
     * @return JsonResponse
     */
    public function unregisterDevice(Request $request, string $deviceId): JsonResponse
    {
        $user = $request->user();

        $result = $this->syncService->unregisterDevice($user, $deviceId);

        if (!$result) {
            return error('设备不存在', null, 404);
        }

        return success(null, '设备已注销');
    }

    /**
     * 重置设备同步游标（强制全量同步）
     * 
     * POST /rtm/sync/reset
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'device_id' => 'required|string|max:64',
        ]);

        $user = $request->user();
        $deviceId = $request->input('device_id');

        $result = $this->syncService->resetCursor($user, $deviceId);

        if (!$result) {
            return error('设备不存在', null, 404);
        }

        return success(null, '同步游标已重置');
    }
}
