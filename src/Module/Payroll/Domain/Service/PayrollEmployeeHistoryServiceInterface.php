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

interface PayrollEmployeeHistoryServiceInterface
{
    /**
     * @return array{
     *     employee: array{id: int, fullName: string, position: string, departmentId: int|null, currency: string, status: string},
     *     totalsByCurrency: list<array{currency: string, accrued: int, paid: int, remaining: int}>,
     *     items: list<array{
     *         id: string,
     *         date: string,
     *         type: string,
     *         amount: int,
     *         currency: string,
     *         status: string,
     *         sourceType: string,
     *         sourceLabel: string,
     *         sourceId: int,
     *         document: string,
     *         periodStart: string|null,
     *         periodEnd: string|null,
     *         walletId: int|null,
     *         transactionId: int|null
     *     }>,
     *     total: int,
     *     page: int,
     *     perPage: int,
     *     pages: int
     * }
     */
    public function history(int $employeeId, int $page = 1, int $perPage = 50): array;
}
