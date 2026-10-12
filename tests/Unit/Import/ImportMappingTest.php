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

namespace App\Tests\Unit\Import;

use App\Module\Import\Domain\Exception\ImportInvalidMappingException;
use App\Module\Import\Domain\ValueObject\ImportMapping;
use Codeception\Test\Unit;

/**
 * Автоподстановка маппинга по заголовкам + проверка корректности маппинга
 * перед коммитом (обязательные поля, диапазоны колонок).
 */
final class ImportMappingTest extends Unit
{
    public function testSuggestMapsRussianHeaders(): void
    {
        $fields = ImportMapping::suggest([
            'Дата операции',
            'Тип',
            'Сумма',
            'Контрагент',
            'ИНН',
            'Категория',
            'Описание',
        ]);

        self::assertSame([
            'date' => 0,
            'type' => 1,
            'amount' => 2,
            'counterpartyInn' => 4,
            'counterpartyName' => 3,
            'category' => 5,
            'description' => 6,
        ], $fields);
    }

    public function testSuggestClaimsColumnsInPriorityOrder(): void
    {
        // «ИНН контрагента» совпадает и с «инн», и с «контрагент»: приоритет
        // у counterpartyInn (SUGGEST_ORDER раньше counterpartyName) —
        // колонка не достаётся имени контрагента.
        $fields = ImportMapping::suggest(['ИНН контрагента', 'Сумма', 'Описание', 'Проект']);

        self::assertSame(0, $fields['counterpartyInn'] ?? null);
        self::assertArrayNotHasKey('counterpartyName', $fields);
        self::assertSame(1, $fields['amount'] ?? null);
        self::assertSame(2, $fields['description'] ?? null);
        self::assertSame(3, $fields['project'] ?? null);
    }

    public function testSuggestLeavesUnknownHeadersUnmapped(): void
    {
        $fields = ImportMapping::suggest(['Date', 'Sum', 'Comment']);

        self::assertSame(['date' => 0], $fields);
    }

    public function testAssertValidForMissingRequiredFieldThrows(): void
    {
        $mapping = new ImportMapping(['date' => 0, 'type' => 1], []);

        $this->expectException(ImportInvalidMappingException::class);
        $this->expectExceptionMessageMatches('/amount/');

        $mapping->assertValidFor(['Дата', 'Тип']);
    }

    public function testAssertValidForColumnOutOfRangeThrows(): void
    {
        $mapping = new ImportMapping(['date' => 0, 'type' => 1, 'amount' => 9], []);

        $this->expectException(ImportInvalidMappingException::class);
        $this->expectExceptionMessageMatches('/column 9/');

        $mapping->assertValidFor(['Дата', 'Тип', 'Сумма']);
    }

    public function testAssertValidForNegativeColumnThrows(): void
    {
        $mapping = new ImportMapping(['date' => -1, 'type' => 1, 'amount' => 2], []);

        $this->expectException(ImportInvalidMappingException::class);

        $mapping->assertValidFor(['Дата', 'Тип', 'Сумма']);
    }

    public function testAssertValidForAcceptsFirstColumnIndexZero(): void
    {
        // indexFor возвращает и 0, и null — нулевой индекс валиден,
        // «не задано» = отсутствие ключа в fields.
        $mapping = new ImportMapping(['date' => 0, 'type' => 0, 'amount' => 0], []);

        $mapping->assertValidFor(['Дата']);

        self::assertSame(0, $mapping->indexFor('date'));
        self::assertNull($mapping->indexFor('currency'));
    }

    public function testWalletIdCoercesStringAndDefaultsToZero(): void
    {
        $withInt = new ImportMapping([], ['walletId' => 7]);
        $withString = new ImportMapping([], ['walletId' => '7']);
        $missing = new ImportMapping([], []);
        $garbage = new ImportMapping([], ['walletId' => 'abc']);

        self::assertSame(7, $withInt->walletId());
        self::assertSame(7, $withString->walletId());
        self::assertSame(0, $missing->walletId());
        self::assertSame(0, $garbage->walletId());
    }

    public function testCategoryIdCoercesToNullableInt(): void
    {
        $withInt = new ImportMapping([], ['categoryId' => 42]);
        $withString = new ImportMapping([], ['categoryId' => '42']);
        $missing = new ImportMapping([], []);

        self::assertSame(42, $withInt->categoryId());
        self::assertSame(42, $withString->categoryId());
        self::assertNull($missing->categoryId());
        self::assertNull((new ImportMapping([], ['categoryId' => '']))->categoryId());
    }

    public function testMappedFieldsReturnsUniqueList(): void
    {
        $mapping = new ImportMapping(['date' => 0, 'type' => 1, 'amount' => 2], []);

        self::assertSame(['date', 'type', 'amount'], $mapping->mappedFields());
    }

    public function testIsKnownFieldWhitelist(): void
    {
        self::assertTrue(ImportMapping::isKnownField('date'));
        self::assertTrue(ImportMapping::isKnownField('counterpartyInn'));
        self::assertFalse(ImportMapping::isKnownField('walletName'));
    }
}
