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

namespace App\Module\Employee\Application\Service;

use App\Module\Employee\Domain\Enum\EmploymentContractStatus;
use App\Module\Employee\Domain\Repository\EmploymentContractRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollContractProviderInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollContractInfo;
use DateTimeImmutable;

/**
 * Адаптер договоров модуля Employee для расчёта ФОТ.
 *
 * Возвращает активные договоры (main/part_time/contractor), пересекающие период
 * включительно; если их нет — Payroll fallback-ится на Employee.salary.
 */
final readonly class EmploymentContractPayrollProvider implements PayrollContractProviderInterface
{
    public function __construct(
        private EmploymentContractRepositoryInterface $contracts,
    ) {
    }

    public function activeContractsForEmployee(
        int $employeeId,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): array {
        $result = [];
        foreach ($this->contracts->findForEmployee($employeeId) as $contract) {
            if ($contract->getStatus() !== EmploymentContractStatus::ACTIVE) {
                continue;
            }
            if ($contract->getStartDate() > $periodEnd) {
                continue;
            }
            $endDate = $contract->getEndDate();
            if ($endDate !== null && $endDate < $periodStart) {
                continue;
            }
            $result[] = new PayrollContractInfo(
                $contract->getNumber(),
                $contract->getType()->value,
                $contract->getSalaryKopecks(),
                $contract->getStartDate(),
                $endDate,
            );
        }

        return $result;
    }

    public function syncActiveMainSalary(int $employeeId, int $salaryKopecks): void
    {
        $contract = $this->contracts->findActiveMain($employeeId);

        if ($contract === null || $contract->getSalaryKopecks() === $salaryKopecks) {
            return;
        }

        $contract->update(['salaryKopecks' => $salaryKopecks]);
        $this->contracts->save($contract);
    }
}
