<?php

declare(strict_types=1);

namespace App\Module\Wazzup\Application\Service;

use App\Module\Imbox\Domain\Entity\ImboxMessage;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Enum\MessageSenderType;
use App\Module\Imbox\Domain\Repository\ImboxConversationRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxMessageRepositoryInterface;
use App\Module\Wazzup\Domain\Entity\WazzupMessageMap;
use App\Module\Wazzup\Domain\Exception\WazzupApiException;
use App\Module\Wazzup\Domain\Exception\WazzupException;
use App\Module\Wazzup\Domain\Repository\WazzupMessageMapRepositoryInterface;
use DateTimeImmutable;

use function bin2hex;
use function random_bytes;
use function trim;

final readonly class WazzupMessageService implements WazzupMessageServiceInterface
{
    public function __construct(
        private WazzupClientInterface $client,
        private ImboxConversationRepositoryInterface $conversations,
        private ImboxMessageRepositoryInterface $messages,
        private WazzupMessageMapRepositoryInterface $maps,
    ) {
    }

    public function send(int $conversationId, string $text, ?string $crmMessageId = null): array
    {
        $text = trim($text);
        if ($text === '') {
            throw new WazzupException('Текст сообщения не может быть пустым.');
        }
        $conversation = $this->conversations->findById($conversationId);
        if ($conversation === null || $conversation->getProvider() !== ImboxProvider::WAZZUP) {
            throw new WazzupException('Диалог Wazzup не найден.');
        }

        $raw = $conversation->getRawData() ?? [];
        $channelId = WazzupMapper::stringOrNull($raw['channelId'] ?? null);
        $chatId = WazzupMapper::stringOrNull($raw['chatId'] ?? null) ?? $conversation->getExternalConversationId();
        $chatType = WazzupMapper::chatTypeOrGroup(WazzupMapper::stringOrNull($raw['chatType'] ?? null) ?? 'whatsapp');
        if ($channelId === null) {
            throw new WazzupException('В диалоге не указан канал Wazzup.');
        }

        $requestedCrmId = $crmMessageId !== null ? trim($crmMessageId) : null;
        if ($requestedCrmId === '') {
            $requestedCrmId = null;
        }
        if ($requestedCrmId !== null) {
            $existingMap = $this->maps->findByCrmMessageId($requestedCrmId);
            if ($existingMap !== null && $existingMap->getImboxMessageId() !== null) {
                $existingMessage = $this->messages->findById($existingMap->getImboxMessageId());
                if ($existingMessage !== null) {
                    return $this->result($existingMessage, null, $requestedCrmId, true);
                }
            }
        }

        $crmId = $requestedCrmId ?? 'finik-' . bin2hex(random_bytes(8));
        $payload = [
            'channelId' => $channelId,
            'chatType' => $chatType,
            'chatId' => $chatId,
            'text' => $text,
            'crmMessageId' => $crmId,
        ];

        try {
            $response = $this->client->sendMessage($payload);
        } catch (WazzupApiException $exception) {
            if ($exception->getErrorCode() === 'repeatedCrmMessageId') {
                $map = $this->maps->findByCrmMessageId($crmId);
                if ($map !== null && $map->getImboxMessageId() !== null) {
                    $existing = $this->messages->findById($map->getImboxMessageId());
                    if ($existing !== null) {
                        return $this->result($existing, null, $crmId, true);
                    }
                }
                throw new WazzupException('Сообщение с таким crmMessageId уже отправлялось.');
            }
            throw $exception;
        }

        $wazzupMessageId = WazzupMapper::stringOrNull($response['messageId'] ?? null) ?? ('crm-' . $crmId);
        $now = new DateTimeImmutable();
        $message = new ImboxMessage(
            conversationId: $conversationId,
            externalMessageId: $wazzupMessageId,
            direction: MessageDirection::OUTGOING,
            senderType: MessageSenderType::USER,
            text: $text,
            senderName: 'Сотрудник',
            deliveryStatus: 'sent',
            createdAt: $now,
            readAt: $now,
            rawPayload: ['request' => $payload, 'response' => $response],
        );
        $this->messages->save($message);
        $conversation->applyMessage(MessageDirection::OUTGOING, $text, $now);
        $this->conversations->save($conversation);
        $this->maps->save(new WazzupMessageMap(
            $chatId,
            $chatType,
            $channelId,
            $crmId,
            $wazzupMessageId,
            $message->getId(),
        ));

        return $this->result($message, $wazzupMessageId, $crmId, false);
    }

    /** @return array<string, mixed> */
    private function result(ImboxMessage $message, ?string $wazzupMessageId, ?string $crmId, bool $idempotent): array
    {
        return [
            'conversationId' => $message->getConversationId(),
            'messageId' => $message->getId(),
            'externalMessageId' => $message->getExternalMessageId(),
            'wazzupMessageId' => $wazzupMessageId ?? $message->getExternalMessageId(),
            'crmMessageId' => $crmId,
            'deliveryStatus' => $message->getDeliveryStatus() ?? 'sent',
            'createdAt' => $message->getCreatedAt()->format(DATE_ATOM),
            'idempotent' => $idempotent,
        ];
    }
}
