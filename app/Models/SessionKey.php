<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * SessionKey Model - 会话密钥
 * 
 * 存储 Double Ratchet 算法的会话状态
 * 每个用户与每个对话方在每个会话中有一个会话密钥
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $user_type
 * @property int $user_id
 * @property string $peer_type
 * @property int $peer_id
 * @property string $root_key_encrypted
 * @property string $chain_key_send_encrypted
 * @property string $chain_key_recv_encrypted
 * @property string $dh_public_key
 * @property string $dh_private_key_encrypted
 * @property int $send_counter
 * @property int $recv_counter
 * @property int $prev_counter
 * @property array|null $skipped_keys
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class SessionKey extends Model
{
    protected $table = 'rtm_session_keys';

    protected $fillable = [
        'conversation_id',
        'user_type',
        'user_id',
        'peer_type',
        'peer_id',
        'root_key_encrypted',
        'chain_key_send_encrypted',
        'chain_key_recv_encrypted',
        'dh_public_key',
        'dh_private_key_encrypted',
        'send_counter',
        'recv_counter',
        'prev_counter',
        'skipped_keys',
    ];

    protected $casts = [
        'send_counter' => 'integer',
        'recv_counter' => 'integer',
        'prev_counter' => 'integer',
        'skipped_keys' => 'array',
    ];

    /**
     * 隐藏敏感字段
     */
    protected $hidden = [
        'root_key_encrypted',
        'chain_key_send_encrypted',
        'chain_key_recv_encrypted',
        'dh_private_key_encrypted',
        'skipped_keys',
    ];

    /**
     * 获取所属会话
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * 获取所属用户 (多态关联)
     */
    public function user(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'user_type', 'user_id');
    }

    /**
     * 获取对方用户 (多态关联)
     */
    public function peer(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'peer_type', 'peer_id');
    }

    /**
     * 增加发送计数器
     */
    public function incrementSendCounter(): int
    {
        $this->increment('send_counter');
        return $this->send_counter;
    }

    /**
     * 增加接收计数器
     */
    public function incrementRecvCounter(): int
    {
        $this->increment('recv_counter');
        return $this->recv_counter;
    }

    /**
     * 更新前一个计数器
     */
    public function updatePrevCounter(int $value): void
    {
        $this->update(['prev_counter' => $value]);
    }

    /**
     * 添加跳过的消息密钥
     */
    public function addSkippedKey(string $dhPublic, int $messageNumber, string $messageKey): void
    {
        $skipped = $this->skipped_keys ?? [];
        $key = base64_encode($dhPublic) . ':' . $messageNumber;
        $skipped[$key] = base64_encode($messageKey);
        
        // 限制跳过密钥数量
        $maxSkip = config('realtimemsg.encryption.max_skip_keys', 1000);
        if (count($skipped) > $maxSkip) {
            // 移除最旧的
            $skipped = array_slice($skipped, -$maxSkip, null, true);
        }
        
        $this->update(['skipped_keys' => $skipped]);
    }

    /**
     * 获取并移除跳过的消息密钥
     */
    public function consumeSkippedKey(string $dhPublic, int $messageNumber): ?string
    {
        $skipped = $this->skipped_keys ?? [];
        $key = base64_encode($dhPublic) . ':' . $messageNumber;
        
        if (!isset($skipped[$key])) {
            return null;
        }
        
        $messageKey = base64_decode($skipped[$key]);
        unset($skipped[$key]);
        $this->update(['skipped_keys' => $skipped]);
        
        return $messageKey;
    }

    /**
     * 作用域: 指定会话和用户
     */
    public function scopeForConversationUser($query, int $conversationId, string $userType, int $userId)
    {
        return $query->where('conversation_id', $conversationId)
                     ->where('user_type', $userType)
                     ->where('user_id', $userId);
    }

    /**
     * 获取会话密钥
     */
    public static function getSession(int $conversationId, string $userType, int $userId): ?self
    {
        return static::forConversationUser($conversationId, $userType, $userId)->first();
    }
}
