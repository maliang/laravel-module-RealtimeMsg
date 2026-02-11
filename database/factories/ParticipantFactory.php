<?php

namespace Modules\RealtimeMsg\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\RealtimeMsg\Models\Participant;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\Member\Models\Member;

class ParticipantFactory extends Factory
{
    protected $model = Participant::class;

    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'participantable_type' => Member::class,
            'participantable_id' => Member::factory(),
            'role' => 'member',
            'display_name' => null,
            'unread_count' => 0,
            'last_read_at' => null,
            'joined_at' => now(),
            'left_at' => null,
            'muted_until' => null,
            'settings' => [],
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role' => 'admin',
        ]);
    }

    public function muted(): static
    {
        return $this->state(fn () => [
            'muted_until' => now()->addDays(7),
        ]);
    }

    public function left(): static
    {
        return $this->state(fn () => [
            'left_at' => now(),
        ]);
    }
}
