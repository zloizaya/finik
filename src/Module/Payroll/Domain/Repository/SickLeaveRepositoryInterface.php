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

namespace App\Module\Payroll\Domain\Repository;

use App\Module\Payroll\Domain\Entity\SickLeave;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface SickLeaveRepositoryInterface
{
    public function findById(int $id): ?SickLeave;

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

    public function existsActiveCertificate(
        int $employeeId,
        string $certificateNumber,
        ?int $excludeId = null,
    ): bool;

    /**
     * Утверждённые больничные этого сотрудника, пересекающие [from, to],
     * сортировка id ASC.
     *
     * @return list<SickLeave>
     */
    public function findApprovedOverlapping(
        int $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $excludeId = null,
    ): array;

    public function save(SickLeave $sickLeave): void;

    public function delete(SickLeave $sickLeave): void;
}
