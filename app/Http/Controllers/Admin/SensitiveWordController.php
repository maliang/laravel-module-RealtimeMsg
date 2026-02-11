<?php

namespace Modules\RealtimeMsg\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\RealtimeMsg\Models\SensitiveWord;
use Modules\RealtimeMsg\Moderators\KeywordModerator;
use Lartrix\Controllers\CrudController;

class SensitiveWordController extends CrudController
{
    protected function getModelClass(): string
    {
        return SensitiveWord::class;
    }

    protected function getResourceName(): string
    {
        return '敏感词';
    }

    protected function getDefaultOrder(): array
    {
        return ['id' => 'desc'];
    }

    protected function applySearch($query, Request $request): void
    {
        if ($request->filled('keyword')) {
            $query->where('word', 'like', '%' . $request->input('keyword') . '%');
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }
    }

    protected function getStoreRules(): array
    {
        return [
            'word' => 'required|string|max:64|unique:rtm_sensitive_words,word',
            'category' => 'required|string|in:spam,porn,violence,politics,ad,sensitive,custom',
            'action' => 'required|string|in:reject,replace,review',
            'replacement' => 'nullable|string|max:64',
            'is_active' => 'boolean',
        ];
    }

    protected function getUpdateRules(int $id): array
    {
        return [
            'word' => 'required|string|max:64|unique:rtm_sensitive_words,word,' . $id,
            'category' => 'required|string|in:spam,porn,violence,politics,ad,sensitive,custom',
            'action' => 'required|string|in:reject,replace,review',
            'replacement' => 'nullable|string|max:64',
            'is_active' => 'boolean',
        ];
    }

    protected function afterStore($model, array $validated): void
    {
        $this->clearCache();
    }

    protected function afterUpdate($model, array $validated): void
    {
        $this->clearCache();
    }

    protected function afterDelete($model): void
    {
        $this->clearCache();
    }

    /**
     * 批量导入敏感词
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'words' => 'required|array',
            'words.*' => 'required|string|max:64',
            'category' => 'required|string|in:spam,porn,violence,politics,ad,sensitive,custom',
            'action' => 'required|string|in:reject,replace,review',
        ]);

        $words = $request->input('words');
        $category = $request->input('category');
        $action = $request->input('action');
        $replacement = $request->input('replacement', '***');

        $imported = 0;
        $skipped = 0;

        foreach ($words as $word) {
            $word = trim($word);
            if (empty($word)) {
                continue;
            }

            $exists = SensitiveWord::where('word', $word)->exists();
            if ($exists) {
                $skipped++;
                continue;
            }

            SensitiveWord::create([
                'word' => $word,
                'category' => $category,
                'action' => $action,
                'replacement' => $replacement,
                'is_active' => true,
            ]);
            $imported++;
        }

        $this->clearCache();

        return success([
            'imported' => $imported,
            'skipped' => $skipped,
        ], "导入完成：成功 {$imported} 个，跳过 {$skipped} 个");
    }

    /**
     * 清除缓存
     */
    public function clearCache(): void
    {
        (new KeywordModerator())->clearCache();
    }

    /**
     * 刷新缓存
     */
    public function refreshCache(): JsonResponse
    {
        (new KeywordModerator())->refreshCache();
        return success(null, '缓存已刷新');
    }
}
