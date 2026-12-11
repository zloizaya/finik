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

namespace App\Module\Uis\Domain\Repository;

use App\Module\Uis\Domain\Entity\UisCallLog;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface UisCallLogRepositoryInterface
{
    public function findById(int $id): ?UisCallLog;

    public function findByExternalId(string $externalCallId): ?UisCallLog;

    /**
     * @return list<UisCallLog>
     */
    public function findByCounterparty(int $counterpartyId, int $limit = 5): array;

    /**
     * @return list<UisCallLog>
     */
    public function findByDeal(int $dealId, int $limit = 5): array;

    public function findLastByCounterparty(int $counterpartyId): ?UisCallLog;

    public function findLastByDeal(int $dealId): ?UisCallLog;

    public function countByCounterparty(int $counterpartyId): int;

    /**
     * @param array<array-key, mixed> $filters
     *
     * @return PaginatedResult<UisCallLog>
     */
    public function page(array $filters, PaginationParams $params): PaginatedResult;

    public function save(UisCallLog $call): void;
}
