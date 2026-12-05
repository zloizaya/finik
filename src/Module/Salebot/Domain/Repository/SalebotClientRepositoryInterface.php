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

namespace App\Module\Salebot\Domain\Repository;

use App\Module\Salebot\Domain\Entity\SalebotClient;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface SalebotClientRepositoryInterface
{
    public function findById(int $id): ?SalebotClient;

    public function findByExternalId(string $externalClientId): ?SalebotClient;

    public function findByPhone(?string $phone): ?SalebotClient;

    public function findByEmail(?string $email): ?SalebotClient;

    /**
     * Клиент, привязанный к контрагенту или контакту (для исходящих событий).
     */
    public function findFirstByCounterpartyOrContact(int $counterpartyId, ?int $contactId): ?SalebotClient;

    /**
     * @return list<SalebotClient>
     */
    public function findByCounterparty(int $counterpartyId): array;

    /** @return PaginatedResult<SalebotClient> */
    public function page(?string $search, ?bool $unmatched, PaginationParams $params): PaginatedResult;

    public function save(SalebotClient $client): void;

    public function countByCounterparty(int $counterpartyId): int;
}
