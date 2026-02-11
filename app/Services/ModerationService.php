<?php

namespace Modules\RealtimeMsg\Services;

use Modules\RealtimeMsg\Contracts\ContentModerator;
use Modules\RealtimeMsg\Contracts\ModerationResult;
use Modules\RealtimeMsg\Moderators\KeywordModerator;
use Illuminate\Support\Facades\Log;

/**
 * 内容审核服务
 */
class ModerationService
{
    /**
     * 同步审核器（发送前）
     */
    protected ?ContentModerator $syncModerator = null;

    /**
     * 异步审核器（发送后）
     */
    protected ?ContentModerator $asyncModerator = null;

    /**
     * 白名单用户类型
     */
    protected array $whitelistTypes = [];

    public function __construct()
    {
        $this->loadConfig();
    }

    /**
     * 加载配置
     */
    protected function loadConfig(): void
    {
        $config = config('realtimemsg.moderation', []);

        // 同步审核器
        if ($config['sync']['enabled'] ?? false) {
            $this->syncModerator = $this->createModerator($config['sync']['provider'] ?? 'keyword');
        }

        // 异步审核器
        if ($config['async']['enabled'] ?? false) {
            $this->asyncModerator = $this->createModerator($config['async']['provider'] ?? null);
        }

        // 白名单
        $this->whitelistTypes = $config['whitelist_types'] ?? [];
    }

    /**
     * 创建审核器实例
     */
    protected function createModerator(?string $provider): ?ContentModerator
    {
        if (!$provider) {
            return null;
        }

        return match ($provider) {
            'keyword' => new KeywordModerator(),
            // 可扩展其他审核器
            // 'aliyun' => new AliyunModerator(),
            // 'tencent' => new TencentModerator(),
            default => null,
        };
    }

    /**
     * 同步审核（发送前）
     *
     * @param string $content 内容
     * @param string $contentType 内容类型
     * @param string|null $senderType 发送者类型
     * @param array $context 上下文
     * @return ModerationResult
     */
    public function moderateSync(
        string $content,
        string $contentType = 'text',
        ?string $senderType = null,
        array $context = []
    ): ModerationResult {
        // 检查白名单
        if ($senderType && in_array($senderType, $this->whitelistTypes)) {
            return ModerationResult::pass();
        }

        // 检查是否启用
        if (!$this->syncModerator) {
            return ModerationResult::pass();
        }

        try {
            return $this->syncModerator->moderate($content, $contentType, $context);
        } catch (\Exception $e) {
            Log::error('Sync moderation failed', [
                'error' => $e->getMessage(),
                'content_type' => $contentType,
            ]);
            // 审核失败时默认通过，避免影响正常发送
            return ModerationResult::pass();
        }
    }

    /**
     * 异步审核（发送后）
     *
     * @param int $messageId 消息ID
     * @param string $content 内容
     * @param string $contentType 内容类型
     * @param array $context 上下文
     * @return ModerationResult|null
     */
    public function moderateAsync(
        int $messageId,
        string $content,
        string $contentType = 'text',
        array $context = []
    ): ?ModerationResult {
        if (!$this->asyncModerator) {
            return null;
        }

        try {
            $result = $this->asyncModerator->moderate($content, $contentType, $context);

            // 更新消息审核状态
            $this->updateMessageModerationStatus($messageId, $result);

            return $result;
        } catch (\Exception $e) {
            Log::error('Async moderation failed', [
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * 更新消息审核状态
     */
    protected function updateMessageModerationStatus(int $messageId, ModerationResult $result): void
    {
        $status = match ($result->action) {
            'pass', 'replace' => 'approved',
            'reject' => 'rejected',
            'review' => 'review',
            default => 'approved',
        };

        \DB::table('rtm_messages')
            ->where('id', $messageId)
            ->update([
                'moderation_status' => $status,
                'moderation_labels' => json_encode($result->labels),
                'moderated_at' => now(),
            ]);
    }

    /**
     * 审核图片
     */
    public function moderateImage(string $imageUrl, ?string $senderType = null): ModerationResult
    {
        if ($senderType && in_array($senderType, $this->whitelistTypes)) {
            return ModerationResult::pass();
        }

        if (!$this->syncModerator) {
            return ModerationResult::pass();
        }

        try {
            return $this->syncModerator->moderateImage($imageUrl);
        } catch (\Exception $e) {
            Log::error('Image moderation failed', [
                'error' => $e->getMessage(),
                'image_url' => $imageUrl,
            ]);
            return ModerationResult::pass();
        }
    }

    /**
     * 检查审核是否启用
     */
    public function isEnabled(): bool
    {
        return $this->syncModerator !== null || $this->asyncModerator !== null;
    }

    /**
     * 获取同步审核器
     */
    public function getSyncModerator(): ?ContentModerator
    {
        return $this->syncModerator;
    }

    /**
     * 获取异步审核器
     */
    public function getAsyncModerator(): ?ContentModerator
    {
        return $this->asyncModerator;
    }
}
