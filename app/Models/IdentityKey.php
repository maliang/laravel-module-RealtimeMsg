<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * IdentityKey Model - 用户身份密钥
 * 
 * Ed25519 密钥对，用于身份验证和签名预密钥
 *
 * @property int $id
 * @property string $user_type
 * @property int $user_id
 * @property string $public_key
 * @property string $private_key_encrypted
 * @property string $key_id
 * @property \Illuminate\Support\Carbon $registered_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class IdentityKey extends Model
{
    protected $table = 'rtm_identity_keys';

    protected $fillable = [
        'user_type',
        'user_id',
        'public_key',
        'private_key_encrypted',
        'key_id',
        'registered_at',
    ];

    protected $casts = [
        'registered_at' => 'datetime',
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
     * 验证签名
     * 
     * @param string $data 原始数据
     * @param string $signature 签名
     * @return bool
     */
    public function verifySignature(string $data, string $signature): bool
    {
        return sodium_crypto_sign_verify_detached(
            $signature,
            $data,
            $this->public_key
        );
    }

    /**
     * 根据用户查找身份密钥
     */
    public function scopeForUser($query, $userType, $userId)
    {
        return $query->where('user_type', $userType)
                     ->where('user_id', $userId);
    }

    /**
     * 根据 key_id 查找
     */
    public function scopeByKeyId($query, string $keyId)
    {
        return $query->where('key_id', $keyId);
    }
}
