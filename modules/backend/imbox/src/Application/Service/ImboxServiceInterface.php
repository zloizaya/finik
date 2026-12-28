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

use App\Module\Imbox\Domain\Entity\ImboxAttachment;
use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Exception\ImboxException;
use App\Module\Imbox\Domain\Entity\ImboxMessage;
use App\Module\Imbox\Domain\Entity\ImboxParticipant;
use App\Module\Imbox\Domain\Enum\ConversationStatus;
use App\Module\Imbox\Domain\Enum\ImboxLinkEntityType;
use App\Module\Imbox\Domain\ValueObject\ImboxAccessScope;
use App\Module\Imbox\Domain\ValueObject\ImboxAttachmentFile;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface ImboxServiceInterface
{
    /**
     * @param array<array-key, mixed> $filters
     *
     * @return PaginatedResult<ImboxConversation>
     */
    public function getConversations(array $filters, PaginationParams $params, ImboxAccessScope $scope): PaginatedResult;

    /**
     * @return list<ImboxConversation>
     */
    public function poll(DateTimeImmutable $since, ImboxAccessScope $scope, int $limit = 100): array;

    public function getConversation(int $id, ImboxAccessScope $scope): ImboxConversation;

    /**
     * @return list<ImboxMessage>
     */
    public function getMessages(int $conversationId, ?int $beforeId, int $limit, ImboxAccessScope $scope): array;

    /**
     * @param list<int> $messageIds
     *
     * @return array<int, list<ImboxAttachment>>
     */
    public function getMessageAttachments(array $messageIds): array;

    /**
     * Файл вложения с проверкой видимости его беседы.
     *
     * @throws ImboxException
     */
    public function getAttachmentFile(int $attachmentId, ImboxAccessScope $scope): ImboxAttachmentFile;

    /**
     * @return list<ImboxParticipant>
     */
    public function getParticipants(int $conversationId, ImboxAccessScope $scope): array;

    public function updateStatus(int $id, ConversationStatus $status, ImboxAccessScope $scope, ?int $actorId = null): ImboxConversation;

    /**
     * @param list<int> $ids
     */
    public function bulkUpdateStatus(array $ids, ConversationStatus $status, ImboxAccessScope $scope, ?int $actorId = null): int;

    public function markFavorite(int $id, bool $isFavorite, ImboxAccessScope $scope, ?int $actorId = null): ImboxConversation;

    public function markRead(int $id, ImboxAccessScope $scope, ?int $actorId = null): ImboxConversation;

    public function updateResponsible(int $id, ?int $userId, ImboxAccessScope $scope, ?int $actorId = null): ImboxConversation;

    public function link(int $id, ImboxLinkEntityType $type, int $entityId, ImboxAccessScope $scope): ImboxConversation;

    public function unlink(int $id, ImboxLinkEntityType $type, ImboxAccessScope $scope): ImboxConversation;
}
