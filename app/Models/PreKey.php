<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * PreKey Model - 一次性预密钥
 * 
 * X25519 密钥对，用于 X3DH 密钥交换
 * 每个预密钥只能使用一次，使用后标记为已用
 *
 * @property int $id
 * @property string $user_type
 * @property int $user_id
 * @property int $key_index
 * @property string $public_key
 * @property string $private_key_encrypted
 * @property bool $is_used
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PreKey extends Model
{
    protected $table = 'rtm_pre_keys';

    protected $fillable = [
        'user_type',
        'user_id',
        'key_index',
        'public_key',
        'private_key_encrypted',
        'is_used',
    ];

    protected $casts = [
        'key_index' => 'integer',
        'is_used' => 'boolean',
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
     * 标记为已使用
     */
    public function markUsed(): void
    {
        $this->update(['is_used' => true]);
    }

    /**
     * 作用域: 未使用的预密钥
     */
    public function scopeUnused($query)
    {
        return $query->where('is_used', false);
    }

    /**
     * 作用域: 指定用户的预密钥
     */
    public function scopeForUser($query, $userType, $userId)
    {
        return $query->where('user_type', $userType)
                     ->where('user_id', $userId);
    }

    /**
     * 获取用户的下一个可用预密钥
     */
    public static function getNextAvailable(string $userType, int $userId): ?self
    {
        return static::forUser($userType, $userId)
            ->unused()
            ->orderBy('key_index')
            ->first();
    }

    /**
     * 统计用户剩余的未使用预密钥数量
     */
    public static function countAvailable(string $userType, int $userId): int
    {
        return static::forUser($userType, $userId)
            ->unused()
            ->count();
    }
}
