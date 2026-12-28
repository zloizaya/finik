<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\ValueObject\Phone;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Entity\ImboxMessage;
use App\Module\Imbox\Domain\Entity\ImboxParticipant;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxParticipantType;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Enum\MessageSenderType;
use App\Module\Imbox\Domain\Repository\ImboxConversationRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxMessageRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxParticipantRepositoryInterface;
use App\Module\Wazzup\Domain\Entity\WazzupMessageMap;
use App\Module\Wazzup\Domain\Repository\WazzupMessageMapRepositoryInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

use function array_key_first;
use function array_unique;
use function array_values;
use function count;
use function is_array;
use function is_float;
use function is_int;
use function is_string;
use function preg_replace;
use function strlen;
use function substr;
use function strtolower;
use function trim;

final readonly class WazzupWebhookService implements WazzupWebhookServiceInterface
{
    public function __construct(
        private ImboxConversationRepositoryInterface $conversations,
        private ImboxMessageRepositoryInterface $messages,
        private ImboxParticipantRepositoryInterface $participants,
        private WazzupMessageMapRepositoryInterface $maps,
        private WazzupChannelServiceInterface $channels,
        private ContactRepositoryInterface $contacts,
        private CounterpartyRepositoryInterface $counterparties,
        private DealRepositoryInterface $deals,
    ) {
    }

    public function handle(array $payload): array
    {
        $result = ['messages' => 0, 'statuses' => 0, 'channels' => 0, 'skipped' => 0];
        if (($payload['test'] ?? false) === true) {
            $result['test'] = true;
            return $result;
        }

        foreach (is_array($payload['channelsUpdates'] ?? null) ? $payload['channelsUpdates'] : [] as $update) {
            if (is_array($update)) {
                try {
                    $this->channels->applyUpdate($update);
                    ++$result['channels'];
                } catch (Throwable) {
                    ++$result['skipped'];
                }
            }
        }
        foreach (is_array($payload['messages'] ?? null) ? $payload['messages'] : [] as $message) {
            if (!is_array($message)) {
                continue;
            }
            try {
                if ($this->processMessage($message)) {
                    ++$result['messages'];
                } else {
                    ++$result['skipped'];
                }
            } catch (Throwable) {
                ++$result['skipped'];
            }
        }
        foreach (is_array($payload['statuses'] ?? null) ? $payload['statuses'] : [] as $status) {
            if (!is_array($status)) {
                continue;
            }
            try {
                if ($this->processStatus($status)) {
                    ++$result['statuses'];
                }
            } catch (Throwable) {
                ++$result['skipped'];
            }
        }

        foreach (['channel.create', 'channel.qr_update'] as $legacyKey) {
            $legacy = $payload[$legacyKey] ?? null;
            if (is_array($legacy)) {
                $this->channels->applyUpdate($legacy);
                ++$result['channels'];
            }
        }
        $legacyDelete = $payload['channel.delete'] ?? null;
        if (is_array($legacyDelete)) {
            $channelId = WazzupMapper::stringOrNull($legacyDelete['channelId'] ?? $legacyDelete['channel_id'] ?? null);
            if ($channelId !== null) {
                $this->channels->remove($channelId);
                ++$result['channels'];
            }
        }
        if (isset($payload['state']) && isset($payload['channelId']) && !isset($payload['messages'])) {
            $this->channels->applyUpdate($payload);
            ++$result['channels'];
        }

        return $result;
    }

    /** @param array<array-key, mixed> $message */
    private function processMessage(array $message): bool
    {
        $messageId = WazzupMapper::stringOrNull($message['messageId'] ?? $message['message_id'] ?? null);
        $channelId = WazzupMapper::stringOrNull($message['channelId'] ?? $message['channel_id'] ?? null);
        $chatId = WazzupMapper::stringOrNull($message['chatId'] ?? $message['chat_id'] ?? null);
        if ($messageId === null || $channelId === null || $chatId === null) {
            return false;
        }

        $chatType = WazzupMapper::chatTypeOrGroup(WazzupMapper::stringOrNull($message['chatType'] ?? $message['chat_type'] ?? null) ?? 'whatsapp');
        $isEcho = in_array($message['isEcho'] ?? $message['is_echo'] ?? false, [true, 1, '1', 'true'], true);
        $contact = is_array($message['contact'] ?? null) ? $message['contact'] : [];
        $contactName = WazzupMapper::stringOrNull($contact['name'] ?? $message['authorName'] ?? null);
        $contactAvatar = WazzupMapper::stringOrNull($contact['avatarUri'] ?? null);
        $phone = WazzupMapper::stringOrNull($contact['phone'] ?? null);
        if ($phone === null && $chatType !== 'whatsgroup' && $chatType !== 'telegroup' && $chatType !== 'maxgroup' && $chatType !== 'instagram' && $chatType !== 'vk' && $chatType !== 'avito') {
            $phone = $chatId;
        }
        $email = WazzupMapper::stringOrNull($contact['email'] ?? null);
        $authorId = WazzupMapper::stringOrNull($message['authorId'] ?? $message['author_id'] ?? null);
        $authorName = WazzupMapper::stringOrNull($message['authorName'] ?? $message['author_name'] ?? null) ?? $contactName;
        $at = WazzupMapper::parseDateTime($message['dateTime'] ?? $message['date_time'] ?? $message['date'] ?? null);

        $externalId = WazzupMapper::conversationExternalId($channelId, $chatId);
        $conversation = $this->conversations->findByExternal(ImboxProvider::WAZZUP, $externalId);
        $isNewConversation = false;
        $rawData = [
            'channelId' => $channelId,
            'chatId' => $chatId,
            'chatType' => $chatType,
            'transport' => $chatType,
        ];
        if ($conversation === null) {
            $links = $this->matchLinks(null, $phone, $email, $chatId, $chatType);
            $conversation = new ImboxConversation(
                provider: ImboxProvider::WAZZUP->value,
                channel: WazzupMapper::channelFromChatType($chatType)->value,
                externalConversationId: $externalId,
                status: ConversationStatus::OPEN->value,
                subject: $contactName ?? $chatId,
                lastMessageAt: $at,
                counterpartyId: $links['counterpartyId'],
                contactId: $links['contactId'],
                dealId: $links['dealId'],
                rawData: $rawData,
            );
            $this->conversations->save($conversation);
            $isNewConversation = true;
        } else {
            $links = $this->matchLinks($conversation, $phone, $email, $chatId, $chatType);
            $changed = false;
            if ($conversation->getContactId() === null && $links['contactId'] !== null) {
                $conversation->linkContact($links['contactId']);
                $changed = true;
            }
            if ($conversation->getCounterpartyId() === null && $links['counterpartyId'] !== null) {
                $conversation->linkCounterparty($links['counterpartyId']);
                $changed = true;
            }
            if ($conversation->getDealId() === null && $links['dealId'] !== null) {
                $conversation->linkDeal($links['dealId']);
                $changed = true;
            }
            if ($changed) {
                $this->conversations->save($conversation);
            }
        }

        $conversationId = $conversation->getId();
        if ($conversationId === null) {
            return false;
        }

        $existingMessage = $this->messages->findByExternal($conversationId, $messageId);
        if ($existingMessage === null) {
            $type = strtolower(WazzupMapper::stringOrNull($message['type'] ?? null) ?? 'text');
            $text = WazzupMapper::stringOrNull($message['text'] ?? null);
            $mediaUrl = WazzupMapper::stringOrNull($message['contentUri'] ?? $message['content_uri'] ?? null);
            $mediaType = WazzupMapper::mediaType($type);
            $direction = $isEcho ? MessageDirection::OUTGOING : MessageDirection::INCOMING;
            $senderType = $isEcho ? MessageSenderType::USER : MessageSenderType::CLIENT;
            $status = WazzupMapper::deliveryStatus(WazzupMapper::stringOrNull($message['status'] ?? null));
            $displayName = $isEcho ? ($authorName ?? 'Сотрудник') : ($contactName ?? ($authorName ?? $chatId));
            $newMessage = new ImboxMessage(
                conversationId: $conversationId,
                externalMessageId: $messageId,
                direction: $direction,
                senderType: $senderType,
                text: $text,
                senderName: $displayName,
                senderAvatarUrl: $isEcho ? null : $contactAvatar,
                mediaUrl: $mediaUrl,
                mediaType: $mediaType,
                mediaMetadata: ['wazzupType' => $type],
                deliveryStatus: $isEcho ? ($status ?? 'sent') : $status,
                createdAt: $at,
                readAt: $isEcho ? $at : null,
                rawPayload: $message,
            );
            $this->messages->save($newMessage);
            $preview = $text !== null && trim($text) !== ''
                ? $text
                : WazzupMapper::mediaLabel($mediaType);
            $conversation->applyMessage($direction, $preview, $at);
            $this->conversations->save($conversation);
            $this->ensureMap($messageId, $newMessage->getId(), $chatId, $chatType, $channelId, null);
            $existingMessage = $newMessage;
        } else {
            $this->ensureMap($messageId, $existingMessage->getId(), $chatId, $chatType, $channelId, null);
        }

        $participantContactId = $conversation->getContactId();
        $clientExternalId = $chatId;
        $client = $this->participants->findByExternal($conversationId, $clientExternalId);
        if ($client === null) {
            $this->participants->save(new ImboxParticipant(
                conversationId: $conversationId,
                participantType: ImboxParticipantType::CLIENT,
                externalParticipantId: $clientExternalId,
                name: $contactName,
                avatarUrl: $contactAvatar,
                phone: $phone,
                email: $email,
                contactId: $participantContactId,
                rawData: ['chatId' => $chatId, 'chatType' => $chatType],
            ));
        } elseif ($client->getContactId() === null && $participantContactId !== null) {
            $client->linkContact($participantContactId);
            $this->participants->save($client);
        }
        if ($isEcho && $authorId !== null) {
            $userParticipant = $this->participants->findByExternal($conversationId, $authorId);
            if ($userParticipant === null) {
                $this->participants->save(new ImboxParticipant(
                    conversationId: $conversationId,
                    participantType: ImboxParticipantType::USER,
                    externalParticipantId: $authorId,
                    name: $authorName,
                    rawData: ['authorId' => $authorId],
                ));
            }
        }

        return true;
    }

    /** @param array<array-key, mixed> $status */
    private function processStatus(array $status): bool
    {
        $messageId = WazzupMapper::stringOrNull($status['messageId'] ?? $status['message_id'] ?? null);
        $value = WazzupMapper::deliveryStatus(WazzupMapper::stringOrNull($status['status'] ?? null));
        if ($messageId === null || $value === null) {
            return false;
        }
        $map = $this->maps->findByWazzupMessageId($messageId);
        if ($map === null || $map->getImboxMessageId() === null) {
            return false;
        }
        $message = $this->messages->findById($map->getImboxMessageId());
        if ($message === null) {
            return false;
        }
        $message->changeDeliveryStatus($value);
        if ($value === 'read') {
            $message->markRead();
        }
        $this->messages->save($message);

        return true;
    }

    private function ensureMap(
        string $wazzupMessageId,
        ?int $imboxMessageId,
        string $chatId,
        string $chatType,
        string $channelId,
        ?string $crmMessageId,
    ): void {
        $map = $this->maps->findByWazzupMessageId($wazzupMessageId);
        if ($map === null) {
            $this->maps->save(new WazzupMessageMap($chatId, $chatType, $channelId, $crmMessageId, $wazzupMessageId, $imboxMessageId));
            return;
        }
        if ($map->getImboxMessageId() === null && $imboxMessageId !== null) {
            $map->linkImboxMessage($imboxMessageId);
            $this->maps->save($map);
        }
    }

    /** @return array{contactId: ?int, counterpartyId: ?int, dealId: ?int} */
    private function matchLinks(
        ?ImboxConversation $conversation,
        ?string $phone,
        ?string $email,
        string $chatId,
        string $chatType,
    ): array {
        $contactId = $conversation?->getContactId();
        $counterpartyId = $conversation?->getCounterpartyId();
        $dealId = $conversation?->getDealId();
        $contact = null;

        if ($contactId === null) {
            foreach ($this->phoneCandidates($phone, $chatId, $chatType) as $candidate) {
                $contact = $this->contacts->findByPhone($candidate);
                if ($contact !== null) {
                    break;
                }
            }
            if ($contact === null && $email !== null) {
                $contact = $this->contacts->findByEmail(strtolower($email));
            }
            if ($contact !== null) {
                $contactId = $contact->getId();
                if ($counterpartyId === null) {
                    $counterpartyId = $contact->getCounterpartyId();
                }
            }
        } elseif ($counterpartyId === null || $dealId === null) {
            $contact = $this->contacts->findById($contactId);
            if ($contact !== null && $counterpartyId === null) {
                $counterpartyId = $contact->getCounterpartyId();
            }
        }

        if ($counterpartyId === null) {
            if ($email !== null) {
                $counterparty = $this->counterparties->findByEmail(strtolower($email));
                if ($counterparty !== null) {
                    $counterpartyId = $counterparty->getId();
                }
            }
            if ($counterpartyId === null) {
                foreach ($this->phoneCandidates($phone, $chatId, $chatType) as $candidate) {
                    $counterparty = $this->counterparties->findByPhone($candidate);
                    if ($counterparty !== null) {
                        $counterpartyId = $counterparty->getId();
                        break;
                    }
                }
            }
        }

        if ($dealId === null) {
            $open = [];
            if ($contactId !== null) {
                foreach ($this->deals->findByContactId($contactId) as $deal) {
                    if ($deal->getStatus() === DealStatus::Open && $deal->getId() !== null) {
                        $open[$deal->getId()] = true;
                    }
                }
            }
            if ($counterpartyId !== null) {
                foreach ($this->deals->findByCounterparty($counterpartyId) as $deal) {
                    if ($deal->getStatus() === DealStatus::Open && $deal->getId() !== null) {
                        $open[$deal->getId()] = true;
                    }
                }
            }
            if (count($open) === 1) {
                $dealId = (int) array_key_first($open);
            }
        }

        return ['contactId' => $contactId, 'counterpartyId' => $counterpartyId, 'dealId' => $dealId];
    }

    /** @return list<string> */
    private function phoneCandidates(?string $phone, string $chatId, string $chatType): array
    {
        $values = [];
        foreach ([$phone, $chatId] as $raw) {
            if ($raw === null || trim($raw) === '') {
                continue;
            }
            try {
                $normalized = Phone::normalize($raw);
                $values[] = $normalized->value;
            } catch (InvalidArgumentException) {
                // Not a phone number (e.g. WhatsApp group or username).
            }
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            if (strlen($digits) === 11 && ($digits[0] === '7' || $digits[0] === '8')) {
                $values[] = '+7' . substr($digits, 1);
            } elseif (strlen($digits) === 10) {
                $values[] = '+7' . $digits;
            }
        }

        return array_values(array_unique($values));
    }
}
