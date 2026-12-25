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
use App\Module\Payroll\Domain\Entity\PayrollPolicy;
use App\Module\Payroll\Domain\Enum\SickLeaveCause;
use DateTimeImmutable;

/**
 * Вход расчёта больничного листа (чистое доменное ядро без БД).
 */
final readonly class SickLeaveCalculationInput
{
    public function __construct(
        public Employee $employee,
        public DateTimeImmutable $issueDate,
        public DateTimeImmutable $startDate,
        public DateTimeImmutable $endDate,
        public SickLeaveCause $cause,
        public PayrollPolicy $policy,
        public EmployeePayrollProfile $profile,
        public int $referenceYear1,
        public int $referenceYear2,
        public int $earningsYear1,
        public int $earningsYear2,
        public bool $earningsYear1Manual = false,
        public bool $earningsYear2Manual = false,
        public ?int $experienceMonthsOverride = null,
        public int $priorContributionBaseYtd = 0,
        public string $certificateNumber = '',
    ) {
    }
}
