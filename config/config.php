<?php

return [
    'name' => 'RealtimeMsg',
    
    // 表前缀
    'table_prefix' => 'rtm_',
    
    // 消息撤回时限(秒)，0表示不限制
    'revoke_timeout' => 120,
    
    // 消息分页大小
    'message_page_size' => 20,
    
    // 会话分页大小
    'conversation_page_size' => 20,
    
    // 是否启用已读回执
    'read_receipt_enabled' => true,
    
    // 是否启用消息状态表(大规模场景可关闭以提升性能)
    'message_status_enabled' => false,
    
    // 在线状态 TTL(秒)
    'presence_ttl' => 300,
    
    // 正在输入状态 TTL(秒)
    'typing_ttl' => 5,
    
    // 支持的消息类型
    'message_types' => [
        'text',
        'image',
        'file',
        'audio',
        'video',
        'location',
        'card',
        'system',
    ],
    
    // 文件上传配置(复用 FileStorage 模块)
    'upload' => [
        'disk' => 'public',
        'max_size' => 10 * 1024 * 1024, // 10MB
        'allowed_types' => [
            'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            'file' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'rar'],
            'audio' => ['mp3', 'wav', 'ogg', 'aac'],
            'video' => ['mp4', 'webm', 'mov'],
        ],
    ],
    
    // 会话类型处理器映射
    'handlers' => [
        // 'customer_service' => \Modules\CustomerService\Handlers\CustomerServiceHandler::class,
        // 'group' => \Modules\SocialChat\Handlers\GroupChatHandler::class,
    ],
    
    // 消息漫游同步配置
    'sync' => [
        // 全局同步每次最大消息数
        'global_limit' => 100,
        
        // 会话同步每次最大消息数
        'conversation_limit' => 50,
        
        // 历史消息每次最大消息数
        'history_limit' => 50,
        
        // 设备不活跃天数阈值（超过此天数需要全量同步）
        'full_sync_threshold_days' => 30,
        
        // 自动清理不活跃设备的天数
        'cleanup_inactive_days' => 90,
        
        // 是否启用会话级游标（精细化同步）
        'conversation_cursor_enabled' => true,
    ],
    
    // 内容审核配置
    'moderation' => [
        // 同步审核（发送前，阻塞式）
        'sync' => [
            'enabled' => env('RTM_MODERATION_SYNC_ENABLED', true),
            'provider' => env('RTM_MODERATION_SYNC_PROVIDER', 'keyword'), // keyword, aliyun, tencent
        ],
        
        // 异步审核（发送后，后台处理）
        'async' => [
            'enabled' => env('RTM_MODERATION_ASYNC_ENABLED', false),
            'provider' => env('RTM_MODERATION_ASYNC_PROVIDER', null),
        ],
        
        // 白名单用户类型（跳过审核）
        'whitelist_types' => [
            'admin',
            'system',
            'customer_service', // 客服人员
        ],
        
        // 敏感词审核配置
        'keyword' => [
            'cache_enabled' => true,
            'cache_ttl' => 3600, // 缓存时间(秒)
            'cache_key' => 'rtm:sensitive_words',
        ],
        
        // 阿里云内容安全配置
        'aliyun' => [
            'access_key_id' => env('ALIYUN_ACCESS_KEY_ID'),
            'access_key_secret' => env('ALIYUN_ACCESS_KEY_SECRET'),
            'region' => env('ALIYUN_CONTENT_REGION', 'cn-shanghai'),
        ],
        
        // 腾讯云内容安全配置
        'tencent' => [
            'secret_id' => env('TENCENT_SECRET_ID'),
            'secret_key' => env('TENCENT_SECRET_KEY'),
            'region' => env('TENCENT_CONTENT_REGION', 'ap-guangzhou'),
        ],
    ],
    
    // 端到端加密配置 (E2EE)
    'encryption' => [
        // 是否启用端到端加密
        'enabled' => env('RTM_ENCRYPTION_ENABLED', true),
        
        // 初始预密钥数量
        'pre_key_count' => 100,
        
        // 预密钥数量低于此阈值时提醒补充
        'pre_key_threshold' => 20,
        
        // 签名预密钥轮换天数
        'signed_pre_key_rotation' => 7,
        
        // 最大跳过消息密钥数 (用于处理乱序消息)
        'max_skip_keys' => 1000,
        
        // 密钥派生配置
        'key_derivation' => [
            'algorithm' => 'hkdf-sha256',
            'info_prefix' => 'RealtimeMsg_E2EE_',
        ],
    ],
];
