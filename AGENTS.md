# RealtimeMsg 模块 - AI 代理开发指南

## 模块概述

**模块名称**: RealtimeMsg  
**模块别名**: realtimemsg  
**模块类型**: Foundation（基础层）  
**优先级**: 20  
**描述**: 实时消息模块，提供 WebSocket 通信、会话管理、消息收发等基础能力

### 核心职责

1. **实时通信**: 基于 WebSocket（Laravel Reverb）的实时消息推送
2. **会话管理**: 单聊、群聊会话的创建和管理
3. **消息收发**: 多种消息类型（文本、图片、文件、语音、视频）
4. **状态管理**: 在线状态、正在输入状态
5. **消息功能**: 撤回、已读回执、引用回复、@提及
6. **内容审核**: 敏感词过滤和内容审核
7. **端到端加密**: 可选的消息加密功能
8. **消息同步**: 多设备消息同步机制

### 设计原则

- **实时优先**: 所有消息操作通过 WebSocket 实时推送
- **多态设计**: 通过 `Messageable` 接口支持任意实体参与消息
- **事件驱动**: 使用 Laravel Events 解耦业务逻辑
- **性能优化**: Redis 缓存在线状态，游标分页加载消息
- **扩展性**: 支持自定义消息类型和会话处理器

## 目录结构

```
RealtimeMsg/
├── app/
│   ├── Channels/                            # 广播频道（未使用）
│   ├── Console/
│   │   └── Commands/
│   │       ├── Install.php                  # 安装命令
│   │       ├── Uninstall.php                # 卸载命令
│   │       └── OptimizeCommand.php          # 优化命令
│   ├── Contracts/
│   │   ├── Messageable.php                  # 可消息接口
│   │   ├── ConversationHandler.php          # 会话处理器接口
│   │   ├── ContentModerator.php             # 内容审核接口
│   │   └── ModerationResult.php             # 审核结果接口
│   ├── Events/
│   │   ├── MessageSent.php                  # 消息发送事件
│   │   ├── MessageRevoked.php               # 消息撤回事件
│   │   ├── MessageRead.php                  # 消息已读事件
│   │   ├── TypingStarted.php                # 开始输入事件
│   │   └── ConversationUpdated.php          # 会话更新事件
│   ├── Exceptions/
│   │   └── MessageRejectedException.php     # 消息拒绝异常
│   ├── Http/
│   │   └── Controllers/
│   │       ├── ConversationController.php   # 会话控制器
│   │       ├── MessageController.php        # 消息控制器
│   │       ├── PresenceController.php       # 在线状态控制器
│   │       ├── SyncController.php           # 同步控制器
│   │       ├── EncryptionController.php     # 加密控制器
│   │       └── Admin/
│   │           └── SensitiveWordController.php  # 敏感词管理
│   ├── Models/
│   │   ├── Conversation.php                 # 会话模型
│   │   ├── Participant.php                  # 参与者模型
│   │   ├── Message.php                      # 消息模型
│   │   ├── SensitiveWord.php                # 敏感词模型
│   │   ├── SyncCursor.php                   # 同步游标模型
│   │   ├── IdentityKey.php                  # 身份密钥（加密）
│   │   ├── PreKey.php                       # 预共享密钥（加密）
│   │   ├── SignedPreKey.php                 # 签名预共享密钥（加密）
│   │   ├── SessionKey.php                   # 会话密钥（加密）
│   │   └── EncryptedMessage.php             # 加密消息（加密）
│   ├── Moderators/
│   │   └── KeywordModerator.php             # 关键词审核器
│   ├── Providers/
│   │   ├── RealtimeMsgServiceProvider.php   # 服务提供者
│   │   ├── EventServiceProvider.php         # 事件服务提供者
│   │   └── RouteServiceProvider.php         # 路由服务提供者
│   ├── Services/
│   │   ├── ConversationService.php          # 会话服务
│   │   ├── MessagingService.php             # 消息服务
│   │   ├── PresenceService.php              # 在线状态服务
│   │   ├── ModerationService.php            # 审核服务
│   │   ├── SyncService.php                  # 同步服务
│   │   ├── CacheService.php                 # 缓存服务
│   │   ├── EncryptedMessagingService.php    # 加密消息服务
│   │   └── Crypto/                          # 加密相关服务
│   │       ├── EncryptionService.php
│   │       ├── KeyStorageService.php
│   │       ├── KeyGeneratorService.php
│   │       ├── X3DHService.php
│   │       └── DoubleRatchetService.php
│   └── Traits/
│       └── OptimizedQueries.php             # 查询优化 Trait
├── config/
│   └── realtimemsg.php                      # 配置文件
├── database/
│   └── migrations/                          # 数据库迁移
├── routes/
│   ├── api.php                              # API 路由
│   └── channels.php                         # 广播频道路由
└── module.json                              # 模块配置
```

