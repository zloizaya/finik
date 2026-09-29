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

namespace App\Tests\Unit\Report;

use App\Module\Report\Domain\ValueObject\ReportWarningCollector;
use Codeception\Test\Unit;
use DateTimeImmutable;

use function array_column;
use function sprintf;

/**
 * Коллектор непересчитанных сумм отчёта: группировка по паре валют и дате,
 * счётчики позиций и ограничение размера списка.
 */
final class ReportWarningCollectorTest extends Unit
{
    public function testEmptyCollectorProducesEmptyArray(): void
    {
        $collector = new ReportWarningCollector();

        $this->assertTrue($collector->isEmpty());
        $this->assertSame([], $collector->toArray());
    }

    public function testAddCreatesEntryWithCodeAndNormalizedCurrencies(): void
    {
        $collector = new ReportWarningCollector();
        $collector->add('usd', 'rub', new DateTimeImmutable('2026-09-05'), 20000);

        $this->assertFalse($collector->isEmpty());
        $this->assertSame(
            [
                [
                    'code' => 'currency_rate_unavailable',
                    'currency' => 'USD',
                    'baseCurrency' => 'RUB',
                    'date' => '2026-09-05',
                    'amount' => 20000,
                    'itemsCount' => 1,
                    'truncated' => false,
                ],
            ],
            $collector->toArray(),
        );
    }

    public function testEntriesAreGroupedByPairAndDate(): void
    {
        $collector = new ReportWarningCollector();
        $collector->add('USD', 'RUB', new DateTimeImmutable('2026-09-05'), 20000);
        $collector->add('USD', 'RUB', new DateTimeImmutable('2026-09-05'), 30000);
        $collector->add('USD', 'RUB', new DateTimeImmutable('2026-09-06'), 10000);
        $collector->add('JPY', 'RUB', new DateTimeImmutable('2026-09-05'), 5000);

        $entries = $collector->toArray();
        $this->assertCount(3, $entries);
        $this->assertSame([20000 + 30000, 10000, 5000], array_column($entries, 'amount'));
        $this->assertSame([2, 1, 1], array_column($entries, 'itemsCount'));
        $this->assertSame(['2026-09-05', '2026-09-06', '2026-09-05'], array_column($entries, 'date'));
    }

    public function testItemsCountCanBeZeroForAdditionalFieldsOfSameItem(): void
    {
        // Нетто/НДС/брутто одной операции: сумма складывается, позиция считается один раз.
        $collector = new ReportWarningCollector();
        $date = new DateTimeImmutable('2026-09-05');
        $collector->add('USD', 'RUB', $date, 10000);
        $collector->add('USD', 'RUB', $date, 2200, 0);
        $collector->add('USD', 'RUB', $date, 12200, 0);

        $entries = $collector->toArray();
        $this->assertCount(1, $entries);
        $this->assertSame(24400, $entries[0]['amount']);
        $this->assertSame(1, $entries[0]['itemsCount']);
    }

    public function testListIsLimitedToMaxEntriesWithTruncatedFlag(): void
    {
        $collector = new ReportWarningCollector();
        $start = new DateTimeImmutable('2026-01-01');
        for ($i = 0; $i <= ReportWarningCollector::MAX_ENTRIES; $i++) {
            $collector->add('USD', 'RUB', $start->modify(sprintf('+%d days', $i)), 1000);
        }

        $entries = $collector->toArray();
        $this->assertCount(ReportWarningCollector::MAX_ENTRIES, $entries);
        $this->assertTrue($entries[0]['truncated']);
        $this->assertTrue($entries[ReportWarningCollector::MAX_ENTRIES - 1]['truncated']);
    }

    public function testAmountsOfDroppedEntriesAreNotCounted(): void
    {
        $collector = new ReportWarningCollector();
        $start = new DateTimeImmutable('2026-01-01');
        for ($i = 0; $i < ReportWarningCollector::MAX_ENTRIES + 1; $i++) {
            $collector->add('USD', 'RUB', $start->modify(sprintf('+%d days', $i)), 1000);
        }

        $entries = $collector->toArray();
        $this->assertCount(ReportWarningCollector::MAX_ENTRIES, $entries);
        $this->assertSame(1000, $entries[0]['amount']);
    }
}
