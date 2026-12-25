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

use App\Module\Payroll\Domain\Enum\TaxResidency;
use App\Module\Payroll\Domain\Service\PayrollTaxCalculator;
use App\Module\Payroll\Domain\ValueObject\PayrollPolicyConfig;
use App\Shared\Domain\Money\Rounding;
use Codeception\Test\Unit;

final class PayrollTaxCalculatorTest extends Unit
{
    public function testGrossUpTurnsTakeHomeSalaryIntoGross(): void
    {
        $calculator = new PayrollTaxCalculator();
        $config = PayrollPolicyConfig::fromArray([
            'ndflBrackets' => [
                ['upToKopecks' => 240000000, 'rateBps' => 1300],
                ['upToKopecks' => null, 'rateBps' => 1500],
            ],
            'contributionBaseLimitKopecks' => 100000000,
            'contributionTariffs' => [
                ['code' => 'default', 'withinLimitBps' => 3000, 'aboveLimitBps' => 0],
            ],
        ]);

        // 150 000 ₽ на руки при НДФЛ 13 %: гросс ≈ 172 413,79 ₽.
        $gross = $calculator->grossUp($config, TaxResidency::RESIDENT, 0, 15000000);

        $this->assertSame(17241379, $gross);
        $ndfl = $calculator->ndfl($config, TaxResidency::RESIDENT, 0, $gross);
        $this->assertSame(2241379, $ndfl['withheld']);
        $this->assertSame(15000000, $gross - $ndfl['withheld']);
        $this->assertSame(5172414, Rounding::percentOf($gross, 30));
    }
}
