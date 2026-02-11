<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 同步游标表 - 记录每个用户每个设备的消息同步位置
     * 支持多端登录场景下的消息漫游
     */
    public function up(): void
    {
        Schema::create('rtm_sync_cursors', function (Blueprint $table) {
            $table->bigIncrements('id');
            
            // 用户标识（多态）
            $table->string('user_type', 128);
            $table->unsignedBigInteger('user_id');
            
            // 设备标识
            $table->string('device_id', 64)->comment('设备唯一标识');
            $table->string('device_type', 32)->nullable()->comment('设备类型: ios, android, web, desktop');
            $table->string('device_name', 128)->nullable()->comment('设备名称');
            
            // 同步游标（全局）
            $table->unsignedBigInteger('last_sync_message_id')->default(0)->comment('最后同步的消息ID');
            $table->timestamp('last_sync_at')->nullable()->comment('最后同步时间');
            
            // 会话级别游标（JSON存储，key为conversation_id）
            $table->json('conversation_cursors')->nullable()->comment('会话级别的同步游标');
            
            // 设备状态
            $table->boolean('is_active')->default(true)->comment('设备是否活跃');
            $table->timestamp('last_active_at')->nullable()->comment('最后活跃时间');
            
            $table->timestamps();
            
            // 唯一约束：每个用户每个设备只有一条记录
            $table->unique(['user_type', 'user_id', 'device_id'], 'rtm_sync_cursors_user_device_unique');
            
            // 索引
            $table->index(['user_type', 'user_id'], 'rtm_sync_cursors_user_index');
            $table->index('device_id');
            $table->index('last_sync_at');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rtm_sync_cursors');
    }
};
