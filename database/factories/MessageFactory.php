<?php

namespace Modules\RealtimeMsg\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\RealtimeMsg\Models\Message;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\Member\Models\Member;

class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_type' => Member::class,
            'sender_id' => Member::factory(),
            'type' => 'text',
            'content' => $this->faker->sentence(),
            'metadata' => [],
            'reply_to_id' => null,
            'revoked_at' => null,
            'revoked_by' => null,
            'mentions' => [],
            'created_at' => $this->faker->dateTimeBetween('-1 month', 'now'),
        ];
    }

    public function image(): static
    {
        return $this->state(fn () => [
            'type' => 'image',
            'content' => null,
            'metadata' => [
                'url' => $this->faker->imageUrl(),
                'width' => 800,
                'height' => 600,
                'size' => $this->faker->numberBetween(100000, 5000000),
            ],
        ]);
    }

    public function file(): static
    {
        return $this->state(fn () => [
            'type' => 'file',
            'content' => null,
            'metadata' => [
                'url' => $this->faker->url(),
                'name' => $this->faker->word() . '.pdf',
                'size' => $this->faker->numberBetween(1000, 10000000),
                'mime_type' => 'application/pdf',
            ],
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn () => [
            'revoked_at' => now(),
            'revoked_by' => Member::factory(),
        ]);
    }
}
