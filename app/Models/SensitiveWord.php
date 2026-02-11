<?php

namespace Modules\RealtimeMsg\Models;

use Illuminate\Database\Eloquent\Model;

class SensitiveWord extends Model
{
    protected $table = 'rtm_sensitive_words';

    protected $fillable = [
        'word',
        'category',
        'action',
        'replacement',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * 作用域：仅启用的
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * 作用域：按分类
     */
    public function scopeOfCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    /**
     * 作用域：按动作类型
     */
    public function scopeOfAction($query, string $action)
    {
        return $query->where('action', $action);
    }
}
