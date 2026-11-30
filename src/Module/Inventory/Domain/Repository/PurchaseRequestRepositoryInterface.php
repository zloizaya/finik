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

namespace App\Module\Inventory\Domain\Repository;

use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface PurchaseRequestRepositoryInterface
{
    public function findById(int $id): ?PurchaseRequest;

    /** Блокирует строку заявки до конца транзакции. */
    public function findByIdForUpdate(int $id): ?PurchaseRequest;

    /**
     * @param list<int> $ids
     * @return list<PurchaseRequest>
     */
    public function findByIds(array $ids): array;

    /**
     * @return PaginatedResult<PurchaseRequest>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?bool $mine = null,
        int $currentUserId = 0,
        ?string $search = null,
    ): PaginatedResult;

    /**
     * Заявки, ожидающие решения: статус `new`, кроме собственных заявок
     * текущего пользователя (self-approval запрещён).
     *
     * @return PaginatedResult<PurchaseRequest>
     */
    public function findApprovalQueue(PaginationParams $params, int $currentUserId): PaginatedResult;

    public function countByNumberPrefix(string $prefix): int;

    public function existsByNumber(string $number): bool;

    public function save(PurchaseRequest $request): void;

    public function delete(PurchaseRequest $request): void;
}
