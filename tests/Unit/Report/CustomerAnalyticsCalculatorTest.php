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

use App\Module\Report\Application\Service\CustomerAnalyticsCalculator;
use App\Module\Report\Domain\Service\CustomerAnalyticsServiceInterface;
use App\Module\Transaction\Domain\ValueObject\CounterpartyPeriodAggregate;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Чистая арифметика отчётов по клиентам: маржа/проценты, сортировка,
 * отсутствие курса (warnings) и когортная матрица (Retention/LTV) — без БД.
 */
final class CustomerAnalyticsCalculatorTest extends Unit
{
    private CustomerAnalyticsCalculator $calculator;

    protected function _before(): void
    {
        $this->calculator = new CustomerAnalyticsCalculator();
    }

    public function testMarginAndPercentAreComputed(): void
    {
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [
                $this->row(1, 'ООО Ромашка', '2026-03-05', 'income', 100000),
                $this->row(1, 'ООО Ромашка', '2026-03-10', 'income', 50000),
                $this->row(1, 'ООО Ромашка', '2026-03-15', 'expense', 40000),
                $this->row(2, 'ИП Иванов', '2026-03-06', 'income', 50000),
            ],
            $this->sameCurrency(),
        );

        self::assertSame('direct_costs_only', $report->methodology);
        self::assertSame(200000, $report->income);
        self::assertSame(40000, $report->expense);
        self::assertSame(160000, $report->margin);
        self::assertSame(80, $report->marginPercent);
        self::assertSame(2, $report->customers);
        self::assertSame([], $report->warnings);

