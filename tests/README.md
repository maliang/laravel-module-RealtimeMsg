# RealtimeMsg 测试文档

## 运行测试

```bash
# 运行所有 RealtimeMsg 测试
php artisan test Modules/RealtimeMsg/tests

# 运行单元测试
php artisan test Modules/RealtimeMsg/tests/Unit

# 运行功能测试
php artisan test Modules/RealtimeMsg/tests/Feature

# 运行特定测试类
php artisan test --filter=ConversationServiceTest

# 运行特定测试方法
php artisan test --filter=it_can_create_private_conversation
```

## 测试覆盖率

```bash
# 生成测试覆盖率报告
php artisan test --coverage Modules/RealtimeMsg/tests

# 生成 HTML 覆盖率报告
php artisan test --coverage-html coverage Modules/RealtimeMsg/tests
```

## 测试结构

```
Modules/RealtimeMsg/tests/
├── Unit/                           # 单元测试
│   ├── Services/                   # 服务层测试
│   │   └── ConversationServiceTest.php
│   └── Models/                     # 模型测试
│       ├── ConversationTest.php
│       └── MessageTest.php
└── Feature/                        # 功能测试
    ├── ConversationApiTest.php     # 会话 API 测试
    └── MessageApiTest.php          # 消息 API 测试
```

## 测试数据库

测试使用 SQLite 内存数据库，配置在 `phpunit.xml`:

```xml
<env name="DB_CONNECTION" value="sqlite"/>
<env name="DB_DATABASE" value=":memory:"/>
```

## 性能优化

### 运行优化命令

```bash
# 优化实时消息模块
php artisan rtm:optimize

# 强制优化（跳过确认）
php artisan rtm:optimize --force
```

### 优化内容

1. **清理过期数据**
   - 30天前的已读消息状态
   - 7天前的同步游标
   - 30天前的已使用预密钥

2. **优化数据库索引**
   - 分析表统计信息
   - 优化查询性能

3. **预热缓存**
   - 敏感词列表
   - 常用配置

4. **清理无效会话**
   - 30天无消息的空会话

## 缓存策略

### 用户会话列表缓存

```php
// 获取缓存的会话列表
$cacheService = app(CacheService::class);
$conversations = $cacheService->getUserConversations($user);

// 清除缓存
$cacheService->clearUserConversations($user);
```

### 未读数缓存

```php
// 获取未读数
$unreadCount = $cacheService->getUnreadCount($user, $conversationId);

// 更新未读数
$cacheService->updateUnreadCount($user, $conversationId, 0);
```

### 在线状态缓存

```php
// 设置在线
$cacheService->setOnline($user);

// 检查在线状态
$isOnline = $cacheService->isOnline($user);

// 设置离线
$cacheService->setOffline($user);
```

## 查询优化

### 使用优化的查询作用域

```php
use Modules\RealtimeMsg\Traits\OptimizedQueries;

class Conversation extends Model
{
    use OptimizedQueries;
}

// 使用优化查询
$conversations = Conversation::forParticipant($user)
    ->withUnreadCount($user)
    ->withOptimizedRelations()
    ->get();
```

## 数据库索引

确保以下索引存在以获得最佳性能:

```sql
-- 会话表
CREATE INDEX idx_conversations_last_message_at ON rtm_conversations(last_message_at);
CREATE INDEX idx_conversations_type_status ON rtm_conversations(type, status);

-- 消息表
CREATE INDEX idx_messages_conversation_created ON rtm_messages(conversation_id, created_at);
CREATE INDEX idx_messages_sender ON rtm_messages(sender_type, sender_id);

-- 参与者表
CREATE INDEX idx_participants_user ON rtm_conversation_participants(participantable_type, participantable_id);
CREATE INDEX idx_participants_conversation ON rtm_conversation_participants(conversation_id, left_at);
```

## 最佳实践

1. **测试隔离**: 每个测试使用 `RefreshDatabase` trait 确保数据库干净
2. **工厂模式**: 使用 Factory 创建测试数据，保持一致性
3. **认证测试**: 使用 Sanctum 模拟用户认证
4. **断言完整**: 测试数据库状态、响应状态码和响应结构
5. **性能监控**: 定期运行优化命令，监控缓存命中率

## 故障排查

### 测试失败

```bash
# 查看详细错误信息
php artisan test --verbose

# 停止在第一个失败处
php artisan test --stop-on-failure
```

### 数据库问题

```bash
# 重新运行迁移
php artisan migrate:fresh

# 检查数据库连接
php artisan db:show
```

### 缓存问题

```bash
# 清除所有缓存
php artisan cache:clear

# 清除配置缓存
php artisan config:clear
```

## 持续集成

在 CI/CD 管道中运行测试:

```yaml
# .github/workflows/tests.yml
- name: Run Tests
  run: |
    php artisan test --parallel
    php artisan rtm:optimize --force
```
