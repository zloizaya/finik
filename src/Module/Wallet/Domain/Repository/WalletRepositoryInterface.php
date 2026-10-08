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

namespace App\Module\Wallet\Domain\Repository;

use App\Module\Wallet\Domain\Entity\Wallet;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface WalletRepositoryInterface
{
    public function findById(int $id): ?Wallet;

    /**
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @return list<Wallet>
     */
    public function findAll(bool $includeDeleted = false): array;

    /**
     * Постраничный срез списка кошельков.
     *
     * @param PaginationParams $params
     * @param bool $includeDeleted при true — с удалёнными (soft delete)
     * @param list<int>|null $allowedIds ограничение по объектам (null — без ограничений)
     * @param list<int>|null $legalEntityFilter ограничение по юрлицам (null — без ограничений, Этап N4)
     * @return PaginatedResult<Wallet>
     */
    public function findPage(
        PaginationParams $params,
        bool $includeDeleted = false,
        ?array $allowedIds = null,
        ?array $legalEntityFilter = null,
    ): PaginatedResult;

    /**
     * @return list<Wallet>
     */
    public function findActive(): array;

    public function findWithDeleted(int $id): ?Wallet;

    public function save(Wallet $wallet): void;

    public function delete(Wallet $wallet): void;

    public function restore(Wallet $wallet): void;
}