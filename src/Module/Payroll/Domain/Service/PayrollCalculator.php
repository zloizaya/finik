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

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Exception\PayrollEmployeeNotWorkingException;
use App\Module\Payroll\Domain\ValueObject\PayrollAmount;
use DateTimeImmutable;

/**
 * Расчёт начисления по окладу за период.
 *
 * Ставки — управленческие допущения, соответствующие общему режиму налогообложения
 * в РФ (НДФЛ 13 %, страховые взносы работодателя ≈ 30 % от фонда). Точные ставки
 * определяются бухгалтером в 1С, здесь они нужны для предварительной оценки
 * нагрузки на ФОТ.
 */
final class PayrollCalculator
{
    public const NDFL_RATE_PERCENT = 13;
    public const CONTRIBUTION_RATE_PERCENT = 30;

    private const MINOR_UNITS = 100;

    /**
     * @throws PayrollEmployeeNotWorkingException сотрудник не работал в периоде
     */
    public function calculate(
        Employee $employee,
        DateTimeImmutable $periodStart,
        DateTimeImmutable $periodEnd,
    ): PayrollAmount {
        $months = $employee->monthsInPeriod($periodStart, $periodEnd);

        if ($months < 1) {
            throw PayrollEmployeeNotWorkingException::create();
        }

        $gross = $employee->getSalary() * $months;
        $ndfl = self::percentOf($gross, self::NDFL_RATE_PERCENT);
        $contributions = self::percentOf($gross, self::CONTRIBUTION_RATE_PERCENT);

        return new PayrollAmount(
            $gross,
            $ndfl,
            $contributions,
            $gross - $ndfl,
            $employee->getCurrency(),
            $months,
        );
    }

    /**
     * Сумма налога/взноса с округлением half-up.
     */
    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv($amount * $percent * 2 + self::MINOR_UNITS, self::MINOR_UNITS * 2);
    }
}