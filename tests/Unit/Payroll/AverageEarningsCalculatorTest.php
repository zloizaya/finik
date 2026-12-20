<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Service\AverageEarningsCalculator;
use App\Module\Payroll\Domain\ValueObject\AverageEarningsInput;
use App\Module\Payroll\Domain\ValueObject\PayrollAveragePayment;
use App\Shared\Domain\Money\Rounding;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class AverageEarningsCalculatorTest extends Unit
{
    public function testVacationAverageFullTwelveMonths(): void
    {
        $payments = [];
        for ($month = 1; $month <= 12; $month++) {
            $start = new DateTimeImmutable(sprintf('2025-%02d-01', $month));
            $payments[] = new PayrollAveragePayment(
                $month,
                $start,
                $start->modify('last day of this month'),
                1000000,
            );
        }
        $result = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2025-01-01'),
            new DateTimeImmutable('2025-12-31'),
            $payments,
            12,
        ));

        $this->assertSame(12000000, $result->earningsKopecks);
        $this->assertSame(12 * 293, $result->denominatorTenths);
        $this->assertSame(352, $result->denominatorDays);
        $this->assertSame(Rounding::halfUp(12000000 * 10, 12 * 293), $result->averageDailyKopecks);
        $this->assertCount(12, $result->months);
    }

    public function testPartialMonthWeightedByCoveredDays(): void
    {
        $payment = new PayrollAveragePayment(
            1,
            new DateTimeImmutable('2026-01-15'),
            new DateTimeImmutable('2026-01-31'),
            500000,
        );
        $result = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-31'),
            [$payment],
            1,
        ));

        $this->assertSame(500000, $result->earningsKopecks);
        $this->assertSame(Rounding::halfUp(293 * 17, 31), $result->denominatorTenths);
        $this->assertSame(
            Rounding::halfUp(500000 * 10, $result->denominatorTenths),
            $result->averageDailyKopecks,
        );
        $this->assertSame(17, $result->months[0]['coveredDays']);
    }

    public function testExcludedLinesPaymentsAndPeriods(): void
    {
        $payment = new PayrollAveragePayment(
            7,
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-31'),
            1000000,
            ['lines' => [
                ['code' => 'salary', 'amount' => 800000],
                ['code' => 'sick_leave_employer', 'amount' => 200000],
            ]],
        );
        $result = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-31'),
            [
                $payment,
                new PayrollAveragePayment(
                    8,
                    new DateTimeImmutable('2026-01-01'),
                    new DateTimeImmutable('2026-01-10'),
                    500000,
                ),
            ],
            1,
            293,
            null,
            ['sick_leave_employer'],
            [8],
            [['from' => '2026-01-01', 'to' => '2026-01-01']],
        ));

        $expectedIncluded = Rounding::halfUp(800000 * 30, 31);
        $this->assertSame($expectedIncluded, $result->earningsKopecks);
        $this->assertSame(Rounding::halfUp(293 * 30, 31), $result->denominatorTenths);
        $this->assertContains('payment_7_excluded_lines:200000_kopecks', $result->warnings);
        $this->assertContains('payment_8_excluded_by_policy', $result->warnings);
    }

    public function testWorkingDaysModeAndManualOverrides(): void
    {
        $payment = new PayrollAveragePayment(
            1,
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-31'),
            1000000,
        );
        $working = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-31'),
            [$payment],
            1,
            293,
            20,
        ));
        $this->assertSame(50000, $working->averageDailyKopecks);
        $this->assertSame(20, $working->denominatorDays);

        $manual = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-31'),
            [],
            1,
            293,
            null,
            [],
            [],
            [],
            12000000,
            null,
        ));
        $this->assertSame(Rounding::halfUp(12000000 * 10, 293), $manual->averageDailyKopecks);
        $this->assertContains('manual_average_earnings_used', $manual->warnings);

        $manualDaily = (new AverageEarningsCalculator())->calculate(new AverageEarningsInput(
            new DateTimeImmutable('2026-01-01'),
            new DateTimeImmutable('2026-01-31'),
            [],
            1,
            293,
            null,
            [],
            [],
            [],
            0,
            7777,
        ));
        $this->assertSame(7777, $manualDaily->averageDailyKopecks);
        $this->assertContains('manual_average_daily_used', $manualDaily->warnings);
    }
}
