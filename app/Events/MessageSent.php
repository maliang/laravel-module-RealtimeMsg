<?php

namespace Modules\RealtimeMsg\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\RealtimeMsg\Models\Message;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public Message $message;

    /**
     * Create a new event instance.
     */
    public function __construct(Message $message)
    {
        $this->message = $message;
    }

    /**
     * Get the channels the event should broadcast on.
     */
    public function broadcastOn(): array
    {
        return [
            new PresenceChannel('conversation.' . $this->message->conversation_id),
        ];
    }

    /**
     * Get the data to broadcast.
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'conversation_id' => $this->message->conversation_id,
            'sender' => [
                'type' => $this->message->sender_type,
                'id' => $this->message->sender_id,
                'name' => $this->message->sender->name ?? null,
                'avatar' => $this->message->sender->avatar ?? null,
            ],
            'type' => $this->message->type,
            'content' => $this->message->content,
            'metadata' => $this->message->metadata,
            'reply_to_id' => $this->message->reply_to_id,
            'mentions' => $this->message->mentions,
            'created_at' => $this->message->created_at,
        ];
    }

    /**
     * Get the name of the event to broadcast as.
     */
    public function broadcastAs(): string
    {
        return 'message.sent';
    }
}
