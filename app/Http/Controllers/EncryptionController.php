<?php

namespace Modules\RealtimeMsg\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\RealtimeMsg\Contracts\Messageable;
use Modules\RealtimeMsg\Services\Crypto\EncryptionService;
use Modules\RealtimeMsg\Services\Crypto\KeyStorageService;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\IdentityKey;
use Modules\RealtimeMsg\Models\PreKey;

/**
 * EncryptionController - 加密 API 控制器
 * 
 * 提供端到端加密相关的 API 端点:
 * - 密钥注册
 * - 密钥包获取
 * - 会话建立
 * - 预密钥管理
 */
class EncryptionController extends Controller
{
    public function __construct(
        private EncryptionService $encryptionService,
        private KeyStorageService $keyStorageService
    ) {}

    /**
     * 注册用户加密密钥
     * 
     * POST /api/rtm/encryption/register
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'passphrase' => 'required|string|min:8',
        ]);
        
        $user = $this->getAuthenticatedUser($request);
        
        try {
            $result = $this->encryptionService->registerKeys(
                $user,
                $request->input('passphrase')
            );
            
            return response()->json([
                'success' => true,
                'data' => [
                    'identity_key_id' => $result['identity_key_id'],
                    'public_key' => $result['public_key'],
                ],
                'message' => 'Encryption keys registered successfully',
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 获取用户的密钥包
     * 
     * GET /api/rtm/encryption/keys/{userType}/{userId}
     * 
     * @param string $userType
     * @param int $userId
     * @return JsonResponse
     */
    public function getKeyBundle(string $userType, int $userId): JsonResponse
    {
        // 根据 userType 和 userId 获取用户
        $user = $this->resolveUser($userType, $userId);
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
            ], 404);
        }
        
        try {
            $bundle = $this->encryptionService->getKeyBundle($user);
            
            return response()->json([
                'success' => true,
                'data' => $bundle,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 建立加密会话
     * 
     * POST /api/rtm/encryption/session
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function establishSession(Request $request): JsonResponse
    {
        $request->validate([
            'conversation_id' => 'required|integer|exists:rtm_conversations,id',
            'recipient_type' => 'required|string',
            'recipient_id' => 'required|integer',
            'passphrase' => 'required|string',
        ]);
        
        $sender = $this->getAuthenticatedUser($request);
        $recipient = $this->resolveUser(
            $request->input('recipient_type'),
            $request->input('recipient_id')
        );
        
        if (!$recipient) {
            return response()->json([
                'success' => false,
                'message' => 'Recipient not found',
            ], 404);
        }
        
        $conversation = Conversation::find($request->input('conversation_id'));
        
        try {
            $session = $this->encryptionService->establishSession(
                $sender,
                $recipient,
                $conversation,
                $request->input('passphrase')
            );
            
            return response()->json([
                'success' => true,
                'data' => [
                    'session_id' => $session->id,
                    'status' => 'established',
                ],
                'message' => 'Encrypted session established successfully',
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 获取剩余预密钥数量
     * 
     * GET /api/rtm/encryption/pre-keys/count
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function preKeyCount(Request $request): JsonResponse
    {
        $user = $this->getAuthenticatedUser($request);
        
        $count = $this->keyStorageService->countAvailablePreKeys($user);
        $threshold = config('realtimemsg.encryption.pre_key_threshold', 20);
        
        return response()->json([
            'success' => true,
            'data' => [
                'count' => $count,
                'threshold' => $threshold,
                'needs_replenish' => $count < $threshold,
            ],
        ]);
    }

    /**
     * 补充预密钥
     * 
     * POST /api/rtm/encryption/pre-keys/replenish
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function replenishPreKeys(Request $request): JsonResponse
    {
        $request->validate([
            'passphrase' => 'required|string',
            'count' => 'nullable|integer|min:1|max:500',
        ]);
        
        $user = $this->getAuthenticatedUser($request);
        $count = $request->input('count', 100);
        
        // 获取当前最大索引
        $maxIndex = $this->keyStorageService->getMaxPreKeyIndex($user);
        
        // 生成新的预密钥
        $keyGenerator = app(\Modules\RealtimeMsg\Services\Crypto\KeyGeneratorService::class);
        $preKeys = $keyGenerator->generatePreKeys($maxIndex + 1, $count);
        
        // 存储预密钥
        $this->keyStorageService->storePreKeys($user, $preKeys, $request->input('passphrase'));
        
        // 清理敏感数据
        foreach ($preKeys as $preKey) {
            sodium_memzero($preKey['private_key']);
        }
        
        $newCount = $this->keyStorageService->countAvailablePreKeys($user);
        
        return response()->json([
            'success' => true,
            'data' => [
                'added' => $count,
                'total_available' => $newCount,
            ],
            'message' => "Added {$count} pre-keys successfully",
        ]);
    }

    /**
     * 检查用户是否已注册加密密钥
     * 
     * GET /api/rtm/encryption/status
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function status(Request $request): JsonResponse
    {
        $user = $this->getAuthenticatedUser($request);
        
        $identityKey = $this->keyStorageService->getIdentityKey($user);
        $signedPreKey = $this->keyStorageService->getSignedPreKey($user);
        $preKeyCount = $this->keyStorageService->countAvailablePreKeys($user);
        
        return response()->json([
            'success' => true,
            'data' => [
                'registered' => $identityKey !== null,
                'identity_key_id' => $identityKey?->key_id,
                'has_signed_pre_key' => $signedPreKey !== null,
                'signed_pre_key_expired' => $signedPreKey?->isExpired() ?? true,
                'pre_key_count' => $preKeyCount,
                'pre_key_threshold' => config('realtimemsg.encryption.pre_key_threshold', 20),
            ],
        ]);
    }

    /**
     * 轮换签名预密钥
     * 
     * POST /api/rtm/encryption/signed-pre-key/rotate
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function rotateSignedPreKey(Request $request): JsonResponse
    {
        $request->validate([
            'passphrase' => 'required|string',
        ]);
        
        $user = $this->getAuthenticatedUser($request);
        
        // 获取身份密钥
        $identityKey = $this->keyStorageService->getIdentityKey($user);
        if (!$identityKey) {
            return response()->json([
                'success' => false,
                'message' => 'User has not registered encryption keys',
            ], 400);
        }
        
        // 解密身份私钥
        try {
            $identityPrivate = $this->keyStorageService->decryptPrivateKey(
                $identityKey->private_key_encrypted,
                $request->input('passphrase')
            );
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid passphrase',
            ], 401);
        }
        
        // 获取当前签名预密钥的索引
        $currentSignedPreKey = $this->keyStorageService->getSignedPreKey($user);
        $newIndex = ($currentSignedPreKey?->key_index ?? 0) + 1;
        
        // 生成新的签名预密钥
        $keyGenerator = app(\Modules\RealtimeMsg\Services\Crypto\KeyGeneratorService::class);
        $signedPreKey = $keyGenerator->generateSignedPreKey($identityPrivate, $newIndex);
        
        // 存储新的签名预密钥
        $rotationDays = config('realtimemsg.encryption.signed_pre_key_rotation', 7);
        $this->keyStorageService->storeSignedPreKey($user, $signedPreKey, $request->input('passphrase'), $rotationDays);
        
        // 清理敏感数据
        sodium_memzero($identityPrivate);
        sodium_memzero($signedPreKey['private_key']);
        
        return response()->json([
            'success' => true,
            'data' => [
                'key_index' => $newIndex,
            ],
            'message' => 'Signed pre-key rotated successfully',
        ]);
    }

    /**
     * 获取当前认证用户
     * 
     * @param Request $request
     * @return Messageable
     * @throws \RuntimeException
     */
    private function getAuthenticatedUser(Request $request): Messageable
    {
        $user = $request->user();
        
        if (!$user instanceof Messageable) {
            throw new \RuntimeException('Authenticated user must implement Messageable interface');
        }
        
        return $user;
    }

    /**
     * 根据类型和ID解析用户
     * 
     * @param string $userType
     * @param int $userId
     * @return Messageable|null
     */
    private function resolveUser(string $userType, int $userId): ?Messageable
    {
        // 尝试解析用户类型
        // 支持完整类名或简短类名
        $modelClass = $userType;
        
        // 如果不是完整类名，尝试常见的命名空间
        if (!class_exists($modelClass)) {
            $possibleClasses = [
                "App\\Models\\{$userType}",
                "App\\{$userType}",
                $userType,
            ];
            
            foreach ($possibleClasses as $class) {
                if (class_exists($class)) {
                    $modelClass = $class;
                    break;
                }
            }
        }
        
        if (!class_exists($modelClass)) {
            return null;
        }
        
        $user = $modelClass::find($userId);
        
        if (!$user instanceof Messageable) {
            return null;
        }
        
        return $user;
    }
}
