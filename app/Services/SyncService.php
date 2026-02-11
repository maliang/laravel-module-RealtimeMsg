<?php

namespace Modules\RealtimeMsg\Services;

use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\RealtimeMsg\Models\SyncCursor;
use Modules\RealtimeMsg\Models\Message;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Participant;

/**
 * SyncService - 消息漫游同步服务
 * 
 * 支持多端登录场景下的消息同步：
 * - 全局增量同步：拉取所有会话的新消息
 * - 会话级同步：拉取指定会话的历史消息
 * - 设备管理：管理用户的多个设备
 */
class SyncService
{
    /**
     * 注册设备并获取/创建同步游标
     */
    public function registerDevice(
        Model $user,
        string $deviceId,
        ?string $deviceType = null,
        ?string $deviceName = null
    ): SyncCursor {
        $cursor = SyncCursor::getOrCreate($user, $deviceId, $deviceType, $deviceName);
        
        // 更新设备信息（如果有变化）
        if ($deviceType !== null || $deviceName !== null) {
            $updates = [];
            if ($deviceType !== null && $cursor->device_type !== $deviceType) {
                $updates['device_type'] = $deviceType;
            }
            if ($deviceName !== null && $cursor->device_name !== $deviceName) {
                $updates['device_name'] = $deviceName;
            }
            if (!empty($updates)) {
                $cursor->update($updates);
            }
        }
        
        $cursor->markActive();
        
        return $cursor;
    }

    /**
     * 全局增量同步 - 获取用户所有会话的新消息
     * 
     * @param Model $user 用户
     * @param string $deviceId 设备ID
     * @param int|null $sinceMessageId 从哪条消息ID开始（不包含），null则使用游标
     * @param int $limit 最大返回数量
     * @return array{messages: Collection, cursor: int, has_more: bool}
     */
    public function syncGlobal(
        Model $user,
        string $deviceId,
        ?int $sinceMessageId = null,
        int $limit = 100
    ): array {
        $cursor = SyncCursor::forUser($user)->forDevice($deviceId)->first();
        
        if (!$cursor) {
            $cursor = $this->registerDevice($user, $deviceId);
        }
        
        // 确定起始位置
        $startFromId = $sinceMessageId ?? $cursor->last_sync_message_id;
        
        // 获取用户参与的所有会话ID
        $conversationIds = Participant::where('participantable_type', get_class($user))
            ->where('participantable_id', $user->getKey())
            ->whereNull('left_at')
            ->pluck('conversation_id');
        
        if ($conversationIds->isEmpty()) {
            return [
                'messages' => collect(),
                'cursor' => $startFromId,
                'has_more' => false,
            ];
        }
        
        // 查询新消息
        $messages = Message::whereIn('conversation_id', $conversationIds)
            ->where('id', '>', $startFromId)
            ->orderBy('id', 'asc')
            ->limit($limit + 1) // 多取一条判断是否还有更多
            ->get();
        
        $hasMore = $messages->count() > $limit;
        if ($hasMore) {
            $messages = $messages->take($limit);
        }
        
        // 更新游标
        if ($messages->isNotEmpty()) {
            $lastMessageId = $messages->last()->id;
            $cursor->updateGlobalCursor($lastMessageId);
        }
        
        return [
            'messages' => $messages,
            'cursor' => $messages->isNotEmpty() ? $messages->last()->id : $startFromId,
            'has_more' => $hasMore,
        ];
    }

    /**
     * 会话级同步 - 获取指定会话的消息
     * 
     * @param Model $user 用户
     * @param string $deviceId 设备ID
     * @param Conversation $conversation 会话
     * @param int|null $sinceMessageId 从哪条消息ID开始（不包含）
     * @param int|null $beforeMessageId 到哪条消息ID结束（不包含）
     * @param int $limit 最大返回数量
     * @return array{messages: Collection, cursor: int, has_more: bool}
     */
    public function syncConversation(
        Model $user,
        string $deviceId,
        Conversation $conversation,
        ?int $sinceMessageId = null,
        ?int $beforeMessageId = null,
        int $limit = 50
    ): array {
        $cursor = SyncCursor::forUser($user)->forDevice($deviceId)->first();
        
        if (!$cursor) {
            $cursor = $this->registerDevice($user, $deviceId);
        }
        
        // 确定起始位置（会话级游标）
        $startFromId = $sinceMessageId ?? $cursor->getConversationCursor($conversation->id);
        
        $query = Message::where('conversation_id', $conversation->id)
            ->orderBy('id', 'asc');
        
        if ($startFromId > 0) {
            $query->where('id', '>', $startFromId);
        }
        
        if ($beforeMessageId !== null) {
            $query->where('id', '<', $beforeMessageId);
        }
        
        $messages = $query->limit($limit + 1)->get();
        
        $hasMore = $messages->count() > $limit;
        if ($hasMore) {
            $messages = $messages->take($limit);
        }
        
        // 更新会话级游标
        if ($messages->isNotEmpty()) {
            $lastMessageId = $messages->last()->id;
            $cursor->updateConversationCursor($conversation->id, $lastMessageId);
        }
        
        return [
            'messages' => $messages,
            'cursor' => $messages->isNotEmpty() ? $messages->last()->id : $startFromId,
            'has_more' => $hasMore,
        ];
    }

