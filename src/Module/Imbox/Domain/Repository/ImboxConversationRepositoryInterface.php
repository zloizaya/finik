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

namespace App\Module\Imbox\Domain\Repository;

use App\Module\Imbox\Domain\Entity\ImboxConversation;
use App\Module\Imbox\Domain\Enum\ImboxProvider;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface ImboxConversationRepositoryInterface
{
    public function findById(int $id): ?ImboxConversation;

    public function findByExternal(ImboxProvider $provider, string $externalConversationId): ?ImboxConversation;

    /**
     * @param array<array-key, mixed> $filters
     *
     * @return PaginatedResult<ImboxConversation>
     */
    public function page(array $filters, PaginationParams $params): PaginatedResult;

    /**
     * @return list<ImboxConversation>
     */
    public function findChangedSince(DateTimeImmutable $since, int $limit = 100): array;

    /**
     * @return list<ImboxConversation>
     */
    public function findByCounterparty(int $counterpartyId, int $limit = 5): array;

    /**
     * @return list<ImboxConversation>
     */
    public function findByContact(int $contactId, int $limit = 5): array;

    /**
     * @return list<ImboxConversation>
     */
    public function findByDeal(int $dealId, int $limit = 5): array;

    public function save(ImboxConversation $conversation): void;
}
