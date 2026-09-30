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

namespace App\Tests\Unit\Payroll;

use App\Module\Payroll\Domain\Entity\Employee;
use App\Module\Payroll\Domain\Service\PayrollCalculator;
use App\Module\Payroll\Domain\ValueObject\PayrollAmount;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class PayrollCalculatorTest extends Unit
{
    public function testCalculatesTaxesForSingleMonth(): void
    {
        $amount = $this->calculator()->calculate(
            $this->employee(1000000, '2025-01-01'),
            new DateTimeImmutable('2026-02-01'),
            new DateTimeImmutable('2026-02-28'),
        );

        $this->assertSame(1000000, $amount->gross);
        $this->assertSame(130000, $amount->ndfl);
        $this->assertSame(300000, $amount->contributions);
        $this->assertSame(870000, $amount->net);
        $this->assertSame('RUB', $amount->currency);
        $this->assertSame(1, $amount->months);
    }

    public function testNetEqualsGrossMinusNdfl(): void
    {
        $amount = $this->calculator()->calculate(
            $this->employee(333333, '2025-01-01'),
            new DateTimeImmutable('2026-03-01'),
            new DateTimeImmutable('2026-03-31'),
        );

        $this->assertSame($amount->gross - $amount->ndfl, $amount->net);
        // half-up: 333333 * 13 % = 43333.29 → 43333; * 30 % = 99999.9 → 100000
        $this->assertSame(43333, $amount->ndfl);
        $this->assertSame(100000, $amount->contributions);
    }

    public function testRoundsHalfUp(): void
    {
        // 100005 * 13 % = 13000.65 → 13001; * 30 % = 30001.5 → 30002
        $amount = $this->calculator()->calculate(
            $this->employee(100005, '2025-01-01'),
            new DateTimeImmutable('2026-04-01'),
            new DateTimeImmutable('2026-04-30'),
        );

        $this->assertSame(13001, $amount->ndfl);
        $this->assertSame(30002, $amount->contributions);
        $this->assertSame(87004, $amount->net);
    }

    public function testCountsFullMonthsForPartialHireMonth(): void
    {
        // приём 15 июня — месяц засчитывается целиком
        $amount = $this->calculator()->calculate(
            $this->employee(500000, '2026-06-15'),
            new DateTimeImmutable('2026-06-01'),
            new DateTimeImmutable('2026-06-30'),
        );

        $this->assertSame(500000, $amount->gross);
        $this->assertSame(1, $amount->months);
    }

    public function testThrowsWhenEmployeeDidNotWorkInPeriod(): void
    {
        $this->expectExceptionMessage('Employee did not work in the requested period.');

        $this->calculator()->calculate(
            $this->employee(500000, '2026-06-15'),
            new DateTimeImmutable('2020-01-01'),
            new DateTimeImmutable('2020-01-31'),
        );
    }

    public function testAmountRejectsInconsistentNet(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PayrollAmount(100000, 13000, 30000, 99999, 'RUB', 1);
    }

    private function calculator(): PayrollCalculator
    {
        return new PayrollCalculator();
    }

    private function employee(int $salary, string $hireDate): Employee
    {
        return new Employee(
            fullName: 'Тестов Сотрудник',
            position: 'Специалист',
            hireDate: new DateTimeImmutable($hireDate),
            salary: $salary,
        );
    }
}
