<?php

namespace Modules\RealtimeMsg\Services;

use Illuminate\Support\Facades\Cache;
use Modules\RealtimeMsg\Models\Conversation;

class CacheService
{
    private const TTL = 3600; // 1 小时

    /**
     * 缓存用户会话列表
     */
    public function getUserConversations($user): array
    {
        $key = $this->getUserConversationsKey($user);
        
        return Cache::remember($key, self::TTL, function () use ($user) {
            return Conversation::whereHas('participants', function ($q) use ($user) {
                $q->where('participantable_type', get_class($user))
                  ->where('participantable_id', $user->id)
                  ->whereNull('left_at');
            })
            ->with(['lastMessage', 'participants'])
            ->orderByDesc('last_message_at')
            ->get()
            ->toArray();
        });
    }

    /**
     * 清除用户会话缓存
     */
    public function clearUserConversations($user): void
    {
        Cache::forget($this->getUserConversationsKey($user));
    }

    /**
     * 缓存会话未读数
     */
    public function getUnreadCount($user, int $conversationId): int
    {
        $key = "rtm:unread:{$this->getUserKey($user)}:{$conversationId}";
        
        return Cache::remember($key, self::TTL, function () use ($user, $conversationId) {
            $participant = Conversation::find($conversationId)
                ?->getParticipant($user);
            
            return $participant?->unread_count ?? 0;
        });
    }

    /**
     * 更新未读数缓存
     */
    public function updateUnreadCount($user, int $conversationId, int $count): void
    {
        $key = "rtm:unread:{$this->getUserKey($user)}:{$conversationId}";
        Cache::put($key, $count, self::TTL);
    }

    /**
     * 缓存在线状态
     */
    public function setOnline($user): void
    {
        $key = "rtm:online:{$this->getUserKey($user)}";
        Cache::put($key, true, 300); // 5 分钟
    }

    public function isOnline($user): bool
    {
        $key = "rtm:online:{$this->getUserKey($user)}";
        return Cache::get($key, false);
    }

    public function setOffline($user): void
    {
        $key = "rtm:online:{$this->getUserKey($user)}";
        Cache::forget($key);
    }

    private function getUserKey($user): string
    {
        return md5(get_class($user) . ':' . $user->id);
    }

    private function getUserConversationsKey($user): string
    {
        return "rtm:conversations:{$this->getUserKey($user)}";
    }
}
