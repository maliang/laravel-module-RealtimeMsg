<?php

namespace Modules\RealtimeMsg\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class OptimizeCommand extends Command
{
    protected $signature = 'rtm:optimize {--force}';
    protected $description = '优化实时消息模块性能';

    public function handle(): int
    {
        $this->info('开始优化...');

        // 1. 清理过期数据
        $this->cleanExpiredData();

        // 2. 优化数据库索引
        $this->optimizeIndexes();

        // 3. 预热缓存
        $this->warmupCache();

        // 4. 清理无效会话
        $this->cleanInactiveSessions();

        $this->info('优化完成！');
        return 0;
    }

    private function cleanExpiredData(): void
    {
        $this->info('清理过期数据...');

        // 清理30天前的已读消息状态
        $deleted = DB::table('rtm_message_statuses')
            ->where('read_at', '<', now()->subDays(30))
            ->delete();
        
        $this->line("清理了 {$deleted} 条过期消息状态");

        // 清理过期的同步游标
        $deleted = DB::table('rtm_sync_cursors')
            ->where('updated_at', '<', now()->subDays(7))
            ->delete();
        
        $this->line("清理了 {$deleted} 条过期同步游标");

        // 清理过期的预密钥
        $deleted = DB::table('rtm_pre_keys')
            ->where('is_used', true)
            ->where('updated_at', '<', now()->subDays(30))
            ->delete();
        
        $this->line("清理了 {$deleted} 条过期预密钥");
    }

    private function optimizeIndexes(): void
    {
        $this->info('优化数据库索引...');

        // MySQL ANALYZE TABLE
        $tables = [
            'rtm_conversations',
            'rtm_messages',
            'rtm_conversation_participants',
        ];

        foreach ($tables as $table) {
            DB::statement("ANALYZE TABLE {$table}");
            $this->line("优化表: {$table}");
        }
    }

    private function warmupCache(): void
    {
        $this->info('预热缓存...');

        // 缓存敏感词列表
        $sensitiveWords = DB::table('rtm_sensitive_words')
            ->where('is_active', true)
            ->pluck('word')
            ->toArray();

        Cache::put('rtm:sensitive_words', $sensitiveWords, now()->addDay());
        $this->line("缓存了 " . count($sensitiveWords) . " 个敏感词");
    }

    private function cleanInactiveSessions(): void
    {
        $this->info('清理无效会话...');

        // 清理超过30天无消息的空会话
        $deleted = DB::table('rtm_conversations')
            ->whereNull('last_message_at')
            ->where('created_at', '<', now()->subDays(30))
            ->delete();
        
        $this->line("清理了 {$deleted} 个无效会话");
    }
}
