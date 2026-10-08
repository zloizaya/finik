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

namespace App\Tests\Unit\PaymentRequest;

use App\Module\PaymentRequest\Domain\ValueObject\BudgetTrafficLight;
use Codeception\Test\Unit;

/**
 * «Бюджетный светофор» заявки на оплату: уровень определяется остатком после
 * заявки, порог предупреждения — резервом round(limit * threshold / 100).
 */
final class BudgetTrafficLightTest extends Unit
{
    public function testGreenWhenReserveNotTouched(): void
    {
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 100000,
            spent: 20000,
            committed: 10000,
            requestedAmount: 20000,
            warningThreshold: 30,
        );

        $this->assertSame(BudgetTrafficLight::LEVEL_GREEN, $tl->level);
        $this->assertSame(70000, $tl->available);
        $this->assertSame(50000, $tl->availableAfter);
    }

    public function testGreenWhenAvailableAfterEqualsReserve(): void
    {
        // Лимит 100 000, резерв 30 000. Заявка съедает всё, кроме резерва.
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 100000,
            spent: 0,
            committed: 40000,
            requestedAmount: 30000,
            warningThreshold: 30,
        );

        $this->assertSame(BudgetTrafficLight::LEVEL_GREEN, $tl->level);
        $this->assertSame(30000, $tl->availableAfter);
    }

    public function testYellowWhenReservePartiallyConsumed(): void
    {
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 100000,
            spent: 0,
            committed: 40000,
            requestedAmount: 35000,
            warningThreshold: 30,
        );

        $this->assertSame(BudgetTrafficLight::LEVEL_YELLOW, $tl->level);
        $this->assertSame(25000, $tl->availableAfter);
    }

    public function testYellowWhenAvailableAfterIsZero(): void
    {
        // Остаток съеден до нуля — в плюс не ушёл, поэтому yellow, а не red.
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 100000,
            spent: 0,
            committed: 40000,
            requestedAmount: 60000,
            warningThreshold: 30,
        );

        $this->assertSame(BudgetTrafficLight::LEVEL_YELLOW, $tl->level);
        $this->assertSame(0, $tl->availableAfter);
    }

    public function testRedWhenAvailableAfterNegative(): void
    {
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 100000,
            spent: 0,
            committed: 40000,
            requestedAmount: 70000,
            warningThreshold: 30,
        );

        $this->assertSame(BudgetTrafficLight::LEVEL_RED, $tl->level);
        $this->assertSame(-10000, $tl->availableAfter);
    }

    public function testReserveRoundsHalfUp(): void
    {
        // Лимит 333333, порог 30% -> резерв 99999.9 ~ 100000 (round half-up).
        // Остаток после заявки 100000 >= резерва -> green.
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 333333,
            spent: 0,
            committed: 200000,
            requestedAmount: 33333,
            warningThreshold: 30,
        );

        $this->assertSame(100000, $tl->availableAfter);
        $this->assertSame(BudgetTrafficLight::LEVEL_GREEN, $tl->level);
    }

    public function testZeroLimitStaysGreen(): void
    {
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 0,
            spent: 0,
            committed: 0,
            requestedAmount: 0,
            warningThreshold: 30,
        );

        $this->assertSame(BudgetTrafficLight::LEVEL_GREEN, $tl->level);
        $this->assertSame(0, $tl->availableAfter);
    }

    public function testToArrayExposesAllFields(): void
    {
        $tl = BudgetTrafficLight::calculate(
            budgetAmount: 200000,
            spent: 50000,
            committed: 20000,
            requestedAmount: 15000,
            warningThreshold: 25,
        );

        $this->assertSame(
            [
                'level' => BudgetTrafficLight::LEVEL_GREEN,
                'budgetAmount' => 200000,
                'spent' => 50000,
                'committed' => 20000,
                'available' => 130000,
                'requestedAmount' => 15000,
                'availableAfter' => 115000,
            ],
            $tl->toArray(),
        );
    }
}