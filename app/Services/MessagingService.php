<?php

namespace Modules\RealtimeMsg\Services;

use Modules\RealtimeMsg\Contracts\Messageable;
use Modules\RealtimeMsg\Contracts\ConversationHandler;
use Modules\RealtimeMsg\Contracts\ModerationResult;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Message;
use Modules\RealtimeMsg\Models\Participant;
use Modules\RealtimeMsg\Events\MessageSent;
use Modules\RealtimeMsg\Events\MessageRevoked;
use Modules\RealtimeMsg\Events\MessageRead;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MessagingService
{
    /**
     * Registered conversation handlers
     *
     * @var array<ConversationHandler>
     */
    protected array $handlers = [];

    /**
     * Moderation service instance
     */
    protected ?ModerationService $moderationService = null;

    /**
     * Set moderation service
     */
    public function setModerationService(ModerationService $service): void
    {
        $this->moderationService = $service;
    }

    /**
     * Register a conversation handler
     *
     * @param ConversationHandler $handler
     * @return void
     */
    public function registerHandler(ConversationHandler $handler): void
    {
        $this->handlers[] = $handler;
    }

    /**
     * Send a message to a conversation
     *
     * @param Conversation $conversation
     * @param Messageable $sender
     * @param string $type
     * @param string|null $content
     * @param array $metadata
     * @param int|null $replyToId
     * @param array|null $mentions
     * @return Message
     * @throws \Modules\RealtimeMsg\Exceptions\MessageRejectedException
     */
    public function send(
        Conversation $conversation,
        Messageable $sender,
        string $type,
        ?string $content = null,
        array $metadata = [],
        ?int $replyToId = null,
        ?array $mentions = null
    ): Message {
        // Call beforeMessageSend hooks
        foreach ($this->handlers as $handler) {
            if (method_exists($handler, 'beforeMessageSend')) {
                $handler->beforeMessageSend($conversation, $sender, $type, $content, $metadata);
            }
        }

        // Sync moderation (before sending)
        $moderationResult = null;
        $moderationStatus = 'pending';
        
        if ($this->moderationService && $content) {
            $moderationResult = $this->moderationService->moderateSync(
                $content,
                $type,
                $sender->getMessageableType(),
                [
                    'conversation_id' => $conversation->id,
                    'conversation_type' => $conversation->type,
                ]
            );

            // Handle moderation result
            if ($moderationResult->action === 'reject') {
                throw new \Modules\RealtimeMsg\Exceptions\MessageRejectedException(
                    $moderationResult->reason ?? '消息包含违规内容',
                    $moderationResult->labels
                );
            }

            // Replace content if needed
            if ($moderationResult->action === 'replace' && $moderationResult->filteredContent) {
                $content = $moderationResult->filteredContent;
            }

            // Set moderation status
            $moderationStatus = match ($moderationResult->action) {
                'pass', 'replace' => 'approved',
                'review' => 'review',
                default => 'pending',
            };
        }

        return DB::transaction(function () use (
            $conversation,
            $sender,
            $type,
            $content,
            $metadata,
            $replyToId,
            $mentions,
            $moderationResult,
            $moderationStatus
        ) {
            // Create message
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->getMessageableId(),
                'sender_type' => $sender->getMessageableType(),
                'type' => $type,
                'content' => $content,
                'metadata' => $metadata,
                'reply_to_id' => $replyToId,
                'mentions' => $mentions,
                'moderation_status' => $moderationStatus,
                'moderation_labels' => $moderationResult?->labels,
                'moderated_at' => $moderationResult ? now() : null,
            ]);

            // Update conversation last message fields
            $conversation->update([
                'last_message_id' => $message->id,
                'last_message_at' => $message->created_at,
                'last_sender_id' => $sender->getMessageableId(),
            ]);

            // Increment unread count for other participants
            Participant::where('conversation_id', $conversation->id)
                ->where(function ($q) use ($sender) {
                    $q->where('participantable_type', '!=', $sender->getMessageableType())
                      ->orWhere('participantable_id', '!=', $sender->getMessageableId());
                })
                ->whereNull('left_at')
                ->increment('unread_count');

            // Broadcast event
            event(new MessageSent($message));

            // Call afterMessageSend hooks
            foreach ($this->handlers as $handler) {
                if (method_exists($handler, 'afterMessageSend')) {
                    $handler->afterMessageSend($message);
                }
            }

            // Dispatch async moderation job if enabled
            if ($this->moderationService && $content) {
                $this->dispatchAsyncModeration($message, $content, $type);
            }

            return $message;
        });
    }

    /**
     * Dispatch async moderation job
     */
    protected function dispatchAsyncModeration(Message $message, string $content, string $type): void
    {
        if (!$this->moderationService?->getAsyncModerator()) {
            return;
        }

        // Dispatch to queue for async processing
        dispatch(function () use ($message, $content, $type) {
            $this->moderationService->moderateAsync(
                $message->id,
                $content,
                $type,
                ['conversation_id' => $message->conversation_id]
            );
        })->afterCommit();
    }

    /**
     * Revoke a message
     *
     * @param Message $message
     * @param Messageable $operator
     * @param int $timeout
     * @return bool
     */
    public function revoke(Message $message, Messageable $operator, int $timeout = 120): bool
    {
        // Check timeout (0 = no limit)
        if ($timeout > 0 && $message->created_at->diffInSeconds(now()) > $timeout) {
            return false;
        }

        // Check if operator is sender or admin
        $isSender = $message->sender_type === $operator->getMessageableType() 
            && $message->sender_id === $operator->getMessageableId();
        $isAdmin = Participant::where('conversation_id', $message->conversation_id)
            ->where('participantable_type', $operator->getMessageableType())
            ->where('participantable_id', $operator->getMessageableId())
            ->where('role', 'admin')
            ->exists();

        if (!$isSender && !$isAdmin) {
            return false;
        }

        // Update message
        $message->update([
            'revoked_at' => now(),
            'revoked_by' => $operator->getMessageableId(),
        ]);

        // Broadcast event
        event(new MessageRevoked($message));

        return true;
    }

    /**
     * Mark conversation as read
     *
     * @param Conversation $conversation
     * @param Messageable $reader
     * @param int|null $messageId
     * @return void
     */
    public function markAsRead(Conversation $conversation, Messageable $reader, ?int $messageId = null): void
    {
        Participant::where('conversation_id', $conversation->id)
            ->where('participantable_type', $reader->getMessageableType())
            ->where('participantable_id', $reader->getMessageableId())
            ->update([
                'last_read_message_id' => $messageId,
                'last_read_at' => now(),
                'unread_count' => 0,
            ]);

        event(new MessageRead($conversation->id, 0, $messageId ?? 0));
    }

    /**
     * Mark all conversations as read for a user
     *
     * @param Messageable $reader
     * @return int
     */
    public function markAllAsRead(Messageable $reader): int
    {
        return Participant::where('participantable_type', $reader->getMessageableType())
            ->where('participantable_id', $reader->getMessageableId())
            ->where('unread_count', '>', 0)
            ->update([
                'last_read_at' => now(),
                'unread_count' => 0,
            ]);
    }

    /**
     * Get messages from a conversation with cursor-based pagination
     *
     * @param Conversation $conversation
     * @param int|null $beforeId
     * @param int|null $afterId
     * @param int $limit
     * @return Collection
     */
    public function getMessages(
        Conversation $conversation,
        ?int $beforeId = null,
        ?int $afterId = null,
        int $limit = 20
    ): Collection {
        $query = Message::where('conversation_id', $conversation->id)
            ->whereNull('revoked_at');

        if ($beforeId) {
            $query->where('id', '<', $beforeId);
        }

        if ($afterId) {
            $query->where('id', '>', $afterId);
        }

        return $query->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Search messages
     *
     * @param Messageable $user
     * @param string $keyword
     * @param int|null $conversationId
     * @param int $limit
     * @return Collection
     */
    public function searchMessages(
        Messageable $user,
        string $keyword,
        ?int $conversationId = null,
        int $limit = 20
    ): Collection {
        $query = Message::whereHas('conversation.participants', function ($q) use ($user) {
            $q->where('participantable_type', $user->getMessageableType())
                ->where('participantable_id', $user->getMessageableId())
                ->whereNull('left_at');
        })
            ->whereNull('revoked_at')
            ->where('content', 'like', "%{$keyword}%");

        if ($conversationId) {
            $query->where('conversation_id', $conversationId);
        }

        return $query->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }
}
