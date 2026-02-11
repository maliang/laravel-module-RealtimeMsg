<?php

namespace Modules\RealtimeMsg\Contracts;

use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Message;

/**
 * ConversationHandler Contract
 *
 * Extension point for customizing conversation behavior based on conversation type.
 * Different modules (CustomerService, SocialChat, etc.) can implement this contract
 * to provide type-specific handling for message lifecycle and participant management.
 */
interface ConversationHandler
{
    /**
     * Get the conversation type this handler manages.
     *
     * Examples: 'support', 'social', 'direct', 'group'
     *
     * @return string
     */
    public function getType(): string;

    /**
     * Hook executed before a message is sent.
     *
     * Use this to validate, transform, or reject messages based on conversation type rules.
     *
     * @param Conversation $conversation The conversation context
     * @param Messageable $sender The entity sending the message
     * @param array $data The message data (content, attachments, etc.)
     * @return bool True to allow the message, false to reject it
     */
    public function beforeMessageSend(Conversation $conversation, Messageable $sender, array $data): bool;

    /**
     * Hook executed after a message is successfully sent.
     *
     * Use this for side effects like notifications, analytics, or triggering workflows.
     *
     * @param Conversation $conversation The conversation context
     * @param Message $message The created message
     * @return void
     */
    public function afterMessageSend(Conversation $conversation, Message $message): void;

    /**
     * Hook executed before a participant joins the conversation.
     *
     * Use this to validate participant eligibility or apply type-specific rules.
     *
     * @param Conversation $conversation The conversation context
     * @param Messageable $participant The entity joining the conversation
     * @return bool True to allow the join, false to reject it
     */
    public function beforeParticipantJoin(Conversation $conversation, Messageable $participant): bool;

    /**
     * Hook executed after a participant leaves the conversation.
     *
     * Use this for cleanup, notifications, or state management.
     *
     * @param Conversation $conversation The conversation context
     * @param Messageable $participant The entity leaving the conversation
     * @return void
     */
    public function afterParticipantLeave(Conversation $conversation, Messageable $participant): void;
}
