<?php

namespace Modules\RealtimeMsg\Services\Crypto;

use Modules\RealtimeMsg\Contracts\Messageable;
use Modules\RealtimeMsg\Models\IdentityKey;
use Modules\RealtimeMsg\Models\PreKey;
use Modules\RealtimeMsg\Models\SignedPreKey;
use Modules\RealtimeMsg\Models\SessionKey;
use Modules\RealtimeMsg\Models\Conversation;
use RuntimeException;

/**
 * KeyStorageService - 密钥存储服务
 * 
 * 负责密钥的加密存储和检索
 * 私钥使用用户的 passphrase 加密后存储
 */
class KeyStorageService
{
    private const ENCRYPTION_ALGO = 'aes-256-gcm';
    private const KEY_DERIVATION_ITERATIONS = 100000;
    private const SALT_LENGTH = 16;
    private const IV_LENGTH = 12; // GCM 推荐 IV 长度
    private const TAG_LENGTH = 16;

    /**
     * 加密私钥存储
     * 使用用户 passphrase 派生密钥进行加密
     * 
     * @param string $privateKey 私钥
     * @param string $passphrase 用户密码短语
     * @return string 加密后的私钥 (salt + iv + tag + ciphertext)
     */
    public function encryptPrivateKey(string $privateKey, string $passphrase): string
    {
        // 生成随机盐值
        $salt = random_bytes(self::SALT_LENGTH);
        
        // 使用 PBKDF2 派生加密密钥
        $encryptionKey = $this->deriveKey($passphrase, $salt);
        
        // 生成随机 IV
        $iv = random_bytes(self::IV_LENGTH);
        
        // 使用 AES-256-GCM 加密
        $ciphertext = openssl_encrypt(
            $privateKey,
            self::ENCRYPTION_ALGO,
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );
        
        if ($ciphertext === false) {
            throw new RuntimeException('Failed to encrypt private key');
        }
        
        // 清理敏感数据
        sodium_memzero($encryptionKey);
        
        // 返回: salt + iv + tag + ciphertext
        return $salt . $iv . $tag . $ciphertext;
    }

    /**
     * 解密私钥
     * 
     * @param string $encryptedKey 加密的私钥
     * @param string $passphrase 用户密码短语
     * @return string 解密后的私钥
     * @throws RuntimeException 解密失败
     */
    public function decryptPrivateKey(string $encryptedKey, string $passphrase): string
    {
        $minLength = self::SALT_LENGTH + self::IV_LENGTH + self::TAG_LENGTH;
        if (strlen($encryptedKey) < $minLength) {
            throw new RuntimeException('Invalid encrypted key: too short');
        }
        
        // 提取各部分
        $salt = substr($encryptedKey, 0, self::SALT_LENGTH);
        $iv = substr($encryptedKey, self::SALT_LENGTH, self::IV_LENGTH);
        $tag = substr($encryptedKey, self::SALT_LENGTH + self::IV_LENGTH, self::TAG_LENGTH);
        $ciphertext = substr($encryptedKey, $minLength);
        
        // 派生解密密钥
        $encryptionKey = $this->deriveKey($passphrase, $salt);
        
        // 解密
        $privateKey = openssl_decrypt(
            $ciphertext,
            self::ENCRYPTION_ALGO,
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );
        
        // 清理敏感数据
        sodium_memzero($encryptionKey);
        
        if ($privateKey === false) {
            throw new RuntimeException('Failed to decrypt private key: invalid passphrase or corrupted data');
        }
        
        return $privateKey;
    }

    /**
     * 存储身份密钥
     * 
     * @param Messageable $user 用户
     * @param array $keyPair 密钥对
     * @param string $passphrase 密码短语
     * @return IdentityKey
     */
    public function storeIdentityKey(Messageable $user, array $keyPair, string $passphrase): IdentityKey
    {
        $encryptedPrivateKey = $this->encryptPrivateKey($keyPair['private_key'], $passphrase);
        
        return IdentityKey::create([
            'user_type' => $user->getMessageableType(),
            'user_id' => $user->getMessageableId(),
            'public_key' => $keyPair['public_key'],
            'private_key_encrypted' => $encryptedPrivateKey,
            'key_id' => $keyPair['key_id'],
            'registered_at' => now(),
        ]);
    }

    /**
     * 获取用户的身份密钥
     * 
     * @param Messageable $user 用户
     * @return IdentityKey|null
     */
    public function getIdentityKey(Messageable $user): ?IdentityKey
    {
        return IdentityKey::forUser(
            $user->getMessageableType(),
            $user->getMessageableId()
        )->first();
    }

    /**
     * 存储预密钥
     * 
     * @param Messageable $user 用户
     * @param array $preKeys 预密钥数组
     * @param string $passphrase 密码短语
     */
    public function storePreKeys(Messageable $user, array $preKeys, string $passphrase): void
    {
        $userType = $user->getMessageableType();
        $userId = $user->getMessageableId();
        
        foreach ($preKeys as $preKey) {
            $encryptedPrivateKey = $this->encryptPrivateKey($preKey['private_key'], $passphrase);
            
            PreKey::create([
                'user_type' => $userType,
                'user_id' => $userId,
                'key_index' => $preKey['index'],
                'public_key' => $preKey['public_key'],
                'private_key_encrypted' => $encryptedPrivateKey,
                'is_used' => false,
            ]);
        }
    }

