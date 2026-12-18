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

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\ValueObject\Phone;
use App\Module\Crm\Domain\Repository\AmoEntityMappingRepositoryInterface;
use App\Module\Crm\Domain\Repository\CrmUserMappingRepositoryInterface;
use App\Module\Crm\Domain\Service\AmoConnectionServiceInterface;
use App\Module\Deal\Domain\Repository\DealContactRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Imbox\Application\Dto\ImboxChatCsvImportOptions;
use App\Module\Imbox\Application\Dto\ImboxChatCsvImportResult;
use App\Module\Imbox\Application\Dto\ImboxChatCsvRow;
use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Entity\ImboxMessage;
use App\Module\Imbox\Domain\Entity\ImboxParticipant;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxChannel;
use App\Module\Imbox\Domain\Enum\ImboxParticipantType;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Module\Imbox\Domain\Enum\MessageDirection;
use App\Module\Imbox\Domain\Enum\MessageSenderType;
use App\Module\Imbox\Domain\Repository\ImboxConversationRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxMessageRepositoryInterface;
use App\Module\Imbox\Domain\Repository\ImboxParticipantRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

use function array_slice;
use function basename;
use function count;
use function hash;
use function implode;
use function mb_strtolower;
use function mb_substr;
use function parse_url;
use function pathinfo;
use function preg_replace;
use function strtolower;
use function trim;

/**
 * Импорт исторических чатов из CSV-выгрузки amoCRM в Imbox.
 *
 * Повторный запуск идемпотентен: беседы ищутся по talk ID, сообщения — по
 * детерминированному внешнему ID, участники — по телефону/автору.
 */
