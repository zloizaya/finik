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

use App\Module\Payroll\Domain\ValueObject\AccrualCalculationResult;
use App\Module\Payroll\Domain\ValueObject\VacationCalculationInput;
use App\Shared\Domain\Money\Rounding;
use InvalidArgumentException;

/**
 * Расчёт отпускных: средний дневной × дни отпуска, прогрессивный НДФЛ и
 * страховые взносы по политике; вычитаемые взносы/НДФЛ по YTD.
 */
final class VacationCalculator
{
    public function __construct(
        private readonly PayrollTaxCalculator $taxCalculator = new PayrollTaxCalculator(),
    ) {
    }

    public function calculate(VacationCalculationInput $input): AccrualCalculationResult
    {
        $days = $input->days;
        if ($days < 1) {
            throw new InvalidArgumentException('Vacation days must be positive.');
        }
        if ($input->startDate > $input->endDate) {
            throw new InvalidArgumentException('Vacation start date must not be later than end date.');
        }

        $warnings = $input->average->warnings;
        $gross = Rounding::halfUp($input->average->averageDailyKopecks * $days, 1);
        $profile = $input->profile;

        $selfNdfl = $input->employee->isSelfNdflPayer();
        if ($selfNdfl) {
            $warnings[] = 'ndfl_paid_by_employee';
        }
        $ndflDetail = $selfNdfl
            ? [
                'mode' => 'self_paid',
                'monthlyDeductionKopecks' => $profile->getMonthlyNdflDeduction(),
                'monthlyTaxableIncome' => 0,
                'cumulativeTaxableBase' => 0,
                'taxCumulative' => 0,
                'priorWithheld' => 0,
                'withheld' => 0,
                'brackets' => [],
            ]
            : $this->taxCalculator->ndfl(
                $input->config,
                $profile->getTaxResidencyEnum(),
                $profile->getMonthlyNdflDeduction(),
                $gross,
                $input->priorTaxableBase,
                $input->priorNdfl,
            );
        $contributionsDetail = $this->taxCalculator->contributions(
            $input->config,
            $profile->getContributionTariffCode(),
            $gross,
            $input->priorContributionBase,
            $input->priorContributions,
            $warnings,
        );

        $ndfl = $selfNdfl ? 0 : (int) $ndflDetail['withheld'];
        $contributions = (int) $contributionsDetail['withheld'];
        $net = $selfNdfl ? $gross : $gross - $ndfl;

        $breakdown = [
            'version' => 1,
            'calculatedAt' => (new \DateTimeImmutable())->format(DATE_ATOM),
            'policy' => [
                'id' => $input->policyId,
            ],
            'employee' => [
                'id' => $input->employee->getId(),
                'fullName' => $input->employee->getFullName(),
                'currency' => $input->employee->getCurrency(),
            ],
            'startDate' => $input->startDate->format('Y-m-d'),
            'endDate' => $input->endDate->format('Y-m-d'),
            'days' => $days,
            'average' => $input->average->breakdown,
            'averageEarningsKopecks' => $input->average->earningsKopecks,
            'averageDailyKopecks' => $input->average->averageDailyKopecks,
            'vacationPayKopecks' => $gross,
            'ndfl' => $ndflDetail,
            'contributions' => $contributionsDetail,
            'totals' => [
                'gross' => $gross,
                'ndfl' => $ndfl,
                'contributions' => $contributions,
                'net' => $net,
            ],
            'warnings' => $warnings,
        ];

        return new AccrualCalculationResult(
            $gross,
            $ndfl,
            $contributions,
            $net,
            $gross,
            $input->employee->getCurrency(),
            $input->policyId,
            $breakdown,
            $warnings,
        );
    }
}