## 数据模型

### Conversation（会话模型）

**表名**: `rtm_conversations`

**字段说明**:

| 字段 | 类型 | 索引 | 说明 |
|------|------|------|------|
| id | bigint | PK | 主键 |
| type | string(32) | INDEX | 类型（private/group） |
| name | string(100) | - | 群名称（单聊为 null） |
| avatar | string(500) | - | 群头像 |
| owner_type | string(100) | - | 所有者类型（多态） |
| owner_id | bigint | INDEX | 所有者 ID |
| last_message_id | bigint | INDEX | 最后一条消息 ID |
| last_message_at | timestamp | INDEX | 最后消息时间 |
| last_message_preview | string(255) | - | 最后消息预览 |
| participant_count | int | - | 参与者数量 |
| settings | json | - | 会话设置 |
| metadata | json | - | 元数据 |
| status | string(32) | INDEX | 状态（active/archived） |
| deleted_at | timestamp | - | 软删除时间 |

**关联关系**:

- `hasMany(Participant::class)` - 参与者列表
- `hasMany(Message::class)` - 消息列表
- `belongsTo(Message::class, 'last_message_id')` - 最后一条消息
- `morphTo('owner')` - 所有者（多态）

**方法**:

- `isPrivate()` - 是否单聊
- `isGroup()` - 是否群聊
- `getParticipant($user)` - 获取指定参与者
- `scopeActive()` - 查询活跃会话
- `scopeOfType(string $type)` - 按类型查询

### Participant（参与者模型）

**表名**: `rtm_participants`

**字段说明**:

| 字段 | 类型 | 索引 | 说明 |
|------|------|------|------|
| id | bigint | PK | 主键 |
| conversation_id | bigint | INDEX | 会话 ID |
| participantable_type | string(100) | - | 参与者类型（多态） |
| participantable_id | bigint | INDEX | 参与者 ID |
| role | string(32) | - | 角色（member/admin） |
| nickname | string(100) | - | 群昵称 |
| muted | boolean | - | 是否免打扰 |
| pinned | boolean | - | 是否置顶 |
| unread_count | int | INDEX | 未读数 |
| last_read_message_id | bigint | - | 最后已读消息 ID |
| last_read_at | timestamp | - | 最后已读时间 |
| joined_at | timestamp | - | 加入时间 |
| left_at | timestamp | INDEX | 离开时间 |

**关联关系**:

- `belongsTo(Conversation::class)` - 所属会话
- `morphTo('participantable')` - 参与者（多态）

**索引**:

- `UNIQUE(conversation_id, participantable_type, participantable_id)` - 唯一参与者

### Message（消息模型）

**表名**: `rtm_messages`

**字段说明**:

| 字段 | 类型 | 索引 | 说明 |
|------|------|------|------|
| id | bigint | PK | 主键 |
| conversation_id | bigint | INDEX | 会话 ID |
| sender_type | string(100) | - | 发送者类型（多态） |
| sender_id | bigint | INDEX | 发送者 ID |
| type | string(32) | INDEX | 消息类型（text/image/file/voice/video） |
| content | text | - | 消息内容 |
| metadata | json | - | 元数据（文件信息等） |
| reply_to_id | bigint | INDEX | 回复的消息 ID |
| mentions | json | - | @提及的用户 ID 列表 |
| revoked_at | timestamp | INDEX | 撤回时间 |
| revoked_by | bigint | - | 撤回者 ID |
| moderation_status | string(32) | INDEX | 审核状态（pending/approved/rejected/review） |
| moderation_labels | json | - | 审核标签 |
| moderated_at | timestamp | - | 审核时间 |

**关联关系**:

- `belongsTo(Conversation::class)` - 所属会话
- `morphTo('sender')` - 发送者（多态）
- `belongsTo(Message::class, 'reply_to_id')` - 回复的消息

**方法**:

- `isRevoked()` - 是否已撤回
- `revoke($userId)` - 撤回消息
- `isText()` / `isImage()` / `isFile()` - 消息类型判断
- `scopeOfType(string $type)` - 按类型查询

## 核心接口

### Messageable 接口

所有可以参与消息的实体必须实现此接口：

```php
interface Messageable
{
    // 获取实体 ID
    public function getMessageableId(): int;
    
    // 获取实体类型
    public function getMessageableType(): string;
    
    // 获取显示名称
    public function getMessageableName(): string;
    
    // 获取头像 URL
    public function getMessageableAvatar(): ?string;
    
    // 获取广播标识符
    public function getBroadcastIdentifier(): string;
}
```

### ConversationHandler 接口

自定义会话处理器接口：

