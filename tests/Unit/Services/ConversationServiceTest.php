<?php

namespace Modules\RealtimeMsg\Tests\Unit\Services;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\RealtimeMsg\Services\ConversationService;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Participant;
use Modules\Member\Models\Member;

class ConversationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ConversationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ConversationService::class);
    }

    /** @test */
    public function it_can_create_private_conversation()
    {
        $user1 = Member::factory()->create();
        $user2 = Member::factory()->create();

        $conversation = $this->service->findOrCreatePrivate($user1, $user2);

        $this->assertInstanceOf(Conversation::class, $conversation);
        $this->assertEquals('private', $conversation->type);
        $this->assertEquals(2, $conversation->participant_count);
    }

    /** @test */
    public function it_returns_existing_private_conversation()
    {
        $user1 = Member::factory()->create();
        $user2 = Member::factory()->create();

        $conversation1 = $this->service->findOrCreatePrivate($user1, $user2);
        $conversation2 = $this->service->findOrCreatePrivate($user1, $user2);

        $this->assertEquals($conversation1->id, $conversation2->id);
    }

    /** @test */
    public function it_can_create_group_conversation()
    {
        $owner = Member::factory()->create();
        $members = Member::factory()->count(3)->create();

        $conversation = $this->service->createGroup(
            $owner,
            '测试群组',
            $members->toArray()
        );

        $this->assertEquals('group', $conversation->type);
        $this->assertEquals('测试群组', $conversation->name);
        $this->assertEquals(4, $conversation->participant_count);
    }

    /** @test */
    public function it_can_add_participant_to_conversation()
    {
        $owner = Member::factory()->create();
        $conversation = $this->service->createGroup($owner, '测试群组');
        $newMember = Member::factory()->create();

        $participant = $this->service->addParticipant($conversation, $newMember);

        $this->assertInstanceOf(Participant::class, $participant);
        $this->assertEquals(2, $conversation->fresh()->participant_count);
    }

    /** @test */
    public function it_can_remove_participant_from_conversation()
    {
        $owner = Member::factory()->create();
        $member = Member::factory()->create();
        $conversation = $this->service->createGroup(
            $owner,
            '测试群组',
            [$member]
        );

        $this->service->removeParticipant($conversation, $member);

        $this->assertEquals(1, $conversation->fresh()->participant_count);
    }

    /** @test */
    public function it_can_get_user_conversations()
    {
        $user = Member::factory()->create();
        $otherUsers = Member::factory()->count(3)->create();

        foreach ($otherUsers as $other) {
            $this->service->findOrCreatePrivate($user, $other);
        }

        $conversations = $this->service->getUserConversations($user);

        $this->assertCount(3, $conversations);
    }

    /** @test */
    public function it_can_archive_conversation()
    {
        $user1 = Member::factory()->create();
        $user2 = Member::factory()->create();
        $conversation = $this->service->findOrCreatePrivate($user1, $user2);

        $this->service->archive($conversation);

        $this->assertNotNull($conversation->fresh()->archived_at);
    }

    /** @test */
    public function it_can_delete_conversation()
    {
        $user1 = Member::factory()->create();
        $user2 = Member::factory()->create();
        $conversation = $this->service->findOrCreatePrivate($user1, $user2);
        $conversationId = $conversation->id;

        $this->service->delete($conversation);

        $this->assertSoftDeleted('rtm_conversations', ['id' => $conversationId]);
    }
}
