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

namespace App\Module\Payroll\Application\Service;

use App\Module\Payroll\Domain\Entity\PayrollPayment;
use App\Module\Payroll\Domain\Enum\PayrollPaymentStatus;
use App\Module\Payroll\Domain\Service\PayrollContractProviderInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryStaleDetectorInterface;

final readonly class PayrollSalaryStaleDetector implements PayrollSalaryStaleDetectorInterface
{
    public function __construct(
        private PayrollContractProviderInterface $contractProvider,
    ) {
    }

    public function detect(PayrollPayment $payment): array
    {
        $breakdown = $payment->getBreakdown();
        $source = is_array($breakdown) && is_array($breakdown['salarySource'] ?? null)
            ? $breakdown['salarySource']
            : [];
        $used = is_int($source['baseMonthlyKopecks'] ?? null) ? $source['baseMonthlyKopecks'] : null;
        $savedType = is_string($source['type'] ?? null) ? $source['type'] : null;

        $employee = $payment->getEmployee();
        $contracts = $this->contractProvider->activeContractsForEmployee(
            $employee->getId(),
            $payment->getPeriodStart(),
            $payment->getPeriodEnd(),
        );
        $contractBase = 0;
        foreach ($contracts as $contract) {
            $contractBase += $contract->salaryKopecks;
        }
        $currentType = $contracts !== [] && $contractBase > 0 ? 'contract' : 'employee.salary';
        $current = $currentType === 'contract' ? $contractBase : $employee->getSalary();

        $reason = null;
        if ($payment->getStatusEnum() === PayrollPaymentStatus::CALCULATED) {
            $semantics = is_array($breakdown) && is_string($breakdown['salarySemantics'] ?? null)
                ? $breakdown['salarySemantics']
                : null;
            if ($breakdown === null || $breakdown === []) {
                $reason = 'legacy';
            } elseif ($semantics !== 'gross') {
                $reason = 'net_semantics';
            } elseif ($used !== $current || $savedType !== $currentType) {
                $reason = 'salary_changed';
            }
        }

        return [
            'salaryStale' => $reason !== null,
            'usedSalaryBaseMonthlyKopecks' => $used,
            'currentSalaryBaseMonthlyKopecks' => $current,
            'salaryStaleReason' => $reason,
        ];
    }
}
