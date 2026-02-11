<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Create rtm_conversations table
        Schema::create('rtm_conversations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('type', 32)->default('private')->comment('Types: private, group, customer_service, system');
            $table->string('name', 128)->nullable();
            $table->string('avatar', 255)->nullable();
            $table->string('owner_type', 128)->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_message_preview', 255)->nullable();
            $table->unsignedInteger('participant_count')->default(0);
            $table->json('settings')->nullable();
            $table->json('metadata')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('type');
            $table->index(['owner_type', 'owner_id']);
            $table->index('last_message_at');
            $table->index('status');
        });

        // Create rtm_conversation_participants table
        Schema::create('rtm_conversation_participants', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('conversation_id');
            $table->string('participantable_type', 128);
            $table->unsignedBigInteger('participantable_id');
            $table->string('role', 16)->default('member');
            $table->string('display_name', 64)->nullable();
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->timestamp('last_read_at')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->json('settings')->nullable();
            $table->timestamp('joined_at');
            $table->timestamp('left_at')->nullable();
            $table->timestamps();

            // Foreign key
            $table->foreign('conversation_id')
                ->references('id')
                ->on('rtm_conversations')
                ->onDelete('cascade');

            // Unique constraint
            $table->unique(['conversation_id', 'participantable_type', 'participantable_id']);

            // Indexes
            $table->index(['participantable_type', 'participantable_id']);
            $table->index('unread_count');
        });

        // Create rtm_messages table
        Schema::create('rtm_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('conversation_id');
            $table->string('sender_type', 128);
            $table->unsignedBigInteger('sender_id');
            $table->string('type', 32)->default('text')->comment('Types: text, image, file, audio, video, location, card, system, revoked');
            $table->text('content')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('reply_to_id')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->json('mentions')->nullable();
            $table->timestamps();

            // Foreign key
            $table->foreign('conversation_id')
                ->references('id')
                ->on('rtm_conversations')
                ->onDelete('cascade');

            // Indexes
            $table->index(['conversation_id', 'created_at']);
            $table->index(['sender_type', 'sender_id']);
            $table->index('type');
            $table->index('reply_to_id');
        });

        // Create rtm_message_statuses table
        Schema::create('rtm_message_statuses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('participant_id');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();

            // Foreign keys
            $table->foreign('message_id')
                ->references('id')
                ->on('rtm_messages')
                ->onDelete('cascade');

            $table->foreign('participant_id')
                ->references('id')
                ->on('rtm_conversation_participants')
                ->onDelete('cascade');

            // Unique constraint
            $table->unique(['message_id', 'participant_id']);

            // Index
            $table->index('participant_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rtm_message_statuses');
        Schema::dropIfExists('rtm_messages');
        Schema::dropIfExists('rtm_conversation_participants');
        Schema::dropIfExists('rtm_conversations');
    }
};
