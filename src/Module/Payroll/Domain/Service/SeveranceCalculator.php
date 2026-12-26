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
use App\Module\Payroll\Domain\ValueObject\SeveranceCalculationInput;
use App\Shared\Domain\Money\Rounding;
use InvalidArgumentException;

use function max;
use function min;

/**
 * Расчёт при увольнении: выходное пособие (дни × кратность) и компенсация
 * неиспользованного отпуска, НДФЛ/взносы с облагаемой части (выходное пособие
 * освобождено в пределах лимита политики, превышение и компенсация отпуска
 * облагаются).
 */
final class SeveranceCalculator
{
    public function __construct(
        private readonly PayrollTaxCalculator $taxCalculator = new PayrollTaxCalculator(),
    ) {
    }

    public function calculate(SeveranceCalculationInput $input): AccrualCalculationResult
    {
        if ($input->severanceDays < 1) {
            throw new InvalidArgumentException('Severance days must be positive.');
        }
        if ($input->severanceMultiplierBps < 1) {
            throw new InvalidArgumentException('Severance multiplier must be positive.');
        }
        if ($input->unusedVacationDays < 0) {
            throw new InvalidArgumentException('Unused vacation days must not be negative.');
        }

        $warnings = $input->average->warnings;
        $avgDaily = $input->average->averageDailyKopecks;
        $severanceBase = $avgDaily * $input->severanceDays;
        $severanceAmount = Rounding::halfUp($severanceBase * $input->severanceMultiplierBps, 10000);
        $vacationCompensation = Rounding::halfUp($avgDaily * $input->unusedVacationDays, 1);

        $monthlyAverage = $avgDaily * $input->severanceDays;
        $config = $input->config;
        $exemptLimit = $config->severanceExemptLimitKopecks
            ?? $monthlyAverage * $config->severanceExemptMonths;
        $exemptLimit = max(0, $exemptLimit);
        $exemptSeverance = min($severanceAmount, $exemptLimit);
        $taxableSeverance = $severanceAmount - $exemptSeverance;
        $taxableIncome = $vacationCompensation + $taxableSeverance;
        $gross = $severanceAmount + $vacationCompensation;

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
                $config,
                $profile->getTaxResidencyEnum(),
                $profile->getMonthlyNdflDeduction(),
                $taxableIncome,
                $input->priorTaxableBase,
                $input->priorNdfl,
            );
        $contributionsDetail = $this->taxCalculator->contributions(
            $config,
            $profile->getContributionTariffCode(),
            $taxableIncome,
            $input->priorContributionBase,
            $input->priorContributions,
            $warnings,
        );

        $ndfl = $selfNdfl ? 0 : (int) $ndflDetail['withheld'];
        $contributions = (int) $contributionsDetail['withheld'];
        $net = $selfNdfl ? $gross : $gross - $ndfl;
        if ($taxableSeverance > 0) {
            $warnings[] = 'severance_excess_over_exempt_limit_taxable';
        }
        if ($severanceAmount > 0 && $exemptSeverance > 0) {
            $warnings[] = 'severance_exempt_within_limit';
        }

        $breakdown = [
            'version' => 1,
            'calculatedAt' => (new \DateTimeImmutable())->format(DATE_ATOM),
            'employee' => [
                'id' => $input->employee->getId(),
                'fullName' => $input->employee->getFullName(),
                'currency' => $input->employee->getCurrency(),
            ],
            'terminationDate' => $input->terminationDate->format('Y-m-d'),
            'average' => $input->average->breakdown,
            'averageDailyKopecks' => $avgDaily,
            'severanceDays' => $input->severanceDays,
            'severanceMultiplierBps' => $input->severanceMultiplierBps,
            'severanceBaseAmountKopecks' => $severanceBase,
            'severanceAmountKopecks' => $severanceAmount,
            'unusedVacationDays' => $input->unusedVacationDays,
            'vacationCompensationKopecks' => $vacationCompensation,
            'exemptLimitKopecks' => $exemptLimit,
            'exemptAmountKopecks' => $exemptSeverance,
            'taxableSeveranceKopecks' => $taxableSeverance,
            'taxableIncomeKopecks' => $taxableIncome,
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
            $taxableIncome,
            $input->employee->getCurrency(),
            $input->policyId,
            $breakdown,
            $warnings,
        );
    }
}
