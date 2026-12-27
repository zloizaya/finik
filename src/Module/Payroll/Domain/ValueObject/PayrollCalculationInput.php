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

namespace App\Module\Payroll\Domain\ValueObject;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Entity\PayrollAdjustment;
use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use DateTimeImmutable;

/**
 * Полный вход расчёта начисления (чистое доменное ядро без зависимостей от БД).
 */
final readonly class PayrollCalculationInput
{
    /**
     * @param list<PayrollAdjustment> $adjustments
     * @param list<PayrollContractInfo> $contracts
     * @param list<PayrollAbsenceInterval> $absences
     * @param list<PayrollSickLeave> $sickLeaves
     * @param list<PayrollDealKpiDeal> $dealKpiDeals
     * @param list<string> $dealKpiWarnings
     */
    public function __construct(
        public Employee $employee,
        public DateTimeImmutable $periodStart,
        public DateTimeImmutable $periodEnd,
        public ?PayrollPolicy $policy,
        public ?ProductionCalendar $calendar,
        public EmployeePayrollProfile $profile,
        public array $adjustments = [],
        public array $contracts = [],
        public array $absences = [],
        public PayrollYearToDate $priorYtd = new PayrollYearToDate(),
        public array $sickLeaves = [],
        public bool $considerAbsences = true,
        public array $dealKpiDeals = [],
        public bool $dealKpiUnavailable = false,
        public bool $dealKpiNoUserLink = false,
        public array $dealKpiWarnings = [],
    ) {
    }
}
