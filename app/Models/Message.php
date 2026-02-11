<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Message Model
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $sender_type
 * @property int $sender_id
 * @property string $type
 * @property string $content
 * @property array $metadata
 * @property int|null $reply_to_id
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property array $mentions
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Message extends Model
{
    use HasFactory;
    protected $table = 'rtm_messages';

    protected $fillable = [
        'conversation_id',
        'sender_type',
        'sender_id',
        'type',
        'content',
        'metadata',
        'reply_to_id',
        'revoked_at',
        'revoked_by',
        'mentions',
    ];

    protected $casts = [
        'metadata' => 'array',
        'mentions' => 'array',
        'revoked_at' => 'datetime',
    ];

    /**
     * Get the conversation this message belongs to
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /**
     * Get the sender of this message (polymorphic)
     */
    public function sender(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Get the message this is replying to
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'reply_to_id');
    }

    /**
     * Scope: Filter messages by type
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Check if message is revoked
     */
    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * Revoke this message
     */
    public function revoke($userId): void
    {
        $this->update([
            'revoked_at' => now(),
            'revoked_by' => $userId,
        ]);
    }

    /**
     * Check if message is text type
     */
    public function isText(): bool
    {
        return $this->type === 'text';
    }

    /**
     * Check if message is image type
     */
    public function isImage(): bool
    {
        return $this->type === 'image';
    }

    /**
     * Check if message is file type
     */
    public function isFile(): bool
    {
        return $this->type === 'file';
    }

    /**
     * 配置 Factory
     */
    protected static function newFactory()
    {
        return \Modules\RealtimeMsg\Database\Factories\MessageFactory::new();
    }
}
