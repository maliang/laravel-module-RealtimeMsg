<?php

namespace Modules\RealtimeMsg\Services\Crypto;

use RuntimeException;

/**
 * X3DHService - Extended Triple Diffie-Hellman 密钥交换服务
 * 
 * 实现 Signal Protocol 的 X3DH 密钥协商协议
 * 用于在两个用户之间建立共享密钥
 * 
 * X3DH 使用以下密钥:
 * - IK: Identity Key (身份密钥)
 * - SPK: Signed Pre-Key (签名预密钥)
 * - OPK: One-time Pre-Key (一次性预密钥)
 * - EK: Ephemeral Key (临时密钥)
 */
class X3DHService
{
    private const INFO_PREFIX = 'RealtimeMsg_X3DH_';
    private const SHARED_SECRET_LENGTH = 32;

    public function __construct(
        private KeyGeneratorService $keyGenerator
    ) {}

    /**
     * 发起方计算共享密钥 (Alice -> Bob)
     * 
     * Alice 使用:
     * - 自己的身份私钥 (IKa)
     * - 自己的临时私钥 (EKa)
     * - Bob 的身份公钥 (IKb)
     * - Bob 的签名预密钥公钥 (SPKb)
     * - Bob 的一次性预密钥公钥 (OPKb, 可选)
     * 
     * @param string $aliceIdentityPrivate Alice 的 Ed25519 身份私钥
     * @param string $aliceEphemeralPrivate Alice 的 X25519 临时私钥
     * @param string $bobIdentityPublic Bob 的 Ed25519 身份公钥
     * @param string $bobSignedPreKeyPublic Bob 的 X25519 签名预密钥公钥
     * @param string|null $bobOneTimePreKeyPublic Bob 的 X25519 一次性预密钥公钥 (可选)
     * @return string 共享密钥 (32字节)
     */
    public function initiatorKeyAgreement(
        string $aliceIdentityPrivate,
        string $aliceEphemeralPrivate,
        string $bobIdentityPublic,
        string $bobSignedPreKeyPublic,
        ?string $bobOneTimePreKeyPublic = null
    ): string {
        // 将 Ed25519 密钥转换为 X25519 密钥
        $aliceIdentityX25519Private = $this->keyGenerator->ed25519ToX25519Private($aliceIdentityPrivate);
        $bobIdentityX25519Public = $this->keyGenerator->ed25519ToX25519Public($bobIdentityPublic);
        
        // 计算 DH 值
        // DH1 = DH(IKa, SPKb) - Alice 身份密钥 与 Bob 签名预密钥
        $dh1 = $this->dh($aliceIdentityX25519Private, $bobSignedPreKeyPublic);
        
        // DH2 = DH(EKa, IKb) - Alice 临时密钥 与 Bob 身份密钥
        $dh2 = $this->dh($aliceEphemeralPrivate, $bobIdentityX25519Public);
        
        // DH3 = DH(EKa, SPKb) - Alice 临时密钥 与 Bob 签名预密钥
        $dh3 = $this->dh($aliceEphemeralPrivate, $bobSignedPreKeyPublic);
        
        // 组合 DH 结果
        $dhConcat = $dh1 . $dh2 . $dh3;
        
        // 如果有一次性预密钥，添加 DH4
        if ($bobOneTimePreKeyPublic !== null) {
            // DH4 = DH(EKa, OPKb) - Alice 临时密钥 与 Bob 一次性预密钥
            $dh4 = $this->dh($aliceEphemeralPrivate, $bobOneTimePreKeyPublic);
            $dhConcat .= $dh4;
            sodium_memzero($dh4);
        }
        
        // 使用 HKDF 派生共享密钥
        $sharedSecret = $this->hkdf($dhConcat, self::SHARED_SECRET_LENGTH, 'X3DH_SharedSecret');
        
        // 清理敏感数据
        sodium_memzero($aliceIdentityX25519Private);
        sodium_memzero($dh1);
        sodium_memzero($dh2);
        sodium_memzero($dh3);
        sodium_memzero($dhConcat);
        
        return $sharedSecret;
    }

