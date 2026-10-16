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

use App\Module\Import\Domain\Exception\ImportRowException;
use App\Module\Import\Domain\ValueObject\ImportMapping;
use App\Module\Import\Domain\ValueObject\ImportRow;
use App\Module\Import\Domain\ValueObject\ParsedRow;
use Codeception\Test\Unit;

/**
 * Разбор ячеек строки: даты (русские/ISO форматы), типы (income/expense),
 * суммы (копейки, без float), нормализация ИНН/валюты и ошибки по номеру строки.
 */
final class ImportRowTest extends Unit
{
    private function mapping(): ImportMapping
    {
        return new ImportMapping(['date' => 0, 'type' => 1, 'amount' => 2], ['walletId' => 1]);
    }

    public function testFromParsedNormalizesRow(): void
    {
        $row = new ParsedRow(7, ['15.01.2026', 'Доход от покупателя', '-1 234,56', 'RUB', 'ООО Ромашка', '7701 234 567', 'Продажи', '', 'Оплата счёта №5']);
        $mapping = new ImportMapping(
            [
                'date' => 0,
                'type' => 1,
                'amount' => 2,
                'currency' => 3,
                'counterpartyName' => 4,
                'counterpartyInn' => 5,
                'category' => 6,
                'project' => 7,
                'description' => 8,
            ],
            ['walletId' => 1],
        );

        $parsed = ImportRow::fromParsed($row, $mapping);

        self::assertSame(7, $parsed->rowNumber);
        self::assertSame('2026-01-15', $parsed->date->format('Y-m-d'));
        self::assertSame('income', $parsed->type);
        // Знак из файла отбрасывается — направление задаёт тип.
        self::assertSame(123456, $parsed->amount);
        self::assertSame('RUB', $parsed->currency);
        self::assertSame('ООО Ромашка', $parsed->counterpartyName);
        // Пробелы в ИНН схлопнуты.
        self::assertSame('7701234567', $parsed->counterpartyInn);
        self::assertSame('Продажи', $parsed->category);
        // Пустая ячейка проекта → null, а не ''.
        self::assertNull($parsed->project);
        self::assertSame('Оплата счёта №5', $parsed->description);
    }

    public function testFromParsedWithUnmappedOptionalColumnsGivesNulls(): void
    {
        $row = new ParsedRow(2, ['2026-02-01', 'expense', '500']);

        $parsed = ImportRow::fromParsed($row, $this->mapping());

        self::assertSame('expense', $parsed->type);
        self::assertSame(50000, $parsed->amount);
        self::assertNull($parsed->currency);
        self::assertNull($parsed->counterpartyName);
        self::assertNull($parsed->description);
    }

    public function testFromParsedInvalidDateThrowsWithRowNumber(): void
    {
        $row = new ParsedRow(33, ['вчера', 'доход', '100']);

        try {
            ImportRow::fromParsed($row, $this->mapping());
            self::fail('Expected ImportRowException');
        } catch (ImportRowException $exception) {
            // Номер строки — отдельно, getMessage() отдаёт только причину
            // (итоговую строку «row N: …» собирает сервис).
            self::assertSame(33, $exception->getRowNumber());
            self::assertStringContainsString('cannot parse date', $exception->getMessage());
        }
    }

    public function testFromParsedInvalidTypeThrows(): void
    {
        $row = new ParsedRow(4, ['2026-01-01', 'перевод', '100']);

        $this->expectException(ImportRowException::class);
        $this->expectExceptionMessageMatches('/unknown type/');

        ImportRow::fromParsed($row, $this->mapping());
    }

    public function testFromParsedInvalidAmountThrows(): void
    {
        $row = new ParsedRow(5, ['2026-01-01', 'доход', 'abc']);

        $this->expectException(ImportRowException::class);
        $this->expectExceptionMessageMatches('/cannot parse amount/');

        ImportRow::fromParsed($row, $this->mapping());
    }

    public function testFromParsedInvalidCurrencyThrows(): void
    {
        $row = new ParsedRow(6, ['2026-01-01', 'доход', '100', 'рублей']);

        $mapping = new ImportMapping(['date' => 0, 'type' => 1, 'amount' => 2, 'currency' => 3], ['walletId' => 1]);

        $this->expectException(ImportRowException::class);
        $this->expectExceptionMessageMatches('/invalid currency/');

        ImportRow::fromParsed($row, $mapping);
    }

    public function testParseDateAcceptsSupportedFormats(): void
    {
        foreach (['2026-01-15', '15.01.2026', '15/01/2026', '15-01-2026', '2026-01-15 10:30:00', '15.01.2026 10:30:00'] as $raw) {
            $date = ImportRow::parseDate($raw);
            self::assertNotNull($date, $raw);
            self::assertSame('2026-01-15', $date->format('Y-m-d'), $raw);
        }
    }

    public function testParseDateRejectsGarbage(): void
    {
        self::assertNull(ImportRow::parseDate(''));
        self::assertNull(ImportRow::parseDate('   '));
        self::assertNull(ImportRow::parseDate('вчера'));
        self::assertNull(ImportRow::parseDate('2026-13-45'));
    }

