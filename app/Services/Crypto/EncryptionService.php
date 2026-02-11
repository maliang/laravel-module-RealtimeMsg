<?php

namespace Modules\RealtimeMsg\Services\Crypto;

use Modules\RealtimeMsg\Contracts\Messageable;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\IdentityKey;
use Modules\RealtimeMsg\Models\SessionKey;
use Modules\RealtimeMsg\Models\EncryptedMessage;
use RuntimeException;

/**
 * EncryptionService - 加密服务 (高层封装)
 * 
 * 整合所有加密组件，提供简单的 API 用于:
 * - 用户密钥注册
 * - 会话建立
 * - 消息加密/解密
 */
class EncryptionService
{
    public function __construct(
        private KeyGeneratorService $keyGenerator,
        private X3DHService $x3dh,
        private DoubleRatchetService $ratchet,
        private KeyStorageService $keyStorage
    ) {}

    /**
     * 注册用户密钥 (首次使用时调用)
     * 生成并存储:
     * - 身份密钥对
     * - 签名预密钥
     * - 一次性预密钥包
     * 
     * @param Messageable $user 用户
     * @param string $devicePassphrase 设备密码短语 (用于加密私钥)
     * @return array{identity_key_id: string, public_key: string}
     */
    public function registerKeys(Messageable $user, string $devicePassphrase): array
    {
        // 检查是否已注册
        $existingKey = $this->keyStorage->getIdentityKey($user);
        if ($existingKey) {
            throw new RuntimeException('User already has registered keys');
        }
        
        // 生成身份密钥对
        $identityKeyPair = $this->keyGenerator->generateIdentityKeyPair();
        
        // 存储身份密钥
        $identityKey = $this->keyStorage->storeIdentityKey($user, $identityKeyPair, $devicePassphrase);
        
        // 生成签名预密钥
        $signedPreKey = $this->keyGenerator->generateSignedPreKey(
            $identityKeyPair['private_key'],
            1
        );
        
        // 存储签名预密钥
        $rotationDays = config('realtimemsg.encryption.signed_pre_key_rotation', 7);
        $this->keyStorage->storeSignedPreKey($user, $signedPreKey, $devicePassphrase, $rotationDays);
        
        // 生成预密钥包
        $preKeyCount = config('realtimemsg.encryption.pre_key_count', 100);
        $preKeys = $this->keyGenerator->generatePreKeys(1, $preKeyCount);
        
        // 存储预密钥
        $this->keyStorage->storePreKeys($user, $preKeys, $devicePassphrase);
        
        // 清理敏感数据
        sodium_memzero($identityKeyPair['private_key']);
        sodium_memzero($signedPreKey['private_key']);
        foreach ($preKeys as $preKey) {
            sodium_memzero($preKey['private_key']);
        }
        
        return [
            'identity_key_id' => $identityKey->key_id,
            'public_key' => base64_encode($identityKey->public_key),
        ];
    }

    /**
     * 获取用户的密钥包 (供其他用户建立会话)
     * 
     * @param Messageable $user 用户
     * @return array{identity_key: array, signed_pre_key: array, pre_key: array|null}
     * @throws RuntimeException 用户未注册密钥
     */
    public function getKeyBundle(Messageable $user): array
    {
        $identityKey = $this->keyStorage->getIdentityKey($user);
        if (!$identityKey) {
            throw new RuntimeException('User has not registered encryption keys');
        }
        
        $signedPreKey = $this->keyStorage->getSignedPreKey($user);
        if (!$signedPreKey) {
            throw new RuntimeException('User has no valid signed pre-key');
        }
        
        // 获取一个一次性预密钥 (可选)
        $preKey = $this->keyStorage->consumePreKey($user);
        
        return [
            'identity_key' => [
                'key_id' => $identityKey->key_id,
                'public_key' => base64_encode($identityKey->public_key),
            ],
            'signed_pre_key' => [
                'key_index' => $signedPreKey->key_index,
                'public_key' => base64_encode($signedPreKey->public_key),
                'signature' => base64_encode($signedPreKey->signature),
            ],
            'pre_key' => $preKey ? [
                'key_index' => $preKey->key_index,
                'public_key' => base64_encode($preKey->public_key),
            ] : null,
        ];
    }