    /**
     * 响应方计算共享密钥 (Bob 接收来自 Alice 的消息)
     * 
     * Bob 使用:
     * - 自己的身份私钥 (IKb)
     * - 自己的签名预密钥私钥 (SPKb)
     * - 自己的一次性预密钥私钥 (OPKb, 可选)
     * - Alice 的身份公钥 (IKa)
     * - Alice 的临时公钥 (EKa)
     * 
     * @param string $bobIdentityPrivate Bob 的 Ed25519 身份私钥
     * @param string $bobSignedPreKeyPrivate Bob 的 X25519 签名预密钥私钥
     * @param string|null $bobOneTimePreKeyPrivate Bob 的 X25519 一次性预密钥私钥 (可选)
     * @param string $aliceIdentityPublic Alice 的 Ed25519 身份公钥
     * @param string $aliceEphemeralPublic Alice 的 X25519 临时公钥
     * @return string 共享密钥 (32字节)
     */
    public function responderKeyAgreement(
        string $bobIdentityPrivate,
        string $bobSignedPreKeyPrivate,
        ?string $bobOneTimePreKeyPrivate,
        string $aliceIdentityPublic,
        string $aliceEphemeralPublic
    ): string {
        // 将 Ed25519 密钥转换为 X25519 密钥
        $bobIdentityX25519Private = $this->keyGenerator->ed25519ToX25519Private($bobIdentityPrivate);
        $aliceIdentityX25519Public = $this->keyGenerator->ed25519ToX25519Public($aliceIdentityPublic);
        
        // 计算 DH 值 (与发起方对称)
        // DH1 = DH(SPKb, IKa)
        $dh1 = $this->dh($bobSignedPreKeyPrivate, $aliceIdentityX25519Public);
        
        // DH2 = DH(IKb, EKa)
        $dh2 = $this->dh($bobIdentityX25519Private, $aliceEphemeralPublic);
        
        // DH3 = DH(SPKb, EKa)
        $dh3 = $this->dh($bobSignedPreKeyPrivate, $aliceEphemeralPublic);
        
        // 组合 DH 结果
        $dhConcat = $dh1 . $dh2 . $dh3;
        
        // 如果有一次性预密钥，添加 DH4
        if ($bobOneTimePreKeyPrivate !== null) {
            // DH4 = DH(OPKb, EKa)
            $dh4 = $this->dh($bobOneTimePreKeyPrivate, $aliceEphemeralPublic);
            $dhConcat .= $dh4;
            sodium_memzero($dh4);
        }
        
        // 使用 HKDF 派生共享密钥
        $sharedSecret = $this->hkdf($dhConcat, self::SHARED_SECRET_LENGTH, 'X3DH_SharedSecret');
        
        // 清理敏感数据
        sodium_memzero($bobIdentityX25519Private);
        sodium_memzero($dh1);
        sodium_memzero($dh2);
        sodium_memzero($dh3);
        sodium_memzero($dhConcat);
        
        return $sharedSecret;
    }

    /**
     * X25519 Diffie-Hellman 密钥交换
     * 
     * @param string $privateKey X25519 私钥
     * @param string $publicKey X25519 公钥
     * @return string 共享密钥 (32字节)
     */
    public function dh(string $privateKey, string $publicKey): string
    {
        return sodium_crypto_scalarmult($privateKey, $publicKey);
    }

    /**
     * HKDF 密钥派生函数
     * 使用 BLAKE2b 作为哈希函数
     * 
     * @param string $inputKeyMaterial 输入密钥材料
     * @param int $length 输出长度
     * @param string $info 上下文信息
     * @return string 派生密钥
     */
    public function hkdf(string $inputKeyMaterial, int $length, string $info = ''): string
    {
        $fullInfo = self::INFO_PREFIX . $info;
        
        // 使用 BLAKE2b 进行 HKDF
        // Extract: 从输入密钥材料提取伪随机密钥
        $prk = sodium_crypto_generichash($inputKeyMaterial, '', 32);
        
        // Expand: 扩展伪随机密钥到所需长度
        $output = '';
        $counter = 1;
        $previous = '';
        
        while (strlen($output) < $length) {
            $previous = sodium_crypto_generichash(
                $previous . $fullInfo . chr($counter),
                $prk,
                32
            );
            $output .= $previous;
            $counter++;
        }
        
        sodium_memzero($prk);
        
        return substr($output, 0, $length);
    }

    /**
     * 生成临时密钥对
     * 用于 X3DH 协议中的 EK
     * 
     * @return array{public_key: string, private_key: string}
     */
    public function generateEphemeralKeyPair(): array
    {
        return $this->keyGenerator->generateKeyPair();
    }
}