```php
interface ConversationHandler
{
    // 消息发送前钩子
    public function beforeMessageSend(
        Conversation $conversation,
        Messageable $sender,
        string $type,
        ?string $content,
        array $metadata
    ): void;
    
    // 消息发送后钩子
    public function afterMessageSend(Message $message): void;
}
```

### ContentModerator 接口

内容审核器接口：

```php
interface ContentModerator
{
    // 审核内容
    public function moderate(
        string $content,
        string $type,
        string $userType,
        array $context
    ): ModerationResult;
}
```

## 服务类

### ConversationService

**主要方法**:

```php
// 查找或创建单聊
public function findOrCreatePrivate(Messageable $user1, Messageable $user2): Conversation

// 创建群聊
public function createGroup(
    Messageable $owner,
    string $name,
    array $members = [],
    ?string $avatar = null
): Conversation

// 添加参与者
public function addParticipant(
    Conversation $conversation,
    Messageable $participant,
    string $role = 'member'
): Participant

// 移除参与者
public function removeParticipant(
    Conversation $conversation,
    Messageable $participant
): bool

// 获取用户会话列表
public function getUserConversations(
    Messageable $user,
    ?string $type = null,
    int $limit = 20
): Collection

// 更新会话设置
public function updateSettings(Conversation $conversation, array $settings): void

// 归档会话
public function archive(Conversation $conversation): void

// 删除会话
public function delete(Conversation $conversation): void
```

### MessagingService

**主要方法**:

```php
// 发送消息
public function send(
    Conversation $conversation,
    Messageable $sender,
    string $type,
    ?string $content = null,
    array $metadata = [],
    ?int $replyToId = null,
    ?array $mentions = null
): Message

// 撤回消息
public function revoke(
    Message $message,
    Messageable $operator,
    int $timeout = 120
): bool

// 标记已读
public function markAsRead(
    Conversation $conversation,
    Messageable $reader,
    ?int $messageId = null
): void

// 标记所有已读
public function markAllAsRead(Messageable $reader): int

// 获取消息列表（游标分页）
public function getMessages(
    Conversation $conversation,
    ?int $beforeId = null,
    ?int $afterId = null,
    int $limit = 20
): Collection

// 搜索消息
public function searchMessages(
    Messageable $user,
    string $keyword,
    ?int $conversationId = null,
    int $limit = 20
): Collection
```

### PresenceService

**主要方法**:

```php
// 设置在线
public function setOnline(Messageable $user, array $metadata = []): void

// 设置离线
public function setOffline(Messageable $user): void

// 心跳保持在线
public function heartbeat(Messageable $user): void

// 检查是否在线
public function isOnline(Messageable $user): bool

// 批量查询在线状态
public function getOnlineStatus(array $users): array

// 设置正在输入
public function setTyping(int $conversationId, Messageable $user): void

// 清除正在输入
public function clearTyping(int $conversationId, Messageable $user): void

// 获取正在输入的用户
public function getTypingUsers(int $conversationId): array
```

## API 端点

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

## 配置项

### 基础配置

```php
'revoke_timeout' => env('RTM_REVOKE_TIMEOUT', 120),  // 撤回超时（秒）
'presence_ttl' => env('RTM_PRESENCE_TTL', 300),      // 在线状态 TTL（秒）
'typing_ttl' => env('RTM_TYPING_TTL', 5),            // 正在输入 TTL（秒）
'message_page_size' => env('RTM_MESSAGE_PAGE_SIZE', 20),  // 消息分页大小
```

### 内容审核配置

```php
'moderation' => [
    'enabled' => env('RTM_MODERATION_ENABLED', true),
    'sync_moderators' => [
        'keyword' => true,  // 关键词审核
    ],
    'async_moderators' => [
        'ai' => false,  // AI 审核（需要第三方服务）
    ],
],
```

### 加密配置

```php
'encryption' => [
    'enabled' => env('RTM_ENCRYPTION_ENABLED', false),
    'algorithm' => 'aes-256-gcm',
],
```

## 开发规范

### 添加新的消息类型

1. 在 `Message` 模型中添加类型常量
2. 在前端添加对应的渲染组件
3. 更新 API 文档

### 添加自定义会话处理器

```php
use Modules\RealtimeMsg\Contracts\ConversationHandler;

class CustomHandler implements ConversationHandler
{
    public function beforeMessageSend(...): void
    {
        // 发送前处理
    }
    
    public function afterMessageSend(Message $message): void
    {
        // 发送后处理
    }
}

// 注册处理器
$messagingService->registerHandler(new CustomHandler());
```

### 添加自定义内容审核器

```php
use Modules\RealtimeMsg\Contracts\ContentModerator;

class CustomModerator implements ContentModerator
{
    public function moderate(...): ModerationResult
    {
        // 审核逻辑
        return new ModerationResult(
            action: 'pass',  // pass, replace, review, reject
            filteredContent: null,
            labels: [],
            reason: null
        );
    }
}
```

