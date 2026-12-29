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

namespace App\Tests\Unit\Deal;

use App\Module\Deal\Domain\Entity\DealItem;
use Codeception\Test\Unit;
use InvalidArgumentException;

final class DealItemDiscountTest extends Unit
{
    public function testZeroDiscountPreservesLegacyAmountsAndVat(): void
    {
        $item = new DealItem(1, 'Работа', '2.5', 10000, vatRate: 20);

        self::assertSame(0, $item->getDiscountPercent());
        self::assertSame(25000, $item->getSubtotal());
        self::assertSame(0, $item->getDiscountAmount());
        self::assertSame(25000, $item->getAmount());
        self::assertSame(25000, $item->getTotalAmount());
        self::assertSame(4167, $item->getVatAmount());
    }

    public function testDiscountRecalculatesAmountAndVat(): void
    {
        $item = new DealItem(1, 'Товар', '2', 10000, vatRate: 20, discountPercent: 10);

        self::assertSame(10, $item->getDiscountPercent());
        self::assertSame(20000, $item->getSubtotal());
        self::assertSame(2000, $item->getDiscountAmount());
        self::assertSame(18000, $item->getAmount());
        self::assertSame(18000, $item->getTotalAmount());
        self::assertSame(3000, $item->getVatAmount());

        $item->changeDiscountPercent(0);
        self::assertSame(0, $item->getDiscountPercent());
        self::assertSame(20000, $item->getAmount());
        self::assertSame(3333, $item->getVatAmount());

        $item->changeDiscountPercent(100);
        self::assertSame(100, $item->getDiscountPercent());
        self::assertSame(20000, $item->getSubtotal());
        self::assertSame(20000, $item->getDiscountAmount());
        self::assertSame(0, $item->getAmount());
        self::assertSame(0, $item->getVatAmount());
    }

    public function testQuantityPriceAndVatRateChangesKeepDiscount(): void
    {
        $item = new DealItem(1, 'Товар', '1', 10000, vatRate: 20, discountPercent: 10);

        self::assertSame(9000, $item->getAmount());
        self::assertSame(1500, $item->getVatAmount());

        $item->changeQuantity('2');
        self::assertSame(20000, $item->getSubtotal());
        self::assertSame(2000, $item->getDiscountAmount());
        self::assertSame(18000, $item->getAmount());
        self::assertSame(3000, $item->getVatAmount());

        $item->changePrice(15000);
        self::assertSame(30000, $item->getSubtotal());
        self::assertSame(3000, $item->getDiscountAmount());
        self::assertSame(27000, $item->getAmount());
        self::assertSame(4500, $item->getVatAmount());

        $item->changeVatRate(10);
        self::assertSame(30000, $item->getSubtotal());
        self::assertSame(3000, $item->getDiscountAmount());
        self::assertSame(27000, $item->getAmount());
        self::assertSame(2455, $item->getVatAmount());
    }

    public function testDiscountRoundingUsesIntegerHalfUp(): void
    {
        $item = new DealItem(1, 'Копейка', '1', 5, discountPercent: 10);

        self::assertSame(5, $item->getSubtotal());
        self::assertSame(1, $item->getDiscountAmount());
        self::assertSame(4, $item->getAmount());
        self::assertSame(0, $item->getVatAmount());
    }

    public function testApplyCalculatedAmountsUpdatesFinalValues(): void
    {
        $item = new DealItem(1, 'Работа', '1', 10000, vatRate: 20, discountPercent: 10);

        self::assertTrue($item->applyCalculatedAmounts(8100, 1350));
        self::assertFalse($item->applyCalculatedAmounts(8100, 1350));
        self::assertSame(8100, $item->getAmount());
        self::assertSame(1350, $item->getVatAmount());
    }

    public function testRejectsDiscountOutsideRangeOnCreation(): void
    {
        foreach ([-1, 101] as $invalid) {
            try {
                new DealItem(1, 'Товар', '1', 10000, discountPercent: $invalid);
                self::fail('Expected InvalidArgumentException for discount ' . $invalid);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Скидка должна быть от 0 до 100%.', $exception->getMessage());
            }
        }
    }

    public function testRejectsDiscountOutsideRangeOnChange(): void
    {
        $item = new DealItem(1, 'Товар', '1', 10000);

        foreach ([-1, 101] as $invalid) {
            try {
                $item->changeDiscountPercent($invalid);
                self::fail('Expected InvalidArgumentException for discount ' . $invalid);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Скидка должна быть от 0 до 100%.', $exception->getMessage());
            }
        }

        self::assertSame(0, $item->getDiscountPercent());
        self::assertSame(10000, $item->getAmount());
    }
}
