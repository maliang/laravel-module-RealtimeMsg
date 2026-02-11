# RealtimeMsg 模块 - Claude 开发指令

## 工作流偏好

### 代码修改流程

1. **先读后写**: 修改代码前必须先用 Read 工具读取文件
2. **理解架构**: 查看 Service、Model、Event 理解消息流程
3. **检查接口**: 确认 Messageable、ConversationHandler 接口实现
4. **测试 WebSocket**: 修改后必须测试实时推送功能

### 新增功能流程

1. **查看现有实现**: 参考 MessagingService、ConversationService 的实现
2. **遵循事件驱动**: 使用 Laravel Events 解耦业务逻辑
3. **实时推送**: 所有状态变更必须通过 WebSocket 推送
4. **性能优先**: 考虑高并发场景，使用 Redis 缓存

### 测试流程

1. **单元测试**: 新增服务方法必须编写单元测试
2. **集成测试**: 测试完整的消息收发流程
3. **WebSocket 测试**: 测试事件广播和实时推送
4. **性能测试**: 测试高并发消息发送

## 特定约束

### 消息操作约束

- ❌ **禁止跳过权限验证**: 必须验证用户是否有权访问会话
- ❌ **禁止跳过事件广播**: 所有消息操作必须广播事件
- ❌ **禁止同步处理耗时操作**: 审核、通知等使用队列
- ✅ **使用事务**: 消息发送、会话创建使用数据库事务
- ✅ **实时推送**: 通过 WebSocket 实时推送状态变更

### WebSocket 约束

- ❌ **禁止在 HTTP 请求中等待 WebSocket**: 异步处理
- ❌ **禁止暴露敏感信息**: 广播事件不包含密码、Token
- ❌ **禁止无限制广播**: 大群组使用批量推送
- ✅ **使用私有频道**: 会话频道必须验证权限
- ✅ **心跳保持**: 定时发送心跳保持连接

### 性能约束

- ❌ **禁止 N+1 查询**: 使用 `with()` 预加载关联
- ❌ **禁止 offset 分页**: 使用游标分页（ID-based）
- ❌ **禁止全表扫描**: 查询字段必须有索引
- ✅ **使用 Redis 缓存**: 在线状态、正在输入状态
- ✅ **批量操作**: 未读数更新使用 `increment()`

### 安全约束

- ❌ **禁止跨会话操作**: 验证用户是否为会话参与者
- ❌ **禁止无限制撤回**: 撤回必须有时间限制
- ❌ **禁止跳过内容审核**: 消息内容必须经过审核
- ✅ **XSS 防护**: 消息内容转义
- ✅ **频率限制**: 防止消息轰炸

## 代码风格

### 命名规范

```php
// 服务类命名: {Domain}Service
class MessagingService {}
class ConversationService {}
class PresenceService {}

// 事件类命名: {Action}{Entity}
class MessageSent {}
class MessageRevoked {}
class TypingStarted {}

// 方法命名: 动词开头
public function send() {}
public function revoke() {}
public function markAsRead() {}

// 配置键命名: 小写下划线
'revoke_timeout' => 120,
'presence_ttl' => 300,
'typing_ttl' => 5,

// 数据库字段: 小写下划线
'conversation_id', 'sender_type', 'revoked_at'
```

### 返回格式规范

```php
// Service 方法返回模型或集合
public function send(...): Message
{
    return Message::create([...]);
}

public function getMessages(...): Collection
{
    return Message::where(...)->get();
}

// 布尔方法返回 bool
public function revoke(...): bool
{
    return true;
}

// 计数方法返回 int
public function markAllAsRead(...): int
{
    return Participant::where(...)->update([...]);
}
```

### 事件广播规范

```php
// 事件类实现 ShouldBroadcast
class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;
    
    public function __construct(public Message $message) {}
    
    // 广播到私有频道
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("conversation.{$this->message->conversation_id}"),
        ];
    }
    
    // 广播数据
    public function broadcastWith(): array
    {
        return [
            'message' => $this->message->load('sender'),
        ];
    }
}
```

### 异常处理规范

