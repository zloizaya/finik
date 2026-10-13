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

use App\Module\Report\Application\Service\CashFlowForecastCalculator;
use App\Module\Report\Domain\Enum\ForecastRiskLevel;
use App\Module\Report\Domain\ValueObject\ForecastEvent;
use Codeception\Test\Unit;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Чистая арифметика прогноза: перекат остатка, средние по дням недели,
 * уровни риска и виновники первого разрыва — без БД.
 */
final class CashFlowForecastCalculatorTest extends Unit
{
    private CashFlowForecastCalculator $calculator;

    protected function _before(): void
    {
        $this->calculator = new CashFlowForecastCalculator();
    }

    public function testStableBalanceIsOk(): void
    {
        $result = $this->calculator->calculate(
            new DateTimeImmutable('2026-10-12'),
            14,
            null,
            100000,
            5000,
            3000,
            $this->averages(inflow: 5000, outflow: 3000),
            3000,
            [],
        );

        self::assertSame('2026-10-12', $result->from);
        self::assertSame('2026-10-25', $result->to);
        self::assertSame(14, $result->horizon);
        self::assertCount(14, $result->days);
        self::assertNull($result->firstNegativeDate);
        self::assertSame([], $result->culprits);
        self::assertSame(102000, $result->minBalance);

        foreach ($result->days as $day) {
            self::assertSame(ForecastRiskLevel::OK, $day->riskLevel);
        }
    }

    public function testCriticalDayReportsFirstNegativeDateAndCulprits(): void
    {
        $payment = new ForecastEvent(
            new DateTimeImmutable('2026-10-14'),
            'scheduled_payment',
            'scheduled_payment',
            42,
            'out',
            50000,
        );

        $result = $this->calculator->calculate(
            new DateTimeImmutable('2026-10-12'),
            7,
            7,
            10000,
            0,
            0,
            $this->averages(inflow: 0, outflow: 1000),
            1000,
            [$payment],
        );

        self::assertSame('2026-10-14', $result->firstNegativeDate);
        // Минимум — конец горизонта (разрыв копится: −42 000 → −46 000).
        self::assertSame(-46000, $result->minBalance);
        self::assertCount(1, $result->culprits);

        $culprit = $result->culprits[0];
        self::assertSame('2026-10-14', $culprit->date);
        self::assertSame('scheduled_payment', $culprit->source);
        self::assertSame('scheduled_payment', $culprit->entityType);
        self::assertSame(42, $culprit->entityId);
        self::assertSame(-50000, $culprit->amount);

        $days = $result->days;
        self::assertSame(ForecastRiskLevel::OK, $days[1]->riskLevel);
        self::assertSame(ForecastRiskLevel::CRITICAL, $days[2]->riskLevel);
        self::assertSame(-42000, $days[2]->closingBalance);
    }

    public function testWarningWhenReserveBelowSevenDaysOfExpenses(): void
    {
        $result = $this->calculator->calculate(
            new DateTimeImmutable('2026-10-12'),
            3,
            null,
            6500,
            0,
            1000,
            $this->averages(inflow: 0, outflow: 1000),
            1000,
            [],
        );

        self::assertNull($result->firstNegativeDate);
        self::assertSame(3500, $result->minBalance);
        self::assertSame(ForecastRiskLevel::WARNING, $result->days[0]->riskLevel);
        self::assertSame(ForecastRiskLevel::WARNING, $result->days[1]->riskLevel);
    }

    public function testFirstDayUsesActualsThenWeekdayAverages(): void
    {
        // 2026-10-12 — понедельник; вторник берётся из средних по дням недели.
        $result = $this->calculator->calculate(
            new DateTimeImmutable('2026-10-12'),
            2,
            null,
            10000,
            700,
            300,
            [
                'inflow' => [1 => 1000, 2 => 2000, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0],
                'outflow' => [1 => 1000, 2 => 400, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0],
            ],
            1000,
            [],
        );

        $days = $result->days;
        self::assertSame(700, $days[0]->inflow);
        self::assertSame(300, $days[0]->outflow);
        self::assertSame(10400, $days[0]->closingBalance);
        self::assertSame(2000, $days[1]->inflow);
        self::assertSame(400, $days[1]->outflow);
        self::assertSame(12000, $days[1]->closingBalance);
    }

    public function testInflowCulpritsKeepPositiveSign(): void
    {
        $invoice = new ForecastEvent(
            new DateTimeImmutable('2026-10-12'),
            'invoice',
            'invoice',
            9,
            'in',
            5000,
        );

        $result = $this->calculator->calculate(
            new DateTimeImmutable('2026-10-12'),
            1,
            null,
            -10000,
            0,
            0,
            $this->averages(inflow: 0, outflow: 0),
            0,
            [$invoice],
        );

        // Отрицательный входящий остаток компенсируется поступлением дня,
        // но разрыв уже есть — виновники дня всё равно перечислены.
        self::assertSame('2026-10-12', $result->firstNegativeDate);
        self::assertSame(-5000, $result->minBalance);
        self::assertCount(1, $result->culprits);
        self::assertSame(5000, $result->culprits[0]->amount);
    }

    public function testRejectsEmptyHorizon(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calculator->calculate(
            new DateTimeImmutable('2026-10-12'),
            0,
            null,
            0,
            0,
            0,
            $this->averages(inflow: 0, outflow: 0),
            0,
            [],
        );
    }

    /**
     * @return array{inflow: array<int, int>, outflow: array<int, int>}
     */
    private function averages(int $inflow, int $outflow): array
    {
        return [
            'inflow' => [1 => $inflow, 2 => $inflow, 3 => $inflow, 4 => $inflow, 5 => $inflow, 6 => $inflow, 7 => $inflow],
            'outflow' => [1 => $outflow, 2 => $outflow, 3 => $outflow, 4 => $outflow, 5 => $outflow, 6 => $outflow, 7 => $outflow],
        ];
    }
}