    /**
     * 存储签名预密钥
     * 
     * @param Messageable $user 用户
     * @param array $signedPreKey 签名预密钥
     * @param string $passphrase 密码短语
     * @param int|null $expirationDays 过期天数
     * @return SignedPreKey
     */
    public function storeSignedPreKey(
        Messageable $user,
        array $signedPreKey,
        string $passphrase,
        ?int $expirationDays = null
    ): SignedPreKey {
        $encryptedPrivateKey = $this->encryptPrivateKey($signedPreKey['private_key'], $passphrase);
        
        $expiresAt = $expirationDays ? now()->addDays($expirationDays) : null;
        
        return SignedPreKey::create([
            'user_type' => $user->getMessageableType(),
            'user_id' => $user->getMessageableId(),
            'key_index' => $signedPreKey['index'],
            'public_key' => $signedPreKey['public_key'],
            'private_key_encrypted' => $encryptedPrivateKey,
            'signature' => $signedPreKey['signature'],
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * 获取并消费一个预密钥
     * 
     * @param Messageable $user 用户
     * @return PreKey|null
     */
    public function consumePreKey(Messageable $user): ?PreKey
    {
        $preKey = PreKey::getNextAvailable(
            $user->getMessageableType(),
            $user->getMessageableId()
        );
        
        if ($preKey) {
            $preKey->markUsed();
        }
        
        return $preKey;
    }

    /**
     * 获取用户当前的签名预密钥
     * 
     * @param Messageable $user 用户
     * @return SignedPreKey|null
     */
    public function getSignedPreKey(Messageable $user): ?SignedPreKey
    {
        return SignedPreKey::getCurrentForUser(
            $user->getMessageableType(),
            $user->getMessageableId()
        );
    }

    /**
     * 存储/更新会话密钥
     * 
     * @param SessionKey $session 会话密钥
     */
    public function storeSessionKey(SessionKey $session): void
    {
        $session->save();
    }

    /**
     * 获取会话密钥
     * 
     * @param Conversation $conversation 会话
     * @param Messageable $user 用户
     * @return SessionKey|null
     */
    public function getSessionKey(Conversation $conversation, Messageable $user): ?SessionKey
    {
        return SessionKey::getSession(
            $conversation->id,
            $user->getMessageableType(),
            $user->getMessageableId()
        );
    }

    /**
     * 创建新的会话密钥
     * 
     * @param Conversation $conversation 会话
     * @param Messageable $user 用户
     * @param Messageable $peer 对方
     * @param array $sessionData 会话数据
     * @param string $passphrase 密码短语
     * @return SessionKey
     */
    public function createSessionKey(
        Conversation $conversation,
        Messageable $user,
        Messageable $peer,
        array $sessionData,
        string $passphrase
    ): SessionKey {
        return SessionKey::create([
            'conversation_id' => $conversation->id,
            'user_type' => $user->getMessageableType(),
            'user_id' => $user->getMessageableId(),
            'peer_type' => $peer->getMessageableType(),
            'peer_id' => $peer->getMessageableId(),
            'root_key_encrypted' => $this->encryptPrivateKey($sessionData['root_key'], $passphrase),
            'chain_key_send_encrypted' => $this->encryptPrivateKey($sessionData['chain_key_send'] ?? '', $passphrase),
            'chain_key_recv_encrypted' => $this->encryptPrivateKey($sessionData['chain_key_recv'] ?? '', $passphrase),
            'dh_public_key' => $sessionData['dh_public_key'],
            'dh_private_key_encrypted' => $this->encryptPrivateKey($sessionData['dh_private_key'], $passphrase),
            'send_counter' => 0,
            'recv_counter' => 0,
            'prev_counter' => 0,
            'skipped_keys' => [],
        ]);
    }

    /**
     * 更新会话密钥
     * 
     * @param SessionKey $session 会话密钥
     * @param array $sessionData 新的会话数据
     * @param string $passphrase 密码短语
     */
    public function updateSessionKey(SessionKey $session, array $sessionData, string $passphrase): void
    {
        $updateData = [];
        
        if (isset($sessionData['root_key'])) {
            $updateData['root_key_encrypted'] = $this->encryptPrivateKey($sessionData['root_key'], $passphrase);
        }
        if (isset($sessionData['chain_key_send'])) {
            $updateData['chain_key_send_encrypted'] = $this->encryptPrivateKey($sessionData['chain_key_send'], $passphrase);
        }
        if (isset($sessionData['chain_key_recv'])) {
            $updateData['chain_key_recv_encrypted'] = $this->encryptPrivateKey($sessionData['chain_key_recv'], $passphrase);
        }
        if (isset($sessionData['dh_public_key'])) {
            $updateData['dh_public_key'] = $sessionData['dh_public_key'];
        }
        if (isset($sessionData['dh_private_key'])) {
            $updateData['dh_private_key_encrypted'] = $this->encryptPrivateKey($sessionData['dh_private_key'], $passphrase);
        }
        
        if (!empty($updateData)) {
            $session->update($updateData);
        }
    }

    /**
     * 统计用户剩余预密钥数量
     * 
     * @param Messageable $user 用户
     * @return int
     */
    public function countAvailablePreKeys(Messageable $user): int
    {
        return PreKey::countAvailable(
            $user->getMessageableType(),
            $user->getMessageableId()
        );
    }

    /**
     * 获取用户预密钥的最大索引
     * 
     * @param Messageable $user 用户
     * @return int
     */
    public function getMaxPreKeyIndex(Messageable $user): int
    {
        $maxKey = PreKey::forUser(
            $user->getMessageableType(),
            $user->getMessageableId()
        )->max('key_index');
        
        return $maxKey ?? 0;
    }

    /**
     * 从密码短语派生加密密钥
     * 
     * @param string $passphrase 密码短语
     * @param string $salt 盐值
     * @return string 派生密钥
     */
    private function deriveKey(string $passphrase, string $salt): string
    {
        return hash_pbkdf2(
            'sha256',
            $passphrase,
            $salt,
            self::KEY_DERIVATION_ITERATIONS,
            32,
            true
        );
    }
}
