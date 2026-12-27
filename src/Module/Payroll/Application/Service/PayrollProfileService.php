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

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Payroll\Domain\Entity\EmployeePayrollProfile;
use App\Module\Payroll\Domain\Enum\TaxResidency;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeePayrollProfileRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollProfileServiceInterface;
use InvalidArgumentException;

use function array_key_exists;
use function in_array;
use function is_int;
use function is_string;

final readonly class PayrollProfileService implements PayrollProfileServiceInterface
{
    private const ENTITY_TYPE = 'employee_payroll_profile';

    public function __construct(
        private EmployeePayrollProfileRepositoryInterface $profiles,
        private EmployeeRepositoryInterface $employees,
        private AuditServiceInterface $audit,
    ) {
    }

    public function findForEmployee(int $employeeId): array
    {
        $employee = $this->employees->findById($employeeId);
        if ($employee === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        $profile = $this->profiles->findByEmployeeId($employeeId);
        $isDefault = $profile === null;

        return [
            'profile' => $profile ?? EmployeePayrollProfile::defaultsForEmployee($employeeId),
            'isDefault' => $isDefault,
            'employee' => $employee,
        ];
    }

    public function upsert(int $employeeId, array $fields): EmployeePayrollProfile
    {
        $employee = $this->employees->findById($employeeId);
        if ($employee === null) {
            throw EmployeeNotFoundException::forId($employeeId);
        }

        $profile = $this->profiles->findByEmployeeId($employeeId);
        $isNew = $profile === null;
        $profile ??= EmployeePayrollProfile::defaultsForEmployee($employeeId);

        if (array_key_exists('taxResidency', $fields)) {
            $residency = $fields['taxResidency'];
            if (!is_string($residency) || !in_array($residency, TaxResidency::values(), true)) {
                throw new InvalidArgumentException('taxResidency must be resident or non_resident.');
            }
            $profile->changeTaxResidency($residency);
        }
        if (array_key_exists('insuranceExperienceMonths', $fields)) {
            $profile->changeInsuranceExperienceMonths(self::intValue($fields['insuranceExperienceMonths'], 'insuranceExperienceMonths'));
        }
        if (array_key_exists('districtCoefficientBps', $fields)) {
            $value = $fields['districtCoefficientBps'];
            $profile->changeDistrictCoefficientBps($value === null ? null : self::intValue($value, 'districtCoefficientBps'));
        }
        if (array_key_exists('contributionTariffCode', $fields)) {
            $code = $fields['contributionTariffCode'];
            if (!is_string($code)) {
                throw new InvalidArgumentException('contributionTariffCode must be a string.');
            }
            $profile->changeContributionTariffCode($code);
        }
        if (array_key_exists('monthlyNdflDeduction', $fields)) {
            $profile->changeMonthlyNdflDeduction(self::intValue($fields['monthlyNdflDeduction'], 'monthlyNdflDeduction'));
        }
        if (array_key_exists('regionalMrotKopecks', $fields)) {
            $value = $fields['regionalMrotKopecks'];
            $profile->changeRegionalMrotKopecks($value === null ? null : self::intValue($value, 'regionalMrotKopecks'));
        }
        if (array_key_exists('dealKpiRateBps', $fields)) {
            $profile->changeDealKpiRateBps(self::intValue($fields['dealKpiRateBps'], 'dealKpiRateBps'));
        }

        $this->profiles->save($profile);
        $this->audit->log(
            self::ENTITY_TYPE,
            (string) $employeeId,
            $isNew ? AuditAction::Create : AuditAction::Update,
            null,
            [
                'employeeId' => $employeeId,
                'taxResidency' => $profile->getTaxResidency(),
                'contributionTariffCode' => $profile->getContributionTariffCode(),
                'monthlyNdflDeduction' => $profile->getMonthlyNdflDeduction(),
                'dealKpiRateBps' => $profile->getDealKpiRateBps(),
            ],
        );

        return $profile;
    }

    private static function intValue(mixed $value, string $field): int
    {
        if (!is_int($value)) {
            throw new InvalidArgumentException($field . ' must be an integer.');
        }

        return $value;
    }
}
