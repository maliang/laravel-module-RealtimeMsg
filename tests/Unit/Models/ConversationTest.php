<?php

namespace Modules\RealtimeMsg\Tests\Unit\Models;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Message;
use Modules\RealtimeMsg\Models\Participant;
use Modules\Member\Models\Member;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_can_create_conversation()
    {
        $conversation = Conversation::factory()->create();

        $this->assertDatabaseHas('rtm_conversations', [
            'id' => $conversation->id,
            'type' => 'private',
        ]);
    }

    /** @test */
    public function it_has_participants_relationship()
    {
        $conversation = Conversation::factory()->create();
        $member = Member::factory()->create();
        
        Participant::factory()->create([
            'conversation_id' => $conversation->id,
            'participantable_type' => Member::class,
            'participantable_id' => $member->id,
        ]);

        $this->assertCount(1, $conversation->participants);
    }

    /** @test */
    public function it_has_messages_relationship()
    {
        $conversation = Conversation::factory()->create();
        
        Message::factory()->count(3)->create([
            'conversation_id' => $conversation->id,
        ]);

        $this->assertCount(3, $conversation->messages);
    }

    /** @test */
    public function it_can_check_if_private()
    {
        $privateConversation = Conversation::factory()->create(['type' => 'private']);
        $groupConversation = Conversation::factory()->group()->create();

        $this->assertTrue($privateConversation->isPrivate());
        $this->assertFalse($groupConversation->isPrivate());
    }

    /** @test */
    public function it_can_check_if_group()
    {
        $privateConversation = Conversation::factory()->create(['type' => 'private']);
        $groupConversation = Conversation::factory()->group()->create();

        $this->assertFalse($privateConversation->isGroup());
        $this->assertTrue($groupConversation->isGroup());
    }

    /** @test */
    public function it_can_get_participant_by_user()
    {
        $conversation = Conversation::factory()->create();
        $member = Member::factory()->create();
        
        Participant::factory()->create([
            'conversation_id' => $conversation->id,
            'participantable_type' => Member::class,
            'participantable_id' => $member->id,
        ]);

        $participant = $conversation->getParticipant($member);

        $this->assertInstanceOf(Participant::class, $participant);
        $this->assertEquals($member->id, $participant->participantable_id);
    }

    /** @test */
    public function it_can_scope_active_conversations()
    {
        Conversation::factory()->create(['status' => 'active']);
        Conversation::factory()->create(['status' => 'archived']);

        $activeConversations = Conversation::active()->get();

        $this->assertCount(1, $activeConversations);
    }
}
