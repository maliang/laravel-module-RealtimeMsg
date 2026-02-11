<?php

namespace Modules\RealtimeMsg\Contracts;

/**
 * 审核结果
 */
class ModerationResult
{
    /**
     * 是否通过审核
     */
    public bool $passed;

    /**
     * 处理动作: pass, review, reject, replace
     */
    public string $action;

    /**
     * 违规标签: spam, porn, violence, politics, ad, sensitive
     */
    public array $labels = [];

    /**
     * 拒绝/审核原因
     */
    public ?string $reason;

    /**
     * 置信度分数 0-1
     */
    public float $score = 0.0;

    /**
     * 详细信息
     */
    public array $details = [];

    /**
     * 替换后的内容（当 action = replace 时）
     */
    public ?string $replacedContent = null;

    public function __construct(
        bool $passed = true,
        string $action = 'pass',
        array $labels = [],
        ?string $reason = null,
        float $score = 0.0,
        array $details = [],
        ?string $replacedContent = null
    ) {
        $this->passed = $passed;
        $this->action = $action;
        $this->labels = $labels;
        $this->reason = $reason;
        $this->score = $score;
        $this->details = $details;
        $this->replacedContent = $replacedContent;
    }

    /**
     * 创建通过结果
     */
    public static function pass(): self
    {
        return new self(true, 'pass');
    }

    /**
     * 创建拒绝结果
     */
    public static function reject(string $reason, array $labels = []): self
    {
        return new self(false, 'reject', $labels, $reason, 1.0);
    }

    /**
     * 创建需要人工审核结果
     */
    public static function review(string $reason, array $labels = [], float $score = 0.5): self
    {
        return new self(false, 'review', $labels, $reason, $score);
    }

    /**
     * 创建替换结果
     */
    public static function replace(string $replacedContent, array $labels = []): self
    {
        return new self(true, 'replace', $labels, null, 0.0, [], $replacedContent);
    }
}
