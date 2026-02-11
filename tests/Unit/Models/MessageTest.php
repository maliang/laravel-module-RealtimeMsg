<?php

namespace Modules\RealtimeMsg\Tests\Unit\Models;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\RealtimeMsg\Models\Message;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\Member\Models\Member;

class MessageTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_can_create_message()
    {
        $message = Message::factory()->create();

        $this->assertDatabaseHas('rtm_messages', [
            'id' => $message->id,
            'type' => 'text',
        ]);
    }

    /** @test */
    public function it_belongs_to_conversation()
    {
        $conversation = Conversation::factory()->create();
        $message = Message::factory()->create([
            'conversation_id' => $conversation->id,
        ]);

        $this->assertInstanceOf(Conversation::class, $message->conversation);
        $this->assertEquals($conversation->id, $message->conversation->id);
    }

    /** @test */
    public function it_has_polymorphic_sender()
    {
        $member = Member::factory()->create();
        $message = Message::factory()->create([
            'sender_type' => Member::class,
            'sender_id' => $member->id,
        ]);

        $this->assertInstanceOf(Member::class, $message->sender);
        $this->assertEquals($member->id, $message->sender->id);
    }

    /** @test */
    public function it_can_check_if_revoked()
    {
        $message = Message::factory()->create();
        $revokedMessage = Message::factory()->revoked()->create();

        $this->assertFalse($message->isRevoked());
        $this->assertTrue($revokedMessage->isRevoked());
    }

    /** @test */
    public function it_can_revoke_message()
    {
        $message = Message::factory()->create();
        $userId = 1;

        $message->revoke($userId);

        $this->assertNotNull($message->revoked_at);
        $this->assertEquals($userId, $message->revoked_by);
    }

    /** @test */
    public function it_can_check_message_types()
    {
        $textMessage = Message::factory()->create(['type' => 'text']);
        $imageMessage = Message::factory()->image()->create();
        $fileMessage = Message::factory()->file()->create();

        $this->assertTrue($textMessage->isText());
        $this->assertFalse($textMessage->isImage());
        $this->assertFalse($textMessage->isFile());

        $this->assertTrue($imageMessage->isImage());
        $this->assertFalse($imageMessage->isText());

        $this->assertTrue($fileMessage->isFile());
        $this->assertFalse($fileMessage->isText());
    }

    /** @test */
    public function it_can_reply_to_another_message()
    {
        $originalMessage = Message::factory()->create();
        $replyMessage = Message::factory()->create([
            'reply_to_id' => $originalMessage->id,
        ]);

        $this->assertInstanceOf(Message::class, $replyMessage->replyTo);
        $this->assertEquals($originalMessage->id, $replyMessage->replyTo->id);
    }
}
