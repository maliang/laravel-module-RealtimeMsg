# RealtimeMsg 实时消息模块

## 模块简介

RealtimeMsg 是一个功能完整的实时消息模块，基于 WebSocket（Laravel Reverb）提供即时通讯能力。支持单聊、群聊、消息撤回、已读回执、在线状态、正在输入提示、端到端加密等高级功能。

**模块类型**: Foundation（基础层）  
**优先级**: 20  
**关键词**: realtime, message, websocket, chat, reverb

## 核心功能

- ✅ 实时消息收发（WebSocket）
- ✅ 单聊和群聊支持
- ✅ 消息类型（文本、图片、文件、语音、视频）
- ✅ 消息撤回（时间限制）
- ✅ 已读回执和未读计数
- ✅ 在线状态管理
- ✅ 正在输入提示
- ✅ 消息引用回复
- ✅ @提及功能
- ✅ 内容审核（敏感词过滤）
- ✅ 端到端加密（可选）
- ✅ 消息同步机制
- ✅ 会话管理

## 安装

### 1. 启用模块

```bash
php artisan module:enable RealtimeMsg
```

### 2. 运行迁移

```bash
php artisan module:migrate RealtimeMsg
```

### 3. 安装 Laravel Reverb

```bash
composer require laravel/reverb
php artisan reverb:install
```

### 4. 配置 Reverb

编辑 `.env` 文件：

```env
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=your_app_id
REVERB_APP_KEY=your_app_key
REVERB_APP_SECRET=your_app_secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http
```

### 5. 启动 Reverb 服务器

```bash
php artisan reverb:start
```

## 配置说明

### 外部模型配置

本模块的用户关联支持配置化，可通过环境变量或配置文件自定义：

**通过环境变量**：

```env
# .env
REALTIMEMSG_USER_MODEL=App\Models\User
```

**通过配置文件**：

```php
// config/realtimemsg.php
'models' => [
    'user' => App\Models\User::class,
],
'fields' => [
    'user' => [
        'name' => 'name',      // 用户名称字段
        'display' => 'name',   // 用户显示名称字段
    ],
],
```

**重要**：用户模型必须实现 `Modules\RealtimeMsg\Contracts\Messageable` 接口才能参与消息功能。

这使得 RealtimeMsg 模块可以独立部署，无需依赖 Member 模块。

### Redis 配置

实时消息模块使用 Redis 存储在线状态和正在输入状态：

```env
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```

### 消息撤回时间限制

在配置文件中设置撤回时间限制（秒）：

```php
'revoke_timeout' => env('RTM_REVOKE_TIMEOUT', 120),  // 2分钟
```

## 使用示例

### 1. 实现 Messageable 接口

```php
use Modules\RealtimeMsg\Contracts\Messageable;

class Member extends Model implements Messageable
{
    public function getMessageableId(): int
    {
        return $this->id;
    }
    
    public function getMessageableType(): string
    {
        return 'member';
    }
    
    public function getMessageableName(): string
    {
        return $this->nickname ?? $this->username;
    }
    
    public function getMessageableAvatar(): ?string
    {
        return $this->avatar;
    }
    
    public function getBroadcastIdentifier(): string
    {
        return "member.{$this->id}";
    }
}
```

### 2. 创建会话

```php
use Modules\RealtimeMsg\Services\ConversationService;

$conversationService = app(ConversationService::class);

// 创建或获取单聊会话
$conversation = $conversationService->findOrCreatePrivate($user1, $user2);

// 创建群聊
$conversation = $conversationService->createGroup(
    owner: $owner,
    name: '项目讨论组',
    members: [$member1, $member2, $member3],
    avatar: 'https://example.com/group-avatar.jpg'
);
```

### 3. 发送消息

```php
use Modules\RealtimeMsg\Services\MessagingService;

$messagingService = app(MessagingService::class);

// 发送文本消息
$message = $messagingService->send(
    conversation: $conversation,
    sender: $user,
    type: 'text',
    content: '你好，这是一条测试消息'
);

// 发送图片消息
$message = $messagingService->send(
    conversation: $conversation,
    sender: $user,
    type: 'image',
    content: null,
    metadata: [
        'url' => 'https://example.com/image.jpg',
        'width' => 1920,
        'height' => 1080,
        'size' => 102400,
    ]
);

// 发送文件消息
$message = $messagingService->send(
    conversation: $conversation,
    sender: $user,
    type: 'file',
    content: null,
    metadata: [
        'url' => 'https://example.com/document.pdf',
        'name' => 'document.pdf',
        'size' => 204800,
        'mime_type' => 'application/pdf',
    ]
);

// 回复消息
$message = $messagingService->send(
    conversation: $conversation,
    sender: $user,
    type: 'text',
    content: '这是回复内容',
    replyToId: $originalMessage->id
);

// @提及用户
$message = $messagingService->send(
    conversation: $conversation,
    sender: $user,
    type: 'text',
    content: '@张三 请查看这个文件',
    mentions: [$user3->getMessageableId()]
);
```

