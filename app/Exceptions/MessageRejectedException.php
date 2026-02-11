<?php

namespace Modules\RealtimeMsg\Exceptions;

use Exception;

/**
 * 消息被拒绝异常（内容审核未通过）
 */
class MessageRejectedException extends Exception
{
    /**
     * 违规标签
     */
    protected array $labels;

    public function __construct(string $message = '消息包含违规内容', array $labels = [], int $code = 422)
    {
        parent::__construct($message, $code);
        $this->labels = $labels;
    }

    /**
     * 获取违规标签
     */
    public function getLabels(): array
    {
        return $this->labels;
    }

    /**
     * 转换为数组（用于 API 响应）
     */
    public function toArray(): array
    {
        return [
            'message' => $this->getMessage(),
            'labels' => $this->labels,
        ];
    }
}
