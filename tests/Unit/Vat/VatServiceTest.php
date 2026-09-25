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

namespace App\Tests\Unit\Vat;

use App\Module\Vat\Application\Service\VatService;
use App\Module\Vat\Domain\Exception\VatInvalidRateException;
use Codeception\Test\Unit;

final class VatServiceTest extends Unit
{
    private VatService $service;

    protected function _before(): void
    {
        $this->service = new VatService();
    }

    public function testCalculateVatOnNetAmount(): void
    {
        $this->assertSame(2000, $this->service->calculateVat(10000, 20));
    }

    public function testCalculateVatRoundsHalfUp(): void
    {
        // 1050 * 20 / 100 = 210.0 → 210
        $this->assertSame(210, $this->service->calculateVat(1050, 20));
        // 125 * 20 / 100 = 25.0 → 25
        $this->assertSame(25, $this->service->calculateVat(125, 20));
        // 126 * 20 / 100 = 25.2 → 25
        $this->assertSame(25, $this->service->calculateVat(126, 20));
        // 128 * 20 / 100 = 25.6 → 26 (полуокругление вверх)
        $this->assertSame(26, $this->service->calculateVat(128, 20));
    }

    public function testCalculateVatWithZeroRate(): void
    {
        $this->assertSame(0, $this->service->calculateVat(10000, 0));
    }

    public function testCalculateVatForDefaultRate(): void
    {
        // 10000 * 22 / 100 = 2200
        $this->assertSame(2200, $this->service->calculateVat(10000, 22));
    }

    public function testCalculateVatForTenPercentRate(): void
    {
        $this->assertSame(1000, $this->service->calculateVat(10000, 10));
    }

    public function testCalculateVatForMaxRate(): void
    {
        $this->assertSame(10000, $this->service->calculateVat(10000, 100));
    }

    public function testCalculateVatWithNegativeNet(): void
    {
        $this->assertSame(-2000, $this->service->calculateVat(-10000, 20));
    }

    public function testCalculateVatRejectsInvalidRate(): void
    {
        $this->expectException(VatInvalidRateException::class);

        $this->service->calculateVat(10000, 101);
    }

    public function testExtractVatWhenIncluded(): void
    {
        // 12200 = 10167 + 2033, НДС 20% от 12200 включён
        $breakdown = $this->service->extractVat(12200, 20, true);

        $this->assertSame(10167, $breakdown->getNet());
        $this->assertSame(2033, $breakdown->getVat());
        $this->assertSame(12200, $breakdown->getGross());
    }

    public function testExtractVatWhenNotIncluded(): void
    {
        $breakdown = $this->service->extractVat(10000, 20, false);

        $this->assertSame(10000, $breakdown->getNet());
        $this->assertSame(2000, $breakdown->getVat());
        $this->assertSame(12000, $breakdown->getGross());
    }

    public function testExtractVatWithZeroRateKeepsAmount(): void
    {
        $breakdown = $this->service->extractVat(10000, 0, true);

        $this->assertSame(10000, $breakdown->getNet());
        $this->assertSame(0, $breakdown->getVat());
        $this->assertSame(10000, $breakdown->getGross());
    }

    public function testExtractVatRoundsHalfUp(): void
    {
        // 1050 * 20 / 120 = 175.0 → 175
        $this->assertSame(175, $this->service->extractVat(1050, 20, true)->getVat());
        // 1051 * 20 / 120 = 175.166… → 175
        $this->assertSame(175, $this->service->extractVat(1051, 20, true)->getVat());
        // 1054 * 20 / 120 = 175.666… → 176
        $this->assertSame(176, $this->service->extractVat(1054, 20, true)->getVat());
    }

    public function testExtractVatWithTenPercentIncluded(): void
    {
        // 1100 = 1000 + 100
        $breakdown = $this->service->extractVat(1100, 10, true);

        $this->assertSame(1000, $breakdown->getNet());
        $this->assertSame(100, $breakdown->getVat());
        $this->assertSame(1100, $breakdown->getGross());
    }

    public function testExtractVatWithDefaultRateIncluded(): void
    {
        // 12200 * 22 / 122 = 2200
        $breakdown = $this->service->extractVat(12200, 22, true);

        $this->assertSame(10000, $breakdown->getNet());
        $this->assertSame(2200, $breakdown->getVat());
        $this->assertSame(12200, $breakdown->getGross());
    }

    public function testExtractVatWithMaxRateIncluded(): void
    {
        $breakdown = $this->service->extractVat(10000, 100, true);

        $this->assertSame(5000, $breakdown->getNet());
        $this->assertSame(5000, $breakdown->getVat());
        $this->assertSame(10000, $breakdown->getGross());
    }

    public function testExtractVatWithNegativeAmount(): void
    {
        $breakdown = $this->service->extractVat(-12200, 20, true);

        $this->assertSame(-10167, $breakdown->getNet());
        $this->assertSame(-2033, $breakdown->getVat());
        $this->assertSame(-12200, $breakdown->getGross());
    }

    public function testExtractVatRejectsInvalidRate(): void
    {
        $this->expectException(VatInvalidRateException::class);

        $this->service->extractVat(10000, -1, true);
    }

    public function testExtractVatRejectsRateAboveHundred(): void
    {
        $this->expectException(VatInvalidRateException::class);

        $this->service->extractVat(10000, 150, false);
    }
}
