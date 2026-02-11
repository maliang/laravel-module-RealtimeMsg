<?php

namespace Modules\RealtimeMsg\Contracts;

/**
 * Messageable Contract
 *
 * Defines the interface for entities that can participate in messaging.
 * Any model that can send or receive messages should implement this contract.
 */
interface Messageable
{
    /**
     * Get the unique identifier for this messageable entity.
     *
     * @return int
     */
    public function getMessageableId(): int;

    /**
     * Get the type/class name of this messageable entity.
     *
     * Examples: 'User', 'Customer', 'Agent', 'Bot'
     *
     * @return string
     */
    public function getMessageableType(): string;

    /**
     * Get the display name of this messageable entity.
     *
     * @return string
     */
    public function getMessageableName(): string;

    /**
     * Get the avatar URL for this messageable entity.
     *
     * @return string|null
     */
    public function getMessageableAvatar(): ?string;

    /**
     * Get the broadcast identifier for real-time messaging.
     *
     * Used to identify this entity in broadcast channels.
     * Format: typically "{type}.{id}" (e.g., "user.123")
     *
     * @return string
     */
    public function getBroadcastIdentifier(): string;
}
