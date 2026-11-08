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

namespace Tests\Unit\Report;

use App\Module\Report\Application\Service\OwnerDashboardCalculator;
use Codeception\Test\Unit;

/**
 * Чистый расчёт дашборда собственника — без БД и зависимостей.
 */
final class OwnerDashboardCalculatorTest extends Unit
{
    private OwnerDashboardCalculator $calculator;

    protected function _before(): void
    {
        $this->calculator = new OwnerDashboardCalculator();
    }

    public function testBasicCalculation(): void
    {
        $result = $this->calculator->calculate(
            '2026-10-13',
            'RUB',
            50000000,
            $this->byWallet(),
            ['vat' => 100000, 'payroll' => 200000, 'payrollPayable' => 50000, 'scheduled' => 300000, 'approvals' => 100000, 'payables' => 250000],
            3000000,
            ['periodStart' => '2026-10-01', 'periodEnd' => '2026-10-13', 'profit' => 1000000, 'ytdProfit' => 8000000],
            ['paidThreeMonths' => 0, 'paidYtd' => 2000000, 'declaredOpen' => 500000, 'safeRatioPermille' => 500],
            [],
        );

        self::assertSame('2026-10-13', $result['asOf']);
        self::assertSame('RUB', $result['baseCurrency']);
        self::assertSame(OwnerDashboardCalculator::METHODOLOGY, $result['methodology']);
        self::assertSame(50000000, $result['cash']['total']);
        self::assertSame(100000, $result['cash']['reserved']['vat']);
        self::assertSame(1000000, $result['cash']['reserved']['totalReserved']);
        self::assertSame(49000000, $result['freeCash']);
        // netProfit = P&L 3мес + выплаченные дивиденды за 3 месяца.
        self::assertSame(1000000, $result['profit']['netProfit']);
        // ytdNetProfit = YTD P&L + выплачено с начала года.
        self::assertSame(10000000, $result['profit']['ytdNetProfit']);
        // declared = paidYtd + открытые заявленные.
        self::assertSame(2500000, $result['dividends']['declared']);
        self::assertSame(2000000, $result['dividends']['paid']);
        // potential = min(ytdNet − paidYtd = 8 000 000, freeCash×0.5 = 24 500 000) = 8 000 000.
        self::assertSame(8000000, $result['dividends']['potential']);
        self::assertEqualsWithDelta(0.5, $result['dividends']['safeRatio'], 0.0001);
        // safetyMonths = freeCash×3 / expense3m = 147 000 000 / 3 000 000 = 49.
        self::assertSame(49, $result['safetyMonths']);
        self::assertSame([], $result['warnings']);
    }

    public function testNegativeFreeCashGivesZeroPotential(): void
    {
        $result = $this->calculator->calculate(
            '2026-10-13',
            'RUB',
            1000000,
            $this->byWallet(),
            ['vat' => 0, 'payroll' => 0, 'payrollPayable' => 0, 'scheduled' => 0, 'approvals' => 0, 'payables' => 3000000],
            1000000,
            ['periodStart' => '2026-10-01', 'periodEnd' => '2026-10-13', 'profit' => 5000000, 'ytdProfit' => 9000000],
            ['paidThreeMonths' => 0, 'paidYtd' => 0, 'declaredOpen' => 0, 'safeRatioPermille' => 500],
            [],
        );

        self::assertSame(-2000000, $result['freeCash']);
        // freeCash×0.5 = −1 000 000 < прибыль — potential ограничен нулём.
        self::assertSame(0, $result['dividends']['potential']);
        // Запас прочности отрицательный: кэша не хватает даже на месяц.
        self::assertSame(-6, $result['safetyMonths']);
    }

