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

use App\Module\Payroll\Domain\Entity\Employee;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface EmployeeRepositoryInterface
{
    public function findById(int $id): ?Employee;

    /** Сотрудник, привязанный к системному пользователю (не более одного). */
    public function findByUserId(int $userId): ?Employee;

    /**
     * @return list<Employee>
     */
    public function findAll(?string $status = null, ?string $search = null, ?int $departmentId = null): array;

    /**
     * @return PaginatedResult<Employee>
     */
    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?string $search = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        ?string $sort = null,
        string $order = 'asc',
    ): PaginatedResult;

    /**
     * Сотрудники, работавшие в указанный период (для массового расчёта начислений).
     *
     * @return list<Employee>
     */
    public function findWorkingDuring(\DateTimeImmutable $periodStart, \DateTimeImmutable $periodEnd): array;

    public function save(Employee $employee): void;

    public function delete(Employee $employee): void;

    /** Жёсткое удаление всех сотрудников (техническая подчистка БД). */
    public function deleteAll(): void;
}