### 4. 获取消息列表

```php
// 获取会话消息（游标分页）
$messages = $messagingService->getMessages(
    conversation: $conversation,
    beforeId: 100,  // 获取 ID 小于 100 的消息
    limit: 20
);

// 获取更新的消息
$messages = $messagingService->getMessages(
    conversation: $conversation,
    afterId: 100,  // 获取 ID 大于 100 的消息
    limit: 20
);
```

### 5. 消息撤回

```php
// 撤回消息（2分钟内）
$success = $messagingService->revoke(
    message: $message,
    operator: $user,
    timeout: 120  // 超时时间（秒），0 表示无限制
);

if (!$success) {
    // 撤回失败（超时或无权限）
}
```

### 6. 标记已读

```php
// 标记会话已读
$messagingService->markAsRead(
    conversation: $conversation,
    reader: $user,
    messageId: $lastMessage->id  // 可选，标记到指定消息
);

// 标记所有会话已读
$count = $messagingService->markAllAsRead($user);
```

### 7. 在线状态管理

```php
use Modules\RealtimeMsg\Services\PresenceService;

$presenceService = app(PresenceService::class);

// 设置用户在线
$presenceService->setOnline($user, [
    'device' => 'web',
    'ip' => request()->ip(),
]);

// 心跳保持在线
$presenceService->heartbeat($user);

// 设置离线
$presenceService->setOffline($user);

// 检查用户是否在线
$isOnline = $presenceService->isOnline($user);

// 批量检查在线状态
$status = $presenceService->getOnlineStatus([$user1, $user2, $user3]);
// 返回: [1 => true, 2 => false, 3 => true]
```

### 8. 正在输入提示

```php
// 设置正在输入
$presenceService->setTyping($conversation->id, $user);

// 清除正在输入
$presenceService->clearTyping($conversation->id, $user);

// 获取正在输入的用户
$typingUsers = $presenceService->getTypingUsers($conversation->id);
```

### 9. 会话管理

```php
// 获取用户的会话列表
$conversations = $conversationService->getUserConversations(
    user: $user,
    type: 'private',  // 可选：private, group
    limit: 20
);

// 添加群成员
$participant = $conversationService->addParticipant(
    conversation: $conversation,
    participant: $newMember,
    role: 'member'  // member, admin
);

// 移除群成员
$conversationService->removeParticipant($conversation, $member);

// 更新会话设置
$conversationService->updateSettings($conversation, [
    'name' => '新的群名称',
    'avatar' => 'https://example.com/new-avatar.jpg',
]);

// 归档会话
$conversationService->archive($conversation);

// 删除会话
$conversationService->delete($conversation);
```

### 10. 消息搜索

```php
// 搜索消息
$messages = $messagingService->searchMessages(
    user: $user,
    keyword: '关键词',
    conversationId: $conversation->id,  // 可选，限定会话
    limit: 20
);
```

## 前端集成

### 1. 安装 Laravel Echo

```bash
npm install --save laravel-echo pusher-js
```

### 2. 配置 Echo

```javascript
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT,
    wssPort: import.meta.env.VITE_REVERB_PORT,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});
```

### 3. 监听消息事件

```javascript
// 监听新消息
Echo.private(`conversation.${conversationId}`)
    .listen('MessageSent', (e) => {
        console.log('新消息:', e.message);
        // 更新 UI
    });

// 监听消息撤回
Echo.private(`conversation.${conversationId}`)
    .listen('MessageRevoked', (e) => {
        console.log('消息已撤回:', e.message);
        // 更新 UI
    });

// 监听已读回执
Echo.private(`conversation.${conversationId}`)
    .listen('MessageRead', (e) => {
        console.log('消息已读:', e);
        // 更新 UI
    });

// 监听正在输入
Echo.private(`conversation.${conversationId}`)
    .listen('TypingStarted', (e) => {
        console.log('正在输入:', e.user);
        // 显示正在输入提示
    });

// 监听用户在线状态
Echo.join(`presence.user.${userId}`)
    .here((users) => {
        console.log('当前在线用户:', users);
    })
    .joining((user) => {
        console.log('用户上线:', user);
    })
    .leaving((user) => {
        console.log('用户下线:', user);
    });
```

### 4. 发送消息

```javascript
// 发送文本消息
axios.post(`/api/conversations/${conversationId}/messages`, {
    type: 'text',
    content: '消息内容',
})
.then(response => {
    console.log('发送成功:', response.data);
});

// 发送正在输入状态
axios.post(`/api/conversations/${conversationId}/typing`);

// 标记已读
axios.post(`/api/conversations/${conversationId}/read`, {
    message_id: lastMessageId,
});
```

