<?php

namespace Modules\RealtimeMsg\Services;

use Modules\RealtimeMsg\Contracts\Messageable;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;

class PresenceService
{
    /**
     * Redis key prefix for presence data
     *
     * @var string
     */
    protected string $prefix = 'rtm:presence:';

    /**
     * TTL for presence data (5 minutes)
     *
     * @var int
     */
    protected int $ttl = 300;

    /**
     * TTL for typing indicator (5 seconds)
     *
     * @var int
     */
    protected int $typingTtl = 5;

    /**
     * Set user as online
     *
     * @param Messageable $user
     * @param array $metadata
     * @return void
     */
    public function setOnline(Messageable $user, array $metadata = []): void
    {
        $key = $this->getKey($user);
        $data = array_merge([
            'user_id' => $user->getMessageableId(),
            'user_type' => $user->getMessageableType(),
            'online_at' => now()->toDateTimeString(),
        ], $metadata);

        Redis::setex($key, $this->ttl, json_encode($data));
    }

    /**
     * Set user as offline
     *
     * @param Messageable $user
     * @return void
     */
    public function setOffline(Messageable $user): void
    {
        $key = $this->getKey($user);
        Redis::del($key);
    }

    /**
     * Refresh user's online status (heartbeat)
     *
     * @param Messageable $user
     * @return void
     */
    public function heartbeat(Messageable $user): void
    {
        $key = $this->getKey($user);
        if (Redis::exists($key)) {
            Redis::expire($key, $this->ttl);
        }
    }

    /**
     * Check if user is online
     *
     * @param Messageable $user
     * @return bool
     */
    public function isOnline(Messageable $user): bool
    {
        $key = $this->getKey($user);
        return Redis::exists($key) > 0;
    }

    /**
     * Get online status for multiple users
     *
     * @param array $users
     * @return array
     */
    public function getOnlineStatus(array $users): array
    {
        $status = [];

        foreach ($users as $user) {
            $status[$user->getMessageableId()] = $this->isOnline($user);
        }

        return $status;
    }

    /**
     * Get online users in a conversation
     *
     * @param int $conversationId
     * @return array
     */
    public function getOnlineInConversation(int $conversationId): array
    {
        $pattern = $this->prefix . 'conv:' . $conversationId . ':*';
        $keys = Redis::keys($pattern);
        $onlineUsers = [];

        foreach ($keys as $key) {
            $data = json_decode(Redis::get($key), true);
            if ($data) {
                $onlineUsers[] = $data;
            }
        }

        return $onlineUsers;
    }

    /**
     * Set user as typing in conversation
     *
     * @param int $conversationId
     * @param Messageable $user
     * @return void
     */
    public function setTyping(int $conversationId, Messageable $user): void
    {
        $key = $this->getTypingKey($conversationId);
        $typingUsers = $this->getTypingUsers($conversationId);

        $typingUsers[$user->getMessageableId()] = [
            'user_id' => $user->getMessageableId(),
            'user_type' => $user->getMessageableType(),
            'typing_at' => now()->toDateTimeString(),
        ];

        Redis::setex($key, $this->typingTtl, json_encode($typingUsers));
    }

    /**
     * Clear user typing status
     *
     * @param int $conversationId
     * @param Messageable $user
     * @return void
     */
    public function clearTyping(int $conversationId, Messageable $user): void
    {
        $key = $this->getTypingKey($conversationId);
        $typingUsers = $this->getTypingUsers($conversationId);

        unset($typingUsers[$user->getMessageableId()]);

        if (empty($typingUsers)) {
            Redis::del($key);
        } else {
            Redis::setex($key, $this->typingTtl, json_encode($typingUsers));
        }
    }

    /**
     * Get typing users in conversation
     *
     * @param int $conversationId
     * @return array
     */
    public function getTypingUsers(int $conversationId): array
    {
        $key = $this->getTypingKey($conversationId);
        $data = Redis::get($key);

        if (!$data) {
            return [];
        }

        return json_decode($data, true) ?? [];
    }

    /**
     * Get Redis key for user presence
     *
     * @param Messageable $user
     * @return string
     */
    protected function getKey(Messageable $user): string
    {
        return $this->prefix . $user->getMessageableType() . ':' . $user->getMessageableId();
    }

    /**
     * Get Redis key for typing indicator
     *
     * @param int $conversationId
     * @return string
     */
    protected function getTypingKey(int $conversationId): string
    {
        return $this->prefix . 'typing:' . $conversationId;
    }
}
