<?php

namespace Modules\RealtimeMsg\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class Uninstall extends Command
{
    protected $signature = 'realtimemsg:uninstall {--force : 强制执行}';
    protected $description = '卸载 RealtimeMsg 模块';

    protected array $tables = [
        'rtm_message_statuses',
        'rtm_messages',
        'rtm_conversation_participants',
        'rtm_conversations',
    ];

    public function handle(): int
    {
        $this->warn('Uninstalling RealtimeMsg module...');

        if (!$this->option('force') && !$this->confirm('This will delete all realtime message data. Continue?')) {
            return self::SUCCESS;
        }

        Schema::disableForeignKeyConstraints();
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
                $this->line("  Dropped: {$table}");
            }
        }
        Schema::enableForeignKeyConstraints();

        $this->info('RealtimeMsg module uninstalled successfully!');
        return self::SUCCESS;
    }
}
