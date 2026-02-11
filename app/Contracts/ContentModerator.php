<?php

namespace Modules\RealtimeMsg\Contracts;

/**
 * 内容审核接口
 */
interface ContentModerator
{
    /**
     * 获取审核器名称
     */
    public function getName(): string;

    /**
     * 审核文本内容
     *
     * @param string $content 内容
     * @param string $contentType 内容类型 (text, image, etc.)
     * @param array $context 上下文信息
     * @return ModerationResult
     */
    public function moderate(string $content, string $contentType = 'text', array $context = []): ModerationResult;

    /**
     * 审核图片
     *
     * @param string $imageUrl 图片URL
     * @return ModerationResult
     */
    public function moderateImage(string $imageUrl): ModerationResult;

    /**
     * 检查审核器是否可用
     */
    public function isAvailable(): bool;
}
