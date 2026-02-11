<?php

namespace Modules\RealtimeMsg\Services;

use Modules\RealtimeMsg\Contracts\Messageable;
use Modules\RealtimeMsg\Models\Conversation;
use Modules\RealtimeMsg\Models\Message;
use Modules\RealtimeMsg\Models\EncryptedMessage;
use Modules\RealtimeMsg\Models\SessionKey;
use Modules\RealtimeMsg\Services\Crypto\EncryptionService;
use RuntimeException;

/**
 * EncryptedMessagingService - 加密消息服务
 * 
 * 整合 MessagingService 和 EncryptionService
 * 提供端到端加密消息的发送和接收
 */
class EncryptedMessagingService
{
    public function __construct(
        private MessagingService $messagingService,
        private EncryptionService $encryptionService
    ) {}

    /**
     * 发送加密消息
     * 
     * @param Conversation $conversation 会话
     * @param Messageable $sender 发送者
     * @param string $content 消息内容 (明文)
     * @param string $passphrase 发送者密码短语
     * @param array $options 额外选项
     * @return Message
     */
    public function sendEncrypted(
        Conversation $conversation,
        Messageable $sender,
        string $content,
        string $passphrase,
        array $options = []
    ): Message {
        // 获取或建立加密会话
        $session = $this->getOrEstablishSession($conversation, $sender, $passphrase);
        
        // 加密消息内容
        $encrypted = $this->encryptionService->encryptMessage($session, $content, $passphrase);
        
        // 构建加密消息内容
        $encryptedContent = json_encode([
            'encrypted' => true,
            'ciphertext' => $encrypted['ciphertext'],
            'version' => 'v1',
        ]);
        
        // 使用 MessagingService 发送消息
        $message = $this->messagingService->sendMessage(
            $conversation,
            $sender,
            $encryptedContent,
            array_merge($options, [
                'type' => $options['type'] ?? 'encrypted',
                'metadata' => array_merge($options['metadata'] ?? [], [
                    'encryption' => $encrypted['metadata'],
                ]),
            ])
        );
        
        // 存储加密消息元数据
        EncryptedMessage::create([
            'message_id' => $message->id,
            'sender_key_id' => $encrypted['metadata']['sender_key_id'],
            'message_number' => $encrypted['metadata']['message_number'],
            'ephemeral_key' => isset($encrypted['metadata']['ephemeral_key']) 
                ? base64_decode($encrypted['metadata']['ephemeral_key']) 
                : null,
            'encryption_version' => 'v1',
        ]);
        
        return $message;
    }

    /**
     * 解密收到的消息
     * 
     * @param Message $message 消息
     * @param Messageable $recipient 接收者
     * @param string $passphrase 接收者密码短语
     * @return string 解密后的明文
     */
    public function decryptMessage(
        Message $message,
        Messageable $recipient,
        string $passphrase
    ): string {
        // 检查是否为加密消息
        $content = json_decode($message->content, true);
        if (!isset($content['encrypted']) || !$content['encrypted']) {
            // 非加密消息，直接返回内容
            return $message->content;
        }
        
        // 获取加密元数据
        $metadata = $message->metadata['encryption'] ?? null;
        if (!$metadata) {
            throw new RuntimeException('Missing encryption metadata');
        }
        
        // 获取发送者
        $sender = $message->sender;
        if (!$sender instanceof Messageable) {
            throw new RuntimeException('Invalid message sender');
        }
        
        // 获取会话
        $conversation = $message->conversation;
        $session = $this->encryptionService->getSessionKey($conversation, $recipient);
        
        // 如果没有会话，这是首条消息，需要建立接收方会话
        if (!$session) {
            $session = $this->encryptionService->handleInitialMessage(
                $recipient,
                $sender,
                $conversation,
                $metadata,
                $passphrase
            );
        }
        
        // 解密消息
        return $this->encryptionService->decryptMessage(
            $session,
            $content['ciphertext'],
            $metadata,
            $passphrase
        );
    }

    /**
     * 检查会话是否已建立加密
     * 
     * @param Conversation $conversation 会话
     * @param Messageable $user 用户
     * @return bool
     */
    public function hasEncryptedSession(
        Conversation $conversation,
        Messageable $user
    ): bool {
        return SessionKey::getSession(
            $conversation->id,
            $user->getMessageableType(),
            $user->getMessageableId()
        ) !== null;
    }

    /**
     * 获取或建立加密会话
     * 
     * @param Conversation $conversation 会话
     * @param Messageable $sender 发送者
     * @param string $passphrase 密码短语
     * @return SessionKey
     */
    private function getOrEstablishSession(
        Conversation $conversation,
        Messageable $sender,
        string $passphrase
    ): SessionKey {
        // 尝试获取现有会话
        $session = SessionKey::getSession(
            $conversation->id,
            $sender->getMessageableType(),
            $sender->getMessageableId()
        );
        
        if ($session) {
            return $session;
        }
        
        // 获取对方参与者
        $recipient = $this->getRecipient($conversation, $sender);
        if (!$recipient) {
            throw new RuntimeException('Cannot find recipient in conversation');
        }
        
        // 建立新会话
        return $this->encryptionService->establishSession(
            $sender,
            $recipient,
            $conversation,
            $passphrase
        );
    }

    /**
     * 获取会话中的对方
     * 
     * @param Conversation $conversation 会话
     * @param Messageable $user 当前用户
     * @return Messageable|null
     */
    private function getRecipient(Conversation $conversation, Messageable $user): ?Messageable
    {
        // 对于私聊，获取另一个参与者
        if ($conversation->isPrivate()) {
            $participants = $conversation->participants()
                ->where(function ($query) use ($user) {
                    $query->where('participantable_type', '!=', $user->getMessageableType())
                          ->orWhere('participantable_id', '!=', $user->getMessageableId());
                })
                ->get();
            
            if ($participants->isNotEmpty()) {
                $participant = $participants->first();
                return $participant->participantable;
            }
        }
        
        return null;
    }

    /**
     * 批量解密消息
     * 
     * @param array $messages 消息数组
     * @param Messageable $recipient 接收者
     * @param string $passphrase 密码短语
     * @return array 解密后的消息数组
     */
    public function decryptMessages(
        array $messages,
        Messageable $recipient,
        string $passphrase
    ): array {
        $decrypted = [];
        
        foreach ($messages as $message) {
            try {
                $decrypted[$message->id] = [
                    'message' => $message,
                    'content' => $this->decryptMessage($message, $recipient, $passphrase),
                    'error' => null,
                ];
            } catch (\Exception $e) {
                $decrypted[$message->id] = [
                    'message' => $message,
                    'content' => null,
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return $decrypted;
    }

    /**
     * 检查消息是否为加密消息
     * 
     * @param Message $message 消息
     * @return bool
     */
    public function isEncryptedMessage(Message $message): bool
    {
        if ($message->type === 'encrypted') {
            return true;
        }
        
        $content = json_decode($message->content, true);
        return isset($content['encrypted']) && $content['encrypted'] === true;
    }
}