## API 路由

### 会话管理

```
GET    /api/conversations                      - 获取会话列表
POST   /api/conversations/private              - 创建单聊
POST   /api/conversations/group                - 创建群聊
GET    /api/conversations/{id}                 - 获取会话详情
PUT    /api/conversations/{id}                 - 更新会话
DELETE /api/conversations/{id}                 - 删除会话
POST   /api/conversations/{id}/archive         - 归档会话

POST   /api/conversations/{id}/participants    - 添加成员
DELETE /api/conversations/{id}/participants/{userId} - 移除成员
```

### 消息管理

```
GET    /api/conversations/{id}/messages        - 获取消息列表
POST   /api/conversations/{id}/messages        - 发送消息
DELETE /api/messages/{id}                      - 撤回消息
POST   /api/conversations/{id}/read            - 标记已读
POST   /api/conversations/read-all             - 标记所有已读

GET    /api/messages/search                    - 搜索消息
```

### 在线状态

```
POST   /api/presence/online                    - 设置在线
POST   /api/presence/offline                   - 设置离线
POST   /api/presence/heartbeat                 - 心跳
GET    /api/presence/status                    - 批量查询在线状态

POST   /api/conversations/{id}/typing          - 正在输入
DELETE /api/conversations/{id}/typing          - 停止输入
GET    /api/conversations/{id}/typing          - 获取正在输入的用户
```

## 数据库表结构

### rtm_conversations 表（会话）

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint | 主键 |
| type | string | 类型（private/group） |
| name | string | 群名称 |
| avatar | string | 群头像 |
| owner_type | string | 所有者类型 |
| owner_id | bigint | 所有者 ID |
| last_message_id | bigint | 最后一条消息 ID |
| last_message_at | timestamp | 最后消息时间 |
| last_message_preview | string | 最后消息预览 |
| participant_count | int | 参与者数量 |
| settings | json | 会话设置 |
| metadata | json | 元数据 |
| status | string | 状态（active/archived） |

### rtm_participants 表（参与者）

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint | 主键 |
| conversation_id | bigint | 会话 ID |
| participantable_type | string | 参与者类型 |
| participantable_id | bigint | 参与者 ID |
| role | string | 角色（member/admin） |
| nickname | string | 群昵称 |
| muted | boolean | 是否免打扰 |
| pinned | boolean | 是否置顶 |
| unread_count | int | 未读数 |
| last_read_message_id | bigint | 最后已读消息 ID |
| last_read_at | timestamp | 最后已读时间 |
| joined_at | timestamp | 加入时间 |
| left_at | timestamp | 离开时间 |

### rtm_messages 表（消息）

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint | 主键 |
| conversation_id | bigint | 会话 ID |
| sender_type | string | 发送者类型 |
| sender_id | bigint | 发送者 ID |
| type | string | 消息类型（text/image/file/voice/video） |
| content | text | 消息内容 |
| metadata | json | 元数据（文件信息等） |
| reply_to_id | bigint | 回复的消息 ID |
| mentions | json | @提及的用户 ID 列表 |
| revoked_at | timestamp | 撤回时间 |
| revoked_by | bigint | 撤回者 ID |

## 高级功能

### 内容审核

模块内置敏感词过滤功能：

```php
use Modules\RealtimeMsg\Services\ModerationService;

$moderationService = app(ModerationService::class);

// 同步审核（发送前）
$result = $moderationService->moderateSync($content, $type, $userType);

if ($result->action === 'reject') {
    throw new Exception('消息包含违规内容');
}

// 异步审核（发送后）
$moderationService->moderateAsync($messageId, $content, $type);
```

### 端到端加密

支持 Signal 协议的端到端加密（可选）：

```php
use Modules\RealtimeMsg\Services\EncryptedMessagingService;

$encryptedService = app(EncryptedMessagingService::class);

// 发送加密消息
$message = $encryptedService->sendEncrypted(
    conversation: $conversation,
    sender: $user,
    recipient: $recipient,
    content: '加密内容'
);
```

### 消息同步

支持多设备消息同步：

```php
use Modules\RealtimeMsg\Services\SyncService;

$syncService = app(SyncService::class);

// 同步消息
$updates = $syncService->sync(
    user: $user,
    lastSyncTime: $lastSyncTime,
    deviceId: $deviceId
);
```

## 依赖模块

- **Member**: 用户系统
- **FileStorage**: 文件上传（图片、文件消息）

## 技术栈

- Laravel Reverb（WebSocket 服务器）
- Laravel Echo（前端 WebSocket 客户端）
- Redis（在线状态、正在输入状态）
- Laravel Events & Broadcasting（实时事件）
