<?php

namespace Modules\RealtimeMsg\Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Participant;
use Modules\Member\Models\Member;
use Laravel\Sanctum\Sanctum;

class ConversationApiTest extends TestCase
{
    use RefreshDatabase;

    private Member $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = Member::factory()->create();
        Sanctum::actingAs($this->user);
    }

    /** @test */
    public function user_can_create_private_conversation()
    {
        $otherUser = Member::factory()->create();

        $response = $this->postJson('/api/rtm/conversations', [
            'type' => 'private',
            'participant_id' => $otherUser->id,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('rtm_conversations', [
            'type' => 'private',
        ]);
    }

    /** @test */
    public function user_can_create_group_conversation()
    {
        $members = Member::factory()->count(3)->create();

        $response = $this->postJson('/api/rtm/conversations', [
            'type' => 'group',
            'name' => '测试群组',
            'participant_ids' => $members->pluck('id')->toArray(),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('rtm_conversations', [
            'type' => 'group',
            'name' => '测试群组',
        ]);
    }

    /** @test */
    public function user_can_get_conversations()
    {
        $otherUsers = Member::factory()->count(3)->create();
        
        foreach ($otherUsers as $other) {
            $conversation = Conversation::factory()->create();
            Participant::factory()->create([
                'conversation_id' => $conversation->id,
                'participantable_type' => Member::class,
                'participantable_id' => $this->user->id,
            ]);
        }

        $response = $this->getJson('/api/rtm/conversations');

        $response->assertStatus(200);
    }

    /** @test */
    public function user_can_add_participant_to_group()
    {
        $conversation = Conversation::factory()->group()->create();
        Participant::factory()->admin()->create([
            'conversation_id' => $conversation->id,
            'participantable_type' => Member::class,
            'participantable_id' => $this->user->id,
        ]);

        $newMember = Member::factory()->create();

        $response = $this->postJson("/api/rtm/conversations/{$conversation->id}/participants", [
            'participant_id' => $newMember->id,
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('rtm_conversation_participants', [
            'conversation_id' => $conversation->id,
            'participantable_id' => $newMember->id,
        ]);
    }

    /** @test */
    public function user_can_leave_conversation()
    {
        $conversation = Conversation::factory()->create();
        $participant = Participant::factory()->create([
            'conversation_id' => $conversation->id,
            'participantable_type' => Member::class,
            'participantable_id' => $this->user->id,
        ]);

        $response = $this->postJson("/api/rtm/conversations/{$conversation->id}/leave");

        $response->assertStatus(200);
        $this->assertNotNull($participant->fresh()->left_at);
    }
}
