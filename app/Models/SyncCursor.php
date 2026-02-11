<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * SyncCursor Model - 同步游标
 * 
 * 记录每个用户每个设备的消息同步位置，支持多端消息漫游
 *
 * @property int $id
 * @property string $user_type
 * @property int $user_id
 * @property string $device_id
 * @property string|null $device_type
 * @property string|null $device_name
 * @property int $last_sync_message_id
 * @property \Illuminate\Support\Carbon|null $last_sync_at
 * @property array|null $conversation_cursors
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $last_active_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class SyncCursor extends Model
{
    protected $table = 'rtm_sync_cursors';

    protected $fillable = [
        'user_type',
        'user_id',
        'device_id',
        'device_type',
        'device_name',
        'last_sync_message_id',
        'last_sync_at',
        'conversation_cursors',
        'is_active',
        'last_active_at',
    ];

    protected $casts = [
        'conversation_cursors' => 'array',
        'is_active' => 'boolean',
        'last_sync_at' => 'datetime',
        'last_active_at' => 'datetime',
        'last_sync_message_id' => 'integer',
    ];

    /**
     * Get the user (polymorphic)
     */
    public function user(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Scope: Filter by user
     */
    public function scopeForUser($query, $user)
    {
        return $query->where('user_type', get_class($user))
                     ->where('user_id', $user->getKey());
    }

    /**
     * Scope: Filter by device
     */
    public function scopeForDevice($query, string $deviceId)
    {
        return $query->where('device_id', $deviceId);
    }

    /**
     * Scope: Only active devices
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get or create cursor for user and device
     */
    public static function getOrCreate($user, string $deviceId, ?string $deviceType = null, ?string $deviceName = null): self
    {
        return static::firstOrCreate(
            [
                'user_type' => get_class($user),
                'user_id' => $user->getKey(),
                'device_id' => $deviceId,
            ],
            [
                'device_type' => $deviceType,
                'device_name' => $deviceName,
                'last_sync_message_id' => 0,
                'is_active' => true,
                'last_active_at' => now(),
            ]
        );
    }

    /**
     * Update global sync cursor
     */
    public function updateGlobalCursor(int $messageId): void
    {
        if ($messageId > $this->last_sync_message_id) {
            $this->update([
                'last_sync_message_id' => $messageId,
                'last_sync_at' => now(),
                'last_active_at' => now(),
            ]);
        }
    }

    /**
     * Update conversation-level cursor
     */
    public function updateConversationCursor(int $conversationId, int $messageId): void
    {
        $cursors = $this->conversation_cursors ?? [];
        $currentCursor = $cursors[$conversationId] ?? 0;
        
        if ($messageId > $currentCursor) {
            $cursors[$conversationId] = $messageId;
            $this->update([
                'conversation_cursors' => $cursors,
                'last_active_at' => now(),
            ]);
        }
    }

    /**
     * Get conversation cursor
     */
    public function getConversationCursor(int $conversationId): int
    {
        $cursors = $this->conversation_cursors ?? [];
        return $cursors[$conversationId] ?? 0;
    }

    /**
     * Mark device as active
     */
    public function markActive(): void
    {
        $this->update([
            'is_active' => true,
            'last_active_at' => now(),
        ]);
    }

    /**
     * Mark device as inactive
     */
    public function markInactive(): void
    {
        $this->update([
            'is_active' => false,
        ]);
    }

    /**
     * Check if device needs full sync (new device or long inactive)
     */
    public function needsFullSync(int $thresholdDays = 30): bool
    {
        if ($this->last_sync_message_id === 0) {
            return true;
        }

        if ($this->last_sync_at === null) {
            return true;
        }

        return $this->last_sync_at->diffInDays(now()) > $thresholdDays;
    }
}
