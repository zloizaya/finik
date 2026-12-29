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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Domain\Service\InvoiceNumberMatcher;
use Codeception\Test\Unit;

final class InvoiceNumberMatcherTest extends Unit
{
    private InvoiceNumberMatcher $matcher;

    protected function _before(): void
    {
        $this->matcher = new InvoiceNumberMatcher();
    }

    public function testFindsNumberInCommonPaymentPurposes(): void
    {
        $this->assertTrue($this->matcher->appearsIn('123', 'Оплата по счету №123 от 01.09.2026'));
        $this->assertTrue($this->matcher->appearsIn('123', 'Счёт 123'));
        $this->assertTrue($this->matcher->appearsIn('123', "СЧЕТ\n №   123"));
        $this->assertTrue($this->matcher->appearsIn('123', 'Оплата счёта № 123.'));
    }

    public function testNormalizesCaseCyrillicAndWhitespace(): void
    {
        $this->assertTrue($this->matcher->appearsIn('СЧ-123', 'оплата по счёту сч-123'));
        $this->assertTrue($this->matcher->appearsIn('СЧ-123', 'ОПЛАТА ПО СЧЕТУ СЧ-123'));
        $this->assertTrue($this->matcher->appearsIn('СЧ 123', "оплата по счету сч\t\t123"));
        $this->assertTrue($this->matcher->appearsIn('СЧ-123', 'Оплата по счету №СЧ-123.'));
    }

    public function testDoesNotMatchSubstringOrTokenFromPrefixedNumber(): void
    {
        $this->assertFalse($this->matcher->appearsIn('12', 'Оплата по счету №123'));
        $this->assertFalse($this->matcher->appearsIn('123', 'Оплата по счету №12'));
        $this->assertFalse($this->matcher->appearsIn('123', 'Оплата по счету №1234'));
        $this->assertFalse($this->matcher->appearsIn('123', 'Оплата по счету №СЧ-123'));
        $this->assertFalse($this->matcher->appearsIn('123', 'Оплата по счету №123/2026'));
        $this->assertFalse($this->matcher->appearsIn('СЧ-123', 'Оплата по счету №СЧ-1234'));
        $this->assertFalse($this->matcher->appearsIn('СЧ-123', 'Оплата по счету №1СЧ-123'));
    }

    public function testHandlesEmptyValues(): void
    {
        $this->assertFalse($this->matcher->appearsIn('', 'Счет №123'));
        $this->assertFalse($this->matcher->appearsIn('   ', 'Счет №123'));
        $this->assertFalse($this->matcher->appearsIn('123', null));
        $this->assertFalse($this->matcher->appearsIn('123', '   '));
    }
}
