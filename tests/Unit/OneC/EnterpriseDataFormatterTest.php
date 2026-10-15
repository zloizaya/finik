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

namespace App\Tests\Unit\OneC;

use App\Module\Job\OneC\Infrastructure\Format\EnterpriseDataFormatter;
use Codeception\Test\Unit;

final class EnterpriseDataFormatterTest extends Unit
{
    public function testFormatCatalogCounterparties(): void
    {
        $formatter = new EnterpriseDataFormatter();
        $xml = $formatter->formatCatalogCounterparties('2026-01-01', '2026-01-31');
        $this->assertStringContainsString('<EnterpriseData', $xml);
        $this->assertStringContainsString('Catalog_Контрагенты', $xml);
        $this->assertStringContainsString('<ПериодС>', $xml);
        $this->assertStringContainsString('<ПериодПо>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function testFormatInvoices(): void
    {
        $formatter = new EnterpriseDataFormatter();
        $xml = $formatter->formatInvoices('2026-01-01', '2026-01-31');
        $this->assertStringContainsString('<EnterpriseData', $xml);
        $this->assertStringContainsString('Document_СчетФактураВыданный', $xml);
    }

    public function testFormatBankDocuments(): void
    {
        $formatter = new EnterpriseDataFormatter();
        $xml = $formatter->formatBankDocuments('2026-01-01', '2026-01-31');
        $this->assertStringContainsString('<EnterpriseData', $xml);
        $this->assertStringContainsString('Document_ПоступлениеНаРасчетныйСчет', $xml);
    }
}