    public function testParseTypeAcceptsRussianAndEnglish(): void
    {
        self::assertSame('income', ImportRow::parseType('Доход'));
        self::assertSame('income', ImportRow::parseType('ДОХОДЫ'));
        self::assertSame('income', ImportRow::parseType('Приход'));
        self::assertSame('income', ImportRow::parseType('income'));
        self::assertSame('expense', ImportRow::parseType('Расход'));
        self::assertSame('expense', ImportRow::parseType('Списание'));
        self::assertSame('expense', ImportRow::parseType('expense'));

        self::assertNull(ImportRow::parseType(''));
        self::assertNull(ImportRow::parseType('перевод'));
        self::assertNull(ImportRow::parseType('инвестиция'));
    }

    public function testParseAmountConvertsToKopecks(): void
    {
        self::assertSame(123456, ImportRow::parseAmount('1234.56'));
        self::assertSame(123456, ImportRow::parseAmount('1 234,56'));
        self::assertSame(123456, ImportRow::parseAmount("1\u{00A0}234,56"));
        self::assertSame(50000, ImportRow::parseAmount('-500'));
        self::assertSame(100000, ImportRow::parseAmount('₽1000'));
        self::assertSame(100000, ImportRow::parseAmount('$1000.00'));
        self::assertSame(1050, ImportRow::parseAmount('10,50'));

        self::assertNull(ImportRow::parseAmount(''));
        self::assertNull(ImportRow::parseAmount('abc'));
        // Ноль — не сумма (в файлах так помечают пустые строки).
        self::assertNull(ImportRow::parseAmount('0'));
        self::assertNull(ImportRow::parseAmount('0,00'));
    }

    public function testFingerprintIgnoresCaseAndWhitespace(): void
    {
        $original = ImportRow::fromParsed(
            new ParsedRow(1, ['2026-01-15', 'доход', '100', 'ООО Ромашка', '7701234567', 'Аренда  офиса']),
            $this->fingerprintMapping(),
        );
        $reformatted = ImportRow::fromParsed(
            new ParsedRow(2, ['2026-01-15', 'доход', '100', 'ооо   ромашка', '7701234567', 'аренда офиса']),
            $this->fingerprintMapping(),
        );

        // Регистр и кратные пробелы в текстовых полях не влияют на отпечаток.
        self::assertSame($original->fingerprint(1), $reformatted->fingerprint(1));

        // Другой кошелёк — другой отпечаток (та же строка, но иной контекст).
        self::assertNotSame($original->fingerprint(1), $original->fingerprint(2));
    }

    public function testFingerprintChangesWithSignificantFields(): void
    {
        $base = ImportRow::fromParsed(
            new ParsedRow(1, ['2026-01-15', 'доход', '100', 'ООО Ромашка', '7701234567', 'Оплата']),
            $this->fingerprintMapping(),
        );
        $otherAmount = ImportRow::fromParsed(
            new ParsedRow(1, ['2026-01-15', 'доход', '101', 'ООО Ромашка', '7701234567', 'Оплата']),
            $this->fingerprintMapping(),
        );
        $otherDate = ImportRow::fromParsed(
            new ParsedRow(1, ['2026-01-16', 'доход', '100', 'ООО Ромашка', '7701234567', 'Оплата']),
            $this->fingerprintMapping(),
        );
        $otherDescription = ImportRow::fromParsed(
            new ParsedRow(1, ['2026-01-15', 'доход', '100', 'ООО Ромашка', '7701234567', 'Оплата №2']),
            $this->fingerprintMapping(),
        );

        self::assertNotSame($base->fingerprint(1), $otherAmount->fingerprint(1));
        self::assertNotSame($base->fingerprint(1), $otherDate->fingerprint(1));
        self::assertNotSame($base->fingerprint(1), $otherDescription->fingerprint(1));
    }

    public function testFingerprintDistinguishesDocumentNumbers(): void
    {
        // Два платёжных поручения совпадают по всем реквизитам, кроме номера.
        $first = ImportRow::fromParsed(
            new ParsedRow(1, ['2026-09-07', 'доход', '300', 'ООО Тест', '2301108530', 'Пополнение', '54']),
            $this->fingerprintMapping(),
        );
        $second = ImportRow::fromParsed(
            new ParsedRow(2, ['2026-09-07', 'доход', '300', 'ООО Тест', '2301108530', 'Пополнение', '15']),
            $this->fingerprintMapping(),
        );

        // Номер документа входит в отпечаток — разные п/п не схлопываются в дубль.
        self::assertSame('54', $first->documentNumber);
        self::assertNotSame($first->fingerprint(1), $second->fingerprint(1));
    }

    private function fingerprintMapping(): ImportMapping
    {
        return new ImportMapping(
            [
                'date' => 0,
                'type' => 1,
                'amount' => 2,
                'counterpartyName' => 3,
                'counterpartyInn' => 4,
                'description' => 5,
                'documentNumber' => 6,
            ],
            ['walletId' => 1],
        );
    }
}
