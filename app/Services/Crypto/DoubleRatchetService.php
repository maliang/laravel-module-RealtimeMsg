<?php

namespace Modules\RealtimeMsg\Services\Crypto;

use RuntimeException;

/**
 * DoubleRatchetService - 双棘轮算法服务
 * 
 * 实现 Signal Protocol 的 Double Ratchet 算法
 * 提供前向保密和后向保密
 * 
 * 双棘轮包含:
 * - DH Ratchet: 每次收到新的 DH 公钥时步进
 * - Symmetric Ratchet: 每条消息步进，生成消息密钥
 */
class DoubleRatchetService
{
    private const INFO_PREFIX = 'RealtimeMsg_Ratchet_';
    private const ROOT_KEY_INFO = 'RootKey';
    private const CHAIN_KEY_INFO = 'ChainKey';
    private const MESSAGE_KEY_INFO = 'MessageKey';
    
    // 密钥长度
    private const KEY_LENGTH = 32;
    
    // AEAD 相关常量
    private const NONCE_LENGTH = 24; // XSalsa20-Poly1305 nonce 长度

    public function __construct(
        private KeyGeneratorService $keyGenerator,
        private X3DHService $x3dh
    ) {}

    /**
     * 初始化发送方会话 (Alice)
     * 在 X3DH 完成后调用
     * 
     * @param string $sharedSecret X3DH 产生的共享密钥
     * @param string $bobSignedPreKeyPublic Bob 的签名预密钥公钥
     * @return array{root_key: string, chain_key: string, dh_key_pair: array}
     */
    public function initializeSender(
        string $sharedSecret,
        string $bobSignedPreKeyPublic
    ): array {
        // 生成 Alice 的 DH 密钥对
        $dhKeyPair = $this->keyGenerator->generateKeyPair();
        
        // 执行 DH 计算
        $dhOutput = $this->x3dh->dh($dhKeyPair['private_key'], $bobSignedPreKeyPublic);
        
        // 派生根密钥和发送链密钥
        $keys = $this->kdfRootKey($sharedSecret, $dhOutput);
        
        sodium_memzero($dhOutput);
        
        return [
            'root_key' => $keys['root_key'],
            'chain_key' => $keys['chain_key'],
            'dh_key_pair' => $dhKeyPair,
        ];
    }

    /**
     * 初始化接收方会话 (Bob)
     * 在收到 Alice 的首条消息时调用
     * 
     * @param string $sharedSecret X3DH 产生的共享密钥
     * @param string $bobSignedPreKeyPrivate Bob 的签名预密钥私钥
     * @param string $bobSignedPreKeyPublic Bob 的签名预密钥公钥
     * @return array{root_key: string, chain_key: string, dh_key_pair: array}
     */
    public function initializeReceiver(
        string $sharedSecret,
        string $bobSignedPreKeyPrivate,
        string $bobSignedPreKeyPublic
    ): array {
        return [
            'root_key' => $sharedSecret,
            'chain_key' => '', // 接收方初始没有发送链密钥
            'dh_key_pair' => [
                'public_key' => $bobSignedPreKeyPublic,
                'private_key' => $bobSignedPreKeyPrivate,
            ],
        ];
    }

    /**
     * DH Ratchet 步进
     * 当收到新的 DH 公钥时调用
     * 
     * @param string $rootKey 当前根密钥
     * @param string $dhPrivate 当前 DH 私钥
     * @param string $dhPublicReceived 收到的 DH 公钥
     * @return array{root_key: string, chain_key: string, dh_key_pair: array}
     */
    public function dhRatchet(
        string $rootKey,
        string $dhPrivate,
        string $dhPublicReceived
    ): array {
        // 使用收到的公钥计算 DH
        $dhOutput = $this->x3dh->dh($dhPrivate, $dhPublicReceived);
        
        // 派生新的根密钥和接收链密钥
        $recvKeys = $this->kdfRootKey($rootKey, $dhOutput);
        
        // 生成新的 DH 密钥对
        $newDhKeyPair = $this->keyGenerator->generateKeyPair();
        
        // 使用新密钥对计算 DH
        $dhOutput2 = $this->x3dh->dh($newDhKeyPair['private_key'], $dhPublicReceived);
        
        // 派生新的根密钥和发送链密钥
        $sendKeys = $this->kdfRootKey($recvKeys['root_key'], $dhOutput2);
        
        sodium_memzero($dhOutput);
        sodium_memzero($dhOutput2);
        
        return [
            'root_key' => $sendKeys['root_key'],
            'chain_key_recv' => $recvKeys['chain_key'],
            'chain_key_send' => $sendKeys['chain_key'],
            'dh_key_pair' => $newDhKeyPair,
        ];
    }

    /**
     * 对称 Ratchet 步进
     * 每条消息调用，生成消息密钥
     * 
     * @param string $chainKey 当前链密钥
     * @return array{chain_key: string, message_key: string}
     */
    public function symmetricRatchet(string $chainKey): array
    {
        // 派生消息密钥
        $messageKey = $this->kdfChainKey($chainKey, self::MESSAGE_KEY_INFO);
        
        // 派生新的链密钥
        $newChainKey = $this->kdfChainKey($chainKey, self::CHAIN_KEY_INFO);
        
        return [
            'chain_key' => $newChainKey,
            'message_key' => $messageKey,
        ];
    }

