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

use App\Module\Payroll\Domain\ValueObject\PayrollContractInfo;
use DateTimeImmutable;

/**
 * Опциональный провайдер активных трудовых договоров (адаптер в модуле Employee).
 */
interface PayrollContractProviderInterface
{
    /**
     * Активные договоры сотрудника, пересекающие период включительно.
     *
     * @return list<PayrollContractInfo>
     */
    public function activeContractsForEmployee(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): array;

    /**
     * Синхронизировать оклад активного основного договора с окладом из карточки
     * сотрудника. Дополнительные договоры (part_time/contractor) не меняются.
     */
    public function syncActiveMainSalary(int $employeeId, int $salaryKopecks): void;
}
