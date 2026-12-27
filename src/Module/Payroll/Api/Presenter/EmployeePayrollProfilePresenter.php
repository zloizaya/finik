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

namespace App\Module\Payroll\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;

/**
 * @implements PresenterInterface<array<string, mixed>>
 */
final readonly class EmployeePayrollProfilePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        $profile = $value['profile'] ?? null;
        $employee = $value['employee'] ?? null;
        if (!$profile instanceof EmployeePayrollProfile || !$employee instanceof Employee) {
            return [];
        }

        return [
            'employeeId' => $profile->getEmployeeId(),
            'employeeName' => $employee->getFullName(),
            'isDefault' => ($value['isDefault'] ?? false) === true,
            'taxResidency' => $profile->getTaxResidency(),
            'insuranceExperienceMonths' => $profile->getInsuranceExperienceMonths(),
            'districtCoefficientBps' => $profile->getDistrictCoefficientBps(),
            'contributionTariffCode' => $profile->getContributionTariffCode(),
            'monthlyNdflDeduction' => $profile->getMonthlyNdflDeduction(),
            'regionalMrotKopecks' => $profile->getRegionalMrotKopecks(),
            'dealKpiRateBps' => $profile->getDealKpiRateBps(),
            'createdAt' => $profile->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $profile->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}