    /**
     * 加密消息
     * 使用 XSalsa20-Poly1305 (AEAD)
     * 
     * @param string $messageKey 消息密钥
     * @param string $plaintext 明文
     * @param string $associatedData 关联数据 (用于 AEAD)
     * @return string 密文 (nonce + ciphertext)
     */
    public function encrypt(string $messageKey, string $plaintext, string $associatedData = ''): string
    {
        // 生成随机 nonce
        $nonce = random_bytes(self::NONCE_LENGTH);
        
        // 如果有关联数据，将其哈希后附加到明文
        if ($associatedData !== '') {
            $adHash = sodium_crypto_generichash($associatedData, '', 32);
            $plaintext = $adHash . $plaintext;
        }
        
        // 加密
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $messageKey);
        
        return $nonce . $ciphertext;
    }

    /**
     * 解密消息
     * 
     * @param string $messageKey 消息密钥
     * @param string $ciphertext 密文 (nonce + ciphertext)
     * @param string $associatedData 关联数据
     * @return string 明文
     * @throws RuntimeException 解密失败
     */
    public function decrypt(string $messageKey, string $ciphertext, string $associatedData = ''): string
    {
        if (strlen($ciphertext) < self::NONCE_LENGTH) {
            throw new RuntimeException('Invalid ciphertext: too short');
        }
        
        // 提取 nonce 和实际密文
        $nonce = substr($ciphertext, 0, self::NONCE_LENGTH);
        $actualCiphertext = substr($ciphertext, self::NONCE_LENGTH);
        
        // 解密
        $plaintext = sodium_crypto_secretbox_open($actualCiphertext, $nonce, $messageKey);
        
        if ($plaintext === false) {
            throw new RuntimeException('Decryption failed: invalid ciphertext or key');
        }
        
        // 如果有关联数据，验证并移除哈希
        if ($associatedData !== '') {
            if (strlen($plaintext) < 32) {
                throw new RuntimeException('Invalid plaintext: missing associated data hash');
            }
            
            $adHash = substr($plaintext, 0, 32);
            $expectedHash = sodium_crypto_generichash($associatedData, '', 32);
            
            if (!$this->keyGenerator->constantTimeEquals($adHash, $expectedHash)) {
                throw new RuntimeException('Associated data verification failed');
            }
            
            $plaintext = substr($plaintext, 32);
        }
        
        return $plaintext;
    }

    /**
     * 根密钥 KDF
     * 从根密钥和 DH 输出派生新的根密钥和链密钥
     * 
     * @param string $rootKey 当前根密钥
     * @param string $dhOutput DH 计算结果
     * @return array{root_key: string, chain_key: string}
     */
    private function kdfRootKey(string $rootKey, string $dhOutput): array
    {
        $input = $rootKey . $dhOutput;
        
        // 派生 64 字节，前 32 字节为新根密钥，后 32 字节为链密钥
        $derived = $this->x3dh->hkdf($input, 64, self::ROOT_KEY_INFO);
        
        sodium_memzero($input);
        
        return [
            'root_key' => substr($derived, 0, self::KEY_LENGTH),
            'chain_key' => substr($derived, self::KEY_LENGTH, self::KEY_LENGTH),
        ];
    }

    /**
     * 链密钥 KDF
     * 从链密钥派生消息密钥或新链密钥
     * 
     * @param string $chainKey 当前链密钥
     * @param string $info 派生信息
     * @return string 派生密钥
     */
    private function kdfChainKey(string $chainKey, string $info): string
    {
        return sodium_crypto_generichash($info, $chainKey, self::KEY_LENGTH);
    }

    /**
     * 跳过消息密钥
     * 当消息乱序到达时，需要跳过一些消息密钥
     * 
     * @param string $chainKey 当前链密钥
     * @param int $currentCounter 当前计数器
     * @param int $targetCounter 目标计数器
     * @param int $maxSkip 最大跳过数量
     * @return array{chain_key: string, skipped_keys: array<int, string>}
     * @throws RuntimeException 跳过数量超过限制
     */
    public function skipMessageKeys(
        string $chainKey,
        int $currentCounter,
        int $targetCounter,
        int $maxSkip = 1000
    ): array {
        $skip = $targetCounter - $currentCounter;
        
        if ($skip > $maxSkip) {
            throw new RuntimeException("Too many skipped messages: {$skip} > {$maxSkip}");
        }
        
        $skippedKeys = [];
        
        for ($i = $currentCounter; $i < $targetCounter; $i++) {
            $result = $this->symmetricRatchet($chainKey);
            $skippedKeys[$i] = $result['message_key'];
            $chainKey = $result['chain_key'];
        }
        
        return [
            'chain_key' => $chainKey,
            'skipped_keys' => $skippedKeys,
        ];
    }
}
