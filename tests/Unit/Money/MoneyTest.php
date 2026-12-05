<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Shared\Domain\Money\Money;
use App\Shared\Domain\Money\MoneyCurrencyMismatchException;
use Codeception\Test\Unit;

/**
 * Money VO: целые копейки, никакого float в арифметике.
 */
class MoneyTest extends Unit
{
    public function testFromKopecks(): void
    {
        $m = Money::fromKopecks(10050);
        $this->assertSame(10050, $m->getAmount());
        $this->assertSame('100.50', $m->toRublesString());
    }

    public function testNegativeAmount(): void
    {
        $m = Money::fromKopecks(-12345);
        $this->assertSame(-12345, $m->getAmount());
        $this->assertSame('-123.45', $m->toRublesString());
        $this->assertFalse($m->isPositive());
    }

    public function testAddSubtract(): void
    {
        $a = Money::fromKopecks(1000);
        $b = Money::fromKopecks(300);
        $this->assertSame(1300, $a->add($b)->getAmount());
        $this->assertSame(700, $a->subtract($b)->getAmount());

        // Отрицательные суммы: сложение/вычитание сохраняют знак.
        $neg = Money::fromKopecks(-500);
        $this->assertSame(500, $neg->add(Money::fromKopecks(1000))->getAmount());
        $this->assertSame(-200, $neg->subtract(Money::fromKopecks(-300))->getAmount());
    }

    public function testNegate(): void
    {
        $this->assertSame(-1000, Money::fromKopecks(1000)->negate()->getAmount());
        $this->assertSame(1000, Money::fromKopecks(-1000)->negate()->getAmount());
        $this->assertSame(0, Money::fromKopecks(0)->negate()->getAmount());
    }

    public function testIsPositive(): void
    {
        $this->assertTrue(Money::fromKopecks(1)->isPositive());
        $this->assertFalse(Money::fromKopecks(0)->isPositive());
        $this->assertFalse(Money::fromKopecks(-1)->isPositive());
    }

    public function testToRublesStringFormatsKopecks(): void
    {
        // Хвостовые нули и ноль рублей.
        $this->assertSame('0.00', Money::fromKopecks(0)->toRublesString());
        $this->assertSame('5.00', Money::fromKopecks(500)->toRublesString());
        $this->assertSame('0.05', Money::fromKopecks(5)->toRublesString());
        $this->assertSame('-0.05', Money::fromKopecks(-5)->toRublesString());
    }

    public function testLargeAmountPreservesPrecision(): void
    {
        // Большие суммы: точность целых копеек не теряется (float тут бы «плясал»).
        $big = 9_007_199_254_740_991; // 2^53-1 — верхняя JS-safe граница
        $m = Money::fromKopecks($big);
        $this->assertSame($big, $m->getAmount());
        $this->assertSame($big, $m->add(Money::fromKopecks(0))->getAmount());
        $this->assertSame('90071992547409.91', $m->toRublesString());
    }

    public function testOfAndZeroFactories(): void
    {
        $this->assertSame(100, Money::of(100, 'USD')->toKopecks());
        $this->assertSame('USD', Money::of(100, 'USD')->getCurrency());
        $this->assertNull(Money::of(100)->getCurrency());
        $this->assertSame(0, Money::zero('EUR')->toKopecks());
        $this->assertSame('EUR', Money::zero('EUR')->getCurrency());
        $this->assertNull(Money::zero()->getCurrency());
    }

    public function testNegatePreservesCurrency(): void
    {
        $this->assertSame('USD', Money::of(1000, 'USD')->negate()->getCurrency());
        $this->assertSame(-1000, Money::of(1000, 'USD')->negate()->toKopecks());
    }

    public function testAddSameCurrencyKeepsIt(): void
    {
        $sum = Money::of(1000, 'USD')->add(Money::of(300, 'USD'));
        $this->assertSame(1300, $sum->toKopecks());
        $this->assertSame('USD', $sum->getCurrency());
    }

    public function testAddWithNullCurrencyInheritsKnownOne(): void
    {
        // null у одного из операндов — прежнее поведение, результат наследует известную валюту.
        $sum = Money::of(1000)->add(Money::of(300, 'EUR'));
        $this->assertSame(1300, $sum->toKopecks());
        $this->assertSame('EUR', $sum->getCurrency());

        $sum2 = Money::of(1000, 'EUR')->add(Money::of(300));
        $this->assertSame('EUR', $sum2->getCurrency());

        // Оба null — результат без валюты.
        $this->assertNull(Money::of(1000)->add(Money::of(300))->getCurrency());
    }

    public function testAddMismatchedCurrenciesThrows(): void
    {
        $this->expectException(MoneyCurrencyMismatchException::class);
        Money::of(1000, 'USD')->add(Money::of(300, 'EUR'));
    }

    public function testSubtractMismatchedCurrenciesThrows(): void
    {
        $this->expectException(MoneyCurrencyMismatchException::class);
        Money::of(1000, 'RUB')->subtract(Money::of(300, 'USD'));
    }

    public function testFromRublesParsesDecimalWithoutFloat(): void
    {
        $this->assertSame(123456, Money::fromRubles('1234.56')->toKopecks());
        $this->assertSame(123450, Money::fromRubles('1234.5')->toKopecks());
        $this->assertSame(123400, Money::fromRubles('1234')->toKopecks());
        $this->assertSame(123456, Money::fromRubles('1234,56')->toKopecks());
        $this->assertSame(-123456, Money::fromRubles('-1234.56')->toKopecks());
        $this->assertSame('RUB', Money::fromRubles('10', 'RUB')->getCurrency());
        $this->assertSame(0, Money::fromRubles('0.00')->toKopecks());
    }

    public function testFromRublesRejectsMalformedAmount(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::fromRubles('12.345');
    }
}