```php
// 权限验证失败抛出异常
if (!$participant) {
    throw new \Exception('您不是该会话的参与者');
}

// 撤回超时返回 false
if ($timeout > 0 && $message->created_at->diffInSeconds(now()) > $timeout) {
    return false;
}

// 内容审核拒绝抛出自定义异常
if ($moderationResult->action === 'reject') {
    throw new MessageRejectedException(
        $moderationResult->reason ?? '消息包含违规内容',
        $moderationResult->labels
    );
}

// 捕获异常并记录日志
try {
    $message = $this->send(...);
} catch (\Exception $e) {
    \Log::error('消息发送失败', [
        'conversation_id' => $conversation->id,
        'error' => $e->getMessage(),
    ]);
    throw $e;
}
```

### 注释规范

```php
/**
 * 发送消息到会话
 *
 * @param Conversation $conversation 会话对象
 * @param Messageable $sender 发送者
 * @param string $type 消息类型（text/image/file/voice/video）
 * @param string|null $content 消息内容
 * @param array $metadata 元数据（文件信息等）
 * @param int|null $replyToId 回复的消息 ID
 * @param array|null $mentions @提及的用户 ID 列表
 * @return Message 消息对象
 * @throws MessageRejectedException 消息被审核拒绝
 */
public function send(
    Conversation $conversation,
    Messageable $sender,
    string $type,
    ?string $content = null,
    array $metadata = [],
    ?int $replyToId = null,
    ?array $mentions = null
): Message {
    // ...
}
```

## 常用命令

### 开发命令

```bash
# 启用模块
php artisan module:enable RealtimeMsg

# 运行迁移
php artisan module:migrate RealtimeMsg

# 回滚迁移
php artisan module:migrate-rollback RealtimeMsg

# 生成模型
php artisan module:make-model Message RealtimeMsg

# 生成控制器
php artisan module:make-controller MessageController RealtimeMsg

# 生成事件
php artisan module:make-event MessageSent RealtimeMsg

# 生成服务类
php artisan module:make-service MessagingService RealtimeMsg
```

### Reverb 命令

```bash
# 安装 Reverb
composer require laravel/reverb
php artisan reverb:install

# 启动 Reverb 服务器
php artisan reverb:start

# 后台运行 Reverb
php artisan reverb:start --host=0.0.0.0 --port=8080 &

# 查看 Reverb 状态
ps aux | grep reverb

# 停止 Reverb
pkill -f "reverb:start"
```

### 测试命令

```bash
# 运行模块测试
php artisan test --filter=RealtimeMsg

# 测试特定类
php artisan test Modules/RealtimeMsg/Tests/Unit/MessagingServiceTest.php

# 测试覆盖率
php artisan test --coverage --filter=RealtimeMsg
```

### 调试命令

```bash
# 查看路由
php artisan route:list --path=conversations

# 测试消息发送
php artisan tinker
>>> $user1 = \Modules\Member\Models\Member::find(1);
>>> $user2 = \Modules\Member\Models\Member::find(2);
>>> $conv = app(\Modules\RealtimeMsg\Services\ConversationService::class);
>>> $conversation = $conv->findOrCreatePrivate($user1, $user2);
>>> $msg = app(\Modules\RealtimeMsg\Services\MessagingService::class);
>>> $msg->send($conversation, $user1, 'text', 'Hello!');

# 查看 Redis 在线状态
redis-cli
> KEYS rtm:presence:*
> GET rtm:presence:member:1

# 查看日志
tail -f storage/logs/laravel.log

# 查看 Reverb 日志
tail -f storage/logs/reverb.log
```

## 常见任务

### 添加新的消息类型

```php
// 1. 在 Message 模型中添加类型常量
class Message extends Model
{
    const TYPE_TEXT = 'text';
    const TYPE_IMAGE = 'image';
    const TYPE_FILE = 'file';
    const TYPE_VOICE = 'voice';
    const TYPE_VIDEO = 'video';
    const TYPE_LOCATION = 'location';  // 新增
}

// 2. 发送新类型消息
$message = $messagingService->send(
    conversation: $conversation,
    sender: $user,
    type: 'location',
    content: null,
    metadata: [
        'latitude' => 39.9042,
        'longitude' => 116.4074,
        'address' => '北京市天安门广场',
    ]
);

// 3. 前端添加渲染组件
// LocationMessage.vue
```

