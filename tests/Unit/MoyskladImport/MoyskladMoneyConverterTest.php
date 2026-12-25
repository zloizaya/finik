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

namespace App\Tests\Unit\MoyskladImport;

use App\Module\MoyskladImport\Application\Mapper\MoyskladMoneyConverter;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use Codeception\Test\Unit;

final class MoyskladMoneyConverterTest extends Unit
{
    public function testConvertsRublesToKopecks(): void
    {
        $this->assertSame(150050, MoyskladMoneyConverter::rublesToKopecks(1500.5));
        $this->assertSame(1, MoyskladMoneyConverter::rublesToKopecks('0.01'));
        $this->assertSame(1000000, MoyskladMoneyConverter::rublesToKopecks(10000));
        $this->assertSame(-150050, MoyskladMoneyConverter::rublesToKopecks(-1500.5));
        $this->assertSame(0, MoyskladMoneyConverter::rublesToKopecks('0'));
    }

    public function testRejectsInvalidAndTooLargeAmounts(): void
    {
        foreach ([null, '', 'abc', [], NAN, INF] as $value) {
            try {
                MoyskladMoneyConverter::rublesToKopecks($value);
                $this->fail('Ожидалась ошибка для значения ' . var_export($value, true));
            } catch (MoyskladMappingException) {
                $this->addToAssertionCount(1);
            }
        }

        try {
            MoyskladMoneyConverter::rublesToKopecks(1e20);
            $this->fail('Ожидалась ошибка для слишком большой суммы');
        } catch (MoyskladMappingException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testConvertsApiMoneyKopecks(): void
    {
        self::assertSame(5445000, MoyskladMoneyConverter::apiMoneyToKopecks(5445000.0));
        self::assertSame(300000, MoyskladMoneyConverter::apiMoneyToKopecks('300000'));
        self::assertSame(124, MoyskladMoneyConverter::apiMoneyToKopecks(123.6));
        self::assertSame(0, MoyskladMoneyConverter::apiMoneyToKopecks('0'));
    }
}
