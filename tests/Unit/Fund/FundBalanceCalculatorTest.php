<?php

declare(strict_types=1);

namespace Tests\Unit\Fund;

use App\Module\Fund\Domain\Entity\FundAllocation;
use App\Module\Fund\Domain\Service\FundBalanceCalculator;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class FundBalanceCalculatorTest extends Unit
{
    private FundBalanceCalculator $calculator;

    protected function _before(): void
    {
        $this->calculator = new FundBalanceCalculator();
    }

    public function testBalanceIncludesOnlyAllocationsUpToDate(): void
    {
        $allocations = [
            $this->allocation('2026-01-01', 100000),
            $this->allocation('2026-02-01', 50000),
            $this->allocation('2026-03-01', 25000),
        ];

        self::assertSame(150000, $this->calculator->balanceAtDate(
            $allocations,
            new DateTimeImmutable('2026-02-15'),
        ));
    }

    public function testNegativeAllocationsReduceBalance(): void
    {
        $allocations = [
            $this->allocation('2026-01-01', 100000),
            $this->allocation('2026-01-15', -30000),
        ];

        self::assertSame(70000, $this->calculator->balanceAtDate(
            $allocations,
            new DateTimeImmutable('2026-02-01'),
        ));
    }

    public function testEmptyAllocationsGiveZero(): void
    {
        self::assertSame(0, $this->calculator->balanceAtDate([], new DateTimeImmutable('2026-02-01')));
    }

    public function testConvertToBaseUsesDirectRate(): void
    {
        $result = $this->calculator->convertToBase(
            10000,
            'USD',
            'RUB',
            new DateTimeImmutable('2026-02-01'),
            static fn (string $from, string $to, DateTimeImmutable $date): ?array => [
                'rate' => 9500,
                'inverted' => false,
            ],
        );

        self::assertSame(['amount' => 950000, 'warning' => false], $result);
    }

    public function testConvertToBaseUsesInvertedRate(): void
    {
        $result = $this->calculator->convertToBase(
            950000,
            'RUB',
            'USD',
            new DateTimeImmutable('2026-02-01'),
            static fn (string $from, string $to, DateTimeImmutable $date): ?array => [
                'rate' => 9500,
                'inverted' => true,
            ],
        );

        self::assertSame(['amount' => 10000, 'warning' => false], $result);
    }

    public function testConvertToBaseWarnsWhenRateMissing(): void
    {
        $result = $this->calculator->convertToBase(
            10000,
            'USD',
            'RUB',
            new DateTimeImmutable('2026-02-01'),
            static fn (string $from, string $to, DateTimeImmutable $date): ?array => null,
        );

        self::assertSame(['amount' => 0, 'warning' => true], $result);
    }

    public function testFreeCashIsTotalMinusAllocated(): void
    {
        self::assertSame(700000, $this->calculator->freeCash(1000000, 300000));
        self::assertSame(-50000, $this->calculator->freeCash(100000, 150000));
    }

    public function testProgressPercentIsCapped(): void
    {
        self::assertSame(50, $this->calculator->progressPercent(50000, 100000));
        self::assertSame(100, $this->calculator->progressPercent(150000, 100000));
        self::assertNull($this->calculator->progressPercent(50000, null));
        self::assertNull($this->calculator->progressPercent(50000, 0));
    }

    public function testSafetyRatioPermilleSupportsDecimalAndInteger(): void
    {
        self::assertSame(300, $this->calculator->safetyRatioPermille('0.3'));
        self::assertSame(500, $this->calculator->safetyRatioPermille('0.5'));
        self::assertSame(300, $this->calculator->safetyRatioPermille(300));
        // Некорректное значение откатывается к дефолту.
        self::assertSame(300, $this->calculator->safetyRatioPermille('abc'));
    }

    private function allocation(string $date, int $amount): FundAllocation
    {
        return new FundAllocation(1, new DateTimeImmutable($date), $amount);
    }
}
