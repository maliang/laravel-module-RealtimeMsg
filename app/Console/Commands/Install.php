<?php

namespace Modules\RealtimeMsg\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class Install extends Command
{
    protected $signature = 'realtimemsg:install
                            {--seed : 运行 Seeder 初始化预置数据}
                            {--force : 强制执行，跳过确认}';

    protected $description = '安装 RealtimeMsg 模块';

    public function handle(): int
    {
        $this->info('Installing RealtimeMsg module...');
        $this->line('');

        // 1. 运行迁移
        $this->info('Step 1: Running migrations...');
        Artisan::call('migrate', [
            '--path' => 'Modules/RealtimeMsg/database/migrations',
            '--force' => $this->option('force'),
        ]);
        $this->line(Artisan::output());

        // 2. 发布配置文件
        $this->info('Step 2: Publishing config...');
        Artisan::call('vendor:publish', [
            '--tag' => 'realtimemsg-config',
            '--force' => $this->option('force'),
        ]);
        $this->line('  Config published.');

        // 3. 运行 Seeder（可选）
        if ($this->option('seed')) {
            $this->info('Step 3: Seeding initial data...');
            Artisan::call('db:seed', [
                '--class' => 'Modules\\RealtimeMsg\\Database\\Seeders\\RealtimeMsgDatabaseSeeder',
                '--force' => $this->option('force'),
            ]);
            $this->line('  Seeded permissions and menus.');
        } else {
            $this->line('Step 3: Skipping seeder (use --seed to initialize data)');
        }

        $this->line('');
        $this->info('RealtimeMsg module installed successfully!');

        return self::SUCCESS;
    }
}