    public function testZeroExpenseMeansNoSafetyMonths(): void
    {
        $result = $this->calculator->calculate(
            '2026-10-13',
            'RUB',
            5000000,
            $this->byWallet(),
            ['vat' => 0, 'payroll' => 0, 'payrollPayable' => 0, 'scheduled' => 0, 'approvals' => 0, 'payables' => 0],
            0,
            ['periodStart' => '2026-10-01', 'periodEnd' => '2026-10-13', 'profit' => 0, 'ytdProfit' => 0],
            ['paidThreeMonths' => 0, 'paidYtd' => 0, 'declaredOpen' => 0, 'safeRatioPermille' => 500],
            [],
        );

        self::assertNull($result['safetyMonths']);
    }

    public function testPotentialLimitedByYtdProfit(): void
    {
        $result = $this->calculator->calculate(
            '2026-10-13',
            'RUB',
            50000000,
            $this->byWallet(),
            ['vat' => 0, 'payroll' => 0, 'payrollPayable' => 0, 'scheduled' => 0, 'approvals' => 0, 'payables' => 0],
            0,
            ['periodStart' => '2026-01-01', 'periodEnd' => '2026-10-13', 'profit' => 0, 'ytdProfit' => 1500000],
            ['paidThreeMonths' => 0, 'paidYtd' => 0, 'declaredOpen' => 0, 'safeRatioPermille' => 1000],
            [],
        );

        // Кэш×1.0 = 50 000 000, но прибыль YTD всего 1 500 000 — берём прибыль.
        self::assertSame(1500000, $result['dividends']['potential']);
        // Без расходов нет «запаса прочности».
        self::assertNull($result['safetyMonths']);
    }

    public function testWarningsPassThrough(): void
    {
        $warning = [
            'code' => 'currency_rate_unavailable',
            'currency' => 'USD',
            'baseCurrency' => 'RUB',
            'date' => '2026-10-01',
            'amount' => 100,
            'itemsCount' => 1,
            'truncated' => false,
        ];

        $result = $this->calculator->calculate(
            '2026-10-13',
            'RUB',
            0,
            [],
            ['vat' => 0, 'payroll' => 0, 'payrollPayable' => 0, 'scheduled' => 0, 'approvals' => 0, 'payables' => 0],
            0,
            ['periodStart' => '2026-10-01', 'periodEnd' => '2026-10-13', 'profit' => 0, 'ytdProfit' => 0],
            ['paidThreeMonths' => 0, 'paidYtd' => 0, 'declaredOpen' => 0, 'safeRatioPermille' => 500],
            [$warning],
        );

        self::assertSame([$warning], $result['warnings']);
    }

    public function testFundsAllocatedIsSubtractedOnlyFromFreeCashAfterFunds(): void
    {
        $result = $this->calculator->calculate(
            '2026-10-13',
            'RUB',
            50000000,
            $this->byWallet(),
            ['vat' => 0, 'payroll' => 0, 'payrollPayable' => 0, 'scheduled' => 0, 'approvals' => 0, 'payables' => 1000000],
            0,
            ['periodStart' => '2026-10-01', 'periodEnd' => '2026-10-13', 'profit' => 0, 'ytdProfit' => 0],
            ['paidThreeMonths' => 0, 'paidYtd' => 0, 'declaredOpen' => 0, 'safeRatioPermille' => 500],
            [],
            7000000,
        );

        // Фонды не меняют cash.total и freeCash — вычитаются один раз.
        self::assertSame(50000000, $result['cash']['total']);
        self::assertSame(49000000, $result['freeCash']);
        self::assertSame(7000000, $result['fundsAllocated']);
        self::assertSame(42000000, $result['freeCashAfterFunds']);
    }

    /**
     * @return list<array{walletId: int, name: string, currency: string, balance: int, balanceBase: int, rate: int|null}>
     */
    private function byWallet(): array
    {
        return [[
            'walletId' => 1,
            'name' => 'Основной',
            'currency' => 'RUB',
            'balance' => 50000000,
            'balanceBase' => 50000000,
            'rate' => null,
        ]];
    }
}