    /**
     * 获取会话历史消息（向前翻页，用于加载更早的消息）
     * 
     * @param Conversation $conversation 会话
     * @param int|null $beforeMessageId 从哪条消息ID之前开始
     * @param int $limit 最大返回数量
     * @return array{messages: Collection, has_more: bool}
     */
    public function getHistory(
        Conversation $conversation,
        ?int $beforeMessageId = null,
        int $limit = 50
    ): array {
        $query = Message::where('conversation_id', $conversation->id)
            ->orderBy('id', 'desc');
        
        if ($beforeMessageId !== null) {
            $query->where('id', '<', $beforeMessageId);
        }
        
        $messages = $query->limit($limit + 1)->get();
        
        $hasMore = $messages->count() > $limit;
        if ($hasMore) {
            $messages = $messages->take($limit);
        }
        
        // 返回时按正序排列
        return [
            'messages' => $messages->reverse()->values(),
            'has_more' => $hasMore,
        ];
    }

    /**
     * 获取同步状态
     */
    public function getSyncStatus(Model $user, string $deviceId): array
    {
        $cursor = SyncCursor::forUser($user)->forDevice($deviceId)->first();
        
        if (!$cursor) {
            return [
                'registered' => false,
                'needs_full_sync' => true,
                'last_sync_message_id' => 0,
                'last_sync_at' => null,
            ];
        }
        
        // 获取用户参与的会话中的最新消息ID
        $conversationIds = Participant::where('participantable_type', get_class($user))
            ->where('participantable_id', $user->getKey())
            ->whereNull('left_at')
            ->pluck('conversation_id');
        
        $latestMessageId = 0;
        $pendingCount = 0;
        
        if ($conversationIds->isNotEmpty()) {
            $latestMessageId = Message::whereIn('conversation_id', $conversationIds)
                ->max('id') ?? 0;
            
            $pendingCount = Message::whereIn('conversation_id', $conversationIds)
                ->where('id', '>', $cursor->last_sync_message_id)
                ->count();
        }
        
        return [
            'registered' => true,
            'needs_full_sync' => $cursor->needsFullSync(),
            'last_sync_message_id' => $cursor->last_sync_message_id,
            'last_sync_at' => $cursor->last_sync_at?->toIso8601String(),
            'latest_message_id' => $latestMessageId,
            'pending_count' => $pendingCount,
            'device' => [
                'id' => $cursor->device_id,
                'type' => $cursor->device_type,
                'name' => $cursor->device_name,
                'is_active' => $cursor->is_active,
                'last_active_at' => $cursor->last_active_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * 获取用户的所有设备
     */
    public function getDevices(Model $user): Collection
    {
        return SyncCursor::forUser($user)
            ->orderBy('last_active_at', 'desc')
            ->get()
            ->map(function ($cursor) {
                return [
                    'device_id' => $cursor->device_id,
                    'device_type' => $cursor->device_type,
                    'device_name' => $cursor->device_name,
                    'is_active' => $cursor->is_active,
                    'last_sync_at' => $cursor->last_sync_at?->toIso8601String(),
                    'last_active_at' => $cursor->last_active_at?->toIso8601String(),
                ];
            });
    }

    /**
     * 注销设备
     */
    public function unregisterDevice(Model $user, string $deviceId): bool
    {
        return SyncCursor::forUser($user)
            ->forDevice($deviceId)
            ->delete() > 0;
    }

    /**
     * 清理不活跃设备
     * 
     * @param int $inactiveDays 不活跃天数阈值
     * @return int 清理的设备数量
     */
    public function cleanupInactiveDevices(int $inactiveDays = 90): int
    {
        return SyncCursor::where('last_active_at', '<', now()->subDays($inactiveDays))
            ->delete();
    }

    /**
     * 重置设备同步游标（强制全量同步）
     */
    public function resetCursor(Model $user, string $deviceId): bool
    {
        $cursor = SyncCursor::forUser($user)->forDevice($deviceId)->first();
        
        if (!$cursor) {
            return false;
        }
        
        $cursor->update([
            'last_sync_message_id' => 0,
            'last_sync_at' => null,
            'conversation_cursors' => null,
        ]);
        
        return true;
    }

    /**
     * 批量获取多个会话的未同步消息数
     */
    public function getPendingCounts(Model $user, string $deviceId): array
    {
        $cursor = SyncCursor::forUser($user)->forDevice($deviceId)->first();
        
        if (!$cursor) {
            return [];
        }
        
        $conversationCursors = $cursor->conversation_cursors ?? [];
        
        // 获取用户参与的会话
        $participants = Participant::where('participantable_type', get_class($user))
            ->where('participantable_id', $user->getKey())
            ->whereNull('left_at')
            ->get();
        
        $result = [];
        
        foreach ($participants as $participant) {
            $conversationId = $participant->conversation_id;
            $lastSyncId = $conversationCursors[$conversationId] ?? 0;
            
            $pendingCount = Message::where('conversation_id', $conversationId)
                ->where('id', '>', $lastSyncId)
                ->count();
            
            $result[$conversationId] = $pendingCount;
        }
        
        return $result;
    }
}
