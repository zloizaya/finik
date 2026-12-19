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

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\Entity\SickLeave;
use App\Module\Payroll\Domain\ValueObject\SickLeaveCalculationResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface SickLeaveServiceInterface
{
    /**
     * @return PaginatedResult<SickLeave>
     */
    public function findPage(
        PaginationParams $params,
        ?int $employeeId = null,
        ?string $status = null,
        ?string $cause = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
    ): PaginatedResult;

    public function findById(int $id): SickLeave;

    /**
     * Предварительный расчёт без сохранения.
     *
     * @param array<array-key, mixed> $data
     */
    public function preview(array $data): SickLeaveCalculationResult;

    /**
     * @param array<array-key, mixed> $data
     */
    public function create(array $data, ?int $actorId = null): SickLeave;

    /**
     * @param array<array-key, mixed> $data
     */
    public function update(int $id, array $data): SickLeave;

    public function approve(int $id, ?int $actorId = null): SickLeave;

    public function cancel(int $id, ?int $actorId = null): SickLeave;

    public function delete(int $id): void;
}
