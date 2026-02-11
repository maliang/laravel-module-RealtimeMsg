<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * E2EE 端到端加密相关表结构
     * 实现简化版 Signal Protocol
     */
    public function up(): void
    {
        // 用户身份密钥表 (Identity Keys)
        // Ed25519 密钥对，用于身份验证和签名
        Schema::create('rtm_identity_keys', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 128);
            $table->unsignedBigInteger('user_id');
            $table->binary('public_key');              // Ed25519 公钥
            $table->binary('private_key_encrypted');   // 加密存储的私钥
            $table->string('key_id', 64)->unique();    // 密钥标识
            $table->timestamp('registered_at');
            $table->timestamps();
            
            $table->unique(['user_type', 'user_id']);
            $table->index('key_id');
        });

        // 预密钥表 (One-time Pre-Keys)
        // X25519 密钥对，用于 X3DH 密钥交换，每个只能使用一次
        Schema::create('rtm_pre_keys', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 128);
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('key_index');      // 预密钥索引
            $table->binary('public_key');              // X25519 公钥
            $table->binary('private_key_encrypted');   // 加密存储的私钥
            $table->boolean('is_used')->default(false);
            $table->timestamps();
            
            $table->unique(['user_type', 'user_id', 'key_index']);
            $table->index(['user_type', 'user_id', 'is_used']);
        });

        // 签名预密钥表 (Signed Pre-Key)
        // X25519 密钥对，由身份密钥签名，定期轮换
        Schema::create('rtm_signed_pre_keys', function (Blueprint $table) {
            $table->id();
            $table->string('user_type', 128);
            $table->unsignedBigInteger('user_id');
            $table->unsignedInteger('key_index');
            $table->binary('public_key');
            $table->binary('private_key_encrypted');
            $table->binary('signature');               // 身份密钥签名
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            
            $table->unique(['user_type', 'user_id', 'key_index']);
        });

        // 会话密钥表 (用于 Double Ratchet)
        // 存储与每个对话方的加密会话状态
        Schema::create('rtm_session_keys', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->string('user_type', 128);
            $table->unsignedBigInteger('user_id');
            $table->string('peer_type', 128);
            $table->unsignedBigInteger('peer_id');
            $table->binary('root_key_encrypted');      // 根密钥 (加密存储)
            $table->binary('chain_key_send_encrypted'); // 发送链密钥
            $table->binary('chain_key_recv_encrypted'); // 接收链密钥
            $table->binary('dh_public_key');           // 当前 DH 公钥
            $table->binary('dh_private_key_encrypted'); // 当前 DH 私钥
            $table->unsignedInteger('send_counter')->default(0);
            $table->unsignedInteger('recv_counter')->default(0);
            $table->unsignedInteger('prev_counter')->default(0);
            $table->json('skipped_keys')->nullable();  // 跳过的消息密钥
            $table->timestamps();
            
            $table->unique(['conversation_id', 'user_type', 'user_id']);
            $table->foreign('conversation_id')->references('id')->on('rtm_conversations')->onDelete('cascade');
        });

        // 加密消息元数据表
        // 存储加密消息的附加信息，用于解密
        Schema::create('rtm_encrypted_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->string('sender_key_id', 64);       // 发送者密钥ID
            $table->unsignedInteger('message_number'); // 消息序号
            $table->binary('ephemeral_key')->nullable(); // 临时公钥 (首次消息)
            $table->string('encryption_version', 16)->default('v1');
            $table->timestamps();
            
            $table->foreign('message_id')->references('id')->on('rtm_messages')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rtm_encrypted_messages');
        Schema::dropIfExists('rtm_session_keys');
        Schema::dropIfExists('rtm_signed_pre_keys');
        Schema::dropIfExists('rtm_pre_keys');
        Schema::dropIfExists('rtm_identity_keys');
    }
};