### 实现消息已读回执

```php
// 前端监听消息已读事件
Echo.private(`conversation.${conversationId}`)
    .listen('MessageRead', (e) => {
        // 更新消息已读状态
        updateMessageReadStatus(e.messageId);
    });

// 用户查看消息时标记已读
$messagingService->markAsRead(
    conversation: $conversation,
    reader: $user,
    messageId: $lastVisibleMessage->id
);
```

### 实现消息撤回

```php
// 撤回消息（2分钟内）
$success = $messagingService->revoke(
    message: $message,
    operator: $user,
    timeout: 120
);

if (!$success) {
    return response()->json([
        'success' => false,
        'message' => '消息撤回失败（超时或无权限）',
    ], 400);
}

// 前端监听撤回事件
Echo.private(`conversation.${conversationId}`)
    .listen('MessageRevoked', (e) => {
        // 更新 UI，显示"消息已撤回"
        replaceMessageWithRevoked(e.message.id);
    });
```

### 实现正在输入提示

```php
// 用户开始输入时
$presenceService->setTyping($conversation->id, $user);

// 广播事件
event(new TypingStarted($conversation->id, $user));

// 前端监听
Echo.private(`conversation.${conversationId}`)
    .listen('TypingStarted', (e) => {
        showTypingIndicator(e.user);
    });

// 用户停止输入或发送消息后
$presenceService->clearTyping($conversation->id, $user);
```

### 实现在线状态

```php
// WebSocket 连接时设置在线
$presenceService->setOnline($user, [
    'device' => 'web',
    'ip' => request()->ip(),
]);

// 定时心跳（前端每 30 秒）
setInterval(() => {
    axios.post('/api/presence/heartbeat');
}, 30000);

// WebSocket 断开时设置离线
$presenceService->setOffline($user);

// 查询在线状态
$isOnline = $presenceService->isOnline($user);
```

### 实现群聊 @提及

```php
// 发送带 @提及的消息
$message = $messagingService->send(
    conversation: $conversation,
    sender: $user,
    type: 'text',
    content: '@张三 @李四 请查看这个文件',
    mentions: [3, 4]  // 用户 ID 列表
);

// 前端高亮显示 @提及
function renderMentions(content, mentions) {
    mentions.forEach(userId => {
        const user = getUserById(userId);
        content = content.replace(
            `@${user.name}`,
            `<span class="mention">@${user.name}</span>`
        );
    });
    return content;
}
```

### 实现消息搜索

```php
// 搜索会话内消息
$messages = $messagingService->searchMessages(
    user: $user,
    keyword: '关键词',
    conversationId: $conversation->id,
    limit: 20
);

// 搜索所有消息
$messages = $messagingService->searchMessages(
    user: $user,
    keyword: '关键词',
    limit: 20
);
```

### 优化消息加载性能

```php
// 使用游标分页（ID-based）
$messages = $messagingService->getMessages(
    conversation: $conversation,
    beforeId: $oldestMessageId,  // 加载更早的消息
    limit: 20
);

// 预加载关联关系
$messages = Message::where('conversation_id', $conversationId)
    ->with(['sender', 'replyTo'])
    ->orderByDesc('id')
    ->limit(20)
    ->get();

// 使用 Redis 缓存最近消息
Cache::remember("conversation:{$conversationId}:recent", 60, function () {
    return Message::where('conversation_id', $conversationId)
        ->orderByDesc('id')
        ->limit(20)
        ->get();
});
```

## 故障排查清单

### WebSocket 连接失败

```bash
# 1. 检查 Reverb 是否运行
ps aux | grep reverb

# 2. 启动 Reverb
php artisan reverb:start

# 3. 检查端口是否被占用
netstat -tuln | grep 8080

# 4. 检查防火墙
sudo ufw status
sudo ufw allow 8080

# 5. 检查 .env 配置
cat .env | grep REVERB

# 6. 测试 WebSocket 连接
wscat -c ws://localhost:8080
```

### 消息未实时推送

