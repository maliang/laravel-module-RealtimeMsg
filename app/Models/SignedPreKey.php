<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * SignedPreKey Model - 签名预密钥
 * 
 * X25519 密钥对，由身份密钥签名
 * 定期轮换，用于 X3DH 密钥交换
 *
 * @property int $id
 * @property string $user_type
 * @property int $user_id
 * @property int $key_index
 * @property string $public_key
 * @property string $private_key_encrypted
 * @property string $signature
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class SignedPreKey extends Model
{
    protected $table = 'rtm_signed_pre_keys';

    protected $fillable = [
        'user_type',
        'user_id',
        'key_index',
        'public_key',
        'private_key_encrypted',
        'signature',
        'expires_at',
    ];

    protected $casts = [
        'key_index' => 'integer',
        'expires_at' => 'datetime',
    ];

    /**
     * 隐藏敏感字段
     */
    protected $hidden = [
        'private_key_encrypted',
    ];

    /**
     * 获取所属用户 (多态关联)
     */
    public function user(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'user_type', 'user_id');
    }

    /**
     * 获取 Base64 编码的公钥
     */
    public function getPublicKeyBase64(): string
    {
        return base64_encode($this->public_key);
    }

    /**
     * 获取 Base64 编码的签名
     */
    public function getSignatureBase64(): string
    {
        return base64_encode($this->signature);
    }

    /**
     * 检查是否已过期
     */
    public function isExpired(): bool
    {
        if ($this->expires_at === null) {
            return false;
        }
        return $this->expires_at->isPast();
    }

    /**
     * 作用域: 指定用户的签名预密钥
     */
    public function scopeForUser($query, $userType, $userId)
    {
        return $query->where('user_type', $userType)
                     ->where('user_id', $userId);
    }

    /**
     * 作用域: 未过期的
     */
    public function scopeValid($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')
              ->orWhere('expires_at', '>', now());
        });
    }

    /**
     * 获取用户当前有效的签名预密钥
     */
    public static function getCurrentForUser(string $userType, int $userId): ?self
    {
        return static::forUser($userType, $userId)
            ->valid()
            ->orderByDesc('key_index')
            ->first();
    }
}
