<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * EncryptedMessage Model - 加密消息元数据
 * 
 * 存储加密消息的附加信息，用于解密
 *
 * @property int $id
 * @property int $message_id
 * @property string $sender_key_id
 * @property int $message_number
 * @property string|null $ephemeral_key
 * @property string $encryption_version
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class EncryptedMessage extends Model
{
    protected $table = 'rtm_encrypted_messages';

    protected $fillable = [
        'message_id',
        'sender_key_id',
        'message_number',
        'ephemeral_key',
        'encryption_version',
    ];

    protected $casts = [
        'message_number' => 'integer',
    ];

    /**
     * 获取关联的消息
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    /**
     * 获取 Base64 编码的临时公钥
     */
    public function getEphemeralKeyBase64(): ?string
    {
        if ($this->ephemeral_key === null) {
            return null;
        }
        return base64_encode($this->ephemeral_key);
    }

    /**
     * 检查是否为初始消息 (包含临时公钥)
     */
    public function isInitialMessage(): bool
    {
        return $this->ephemeral_key !== null;
    }

    /**
     * 作用域: 指定消息
     */
    public function scopeForMessage($query, int $messageId)
    {
        return $query->where('message_id', $messageId);
    }

    /**
     * 获取消息的加密元数据
     */
    public static function getForMessage(int $messageId): ?self
    {
        return static::forMessage($messageId)->first();
    }
}