```bash
# 1. 检查事件是否实现 ShouldBroadcast
grep "implements ShouldBroadcast" app/Events/MessageSent.php

# 2. 检查广播驱动配置
php artisan config:show broadcasting.default

# 3. 检查队列是否运行
ps aux | grep "queue:work"

# 4. 启动队列 worker
php artisan queue:work

# 5. 查看广播日志
tail -f storage/logs/laravel.log | grep broadcast

# 6. 测试事件广播
php artisan tinker
>>> event(new \Modules\RealtimeMsg\Events\MessageSent($message));
```

### 在线状态不准确

```bash
# 1. 检查 Redis 连接
redis-cli ping

# 2. 查看在线状态键
redis-cli
> KEYS rtm:presence:*
> TTL rtm:presence:member:1

# 3. 检查心跳是否正常
# 前端控制台查看心跳请求

# 4. 检查 TTL 配置
php artisan config:show realtimemsg.presence_ttl

# 5. 手动设置在线状态测试
php artisan tinker
>>> $user = \Modules\Member\Models\Member::find(1);
>>> app(\Modules\RealtimeMsg\Services\PresenceService::class)->setOnline($user);
>>> app(\Modules\RealtimeMsg\Services\PresenceService::class)->isOnline($user);
```

### 消息未读数不准确

```bash
# 1. 查询参与者未读数
SELECT conversation_id, participantable_id, unread_count 
FROM rtm_participants 
WHERE participantable_id = 1;

# 2. 重新计算未读数
php artisan tinker
>>> $participant = \Modules\RealtimeMsg\Models\Participant::find(1);
>>> $unreadCount = \Modules\RealtimeMsg\Models\Message::where('conversation_id', $participant->conversation_id)
    ->where('id', '>', $participant->last_read_message_id ?? 0)
    ->whereNull('revoked_at')
    ->count();
>>> $participant->update(['unread_count' => $unreadCount]);

# 3. 检查 markAsRead 是否正确调用
tail -f storage/logs/laravel.log | grep markAsRead
```

### 消息撤回失败

```bash
# 1. 检查撤回超时配置
php artisan config:show realtimemsg.revoke_timeout

# 2. 检查消息创建时间
SELECT id, created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) as seconds_ago
FROM rtm_messages
WHERE id = 123;

# 3. 检查用户权限
SELECT * FROM rtm_participants
WHERE conversation_id = 1 AND participantable_id = 1;

# 4. 测试撤回
php artisan tinker
>>> $message = \Modules\RealtimeMsg\Models\Message::find(123);
>>> $user = \Modules\Member\Models\Member::find(1);
>>> app(\Modules\RealtimeMsg\Services\MessagingService::class)->revoke($message, $user, 0);
```

## 注意事项

1. **不要自动提交代码**: 等待用户明确要求时再提交
2. **不要修改核心接口**: Messageable 接口变更影响所有实现
3. **不要跳过事件广播**: 所有状态变更必须广播事件
4. **不要阻塞 HTTP 请求**: 耗时操作使用队列
5. **不要暴露敏感信息**: 广播事件不包含密码、Token
6. **不要忽略权限验证**: 所有操作必须验证用户权限
7. **不要使用 offset 分页**: 使用游标分页（ID-based）
8. **不要忽略 N+1 查询**: 使用 `with()` 预加载关联

## 开发检查清单

### 新增消息类型

- [ ] 在 Message 模型中添加类型常量
- [ ] 更新 API 文档
- [ ] 前端添加渲染组件
- [ ] 编写单元测试
- [ ] 测试消息发送和接收
- [ ] 测试 WebSocket 推送

### 修改消息逻辑

- [ ] 读取现有代码理解流程
- [ ] 确认修改不影响现有功能
- [ ] 更新事件广播
- [ ] 测试实时推送
- [ ] 测试高并发场景
- [ ] 更新文档

### 添加新功能

- [ ] 查看类似功能的实现
- [ ] 保持代码风格一致
- [ ] 使用事件驱动架构
- [ ] 添加 WebSocket 推送
- [ ] 编写测试用例
- [ ] 更新 API 文档
- [ ] 考虑性能影响
- [ ] 添加权限验证