    /**
     * 建立加密会话 (发起方)
     * 
     * @param Messageable $sender 发送者
     * @param Messageable $recipient 接收者
     * @param Conversation $conversation 会话
     * @param string $senderPassphrase 发送者密码短语
     * @return SessionKey
     */
    public function establishSession(
        Messageable $sender,
        Messageable $recipient,
        Conversation $conversation,
        string $senderPassphrase
    ): SessionKey {
        // 检查是否已有会话
        $existingSession = $this->keyStorage->getSessionKey($conversation, $sender);
        if ($existingSession) {
            return $existingSession;
        }
        
        // 获取发送者的身份密钥
        $senderIdentityKey = $this->keyStorage->getIdentityKey($sender);
        if (!$senderIdentityKey) {
            throw new RuntimeException('Sender has not registered encryption keys');
        }
        
        // 解密发送者的身份私钥
        $senderIdentityPrivate = $this->keyStorage->decryptPrivateKey(
            $senderIdentityKey->private_key_encrypted,
            $senderPassphrase
        );
        
        // 获取接收者的密钥包
        $recipientBundle = $this->getKeyBundle($recipient);
        
        // 生成临时密钥对
        $ephemeralKeyPair = $this->x3dh->generateEphemeralKeyPair();
        
        // 解码接收者的公钥
        $recipientIdentityPublic = base64_decode($recipientBundle['identity_key']['public_key']);
        $recipientSignedPreKeyPublic = base64_decode($recipientBundle['signed_pre_key']['public_key']);
        $recipientPreKeyPublic = $recipientBundle['pre_key'] 
            ? base64_decode($recipientBundle['pre_key']['public_key']) 
            : null;
        
        // 验证签名预密钥的签名
        $signature = base64_decode($recipientBundle['signed_pre_key']['signature']);
        if (!$this->keyGenerator->verify($recipientIdentityPublic, $recipientSignedPreKeyPublic, $signature)) {
            throw new RuntimeException('Invalid signed pre-key signature');
        }
        
        // 执行 X3DH 密钥协商
        $sharedSecret = $this->x3dh->initiatorKeyAgreement(
            $senderIdentityPrivate,
            $ephemeralKeyPair['private_key'],
            $recipientIdentityPublic,
            $recipientSignedPreKeyPublic,
            $recipientPreKeyPublic
        );
        
        // 初始化 Double Ratchet
        $ratchetState = $this->ratchet->initializeSender($sharedSecret, $recipientSignedPreKeyPublic);
        
        // 创建会话密钥
        $session = $this->keyStorage->createSessionKey(
            $conversation,
            $sender,
            $recipient,
            [
                'root_key' => $ratchetState['root_key'],
                'chain_key_send' => $ratchetState['chain_key'],
                'chain_key_recv' => '',
                'dh_public_key' => $ratchetState['dh_key_pair']['public_key'],
                'dh_private_key' => $ratchetState['dh_key_pair']['private_key'],
            ],
            $senderPassphrase
        );
        
        // 存储临时公钥用于首条消息
        $session->ephemeral_public_key = $ephemeralKeyPair['public_key'];
        $session->recipient_pre_key_index = $recipientBundle['pre_key']['key_index'] ?? null;
        
        // 清理敏感数据
        sodium_memzero($senderIdentityPrivate);
        sodium_memzero($ephemeralKeyPair['private_key']);
        sodium_memzero($sharedSecret);
        sodium_memzero($ratchetState['root_key']);
        sodium_memzero($ratchetState['chain_key']);
        
        return $session;
    }

    /**
     * 加密消息
     * 
     * @param SessionKey $session 会话密钥
     * @param string $plaintext 明文
     * @param string $passphrase 密码短语
     * @return array{ciphertext: string, metadata: array}
     */
    public function encryptMessage(
        SessionKey $session,
        string $plaintext,
        string $passphrase
    ): array {
        // 解密发送链密钥
        $chainKeySend = $this->keyStorage->decryptPrivateKey(
            $session->chain_key_send_encrypted,
            $passphrase
        );
        
        // 对称棘轮步进
        $ratchetResult = $this->ratchet->symmetricRatchet($chainKeySend);
        
        // 加密消息
        $associatedData = $session->conversation_id . ':' . $session->send_counter;
        $ciphertext = $this->ratchet->encrypt(
            $ratchetResult['message_key'],
            $plaintext,
            $associatedData
        );
        
        // 更新会话状态
        $this->keyStorage->updateSessionKey($session, [
            'chain_key_send' => $ratchetResult['chain_key'],
        ], $passphrase);
        
        $messageNumber = $session->send_counter;
        $session->incrementSendCounter();
        
        // 构建元数据
        $metadata = [
            'sender_key_id' => $this->getSenderKeyId($session),
            'message_number' => $messageNumber,
            'dh_public_key' => base64_encode($session->dh_public_key),
        ];
        
        // 如果是首条消息，包含临时公钥
        if (isset($session->ephemeral_public_key) && $messageNumber === 0) {
            $metadata['ephemeral_key'] = base64_encode($session->ephemeral_public_key);
        }
        
        // 清理敏感数据
        sodium_memzero($chainKeySend);
        sodium_memzero($ratchetResult['message_key']);
        sodium_memzero($ratchetResult['chain_key']);
        
        return [
            'ciphertext' => base64_encode($ciphertext),
            'metadata' => $metadata,
        ];
    }