## 外部依赖配置

本模块支持外部依赖可配置化，便于独立部署和与不同系统对接。

### 配置文件

`config/realtimemsg.php`

### 可配置模型

| 配置键 | 默认值 | 说明 |
|--------|--------|------|
| models.user | Modules\Member\Models\Member | 用户模型 |

### 字段映射配置

| 配置键 | 默认值 | 说明 |
|--------|--------|------|
| fields.user.name | nickname | 用户名称字段 |
| fields.user.display | nickname | 用户显示名称字段 |

### 环境变量

| 变量名 | 说明 | 示例 |
|--------|------|------|
| REALTIMEMSG_USER_MODEL | 自定义用户模型类 | App\Models\User |

### 配置示例

**独立部署时自定义用户模型**：

```php
// config/realtimemsg.php
return [
    'models' => [
        'user' => App\Models\User::class,
    ],
    'fields' => [
        'user' => [
            'name' => 'name',      // 如果用户模型使用 name 字段
            'display' => 'name',
        ],
    ],
];
```

或通过环境变量：

```env
REALTIMEMSG_USER_MODEL=App\Models\User
```

**注意**：RealtimeMsg 模块使用多态关联，用户模型通过 `config()` 配置。用户模型需要实现 `Messageable` 接口。

## 依赖关系

### 依赖的模块

- **Member**: 用户系统（软依赖，可配置）
- **FileStorage**: 文件上传（必需，用于图片、文件消息）

### 被依赖的模块

- **CustomerService**: 客服系统
- **Social**: 社交功能
- 其他需要实时消息功能的模块

### 外部依赖

- `laravel/reverb`: WebSocket 服务器
- `pusher/pusher-php-server`: Pusher 协议支持
- Redis: 在线状态存储

## 工作流程

### 消息发送流程

```
1. 调用 MessagingService::send()
   ↓
2. 调用 beforeMessageSend 钩子
   ↓
3. 内容审核（同步）
   ↓
4. 创建消息记录
   ↓
5. 更新会话最后消息
   ↓
6. 增加其他参与者未读数
   ↓
7. 广播 MessageSent 事件
   ↓
8. 调用 afterMessageSend 钩子
   ↓
9. 分发异步审核任务（可选）
   ↓
10. 返回消息对象
```

### 在线状态管理流程

```
1. 用户连接 WebSocket
   ↓
2. 调用 PresenceService::setOnline()
   ↓
3. 存储在线状态到 Redis（TTL 5分钟）
   ↓
4. 定时心跳（每 30 秒）
   ↓
5. 调用 PresenceService::heartbeat()
   ↓
6. 刷新 Redis TTL
   ↓
7. 用户断开连接
   ↓
8. 调用 PresenceService::setOffline()
   ↓
9. 删除 Redis 记录
```

## 测试要点

### 单元测试

- 会话创建和管理
- 消息发送和撤回
- 在线状态管理
- 内容审核逻辑

### 集成测试

- 完整的消息收发流程
- WebSocket 事件广播
- 多设备消息同步
- 群聊成员管理

### 性能测试

- 高并发消息发送
- 大量在线用户
- 消息列表加载性能
- Redis 缓存命中率

## 性能优化

1. **游标分页**: 使用 ID 游标而非 offset 分页
2. **Redis 缓存**: 在线状态、正在输入状态存储在 Redis
3. **延迟加载**: 消息列表按需加载，不预加载所有消息
4. **索引优化**: 关键查询字段添加数据库索引
5. **事件队列**: 异步审核、通知推送使用队列
6. **WebSocket 连接池**: 复用 WebSocket 连接

## 安全考虑

1. **权限验证**: 验证用户是否有权访问会话
2. **内容审核**: 敏感词过滤和内容审核
3. **频率限制**: 防止消息轰炸
4. **XSS 防护**: 消息内容转义
5. **端到端加密**: 可选的消息加密
6. **撤回限制**: 时间限制和权限验证

## 故障排查

### WebSocket 连接失败

1. 检查 Reverb 服务是否运行
2. 检查防火墙端口是否开放
3. 检查 CORS 配置
4. 查看 Reverb 日志

### 消息未实时推送

1. 检查 WebSocket 连接状态
2. 检查事件广播配置
3. 检查频道订阅是否正确
4. 查看 Laravel 日志

### 在线状态不准确

1. 检查 Redis 连接
2. 检查心跳是否正常
3. 检查 TTL 配置
4. 查看 Redis 键值

### 消息未读数不准确

1. 检查 Participant 表的 unread_count 字段
2. 检查 markAsRead 调用是否正确
3. 重新计算未读数
