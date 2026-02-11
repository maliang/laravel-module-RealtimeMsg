<?php

namespace Modules\RealtimeMsg\Services;

use Modules\RealtimeMsg\Contracts\Messageable;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Participant;
use Modules\RealtimeMsg\Events\ConversationUpdated;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConversationService
{
    /**
     * Find existing private conversation between two users or create new one
     *
     * @param Messageable $user1
     * @param Messageable $user2
     * @return Conversation
     */
    public function findOrCreatePrivate(Messageable $user1, Messageable $user2): Conversation
    {
        return DB::transaction(function () use ($user1, $user2) {
            $user1Id = $user1->getMessageableId();
            $user2Id = $user2->getMessageableId();

            // Find existing private conversation
            $conversation = Conversation::where('type', 'private')
                ->whereHas('participants', function ($query) use ($user1Id) {
                    $query->where('messageable_id', $user1Id);
                })
                ->whereHas('participants', function ($query) use ($user2Id) {
                    $query->where('messageable_id', $user2Id);
                })
                ->first();

            if ($conversation) {
                return $conversation;
            }

            // Create new private conversation
            $conversation = Conversation::create([
                'type' => 'private',
                'name' => null,
                'avatar' => null,
                'participant_count' => 2,
            ]);

            // Add participants
            $this->addParticipant($conversation, $user1, 'member');
            $this->addParticipant($conversation, $user2, 'member');

            return $conversation;
        });
    }

    /**
     * Create group conversation with owner and initial members
     *
     * @param Messageable $owner
     * @param string $name
     * @param array $members
     * @param string|null $avatar
     * @return Conversation
     */
    public function createGroup(Messageable $owner, string $name, array $members = [], ?string $avatar = null): Conversation
    {
        return DB::transaction(function () use ($owner, $name, $members, $avatar) {
            $conversation = $this->create('group', [$owner, ...$members], [
                'name' => $name,
                'avatar' => $avatar,
            ]);

            // Set owner as admin
            $conversation->participants()
                ->where('messageable_id', $owner->getMessageableId())
                ->update(['role' => 'admin']);

            return $conversation;
        });
    }

    /**
     * Generic create method for conversations
     *
     * @param string $type
     * @param array $participants
     * @param array $attributes
     * @return Conversation
     */
    public function create(string $type, array $participants, array $attributes = []): Conversation
    {
        return DB::transaction(function () use ($type, $participants, $attributes) {
            $conversation = Conversation::create(array_merge([
                'type' => $type,
                'participant_count' => count($participants),
            ], $attributes));

            foreach ($participants as $participant) {
                $this->addParticipant($conversation, $participant, 'member');
            }

            return $conversation;
        });
    }

    /**
     * Add participant to conversation
     *
     * @param Conversation $conversation
     * @param Messageable $participant
     * @param string $role
     * @return Participant
     */
    public function addParticipant(Conversation $conversation, Messageable $participant, string $role = 'member'): Participant
    {
        $participantModel = Participant::create([
            'conversation_id' => $conversation->id,
            'messageable_id' => $participant->getMessageableId(),
            'messageable_type' => $participant->getMessageableType(),
            'role' => $role,
            'unread_count' => 0,
        ]);

        $conversation->increment('participant_count');

        return $participantModel;
    }

    /**
     * Remove participant from conversation
     *
     * @param Conversation $conversation
     * @param Messageable $participant
     * @return bool
     */
    public function removeParticipant(Conversation $conversation, Messageable $participant): bool
    {
        $result = Participant::where('conversation_id', $conversation->id)
            ->where('messageable_id', $participant->getMessageableId())
            ->update(['left_at' => now()]);

        if ($result) {
            $conversation->decrement('participant_count');
        }

        return (bool) $result;
    }

    /**
     * Get user's conversations
     *
     * @param Messageable $user
     * @param string|null $type
     * @param int $limit
     * @return Collection
     */
    public function getUserConversations(Messageable $user, ?string $type = null, int $limit = 20): Collection
    {
        $query = Conversation::whereHas('participants', function ($q) use ($user) {
            $q->where('messageable_id', $user->getMessageableId())
                ->whereNull('left_at');
        });

        if ($type) {
            $query->where('type', $type);
        }

        return $query->orderByDesc('last_message_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Update conversation settings
     *
     * @param Conversation $conversation
     * @param array $settings
     * @return void
     */
    public function updateSettings(Conversation $conversation, array $settings): void
    {
        $conversation->update($settings);
        event(new ConversationUpdated($conversation));
    }

    /**
     * Update participant settings
     *
     * @param Participant $participant
     * @param array $settings
     * @return void
     */
    public function updateParticipantSettings(Participant $participant, array $settings): void
    {
        $participant->update($settings);
    }

    /**
     * Archive conversation
     *
     * @param Conversation $conversation
     * @return void
     */
    public function archive(Conversation $conversation): void
    {
        $conversation->update(['archived_at' => now()]);
        event(new ConversationUpdated($conversation));
    }

    /**
     * Delete conversation
     *
     * @param Conversation $conversation
     * @return void
     */
    public function delete(Conversation $conversation): void
    {
        DB::transaction(function () use ($conversation) {
            $conversation->participants()->delete();
            $conversation->messages()->delete();
            $conversation->delete();
        });
    }
}