    /**
     * 解密消息
     * 
     * @param SessionKey $session 会话密钥
     * @param string $ciphertext 密文 (Base64)
     * @param array $metadata 元数据
     * @param string $passphrase 密码短语
     * @return string 明文
     */
    public function decryptMessage(
        SessionKey $session,
        string $ciphertext,
        array $metadata,
        string $passphrase
    ): string {
        $ciphertextBinary = base64_decode($ciphertext);
        $messageNumber = $metadata['message_number'];
        $dhPublicReceived = base64_decode($metadata['dh_public_key']);
        
        // 检查是否需要 DH 棘轮步进
        if ($dhPublicReceived !== $session->dh_public_key) {
            $this->performDhRatchet($session, $dhPublicReceived, $passphrase);
        }
        
        // 检查是否有跳过的消息密钥
        $skippedKey = $session->consumeSkippedKey($dhPublicReceived, $messageNumber);
        
        if ($skippedKey) {
            $messageKey = $skippedKey;
        } else {
            // 检查是否需要跳过消息
            if ($messageNumber > $session->recv_counter) {
                $this->skipMessages($session, $messageNumber, $passphrase);
            }
            
            // 解密接收链密钥
            $chainKeyRecv = $this->keyStorage->decryptPrivateKey(
                $session->chain_key_recv_encrypted,
                $passphrase
            );
            
            // 对称棘轮步进
            $ratchetResult = $this->ratchet->symmetricRatchet($chainKeyRecv);
            $messageKey = $ratchetResult['message_key'];
            
            // 更新会话状态
            $this->keyStorage->updateSessionKey($session, [
                'chain_key_recv' => $ratchetResult['chain_key'],
            ], $passphrase);
            
            $session->incrementRecvCounter();
            
            sodium_memzero($chainKeyRecv);
            sodium_memzero($ratchetResult['chain_key']);
        }
        
        // 解密消息
        $associatedData = $session->conversation_id . ':' . $messageNumber;
        $plaintext = $this->ratchet->decrypt($messageKey, $ciphertextBinary, $associatedData);
        
        sodium_memzero($messageKey);
        
        return $plaintext;
    }

    /**
     * 处理收到的首条加密消息 (建立接收方会话)
     * 
     * @param Messageable $recipient 接收者
     * @param Messageable $sender 发送者
     * @param Conversation $conversation 会话
     * @param array $messageMetadata 消息元数据
     * @param string $recipientPassphrase 接收者密码短语
     * @return SessionKey
     */
    public function handleInitialMessage(
        Messageable $recipient,
        Messageable $sender,
        Conversation $conversation,
        array $messageMetadata,
        string $recipientPassphrase
    ): SessionKey {
        // 检查是否已有会话
        $existingSession = $this->keyStorage->getSessionKey($conversation, $recipient);
        if ($existingSession) {
            return $existingSession;
        }
        
        // 获取接收者的密钥
        $recipientIdentityKey = $this->keyStorage->getIdentityKey($recipient);
        if (!$recipientIdentityKey) {
            throw new RuntimeException('Recipient has not registered encryption keys');
        }
        
        $recipientSignedPreKey = $this->keyStorage->getSignedPreKey($recipient);
        if (!$recipientSignedPreKey) {
            throw new RuntimeException('Recipient has no valid signed pre-key');
        }
        
        // 解密接收者的私钥
        $recipientIdentityPrivate = $this->keyStorage->decryptPrivateKey(
            $recipientIdentityKey->private_key_encrypted,
            $recipientPassphrase
        );
        
        $recipientSignedPreKeyPrivate = $this->keyStorage->decryptPrivateKey(
            $recipientSignedPreKey->private_key_encrypted,
            $recipientPassphrase
        );
        
        // 获取发送者的身份公钥
        $senderIdentityKey = $this->keyStorage->getIdentityKey($sender);
        if (!$senderIdentityKey) {
            throw new RuntimeException('Sender identity key not found');
        }
        
        // 解码消息中的临时公钥
        if (!isset($messageMetadata['ephemeral_key'])) {
            throw new RuntimeException('Initial message missing ephemeral key');
        }
        $ephemeralPublic = base64_decode($messageMetadata['ephemeral_key']);
        
        // 获取一次性预密钥 (如果使用了)
        $oneTimePreKeyPrivate = null;
        if (isset($messageMetadata['pre_key_index'])) {
            // 这里需要根据索引获取预密钥，但它可能已被标记为已使用
            // 实际实现中需要在消费前保存私钥
        }
        
        // 执行 X3DH 密钥协商 (响应方)
        $sharedSecret = $this->x3dh->responderKeyAgreement(
            $recipientIdentityPrivate,
            $recipientSignedPreKeyPrivate,
            $oneTimePreKeyPrivate,
            $senderIdentityKey->public_key,
            $ephemeralPublic
        );
        
        // 初始化 Double Ratchet (接收方)
        $ratchetState = $this->ratchet->initializeReceiver(
            $sharedSecret,
            $recipientSignedPreKeyPrivate,
            $recipientSignedPreKey->public_key
        );
        
        // 处理发送者的 DH 公钥
        $senderDhPublic = base64_decode($messageMetadata['dh_public_key']);
        
        // 执行 DH 棘轮以获取接收链密钥
        $dhOutput = $this->x3dh->dh($recipientSignedPreKeyPrivate, $senderDhPublic);
        $keys = $this->deriveRatchetKeys($sharedSecret, $dhOutput);
        
        // 创建会话密钥
        $session = $this->keyStorage->createSessionKey(
            $conversation,
            $recipient,
            $sender,
            [
                'root_key' => $keys['root_key'],
                'chain_key_send' => '',
                'chain_key_recv' => $keys['chain_key'],
                'dh_public_key' => $recipientSignedPreKey->public_key,
                'dh_private_key' => $recipientSignedPreKeyPrivate,
            ],
            $recipientPassphrase
        );
        
        // 清理敏感数据
        sodium_memzero($recipientIdentityPrivate);
        sodium_memzero($recipientSignedPreKeyPrivate);
        sodium_memzero($sharedSecret);
        sodium_memzero($dhOutput);
        
        return $session;
    }

