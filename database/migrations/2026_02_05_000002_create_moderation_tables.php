<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rtm_sensitive_words', function (Blueprint $table) {
            $table->bigIncrements('id');
            
            // 敏感词
            $table->string('word', 64)->unique();
            
            // 分类: spam, porn, violence, politics, ad, sensitive, custom
            $table->string('category', 32)->default('custom');
            
            // 处理方式: reject(拒绝), replace(替换), review(人工审核)
            $table->string('action', 16)->default('reject');
            
            // 替换文本
            $table->string('replacement', 64)->default('***');
            
            // 是否启用
            $table->boolean('is_active')->default(true);
            
            $table->timestamps();
            
            // 索引
            $table->index('category');
            $table->index('action');
            $table->index('is_active');
        });

        // 扩展 messages 表添加审核字段
        Schema::table('rtm_messages', function (Blueprint $table) {
            $table->string('moderation_status', 16)->default('approved')->after('mentions')
                ->comment('pending, approved, rejected, review');
            $table->json('moderation_labels')->nullable()->after('moderation_status');
            $table->timestamp('moderated_at')->nullable()->after('moderation_labels');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rtm_messages', function (Blueprint $table) {
            $table->dropColumn(['moderation_status', 'moderation_labels', 'moderated_at']);
        });
        
        Schema::dropIfExists('rtm_sensitive_words');
    }
};
