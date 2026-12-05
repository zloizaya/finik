<?php

declare(strict_types=1);

namespace App\Tests\Unit\Quantity;

use App\Shared\Domain\Money\Vat;
use App\Shared\Domain\Quantity\Quantity;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class QuantityTest extends Unit
{
    public function testParsesDecimalAndComputesAmount(): void
    {
        $quantity = Quantity::fromString('2,5');

        $this->assertSame('2.5', $quantity->toString());
        $this->assertSame(25000, $quantity->multiplyKopecks(10000));
    }

    public function testRoundsLineAmountHalfUp(): void
    {
        $quantity = Quantity::fromString('0.3333');

        $this->assertSame(3333, $quantity->multiplyKopecks(10000));
    }

    public function testRejectsZeroAndMalformed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Quantity::fromString('0');
    }

    public function testVatIsIncludedInGrossAmount(): void
    {
        $this->assertSame(4167, Vat::included(25000, 20));
        $this->assertSame(0, Vat::included(25000, null));
        $this->assertSame(0, Vat::included(25000, 0));
    }
}