        $romashka = $report->byCounterparty[1];
        self::assertSame(110000, $romashka->margin);
        self::assertSame(73, $romashka->marginPercent);
        self::assertSame(2, $romashka->invoiceCount);
        self::assertSame(75000, $romashka->avgInvoiceAmount);
        self::assertSame('2026-03-05', $romashka->firstIncomeAt);
        self::assertSame('2026-03-10', $romashka->lastIncomeAt);
        self::assertSame(6, $romashka->lifetimeDays);
        self::assertSame('RUB', $romashka->currency);
        self::assertNull($romashka->warning);
    }

    public function testCustomerWithoutExpenseHasFullMargin(): void
    {
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [$this->row(1, 'ИП Иванов', '2026-03-06', 'income', 50000)],
            $this->sameCurrency(),
        );

        $row = $report->byCounterparty[0];
        self::assertSame(0, $row->directExpense);
        self::assertSame(50000, $row->margin);
        self::assertSame(100, $row->marginPercent);
        self::assertSame(50000, $row->avgInvoiceAmount);
        self::assertSame(0, $report->income - $report->expense - $report->margin);
    }

    public function testNegativeMarginAndPercent(): void
    {
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [
                $this->row(1, 'АО Убыток', '2026-03-05', 'income', 10000),
                $this->row(1, 'АО Убыток', '2026-03-06', 'expense', 30000),
            ],
            $this->sameCurrency(),
        );

        $row = $report->byCounterparty[0];
        self::assertSame(-20000, $row->margin);
        self::assertSame(-200, $row->marginPercent);
        self::assertSame(-20000, $report->margin);
        self::assertSame(-200, $report->marginPercent);
    }

    public function testMissingRateAddsRowWarningAndReportWarnings(): void
    {
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [
                $this->row(1, 'Client USD', '2026-03-05', 'income', 100000, 'USD'),
                $this->row(2, 'Client RUB', '2026-03-06', 'income', 20000),
            ],
            static fn (string $currency, DateTimeImmutable $date): ?array =>
                strtoupper($currency) === 'USD' ? null : ['rate' => 1, 'inverted' => false],
        );

        $usdRow = $report->byCounterparty[0];
        self::assertSame(
            CustomerAnalyticsServiceInterface::WARNING_NO_RATE,
            $usdRow->warning,
        );
        self::assertSame(0, $usdRow->income);
        self::assertNull($usdRow->marginPercent);

        $rubRow = $report->byCounterparty[1];
        self::assertNull($rubRow->warning);

        self::assertNotEmpty($report->warnings);
        self::assertSame('USD', $report->warnings[0]['currency']);
        self::assertSame(100000, $report->warnings[0]['amount']);
    }

    public function testForeignCurrencyIsConvertedByRate(): void
    {
        // 1000,00 USD × 95,00 ₽ = 95 000,00 ₽ = 9 500 000 коп.
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [$this->row(1, 'Client USD', '2026-03-05', 'income', 100000, 'USD')],
            static fn (string $currency, DateTimeImmutable $date): ?array =>
                ['rate' => 9500, 'inverted' => false],
        );

        self::assertSame(9500000, $report->byCounterparty[0]->income);
        self::assertNull($report->byCounterparty[0]->warning);
        self::assertSame([], $report->warnings);
    }

    public function testSortByIncomeDescending(): void
    {
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [
                $this->row(1, 'Малый', '2026-03-05', 'income', 10000),
                $this->row(2, 'Крупный', '2026-03-05', 'income', 90000),
            ],
            $this->sameCurrency(),
            'income',
        );

        self::assertSame(2, $report->byCounterparty[0]->counterpartyId);
        self::assertSame(1, $report->byCounterparty[1]->counterpartyId);
    }

    public function testDefaultSortPutsWorstMarginFirst(): void
    {
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [
                $this->row(1, 'Прибыльный', '2026-03-05', 'income', 90000),
                $this->row(2, 'Убыточный', '2026-03-05', 'income', 10000),
            ],
            $this->sameCurrency(),
        );

        self::assertSame(2, $report->byCounterparty[0]->counterpartyId);
    }

    public function testEmptyRowsGiveEmptyReport(): void
    {
        $report = $this->calculator->profitability(
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
            'RUB',
            [],
            $this->sameCurrency(),
        );

        self::assertSame([], $report->byCounterparty);
        self::assertSame(0, $report->customers);
        self::assertSame(0, $report->income);
        self::assertNull($report->marginPercent);
        self::assertSame([], $report->warnings);
    }

    public function testCohortMatrixRetentionAndLtv(): void
    {
        $rows = [
            // Когорта 2026-08: две оплаты в августе + по одной в сентябре/октябре.
            $this->row(1, 'ООО Ромашка', '2026-08-16', 'income', 80000),
            $this->row(1, 'ООО Ромашка', '2026-08-20', 'expense', 20000),
            $this->row(1, 'ООО Ромашка', '2026-09-05', 'income', 60000),
            $this->row(1, 'ООО Ромашка', '2026-10-02', 'income', 40000),
            // Когорта 2026-09: оплата в сентябре, в октябре только расход.
            $this->row(2, 'ИП Иванов', '2026-09-25', 'income', 30000),
            $this->row(2, 'ИП Иванов', '2026-10-01', 'expense', 10000),
            // Первая оплата раньше окна — в когорты не попадает.
            $this->row(3, 'Поздний клиент', '2026-06-15', 'income', 999999),
        ];
        $firstIncome = [
            1 => '2026-08-16',
            2 => '2026-09-25',
            3 => '2026-06-15',
        ];

        $report = $this->calculator->cohorts(
            new DateTimeImmutable('2026-10-12'),
            3,
            'RUB',
            $rows,
            $firstIncome,
            $this->sameCurrency(),
        );

        self::assertSame(['2026-08-01', '2026-09-01', '2026-10-01'], $report->months);
        self::assertSame('2026-08-01', $report->monthsFrom);
        self::assertSame('2026-10-12', $report->monthsTo);
        self::assertSame([], $report->warnings);

        // 3 ячейки у августовской когорты + 2 у сентябрьской; июньская — мимо окна.
        self::assertCount(5, $report->cohorts);

        [$aug, $augNext, $augLast, $sep, $sepLast] = $report->cohorts;

        self::assertSame('2026-08-01', $aug->cohortMonth);
        self::assertSame('2026-08-01', $aug->month);
        self::assertSame(1, $aug->newCustomers);
        self::assertSame(1, $aug->retainedCustomers);
        self::assertSame(100, $aug->retentionPercent);
        self::assertSame(80000, $aug->income);
        self::assertSame(60000, $aug->margin);
        // LTV: (80000+60000+40000 − 20000) / 1 клиент.
        self::assertSame(160000, $aug->ltv);

        self::assertSame('2026-09-01', $augNext->month);
        self::assertSame(60000, $augNext->margin);
        self::assertSame(160000, $augNext->ltv);

        self::assertSame('2026-10-01', $augLast->month);
        self::assertSame(40000, $augLast->income);

        self::assertSame('2026-09-01', $sep->cohortMonth);
        self::assertSame('2026-09-01', $sep->month);
        self::assertSame(1, $sep->newCustomers);
        self::assertSame(100, $sep->retentionPercent);

        // Октябрь: клиент тратил, но не платил — активен, но не retained.
        self::assertSame('2026-10-01', $sepLast->month);
        self::assertSame(1, $sepLast->activeCustomers);
        self::assertSame(0, $sepLast->retainedCustomers);
        self::assertSame(0, $sepLast->retentionPercent);
        self::assertSame(0, $sepLast->income);
        self::assertSame(-10000, $sepLast->margin);
        self::assertSame(20000, $sepLast->ltv);
    }

    public function testCohortsWithoutRowsAreEmpty(): void
    {
        $report = $this->calculator->cohorts(
            new DateTimeImmutable('2026-10-12'),
            12,
            'RUB',
            [],
            [],
            $this->sameCurrency(),
        );

        self::assertSame([], $report->cohorts);
        self::assertCount(12, $report->months);
    }

    /** Строка агрегата; суммы в копейках валюты операции. */
    private function row(
        int $id,
        string $name,
        string $date,
        string $type,
        int $amount,
        string $currency = 'RUB',
    ): CounterpartyPeriodAggregate {
        return new CounterpartyPeriodAggregate($id, $name, $date, $type, $currency, $amount, 1);
    }

    /** Резолвер «валюта уже базовая» (RUB → RUB): курс не нужен. */
    private function sameCurrency(): callable
    {
        return static fn (string $currency, DateTimeImmutable $date): ?array =>
            ['rate' => 1, 'inverted' => false];
    }
}
