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

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface EmployeeServiceInterface
{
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
     * @return list<Employee>
     */
    public function findAll(?string $status = null, ?string $search = null, ?int $departmentId = null): array;

    public function findById(int $id): ?Employee;

    /**
     * @throws EmployeeNotFoundException сотрудник не найден (404)
     */
    public function findOrFail(int $id): Employee;

    /**
     * @param array<string, mixed> $profile дополнительные поля карточки
     *        (phone, email, birthDate, managerId, employmentType, schedule,
     *        probationEndDate, address)
     */
    public function create(
        string $fullName,
        string $position,
        DateTimeImmutable $hireDate,
        int $salary,
        ?string $currency,
        ?int $paymentDay,
        ?int $legalEntityId = null,
        ?int $departmentId = null,
        array $profile = [],
        ?string $ndflPayer = null,
        ?string $payoutFrequency = null,
        ?int $paymentDay2 = null,
        ?int $paymentWeekday = null,
    ): Employee;

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): Employee;

    public function terminate(int $id, DateTimeImmutable $terminationDate): Employee;

    /**
     * Привязать системного пользователя к сотруднику (null — отвязать).
     *
     * @throws EmployeeNotFoundException сотрудник не найден (404)
     * @throws \App\Module\Auth\Domain\Exception\UserNotFoundException пользователь не найден (404)
     * @throws \App\Module\Payroll\Domain\Exception\EmployeeTerminatedException уволенному нельзя назначить пользователя (409)
     * @throws \App\Module\Payroll\Domain\Exception\EmployeeUserAlreadyMappedException пользователь уже привязан к другому сотруднику (409)
     */
    public function assignUser(int $employeeId, ?int $userId): Employee;

    public function delete(int $id): void;
}
