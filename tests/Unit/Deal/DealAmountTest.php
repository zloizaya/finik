<?php

declare(strict_types=1);

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Domain\ValueObject\DealAmount;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class DealAmountTest extends Unit
{
    public function testMinorUnitsArePreserved(): void
    {
        $amount = DealAmount::fromMinor(12_345_678);

        $this->assertSame(12_345_678, $amount->getMinor());
        $this->assertSame(12_345_678, $amount->toMinor());
        $this->assertFalse($amount->isZero());
        $this->assertSame(['amount' => 12_345_678], $amount->toArray());
    }

    public function testZeroAmountIsAllowed(): void
    {
        $amount = DealAmount::zero();

        $this->assertTrue($amount->isZero());
        $this->assertTrue($amount->equals(DealAmount::fromMinor(0)));
        $this->assertFalse($amount->equals(DealAmount::fromMinor(1)));
    }

    public function testNegativeAmountIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DealAmount::fromMinor(-1);
    }
}
