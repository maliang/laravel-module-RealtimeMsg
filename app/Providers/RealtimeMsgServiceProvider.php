<?php

namespace Modules\RealtimeMsg\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\RealtimeMsg\Services\ConversationService;
use Modules\RealtimeMsg\Services\MessagingService;
use Modules\RealtimeMsg\Services\ModerationService;
use Modules\RealtimeMsg\Services\PresenceService;
use Modules\RealtimeMsg\Services\SyncService;
use Modules\RealtimeMsg\Services\EncryptedMessagingService;
use Modules\RealtimeMsg\Services\Crypto\KeyGeneratorService;
use Modules\RealtimeMsg\Services\Crypto\X3DHService;
use Modules\RealtimeMsg\Services\Crypto\DoubleRatchetService;
use Modules\RealtimeMsg\Services\Crypto\KeyStorageService;
use Modules\RealtimeMsg\Services\Crypto\EncryptionService;

class RealtimeMsgServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'RealtimeMsg';
    protected string $moduleNameLower = 'realtimemsg';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerConfig();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));
        
        // 加载广播频道
        if (file_exists($channelsPath = module_path($this->moduleName, 'routes/channels.php'))) {
            require $channelsPath;
        }

        // 注册会话处理器
        $this->registerHandlers();
        
        // 注入 ModerationService 到 MessagingService
        $this->app->afterResolving(MessagingService::class, function (MessagingService $service) {
            $service->setModerationService($this->app->make(ModerationService::class));
        });
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        // 注册服务为单例
        $this->app->singleton(ConversationService::class, function ($app) {
            return new ConversationService();
        });

        $this->app->singleton(ModerationService::class, function ($app) {
            return new ModerationService();
        });

        $this->app->singleton(MessagingService::class, function ($app) {
            $service = new MessagingService();
            $service->setModerationService($app->make(ModerationService::class));
            return $service;
        });

        $this->app->singleton(PresenceService::class, function ($app) {
            return new PresenceService();
        });

        $this->app->singleton(SyncService::class, function ($app) {
            return new SyncService();
        });

        // 注册加密服务 (E2EE)
        $this->app->singleton(KeyGeneratorService::class, function ($app) {
            return new KeyGeneratorService();
        });

        $this->app->singleton(X3DHService::class, function ($app) {
            return new X3DHService(
                $app->make(KeyGeneratorService::class)
            );
        });

        $this->app->singleton(DoubleRatchetService::class, function ($app) {
            return new DoubleRatchetService(
                $app->make(KeyGeneratorService::class),
                $app->make(X3DHService::class)
            );
        });

        $this->app->singleton(KeyStorageService::class, function ($app) {
            return new KeyStorageService();
        });

        $this->app->singleton(EncryptionService::class, function ($app) {
            return new EncryptionService(
                $app->make(KeyGeneratorService::class),
                $app->make(X3DHService::class),
                $app->make(DoubleRatchetService::class),
                $app->make(KeyStorageService::class)
            );
        });

        $this->app->singleton(EncryptedMessagingService::class, function ($app) {
            return new EncryptedMessagingService(
                $app->make(MessagingService::class),
                $app->make(EncryptionService::class)
            );
        });
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([
            module_path($this->moduleName, 'config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');

        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/config.php'),
            $this->moduleNameLower
        );
    }

    /**
     * Register conversation handlers from config.
     */
    protected function registerHandlers(): void
    {
        $handlers = config($this->moduleNameLower . '.handlers', []);
        $messagingService = $this->app->make(MessagingService::class);

        foreach ($handlers as $type => $handlerClass) {
            if (class_exists($handlerClass)) {
                $handler = $this->app->make($handlerClass);
                $messagingService->registerHandler($handler);
            }
        }
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [
            ConversationService::class,
            MessagingService::class,
            ModerationService::class,
            PresenceService::class,
            SyncService::class,
            // 加密服务
            KeyGeneratorService::class,
            X3DHService::class,
            DoubleRatchetService::class,
            KeyStorageService::class,
            EncryptionService::class,
            EncryptedMessagingService::class,
        ];
    }
}
