<?php

namespace Modules\RealtimeMsg\Traits;

trait OptimizedQueries
{
    /**
     * 使用子查询优化未读数统计
     */
    public function scopeWithUnreadCount($query, $user)
    {
        return $query->addSelect([
            'unread_count' => \DB::table('rtm_conversation_participants')
                ->whereColumn('conversation_id', 'rtm_conversations.id')
                ->where('participantable_type', get_class($user))
                ->where('participantable_id', $user->id)
                ->select('unread_count')
                ->limit(1)
        ]);
    }

    /**
     * 使用 EXISTS 优化参与者检查
     */
    public function scopeForParticipant($query, $user)
    {
        return $query->whereExists(function ($q) use ($user) {
            $q->select(\DB::raw(1))
              ->from('rtm_conversation_participants')
              ->whereColumn('conversation_id', 'rtm_conversations.id')
              ->where('participantable_type', get_class($user))
              ->where('participantable_id', $user->id)
              ->whereNull('left_at');
        });
    }

    /**
     * 批量预加载优化
     */
    public function scopeWithOptimizedRelations($query)
    {
        return $query->with([
            'lastMessage:id,conversation_id,content,type,created_at',
            'participants' => function ($q) {
                $q->select('id', 'conversation_id', 'participantable_type', 'participantable_id', 'display_name')
                  ->whereNull('left_at')
                  ->limit(5);
            }
        ]);
    }
}