final readonly class ImboxChatCsvImportService
{
    public function __construct(
        private ImboxChatCsvParser $parser,
        private ImboxConversationRepositoryInterface $conversations,
        private ImboxMessageRepositoryInterface $messages,
        private ImboxParticipantRepositoryInterface $participants,
        private AmoEntityMappingRepositoryInterface $amoMappings,
        private DealRepositoryInterface $deals,
        private ContactRepositoryInterface $contacts,
        private DealContactRepositoryInterface $dealContacts,
        private CrmUserMappingRepositoryInterface $crmUserMappings,
        private UserRepositoryInterface $users,
        private ImboxAmoOAuthServiceInterface $oauth,
        private AmoConnectionServiceInterface $amoConnection,
        private DatabaseInterface $database,
        private ImboxAttachmentImportService $attachmentImports,
    ) {
    }

    public function import(string $file, ImboxChatCsvImportOptions $options): ImboxChatCsvImportResult
    {
        $result = new ImboxChatCsvImportResult();
        $rows = $this->parser->parse($file);
        $result->rows = count($rows);

        $accountId = $this->resolveAccountId($options->accountId);
        $talkRows = $this->groupByTalk($rows, $options, $result);

        if ($options->limit > 0) {
            $talkRows = array_slice($talkRows, 0, $options->limit, true);
        }

        $result->talks = count($talkRows);
        $userMap = $this->buildUserMap($options->responsibleMap, $accountId);

        if ($options->backfillResponsible) {
            foreach ($talkRows as $talkId => $messages) {
                $this->backfillTalk($talkId, $messages, $userMap, $options, $result);
            }

            return $result;
        }

        foreach ($talkRows as $talkId => $messages) {
            try {
                $attachmentIds = $this->database->transaction(
                    fn (): array => $this->importTalk(
                        $talkId,
                        $messages,
                        $accountId,
                        $userMap,
                        $options,
                        $result,
                    ),
                );
            } catch (Throwable $exception) {
                $result->error('Беседа ' . $talkId . ': ' . $exception->getMessage());
                if ($options->stopOnError) {
                    break;
                }

                continue;
            }

            /** @var list<int> $attachmentIds */
            if (!$options->dryRun && $options->downloadAttachments) {
                foreach ($attachmentIds as $attachmentId) {
                    $this->attachmentImports->download($attachmentId, $result);
                }
            }
        }

        return $result;
    }

    /**
     * @param list<ImboxChatCsvRow> $rows
     *
     * @return array<string, list<ImboxChatCsvRow>>
     */
    private function groupByTalk(
        array $rows,
        ImboxChatCsvImportOptions $options,
        ImboxChatCsvImportResult $result,
    ): array {
        $grouped = [];
        foreach ($rows as $row) {
            if (!$options->includeEmpty && !$row->hasContent()) {
                ++$result->skippedEmpty;
                continue;
            }

            $grouped[$row->talkId][] = $row;
        }

        foreach ($grouped as &$messages) {
            usort(
                $messages,
                static fn (ImboxChatCsvRow $a, ImboxChatCsvRow $b): int => $a->date <=> $b->date,
            );
        }
        unset($messages);

        return $grouped;
    }

    /**
     * @param list<ImboxChatCsvRow> $rows
     * @param array<string, int>    $userMap
     *
     * @return list<int>
     */
    private function importTalk(
        int|string $talkId,
        array $rows,
        string $accountId,
        array $userMap,
        ImboxChatCsvImportOptions $options,
        ImboxChatCsvImportResult $result,
    ): array {
        if ($rows === []) {
            return [];
        }

        $talkId = (string) $talkId;
        $first = $rows[0];
        $last = $rows[count($rows) - 1];
        $links = $this->resolveLinks($first, $accountId, $result);
        $responsibleUserId = $this->resolveUserId($first->responsibleName, $userMap);
        $deal = $links['deal'];
        if ($responsibleUserId === null && $deal !== null) {
            $responsibleUserId = $deal->getResponsibleId();
        }

        if ($responsibleUserId === null) {
            ++$result->responsibleUnresolved;
            $result->unmatchedResponsibleName($first->responsibleName);
        } else {
            ++$result->responsibleResolved;
        }

        $channel = ImboxChannel::fromApi($first->channel);
        $result->channels[$channel->value] = ($result->channels[$channel->value] ?? 0) + 1;
        $status = $this->statusFor($options, $last);
        $subject = $this->subjectFor($first, $links);
        $preview = $this->previewFor($last);
        $rawData = $this->conversationRawData($first, $last, $accountId, $responsibleUserId);

        $conversation = $this->conversations->findByExternal(ImboxProvider::AMOCRM, $talkId);
        if ($conversation === null) {
            $conversation = new ImboxConversation(
                provider: ImboxProvider::AMOCRM->value,
                channel: $channel->value,
                externalConversationId: $talkId,
                status: $status,
                subject: $subject,
                lastMessageAt: $last->date,
                lastMessagePreview: $preview,
                unreadCount: 0,
                counterpartyId: $links['counterpartyId'],
                contactId: $links['contactId'],
                dealId: $links['deal']?->getId(),
                responsibleUserId: $responsibleUserId,
                rawData: $rawData,
            );
            ++$result->conversationsCreated;
        } else {
            $conversation->refresh(
                channel: $channel,
                subject: $subject,
                lastMessageAt: $last->date,
                lastMessagePreview: $preview,
                counterpartyId: $links['counterpartyId'],
                contactId: $links['contactId'],
                dealId: $links['deal']?->getId(),
                responsibleUserId: $responsibleUserId,
                rawData: $rawData,
            );
            if ($options->forceStatus) {
                $conversation->changeStatus(ConversationStatus::from($status));
            }
            $conversation->markRead();
            ++$result->conversationsUpdated;
        }

        if (!$options->dryRun) {
            $this->conversations->save($conversation);
        }

        $conversationId = $conversation->getId();
        if ($conversationId === null) {
            return [];
        }

        $attachmentIds = $this->importMessages($conversationId, $rows, $options, $result);
        $this->importParticipants($conversationId, $rows, $first, $links, $userMap, $options, $result);

        return $attachmentIds;
    }

    /**
     * @param list<ImboxChatCsvRow> $rows
     *
     * @return list<int>
     */
    private function importMessages(
        int $conversationId,
        array $rows,
        ImboxChatCsvImportOptions $options,
        ImboxChatCsvImportResult $result,
    ): array {
        $attachmentIds = [];
        $occurrences = [];
        foreach ($rows as $row) {
            $key = implode('|', [
                $row->talkId,
                $row->date->format('Y-m-d H:i:s'),
                $row->direction,
                $row->author,
                $row->text,
                $row->mediaUrl,
            ]);
            $occurrences[$key] = ($occurrences[$key] ?? 0) + 1;
            $externalId = 'csv:' . hash('sha256', $key . '|' . $occurrences[$key]);

            $direction = $row->isOutgoing() ? MessageDirection::OUTGOING : MessageDirection::INCOMING;
            $senderType = $row->role === 'менеджер' ? MessageSenderType::USER : MessageSenderType::CLIENT;
            $mediaUrl = trim($row->mediaUrl) === '' ? null : trim($row->mediaUrl);
            $text = trim($row->text) === '' ? null : trim($row->text);
            if ($mediaUrl !== null) {
                ++$result->attachmentsFound;
            }
            $mediaType = $this->mediaType($mediaUrl);
            $mediaMetadata = $mediaUrl === null ? null : [
                'source' => 'csv',
                'originalUrl' => $mediaUrl,
                'filename' => $this->filename($mediaUrl),
            ];
            $rawPayload = $row->raw;
            $rawPayload['_row'] = $row->rowNumber;

            $message = $this->messages->findByExternal($conversationId, $externalId);
            if ($message === null) {
                $message = new ImboxMessage(
                    conversationId: $conversationId,
                    externalMessageId: $externalId,
                    direction: $direction,
                    senderType: $senderType,
                    text: $text,
                    senderName: $row->author !== '' ? $row->author : null,
                    mediaUrl: $mediaUrl,
                    mediaType: $mediaType,
                    mediaMetadata: $mediaMetadata,
                    createdAt: $row->date,
                    readAt: $row->date,
                    rawPayload: $rawPayload,
                );
                ++$result->messagesCreated;
            } else {
                $message->refresh(
                    direction: $direction,
                    senderType: $senderType,
                    text: $text,
                    senderName: $row->author !== '' ? $row->author : null,
                    senderAvatarUrl: null,
                    mediaUrl: $mediaUrl,
                    mediaType: $mediaType,
                    mediaMetadata: $mediaMetadata,
                    deliveryStatus: null,
                    createdAt: $row->date,
                    rawPayload: $rawPayload,
                );
                $message->markRead();
                ++$result->messagesUpdated;
            }

            if (!$options->dryRun) {
                $this->messages->save($message);
                $messageId = $message->getId();
                if ($messageId !== null && $mediaUrl !== null) {
                    $attachment = $this->attachmentImports->register(
                        $messageId,
                        $mediaUrl,
                        $this->filename($mediaUrl),
                    );
                    $attachmentId = $attachment->getId();
                    if ($attachmentId !== null) {
                        $attachmentIds[] = $attachmentId;
                    }
                }
            }
        }

        return $attachmentIds;
    }

    /**
     * @param list<ImboxChatCsvRow>              $rows
     * @param array{deal: ?\App\Module\Deal\Domain\Entity\Deal, contactId: ?int, counterpartyId: ?int} $links
     * @param array<string, int>                 $userMap
     */
    private function importParticipants(
        int $conversationId,
        array $rows,
        ImboxChatCsvRow $first,
        array $links,
        array $userMap,
        ImboxChatCsvImportOptions $options,
        ImboxChatCsvImportResult $result,
    ): void {
        $clientPhone = $this->firstPhone($first->phone);
        $clientKey = $clientPhone ?? ($links['contactId'] !== null ? 'contact:' . $links['contactId'] : 'name:' . $this->normalizeName($first->contactName));
        $client = $this->participants->findByExternal($conversationId, 'csv:client:' . $this->shortKey($clientKey));
        if ($client === null) {
            $client = new ImboxParticipant(
                conversationId: $conversationId,
                participantType: ImboxParticipantType::CLIENT,
                externalParticipantId: 'csv:client:' . $this->shortKey($clientKey),
                name: $first->contactName !== '' ? $first->contactName : 'Клиент',
                phone: $clientPhone,
                contactId: $links['contactId'],
                rawData: ['source' => 'csv', 'phone' => $first->phone],
            );
            ++$result->participantsCreated;
        } else {
            $client->refresh(
                participantType: ImboxParticipantType::CLIENT,
                name: $first->contactName !== '' ? $first->contactName : 'Клиент',
                avatarUrl: null,
                phone: $clientPhone,
                email: null,
                userId: null,
                contactId: $links['contactId'],
                rawData: ['source' => 'csv', 'phone' => $first->phone],
            );
            ++$result->participantsUpdated;
        }
        if (!$options->dryRun) {
            $this->participants->save($client);
        }

        $authors = [];
        foreach ($rows as $row) {
            if ($row->role === 'менеджер' && $row->author !== '') {
                $authors[$this->normalizeName($row->author)] = $row->author;
            }
        }

        foreach ($authors as $normalized => $name) {
            $externalId = 'csv:user:' . $this->shortKey($normalized);
            $userId = $this->resolveUserId($name, $userMap);
            $participant = $this->participants->findByExternal($conversationId, $externalId);
            if ($participant === null) {
                $participant = new ImboxParticipant(
                    conversationId: $conversationId,
                    participantType: ImboxParticipantType::USER,
                    externalParticipantId: $externalId,
                    name: $name,
                    userId: $userId,
                    rawData: ['source' => 'csv'],
                );
                ++$result->participantsCreated;
            } else {
                $participant->refresh(
                    participantType: ImboxParticipantType::USER,
                    name: $name,
                    avatarUrl: null,
                    phone: null,
                    email: null,
                    userId: $userId,
                    contactId: null,
                    rawData: ['source' => 'csv'],
                );
                ++$result->participantsUpdated;
            }
            if (!$options->dryRun) {
                $this->participants->save($participant);
            }
        }
    }

    /**
     * @param list<ImboxChatCsvRow> $rows
     * @param array<string, int>    $userMap
     */
    private function backfillTalk(
        int|string $talkId,
        array $rows,
        array $userMap,
        ImboxChatCsvImportOptions $options,
        ImboxChatCsvImportResult $result,
    ): void {
        $talkId = (string) $talkId;
        $conversation = $this->conversations->findByExternal(ImboxProvider::AMOCRM, $talkId);
        if ($conversation === null) {
            return;
        }

        $first = $rows[0];
        $userId = $this->resolveUserId($first->responsibleName, $userMap);
        if ($userId === null) {
            ++$result->responsibleUnresolved;
            $result->unmatchedResponsibleName($first->responsibleName);
            return;
        }

        ++$result->responsibleResolved;
        $conversation->changeResponsibleUser($userId);
        ++$result->conversationsUpdated;
        if (!$options->dryRun) {
            $this->conversations->save($conversation);
        }
    }

    /**
     * @return array{deal: ?\App\Module\Deal\Domain\Entity\Deal, contactId: ?int, counterpartyId: ?int}
     */
    private function resolveLinks(
        ImboxChatCsvRow $row,
        string $accountId,
        ImboxChatCsvImportResult $result,
    ): array {
        $deal = null;
        if ($row->amoDealId !== '') {
            $mapping = $this->amoMappings->findByAmo($accountId, 'leads', $row->amoDealId);
            if ($mapping !== null) {
                $deal = $this->deals->findById($mapping->getFinikEntityId());
            }
        }

        if ($deal === null) {
            ++$result->dealsUnresolved;
            $result->unresolvedDeal($row->amoDealId);
        } else {
            ++$result->dealsResolved;
        }

        $contactId = $deal?->getContactId();
        $counterpartyId = $deal?->getCounterpartyId();

        $dealId = $deal?->getId();
        if ($contactId === null && $dealId !== null) {
            foreach ($this->dealContacts->findByDeal($dealId) as $link) {
                if ($link['isMain'] || $contactId === null) {
                    $contactId = $link['contactId'];
                }
            }
        }

        $contact = $contactId === null ? null : $this->contacts->findById($contactId);
        if ($contact === null && $row->phone !== '') {
            foreach ($this->phones($row->phone) as $phone) {
                $contact = $this->contacts->findByPhone($phone);
                if ($contact !== null) {
                    break;
                }
            }
        }

        if ($contact !== null) {
            ++$result->contactsResolved;
            $contactId = $contact->getId();
            $counterpartyId ??= $contact->getCounterpartyId();
        }

        return ['deal' => $deal, 'contactId' => $contactId, 'counterpartyId' => $counterpartyId];
    }

    /**
     * @param array<string, int> $explicit
     *
     * @return array<string, int>
     */
    private function buildUserMap(array $explicit, string $accountId): array
    {
        $map = [];
        foreach ($explicit as $name => $userId) {
            if ($userId > 0) {
                $map[$this->normalizeName($name)] = $userId;
            }
        }

        foreach ($this->users->findAll() as $user) {
            $parts = array_filter([
                (string) $user->getLastName(),
                (string) $user->getFirstName(),
                (string) $user->getMiddleName(),
            ], static fn (string $part): bool => trim($part) !== '');
            $variants = [
                implode(' ', $parts),
                trim((string) $user->getFirstName() . ' ' . (string) $user->getLastName()),
                trim((string) $user->getLastName() . ' ' . (string) $user->getFirstName()),
                trim((string) $user->getFirstName() . ' ' . (string) $user->getMiddleName() . ' ' . (string) $user->getLastName()),
            ];
            foreach ($variants as $variant) {
                $normalized = $this->normalizeName($variant);
                if ($normalized !== '') {
                    $map[$normalized] ??= (int) $user->getId();
                }
            }
            $firstName = $this->normalizeName((string) $user->getFirstName());
            if ($firstName !== '' && !isset($map[$firstName])) {
                $map[$firstName] = (int) $user->getId();
            }
        }

        foreach ($this->crmUserMappings->findByAccount($accountId) as $mapping) {
            $name = $this->normalizeName((string) $mapping->getAmoName());
            $userId = $mapping->getFinikUserId();
            if ($name !== '' && $userId !== null && $userId > 0) {
                $map[$name] ??= $userId;
            }
        }

        return $map;
    }

    /**
     * @param array<string, int> $userMap
     */
    private function resolveUserId(string $name, array $userMap): ?int
    {
        $normalized = $this->normalizeName($name);
        if ($normalized === '') {
            return null;
        }

        return $userMap[$normalized] ?? null;
    }

    private function resolveAccountId(?string $explicit): string
    {
        if ($explicit !== null && trim($explicit) !== '') {
            return trim($explicit);
        }

        $oauthAccountId = $this->oauth->getStatus()->accountId;
        if ($oauthAccountId !== null && trim($oauthAccountId) !== '') {
            return trim($oauthAccountId);
        }

        $accountId = $this->amoConnection->getState()->accountId;
        if ($accountId !== null) {
            return (string) $accountId;
        }

        throw new RuntimeException(
            'Не удалось определить account_id amoCRM. Укажите --account-id или настройте подключение.',
        );
    }

    private function statusFor(ImboxChatCsvImportOptions $options, ImboxChatCsvRow $last): string
    {
        if ($options->status === 'auto') {
            return $last->isOutgoing()
                ? ConversationStatus::NO_REPLY_NEEDED->value
                : ConversationStatus::NEEDS_REPLY->value;
        }

        $status = ConversationStatus::tryFrom($options->status);
        if ($status === null) {
            throw new RuntimeException('Неизвестный статус беседы: ' . $options->status);
        }

        return $status->value;
    }

    /**
     * @param array{deal: ?\App\Module\Deal\Domain\Entity\Deal, contactId: ?int, counterpartyId: ?int} $links
     */
    private function subjectFor(ImboxChatCsvRow $row, array $links): string
    {
        $subject = trim($links['deal']?->getTitle() ?? '');
        if ($subject === '') {
            $subject = $row->dealTitle;
        }
        if ($subject === '') {
            $subject = $row->contactName;
        }
        if ($subject === '') {
            $subject = 'Чат ' . $row->talkId;
        }

        return mb_substr($subject, 0, 512);
    }

    private function previewFor(ImboxChatCsvRow $row): string
    {
        $text = trim($row->text);
        if ($text !== '') {
            return mb_substr($text, 0, 500);
        }

        return match ($this->mediaType($row->mediaUrl === '' ? null : $row->mediaUrl)) {
            'image' => '[изображение]',
            'audio' => '[аудио]',
            'video' => '[видео]',
            default => '[файл]',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function conversationRawData(
        ImboxChatCsvRow $first,
        ImboxChatCsvRow $last,
        string $accountId,
        ?int $responsibleUserId,
    ): array {
        return [
            'source' => 'csv',
            'accountId' => $accountId,
            'talkId' => $first->talkId,
            'amoDealId' => $first->amoDealId,
            'dealTitle' => $first->dealTitle,
            'stage' => $first->stage,
            'contactName' => $first->contactName,
            'phones' => $first->phone,
            'responsibleName' => $first->responsibleName,
            'responsibleUserId' => $responsibleUserId,
            'channel' => $first->channel,
            'link' => $first->link,
            'firstMessageAt' => $first->date->format(DATE_ATOM),
            'lastMessageAt' => $last->date->format(DATE_ATOM),
        ];
    }

    private function mediaType(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'bmp' => 'image',
            'mp3', 'm4a', 'ogg', 'wav', 'aac', 'amr' => 'audio',
            'mp4', 'mov', 'avi', 'mkv', 'webm' => 'video',
            default => 'file',
        };
    }

    private function filename(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return basename($path) !== '' ? basename($path) : 'file';
    }

    /**
     * @return list<string>
     */
    private function phones(string $value): array
    {
        $phones = [];
        foreach (preg_split('/[;,]/', $value) ?: [] as $part) {
            try {
                $phones[] = Phone::normalize(trim($part))->value;
            } catch (\InvalidArgumentException) {
                // Некорректный телефон не должен ломать импорт всей беседы.
            }
        }

        return array_values(array_unique($phones));
    }

    private function firstPhone(string $value): ?string
    {
        return $this->phones($value)[0] ?? null;
    }

    private function normalizeName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = (string) preg_replace('/\s+/u', ' ', $name);
        $name = (string) preg_replace('/[^\p{L}\p{N} ]+/u', '', $name);

        return trim($name);
    }

    private function shortKey(string $value): string
    {
        $normalized = $this->normalizeName($value);

        return mb_substr($normalized !== '' ? $normalized : hash('sha256', $value), 0, 100);
    }
}
