<?php

use Illuminate\Support\Facades\Route;
use Modules\RealtimeMsg\Http\Controllers\ConversationController;
use Modules\RealtimeMsg\Http\Controllers\MessageController;
use Modules\RealtimeMsg\Http\Controllers\PresenceController;
use Modules\RealtimeMsg\Http\Controllers\SyncController;
use Modules\RealtimeMsg\Http\Controllers\EncryptionController;
use Modules\RealtimeMsg\Http\Controllers\Admin\SensitiveWordController;

/*
 *--------------------------------------------------------------------------
 * 后台管理 API（使用 Lartrix Schema 组件）
 *--------------------------------------------------------------------------
 */
Route::prefix('api/admin/rtm')->middleware(['auth:admin', \Lartrix\Middleware\Authenticate::class])->group(function () {
    // 敏感词管理
    Route::resource('sensitive-words', SensitiveWordController::class)
        ->parameters(['sensitive-words' => 'id'])
        ->except(['create', 'edit']);
    Route::post('sensitive-words/import', [SensitiveWordController::class, 'import']);
    Route::post('sensitive-words/refresh-cache', [SensitiveWordController::class, 'refreshCache']);
});

/*
 *--------------------------------------------------------------------------
 * API Routes
 *--------------------------------------------------------------------------
 *
 * Here is where you can register API routes for your application. These
 * routes are loaded by the RouteServiceProvider within a group which
 * is assigned the "api" middleware group. Enjoy building your API!
 *
*/

Route::middleware(['auth:sanctum'])->prefix('rtm')->group(function () {
    // Conversation routes
    Route::get('conversations', [ConversationController::class, 'index']);
    Route::post('conversations', [ConversationController::class, 'store']);
    Route::get('conversations/{id}', [ConversationController::class, 'show']);
    Route::put('conversations/{id}', [ConversationController::class, 'update']);
    Route::delete('conversations/{id}', [ConversationController::class, 'destroy']);
    Route::get('conversations/{id}/participants', [ConversationController::class, 'participants']);
    Route::post('conversations/{id}/participants', [ConversationController::class, 'addParticipant']);
    Route::delete('conversations/{id}/participants/{pid}', [ConversationController::class, 'removeParticipant']);
    Route::put('conversations/{id}/settings', [ConversationController::class, 'updateSettings']);
    
    // Message routes
    Route::get('conversations/{id}/messages', [MessageController::class, 'index']);
    Route::post('conversations/{id}/messages', [MessageController::class, 'store']);
    Route::post('messages/{id}/revoke', [MessageController::class, 'revoke']);
    Route::post('conversations/{id}/read', [MessageController::class, 'markAsRead']);
    Route::post('read-all', [MessageController::class, 'markAllAsRead']);
    Route::get('messages/search', [MessageController::class, 'search']);
    
    // Presence routes
    Route::post('presence/heartbeat', [PresenceController::class, 'heartbeat']);
    Route::post('conversations/{id}/typing', [PresenceController::class, 'typing']);
    Route::get('presence/online', [PresenceController::class, 'online']);
    
    // Sync routes (消息漫游)
    Route::post('sync/register', [SyncController::class, 'register']);
    Route::get('sync/status', [SyncController::class, 'status']);
    Route::get('sync/global', [SyncController::class, 'syncGlobal']);
    Route::get('sync/conversation/{id}', [SyncController::class, 'syncConversation']);
    Route::get('sync/history/{id}', [SyncController::class, 'history']);
    Route::get('sync/pending', [SyncController::class, 'pending']);
    Route::get('sync/devices', [SyncController::class, 'devices']);
    Route::delete('sync/devices/{deviceId}', [SyncController::class, 'unregisterDevice']);
    Route::post('sync/reset', [SyncController::class, 'reset']);
    
    // Encryption routes (端到端加密)
    Route::prefix('encryption')->group(function () {
        Route::post('register', [EncryptionController::class, 'register']);
        Route::get('status', [EncryptionController::class, 'status']);
        Route::get('keys/{userType}/{userId}', [EncryptionController::class, 'getKeyBundle']);
        Route::post('session', [EncryptionController::class, 'establishSession']);
        Route::get('pre-keys/count', [EncryptionController::class, 'preKeyCount']);
        Route::post('pre-keys/replenish', [EncryptionController::class, 'replenishPreKeys']);
        Route::post('signed-pre-key/rotate', [EncryptionController::class, 'rotateSignedPreKey']);
    });
});
