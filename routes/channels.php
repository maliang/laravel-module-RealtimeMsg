<?php

use Illuminate\Support\Facades\Broadcast;
use Modules\RealtimeMsg\Models\Conversation;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are used
| to determine if an authenticated user can listen to the channel.
|
*/

// 用户私有频道
Broadcast::channel('user.{userId}', function ($user, $userId) {
    // 验证用户身份
    if (method_exists($user, 'getMessageableId')) {
        return $user->getMessageableId() === (int) $userId;
    }
    return (int) $user->id === (int) $userId;
});

// 会话 Presence 频道
Broadcast::channel('conversation.{conversationId}', function ($user, $conversationId) {
    $conversation = Conversation::find($conversationId);
    
    if (!$conversation) {
        return false;
    }

    // 检查用户是否是会话参与者
    $userType = get_class($user);
    $userId = method_exists($user, 'getMessageableId') ? $user->getMessageableId() : $user->id;

    $participant = $conversation->participants()
        ->where('participantable_type', $userType)
        ->where('participantable_id', $userId)
        ->whereNull('left_at')
        ->first();

    if (!$participant) {
        return false;
    }

    // 返回用户信息用于 Presence
    if (method_exists($user, 'getMessageableName')) {
        return [
            'id' => $user->getMessageableId(),
            'type' => $user->getMessageableType(),
            'name' => $user->getMessageableName(),
            'avatar' => $user->getMessageableAvatar(),
        ];
    }

    return [
        'id' => $user->id,
        'type' => $userType,
        'name' => $user->name ?? $user->nickname ?? 'User',
        'avatar' => $user->avatar ?? null,
    ];
});
