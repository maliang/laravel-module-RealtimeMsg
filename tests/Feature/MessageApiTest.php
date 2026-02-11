<?php

namespace Modules\RealtimeMsg\Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Message;
use Modules\RealtimeMsg\Models\Participant;
use Modules\Member\Models\Member;
use Laravel\Sanctum\Sanctum;

class MessageApiTest extends TestCase
{
    use RefreshDatabase;

    private Member $user;
    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->user = Member::factory()->create();
        $otherUser = Member::factory()->create();
        
        $this->conversation = Conversation::factory()->create([
            'type' => 'private',
            'participant_count' => 2,
        ]);
        
        Participant::factory()->create([
            'conversation_id' => $this->conversation->id,
            'participantable_type' => Member::class,
            'participantable_id' => $this->user->id,
            'joined_at' => now(),
        ]);
        
        Participant::factory()->create([
            'conversation_id' => $this->conversation->id,
            'participantable_type' => Member::class,
            'participantable_id' => $otherUser->id,
            'joined_at' => now(),
        ]);
        
        Sanctum::actingAs($this->user);
    }

    /** @test */
    public function user_can_send_message()
    {
        $response = $this->postJson("/api/rtm/conversations/{$this->conversation->id}/messages", [
            'content' => 'Hello, World!',
            'type' => 'text',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('rtm_messages', [
            'conversation_id' => $this->conversation->id,
            'content' => 'Hello, World!',
        ]);
    }

    /** @test */
    public function user_can_get_messages()
    {
        Message::factory()->count(10)->create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => Member::class,
            'sender_id' => $this->user->id,
        ]);

        $response = $this->getJson("/api/rtm/conversations/{$this->conversation->id}/messages");

        $response->assertStatus(200);
    }

    /** @test */
    public function user_can_revoke_own_message()
    {
        $message = Message::factory()->create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => Member::class,
            'sender_id' => $this->user->id,
        ]);

        $response = $this->postJson("/api/rtm/conversations/{$this->conversation->id}/messages/{$message->id}/revoke");

        $response->assertStatus(200);
        $this->assertNotNull($message->fresh()->revoked_at);
    }

    /** @test */
    public function user_cannot_revoke_others_message()
    {
        $otherUser = Member::factory()->create();
        $message = Message::factory()->create([
            'conversation_id' => $this->conversation->id,
            'sender_type' => Member::class,
            'sender_id' => $otherUser->id,
        ]);

        $response = $this->postJson("/api/rtm/conversations/{$this->conversation->id}/messages/{$message->id}/revoke");

        $response->assertStatus(403);
    }

    /** @test */
    public function non_participant_cannot_send_message()
    {
        $stranger = Member::factory()->create();
        Sanctum::actingAs($stranger);

        $response = $this->postJson("/api/rtm/conversations/{$this->conversation->id}/messages", [
            'content' => 'Hello!',
            'type' => 'text',
        ]);

        $response->assertStatus(403);
    }
}
