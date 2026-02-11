<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Conversation Model
 *
 * @property int $id
 * @property string $type
 * @property string|null $name
 * @property string|null $avatar
 * @property string $owner_type
 * @property int $owner_id
 * @property int|null $last_message_id
 * @property \Illuminate\Support\Carbon|null $last_message_at
 * @property string|null $last_message_preview
 * @property int $participant_count
 * @property array $settings
 * @property array $metadata
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 */
class Conversation extends Model
{
    use SoftDeletes, HasFactory;

    protected $table = 'rtm_conversations';

    protected $fillable = [
        'type',
        'name',
        'avatar',
        'owner_type',
        'owner_id',
        'last_message_id',
        'last_message_at',
        'last_message_preview',
        'participant_count',
        'settings',
        'metadata',
        'status',
    ];

    protected $casts = [
        'settings' => 'array',
        'metadata' => 'array',
        'last_message_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get all participants in this conversation
     */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class, 'conversation_id');
    }

    /**
     * Get all messages in this conversation
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    /**
     * Get the last message of this conversation
     */
    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_message_id');
    }

    /**
     * Get the owner of this conversation (polymorphic)
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Scope: Get only active conversations
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope: Filter conversations by type
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Check if conversation is private (1-on-1)
     */
    public function isPrivate(): bool
    {
        return $this->type === 'private';
    }

    /**
     * Check if conversation is a group
     */
    public function isGroup(): bool
    {
        return $this->type === 'group';
    }

    /**
     * Get a specific participant by user
     */
    public function getParticipant($user)
    {
        return $this->participants()
            ->where('participantable_type', get_class($user))
            ->where('participantable_id', $user->id)
            ->first();
    }

    /**
     * 配置 Factory
     */
    protected static function newFactory()
    {
        return \Modules\RealtimeMsg\Database\Factories\ConversationFactory::new();
    }
}
