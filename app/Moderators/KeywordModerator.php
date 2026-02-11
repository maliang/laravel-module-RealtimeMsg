<?php

namespace Modules\RealtimeMsg\Moderators;

use Modules\RealtimeMsg\Contracts\ContentModerator;
use Modules\RealtimeMsg\Contracts\ModerationResult;
use Modules\RealtimeMsg\Models\SensitiveWord;
use Illuminate\Support\Facades\Cache;

/**
 * 本地敏感词审核器
 */
class KeywordModerator implements ContentModerator
{
    /**
     * 缓存键
     */
    protected string $cacheKey = 'rtm:sensitive_words';

    /**
     * 缓存时间（秒）
     */
    protected int $cacheTtl = 3600;

    public function getName(): string
    {
        return 'keyword';
    }

    public function moderate(string $content, string $contentType = 'text', array $context = []): ModerationResult
    {
        if ($contentType !== 'text') {
            return ModerationResult::pass();
        }

        $words = $this->getSensitiveWords();

        if (empty($words)) {
            return ModerationResult::pass();
        }

        $matchedWords = [];
        $replacedContent = $content;
        $shouldReject = false;
        $shouldReview = false;
        $labels = [];

        foreach ($words as $word) {
            if (mb_stripos($content, $word['word']) !== false) {
                $matchedWords[] = $word;
                $labels[] = $word['category'];

                switch ($word['action']) {
                    case 'reject':
                        $shouldReject = true;
                        break;
                    case 'review':
                        $shouldReview = true;
                        break;
                    case 'replace':
                        $replacedContent = str_ireplace(
                            $word['word'],
                            $word['replacement'] ?? '***',
                            $replacedContent
                        );
                        break;
                }
            }
        }

        $labels = array_unique($labels);

        // 优先级：reject > review > replace > pass
        if ($shouldReject) {
            return ModerationResult::reject(
                '内容包含违禁词',
                $labels
            );
        }

        if ($shouldReview) {
            return ModerationResult::review(
                '内容需要人工审核',
                $labels,
                0.8
            );
        }

        if ($replacedContent !== $content) {
            return ModerationResult::replace($replacedContent, $labels);
        }

        return ModerationResult::pass();
    }

    public function moderateImage(string $imageUrl): ModerationResult
    {
        // 本地敏感词审核器不支持图片审核
        return ModerationResult::pass();
    }

    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * 获取敏感词列表（带缓存）
     */
    protected function getSensitiveWords(): array
    {
        return Cache::remember($this->cacheKey, $this->cacheTtl, function () {
            return SensitiveWord::active()
                ->select(['word', 'category', 'action', 'replacement'])
                ->get()
                ->toArray();
        });
    }

    /**
     * 清除缓存
     */
    public function clearCache(): void
    {
        Cache::forget($this->cacheKey);
    }

    /**
     * 刷新缓存
     */
    public function refreshCache(): array
    {
        $this->clearCache();
        return $this->getSensitiveWords();
    }
}
