<?php

namespace Modules\RealtimeMsg\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\Member\Models\Member;

class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    public function definition(): array
    {
        return [
            'type' => 'private',
            'name' => null,
            'avatar' => null,
            'owner_type' => Member::class,
            'owner_id' => Member::factory(),
            'last_message_id' => null,
            'last_message_at' => null,
            'last_message_preview' => null,
            'participant_count' => 2,
            'settings' => [],
            'metadata' => [],
            'status' => 'active',
        ];
    }

    public function group(): static
    {
        return $this->state(fn () => [
            'type' => 'group',
            'name' => $this->faker->words(3, true),
            'avatar' => $this->faker->imageUrl(200, 200),
            'participant_count' => $this->faker->numberBetween(3, 10),
        ]);
    }

    public function withLastMessage(): static
    {
        return $this->state(fn () => [
            'last_message_at' => $this->faker->dateTimeBetween('-1 week', 'now'),
            'last_message_preview' => $this->faker->sentence(),
        ]);
    }
}
