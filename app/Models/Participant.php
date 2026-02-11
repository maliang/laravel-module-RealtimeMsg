<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Participant Model
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $participantable_type
 * @property int $participantable_id
 * @property string $role
 * @property string|null $display_name
 * @property int $unread_count
 * @property \Illuminate\Support\Carbon|null $last_read_at
 * @property \Illuminate\Support\Carbon|null $joined_at
 * @property \Illuminate\Support\Carbon|null $left_at
 * @property \Illuminate\Support\Carbon|null $muted_until
 * @property array $settings
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Participant extends Model
{
    use HasFactory;
    protected $table = 'rtm_conversation_participants';

    protected $fillable = [
        'conversation_id',
        'participantable_type',
        'participantable_id',
        'role',
        'display_name',
        'last_read_message_id',
        'last_read_at',
        'unread_count',
        'settings',
        'joined_at',
        'left_at',
    ];

    protected $casts = [
        'settings' => 'array',
        'last_read_at' => 'datetime',
        'joined_at' => 'datetime',
        'left_at' => 'datetime',
    ];

    /**
     * Get the conversation this participant belongs to
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * Get the participantable model (polymorphic)
     */
    public function participantable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the last read message
     */
    public function lastReadMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_read_message_id');
    }

    /**
     * Scope: Get only active participants (not left)
     */
    public function scopeActive($query)
    {
        return $query->whereNull('left_at');
    }

    /**
     * Check if participant is an admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Check if participant is a regular member
     */
    public function isMember(): bool
    {
        return $this->role === 'member';
    }

    /**
     * Mark a message as read by this participant
     */
    public function markAsRead($messageId): void
    {
        $this->update([
            'last_read_message_id' => $messageId,
            'last_read_at' => now(),
            'unread_count' => 0,
        ]);
    }

    /**
     * Check if participant has left the conversation
     */
    public function hasLeft(): bool
    {
        return $this->left_at !== null;
    }

    /**
     * 配置 Factory
     */
    protected static function newFactory()
    {
        return \Modules\RealtimeMsg\Database\Factories\ParticipantFactory::new();
    }
}
