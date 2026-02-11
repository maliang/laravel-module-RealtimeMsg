<?php

namespace Modules\RealtimeMsg\Services\Crypto;

use RuntimeException;

/**
 * KeyGeneratorService - 密钥生成服务
 * 
 * 使用 libsodium 生成各类加密密钥:
 * - Ed25519 身份密钥对 (用于签名)
 * - X25519 密钥对 (用于 DH 密钥交换)
 * - 预密钥和签名预密钥
 */
class KeyGeneratorService
{
    /**
     * 生成 Ed25519 身份密钥对
     * 用于身份验证和签名
     * 
     * @return array{public_key: string, private_key: string, key_id: string}
     */
    public function generateIdentityKeyPair(): array
    {
        // 生成 Ed25519 签名密钥对
        $keyPair = sodium_crypto_sign_keypair();
        $publicKey = sodium_crypto_sign_publickey($keyPair);
        $privateKey = sodium_crypto_sign_secretkey($keyPair);
        
        // 生成唯一的密钥标识 (公钥的 SHA256 哈希前16字节的十六进制)
        $keyId = bin2hex(substr(sodium_crypto_generichash($publicKey, '', 16), 0, 16));
        
        // 清理密钥对内存
        sodium_memzero($keyPair);
        
        return [
            'public_key' => $publicKey,
            'private_key' => $privateKey,
            'key_id' => $keyId,
        ];
    }

    /**
     * 生成 X25519 密钥对
     * 用于 Diffie-Hellman 密钥交换
     * 
     * @return array{public_key: string, private_key: string}
     */
    public function generateKeyPair(): array
    {
        // 生成 X25519 密钥对 (用于 DH)
        $keyPair = sodium_crypto_box_keypair();
        $publicKey = sodium_crypto_box_publickey($keyPair);
        $privateKey = sodium_crypto_box_secretkey($keyPair);
        
        // 清理密钥对内存
        sodium_memzero($keyPair);
        
        return [
            'public_key' => $publicKey,
            'private_key' => $privateKey,
        ];
    }

    /**
     * 生成预密钥包
     * 每个预密钥只能使用一次
     * 
     * @param int $startIndex 起始索引
     * @param int $count 生成数量 (默认100个)
     * @return array<int, array{public_key: string, private_key: string, index: int}>
     */
    public function generatePreKeys(int $startIndex, int $count = 100): array
    {
        $preKeys = [];
        
        for ($i = 0; $i < $count; $i++) {
            $keyPair = $this->generateKeyPair();
            $preKeys[] = [
                'index' => $startIndex + $i,
                'public_key' => $keyPair['public_key'],
                'private_key' => $keyPair['private_key'],
            ];
        }
        
        return $preKeys;
    }

    /**
     * 生成签名预密钥
     * X25519 密钥对，由身份密钥签名
     * 
     * @param string $identityPrivateKey Ed25519 私钥
     * @param int $index 密钥索引
     * @return array{public_key: string, private_key: string, signature: string, index: int}
     */
    public function generateSignedPreKey(string $identityPrivateKey, int $index): array
    {
        // 生成 X25519 密钥对
        $keyPair = $this->generateKeyPair();
        
        // 使用身份私钥签名公钥
        $signature = $this->sign($identityPrivateKey, $keyPair['public_key']);
        
        return [
            'index' => $index,
            'public_key' => $keyPair['public_key'],
            'private_key' => $keyPair['private_key'],
            'signature' => $signature,
        ];
    }

    /**
     * 使用 Ed25519 私钥签名数据
     * 
     * @param string $privateKey Ed25519 私钥
     * @param string $data 要签名的数据
     * @return string 签名
     */
    public function sign(string $privateKey, string $data): string
    {
        return sodium_crypto_sign_detached($data, $privateKey);
    }

    /**
     * 验证 Ed25519 签名
     * 
     * @param string $publicKey Ed25519 公钥
     * @param string $data 原始数据
     * @param string $signature 签名
     * @return bool 验证结果
     */
    public function verify(string $publicKey, string $data, string $signature): bool
    {
        try {
            return sodium_crypto_sign_verify_detached($signature, $data, $publicKey);
        } catch (\SodiumException $e) {
            return false;
        }
    }

    /**
     * 将 Ed25519 公钥转换为 X25519 公钥
     * 用于混合使用签名密钥和 DH 密钥
     * 
     * @param string $ed25519PublicKey Ed25519 公钥
     * @return string X25519 公钥
     */
    public function ed25519ToX25519Public(string $ed25519PublicKey): string
    {
        return sodium_crypto_sign_ed25519_pk_to_curve25519($ed25519PublicKey);
    }

    /**
     * 将 Ed25519 私钥转换为 X25519 私钥
     * 
     * @param string $ed25519PrivateKey Ed25519 私钥
     * @return string X25519 私钥
     */
    public function ed25519ToX25519Private(string $ed25519PrivateKey): string
    {
        return sodium_crypto_sign_ed25519_sk_to_curve25519($ed25519PrivateKey);
    }

    /**
     * 生成随机字节
     * 
     * @param int $length 字节长度
     * @return string 随机字节
     */
    public function randomBytes(int $length): string
    {
        return random_bytes($length);
    }

    /**
     * 安全比较两个字符串
     * 防止时序攻击
     * 
     * @param string $a 字符串A
     * @param string $b 字符串B
     * @return bool 是否相等
     */
    public function constantTimeEquals(string $a, string $b): bool
    {
        return sodium_memcmp($a, $b) === 0;
    }
}
