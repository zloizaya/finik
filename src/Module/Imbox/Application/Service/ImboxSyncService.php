<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Imbox\Application\Service;

use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Entity\ImboxMessage;
use App\Module\Imbox\Domain\Entity\ImboxParticipant;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxParticipantType;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Exception\ImboxAmoOAuthException;
use App\Module\Imbox\Domain\Exception\ImboxException;
use App\Module\Imbox\Domain\Repository\ImboxConversationRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxMessageRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxParticipantRepositoryInterface;
use App\Module\Imbox\Domain\ValueObject\ImboxMessageData;
use App\Module\Imbox\Domain\ValueObject\ImboxSyncResult;
use App\Module\Imbox\Domain\ValueObject\ImboxTalkData;
use App\Shared\Event\BusinessEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function count;
use function is_array;

final readonly class ImboxSyncService implements ImboxSyncServiceInterface
{
    public function __construct(
        private ImboxTalkSourceInterface $source,
        private ImboxConversationRepositoryInterface $conversations,
        private ImboxMessageRepositoryInterface $messages,
        private ImboxParticipantRepositoryInterface $participants,
        private AmoEntityMappingRepositoryInterface $mappings,
        private AmoConnectionServiceInterface $amoConnection,
        private ImboxAmoOAuthServiceInterface $amoOAuth,
        private DealRepositoryInterface $deals,
        private ContactRepositoryInterface $contacts,
        private CounterpartyRepositoryInterface $counterparties,
        private DatabaseInterface $database,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public function sync(bool $full = false, ?DateTimeImmutable $since = null): ImboxSyncResult
    {
        $accountId = $this->resolveAccountId();
        $talks = $this->source->fetchTalks($full ? null : $since);
        $result = new ImboxSyncResult();

        foreach ($talks as $talk) {
            try {
                $result = $result->merge(
                    $this->database->transaction(
                        function () use ($talk, $accountId, $full): ImboxSyncResult {
                            return $this->syncTalk($talk, $accountId, $full);
                        },
                    ),
                );
            } catch (ImboxAmoOAuthException $exception) {
                throw $exception;
            } catch (Throwable) {
                $result = $result->merge(new ImboxSyncResult(errors: 1));
            }
        }

        $this->dispatcher->dispatch(new BusinessEvent(BusinessEvent::IMBOX_SYNCED, [
            'conversations' => $result->conversationsCreated + $result->conversationsUpdated,
            'messages' => $result->messagesCreated + $result->messagesUpdated,
            'errors' => $result->errors,
        ]));

        return $result;
    }

    private function resolveAccountId(): string
    {
        $oauth = $this->amoOAuth->getStatus();
        if ($oauth->accountId !== null) {
            return $oauth->accountId;
        }

        // Совместимость с уже настроенной миграцией: accountId можно взять из
        // долгоживущего подключения, но чтение чатов всё равно требует OAuth.
        $legacy = $this->amoConnection->getState();
        if ($legacy->configured && $legacy->accountId !== null) {
            return (string) $legacy->accountId;
        }

        if (!$oauth->configured) {
            throw ImboxAmoOAuthException::notConfigured($oauth->missingConfiguration);
        }

        throw ImboxAmoOAuthException::required('OAuth-токен ещё не получен.');
    }

    private function syncTalk(
        ImboxTalkData $talk,
        string $accountId,
        bool $full,
    ): ImboxSyncResult
    {
        $links = $this->resolveLinks($talk, $accountId);
        $conversation = $this->conversations->findByExternal(ImboxProvider::AMOCRM, $talk->externalId);
        $created = false;

        if ($conversation === null) {
            $conversation = new ImboxConversation(
                provider: ImboxProvider::AMOCRM->value,
                channel: $talk->channel->value,
                externalConversationId: $talk->externalId,
                status: $talk->isInWork ? ConversationStatus::OPEN->value : ConversationStatus::CLOSED->value,
                subject: $talk->subject,
                lastMessageAt: $talk->updatedAt,
                unreadCount: 0,
                counterpartyId: $links['counterpartyId'],
                contactId: $links['contactId'],
                dealId: $links['dealId'],
                rawData: $talk->raw,
            );
            $this->conversations->save($conversation);
            $created = true;
        } else {
            $conversation->refresh(
                channel: $talk->channel,
                subject: $talk->subject,
                lastMessageAt: $talk->updatedAt,
                lastMessagePreview: $conversation->getLastMessagePreview(),
                counterpartyId: $links['counterpartyId'],
                contactId: $links['contactId'],
                dealId: $links['dealId'],
                responsibleUserId: $conversation->getResponsibleUserId(),
                rawData: $talk->raw,
            );
        }

        $conversationId = $conversation->getId();
        if ($conversationId === null) {
            throw ImboxException::syncFailed('Беседа не сохранена.');
        }

        $messagesCreated = 0;
        $messagesUpdated = 0;
        $participantsCreated = 0;
        $participantsUpdated = 0;
        $newMessages = [];
        $allMessages = [];
        $seenParticipants = [];
        $messageError = 0;
        $messageData = [];

        try {
            $messageData = $this->source->fetchMessages(
                $talk->externalId,
                $full ? null : $talk->updatedAt,
            );
        } catch (ImboxAmoOAuthException $exception) {
            throw $exception;
        } catch (Throwable) {
            ++$messageError;
        }

        foreach ($messageData as $data) {
            $message = $this->messages->findByExternal($conversationId, $data->externalId);
            if ($message === null) {
                $message = new ImboxMessage(
                    conversationId: $conversationId,
                    externalMessageId: $data->externalId,
                    direction: $data->direction,
                    senderType: $data->senderType,
                    text: $data->text,
                    senderName: $data->senderName,
                    senderAvatarUrl: $data->senderAvatarUrl,
                    mediaUrl: $data->mediaUrl,
                    mediaType: $data->mediaType,
                    mediaMetadata: $data->mediaMetadata,
                    deliveryStatus: $data->deliveryStatus,
                    createdAt: $data->createdAt,
                    readAt: $full || $data->direction === MessageDirection::OUTGOING ? $data->createdAt : null,
                    rawPayload: $data->rawPayload,
                );
                $this->messages->save($message);
                ++$messagesCreated;
                $allMessages[] = $data;
                if (!$created) {
                    $newMessages[] = $data;
                }
            } else {
                $allMessages[] = $data;
                $message->refresh(
                    direction: $data->direction,
                    senderType: $data->senderType,
                    text: $data->text,
                    senderName: $data->senderName,
                    senderAvatarUrl: $data->senderAvatarUrl,
                    mediaUrl: $data->mediaUrl,
                    mediaType: $data->mediaType,
                    mediaMetadata: $data->mediaMetadata,
                    deliveryStatus: $data->deliveryStatus,
                    createdAt: $data->createdAt,
                    rawPayload: $data->rawPayload,
                );
                $this->messages->save($message);
                ++$messagesUpdated;
            }

            $participantKey = $data->authorExternalId;
            if ($participantKey !== null && !isset($seenParticipants[$participantKey])) {
                $seenParticipants[$participantKey] = true;
                [$participantCreated, $participantUpdated] = $this->syncParticipant(
                    $conversationId,
                    $data,
                    $links['contactId'],
                );
                $participantsCreated += $participantCreated;
                $participantsUpdated += $participantUpdated;
            }
        }

        if ($created || $full) {
            $last = $this->lastMessage($allMessages);
            if ($last !== null) {
                $conversation->refresh(
                    channel: $talk->channel,
                    subject: $talk->subject,
                    lastMessageAt: $last->createdAt,
                    lastMessagePreview: $last->preview(),
                    counterpartyId: $links['counterpartyId'],
                    contactId: $links['contactId'],
                    dealId: $links['dealId'],
                    responsibleUserId: $conversation->getResponsibleUserId(),
                    rawData: $talk->raw,
                );
            }
            $conversation->markRead();
        } else {
            foreach ($newMessages as $message) {
                $conversation->applyMessage($message->direction, $message->preview(), $message->createdAt);
            }
        }

        $this->conversations->save($conversation);

        return new ImboxSyncResult(
            conversationsCreated: $created ? 1 : 0,
            conversationsUpdated: $created ? 0 : 1,
            messagesCreated: $messagesCreated,
            messagesUpdated: $messagesUpdated,
            participantsCreated: $participantsCreated,
            participantsUpdated: $participantsUpdated,
            errors: $messageError,
        );
    }

    /**
     * @return array{dealId: int|null, contactId: int|null, counterpartyId: int|null}
     */
    private function resolveLinks(ImboxTalkData $talk, string $accountId): array
    {
        $contactId = $this->mappedId($accountId, 'contacts', $talk->contactExternalId);
        $dealId = null;
        $counterpartyId = null;

        $entityType = strtolower((string) $talk->entityType);
        if ($entityType === 'leads' || $entityType === 'lead') {
            $dealId = $this->mappedId($accountId, 'leads', $talk->entityId);
        } elseif ($entityType === 'contacts' || $entityType === 'contact') {
            $contactId ??= $this->mappedId($accountId, 'contacts', $talk->entityId);
        } elseif ($entityType === 'companies' || $entityType === 'company') {
            $counterpartyId = $this->mappedId($accountId, 'companies', $talk->entityId);
        }

        if ($contactId !== null) {
            $contact = $this->contacts->findById($contactId);
            if ($contact !== null && $contact->getCounterpartyId() !== null) {
                $counterpartyId ??= $contact->getCounterpartyId();
            }
        }

        if ($dealId !== null) {
            $deal = $this->deals->findById($dealId);
            if ($deal !== null) {
                $counterpartyId ??= $deal->getCounterpartyId();
                $contactId ??= $deal->getContactId();
            }
        }

        if ($counterpartyId !== null && $this->counterparties->findById($counterpartyId) === null) {
            $counterpartyId = null;
        }

        return [
            'dealId' => $dealId,
            'contactId' => $contactId,
            'counterpartyId' => $counterpartyId,
        ];
    }

    private function mappedId(string $accountId, string $amoType, ?string $amoId): ?int
    {
        if ($amoId === null) {
            return null;
        }

        return $this->mappings->findByAmo($accountId, $amoType, $amoId)?->getFinikEntityId();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function syncParticipant(int $conversationId, ImboxMessageData $message, ?int $contactId): array
    {
        $externalId = (string) $message->authorExternalId;
        $participant = $this->participants->findByExternal($conversationId, $externalId);
        $type = ImboxParticipantType::fromApi($message->authorType, null);
        $linkedContactId = $type === ImboxParticipantType::CLIENT ? $contactId : null;
        $authorRaw = $this->authorRaw($message);

        if ($participant === null) {
            $participant = new ImboxParticipant(
                conversationId: $conversationId,
                participantType: $type,
                externalParticipantId: $externalId,
                name: $message->senderName,
                avatarUrl: $message->senderAvatarUrl,
                phone: $message->authorPhone,
                email: $message->authorEmail,
                contactId: $linkedContactId,
                rawData: $authorRaw,
            );
            $this->participants->save($participant);

            return [1, 0];
        }

        $participant->refresh(
            participantType: $type,
            name: $message->senderName ?? $participant->getName(),
            avatarUrl: $message->senderAvatarUrl ?? $participant->getAvatarUrl(),
            phone: $message->authorPhone ?? $participant->getPhone(),
            email: $message->authorEmail ?? $participant->getEmail(),
            userId: $participant->getUserId(),
            contactId: $participant->getContactId() ?? $linkedContactId,
            rawData: $authorRaw ?? $participant->getRawData(),
        );
        $this->participants->save($participant);

        return [0, 1];
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function authorRaw(ImboxMessageData $message): ?array
    {
        $rawPayload = $message->rawPayload;
        if (!is_array($rawPayload)) {
            return null;
        }

        $author = $rawPayload['author'] ?? null;

        return is_array($author) ? $author : null;
    }

    /**
     * @param list<ImboxMessageData> $messages
     */
    private function lastMessage(array $messages): ?ImboxMessageData
    {
        if ($messages === []) {
            return null;
        }

        $last = $messages[0];
        for ($index = 1, $count = count($messages); $index < $count; ++$index) {
            if ($messages[$index]->createdAt > $last->createdAt) {
                $last = $messages[$index];
            }
        }

        return $last;
    }
}
