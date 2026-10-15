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

use App\Module\Job\OneC\Domain\Dto\OneCPaymentOrder;
use App\Module\Job\OneC\Infrastructure\File\OneCClientBankExchangeFormatter;
use Codeception\Test\Unit;
use DateTimeImmutable;

final class OneCClientBankExchangeFormatterTest extends Unit
{
    public function testFormatPaymentOrder(): void
    {
        $formatter = new OneCClientBankExchangeFormatter();
        $order = new OneCPaymentOrder(
            number: '1',
            date: new DateTimeImmutable('2026-01-15'),
            amountKopecks: 123450,
            payerAccount: '40702810000000000000',
            payerName: 'Организация',
            payerInn: '7700000000',
            payerKpp: '770001001',
            payerBankName: 'Банк',
            payerBik: '044525000',
            payerCorrAccount: '30101810400000000000',
            recipientAccount: '40702810000000000001',
            recipientName: 'Контрагент',
            recipientInn: '7701234567',
            recipientKpp: '770101001',
            recipientBankName: 'Банк П',
            recipientBik: '044525001',
            recipientCorrAccount: '30101810400000000001',
            purpose: 'Оплата',
        );
        $result = $formatter->format([$order], 'Отправитель');
        $this->assertStringContainsString('1CClientBankExchange', $result);
        $this->assertStringContainsString('СекцияДокумент=Платежное поручение', $result);
        $this->assertStringContainsString('Сумма=1234.50', $result);
    }
}
