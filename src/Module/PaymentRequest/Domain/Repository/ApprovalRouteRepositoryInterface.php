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

namespace App\Module\PaymentRequest\Domain\Repository;

use App\Module\PaymentRequest\Domain\Entity\ApprovalRoute;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface ApprovalRouteRepositoryInterface
{
    public function findById(int $id): ?ApprovalRoute;

    /**
     * @return list<ApprovalRoute>
     */
    public function findActive(): array;

    /**
     * @return list<ApprovalRoute>
     */
    public function findAll(): array;

    public function findPage(PaginationParams $params, ?bool $isActive = null): PaginatedResult;

    public function save(ApprovalRoute $route): void;

    public function delete(ApprovalRoute $route): void;
}