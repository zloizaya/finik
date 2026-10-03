<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Shared\Domain\Money\Money;
use Codeception\Test\Unit;

class MoneyTest extends Unit
{
    public function testFromRubles(): void
    {
        $m = Money::fromRubles(100.50);
        $this->assertSame(10050, $m->getAmount());
        $this->assertSame('100.50', $m->toRublesString());
    }

    public function testAddSubtractNegate(): void
    {
        $a = Money::fromKopecks(1000);
        $b = Money::fromKopecks(300);
        $this->assertSame(1300, $a->add($b)->getAmount());
        $this->assertSame(700, $a->subtract($b)->getAmount());
        $this->assertSame(-1000, $a->negate()->getAmount());
    }

    public function testIsPositiveZero(): void
    {
        $this->assertTrue(Money::fromKopecks(1)->isPositive());
        $this->assertFalse(Money::fromKopecks(0)->isPositive());
    }
}