    /**
     * 执行 DH 棘轮步进
     */
    private function performDhRatchet(SessionKey $session, string $dhPublicReceived, string $passphrase): void
    {
        $rootKey = $this->keyStorage->decryptPrivateKey($session->root_key_encrypted, $passphrase);
        $dhPrivate = $this->keyStorage->decryptPrivateKey($session->dh_private_key_encrypted, $passphrase);
        
        $ratchetResult = $this->ratchet->dhRatchet($rootKey, $dhPrivate, $dhPublicReceived);
        
        $this->keyStorage->updateSessionKey($session, [
            'root_key' => $ratchetResult['root_key'],
            'chain_key_send' => $ratchetResult['chain_key_send'],
            'chain_key_recv' => $ratchetResult['chain_key_recv'],
            'dh_public_key' => $ratchetResult['dh_key_pair']['public_key'],
            'dh_private_key' => $ratchetResult['dh_key_pair']['private_key'],
        ], $passphrase);
        
        $session->updatePrevCounter($session->send_counter);
        $session->update(['send_counter' => 0, 'recv_counter' => 0]);
        
        sodium_memzero($rootKey);
        sodium_memzero($dhPrivate);
    }

    /**
     * 跳过消息并保存消息密钥
     */
    private function skipMessages(SessionKey $session, int $targetCounter, string $passphrase): void
    {
        $chainKeyRecv = $this->keyStorage->decryptPrivateKey(
            $session->chain_key_recv_encrypted,
            $passphrase
        );
        
        $maxSkip = config('realtimemsg.encryption.max_skip_keys', 1000);
        $result = $this->ratchet->skipMessageKeys(
            $chainKeyRecv,
            $session->recv_counter,
            $targetCounter,
            $maxSkip
        );
        
        // 保存跳过的消息密钥
        foreach ($result['skipped_keys'] as $counter => $messageKey) {
            $session->addSkippedKey($session->dh_public_key, $counter, $messageKey);
            sodium_memzero($messageKey);
        }
        
        // 更新链密钥
        $this->keyStorage->updateSessionKey($session, [
            'chain_key_recv' => $result['chain_key'],
        ], $passphrase);
        
        $session->update(['recv_counter' => $targetCounter]);
        
        sodium_memzero($chainKeyRecv);
        sodium_memzero($result['chain_key']);
    }

    /**
     * 获取发送者密钥ID
     */
    private function getSenderKeyId(SessionKey $session): string
    {
        $identityKey = IdentityKey::forUser($session->user_type, $session->user_id)->first();
        return $identityKey ? $identityKey->key_id : '';
    }

    /**
     * 派生棘轮密钥
     */
    private function deriveRatchetKeys(string $rootKey, string $dhOutput): array
    {
        $input = $rootKey . $dhOutput;
        $derived = $this->x3dh->hkdf($input, 64, 'RootKey');
        
        return [
            'root_key' => substr($derived, 0, 32),
            'chain_key' => substr($derived, 32, 32),
        ];
    }
}
