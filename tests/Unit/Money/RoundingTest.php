<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Shared\Domain\Money\Rounding;
use Codeception\Test\Unit;
use InvalidArgumentException;

/**
 * Единая политика округления: half-up (не banker's), знак сохраняется.
 */
class RoundingTest extends Unit
{
    public function testHalfUpZero(): void
    {
        $this->assertSame(0, Rounding::halfUp(0, 100));
    }

    public function testHalfUpRoundsHalfUpNotBankers(): void
    {
        // Ровно 0,5 → вверх (1), а не к чётному (0) — это half-up, не banker's.
        $this->assertSame(1, Rounding::halfUp(50, 100));
        $this->assertSame(2, Rounding::halfUp(150, 100));
        $this->assertSame(3, Rounding::halfUp(250, 100));
    }

    public function testHalfUpPreservesSign(): void
    {
        $this->assertSame(-1, Rounding::halfUp(-50, 100));
        $this->assertSame(-2, Rounding::halfUp(-150, 100));
    }

    public function testHalfUpBelowHalfRoundsTowardZero(): void
    {
        $this->assertSame(0, Rounding::halfUp(49, 100));
        $this->assertSame(1, Rounding::halfUp(149, 100));
        $this->assertSame(0, Rounding::halfUp(-49, 100));
    }

    public function testHalfUpZeroDivisorReturnsZero(): void
    {
        $this->assertSame(0, Rounding::halfUp(100, 0));
        $this->assertSame(0, Rounding::halfUp(100, -5));
    }

    public function testHalfUpExactDivision(): void
    {
        $this->assertSame(2, Rounding::halfUp(200, 100));
        $this->assertSame(2200, Rounding::halfUp(220000, 100));
    }

    public function testPercentOf(): void
    {
        $this->assertSame(2200, Rounding::percentOf(10000, 22));
        $this->assertSame(1300, Rounding::percentOf(10000, 13));
        $this->assertSame(0, Rounding::percentOf(0, 22));
        $this->assertSame(0, Rounding::percentOf(10000, 0));
    }

    public function testPercentOfHalfUp(): void
    {
        // 10001 * 22% = 2200.22 → 2200; 10228 * 22% = 2250.16 → 2250.
        $this->assertSame(2200, Rounding::percentOf(10001, 22));
        $this->assertSame(2250, Rounding::percentOf(10228, 22));
        // Ровно половина: 50 копеек от 100 при 50% → 25? Нет: 100*50/100 = 50.
        $this->assertSame(50, Rounding::percentOf(100, 50));
        // 1 копейка * 50% = 0.5 → half-up вверх: 1.
        $this->assertSame(1, Rounding::percentOf(1, 50));
    }

    public function testPercentOfPreservesSign(): void
    {
        $this->assertSame(-2200, Rounding::percentOf(-10000, 22));
    }

    public function testAssertPercentAcceptsRange(): void
    {
        Rounding::assertPercent(0);
        Rounding::assertPercent(50);
        Rounding::assertPercent(100);
        $this->addToAssertionCount(3);
    }

    public function testAssertPercentRejectsOutOfRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Rounding::assertPercent(-1);
    }

    public function testAssertPercentRejectsOver100(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Rounding::assertPercent(101);
    }
}
