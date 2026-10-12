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

use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Infrastructure\Parser\CsvParser;
use Codeception\Test\Unit;

use function mb_convert_encoding;

/**
 * CSV-парсер: кодировка (UTF-8/Windows-1251), разделитель, BOM,
 * пропуск пустых строк с сохранением оригинальных номеров.
 */
final class CsvParserTest extends Unit
{
    private CsvParser $parser;

    protected function _before(): void
    {
        $this->parser = new CsvParser();
    }

    public function testParsesUtf8SemicolonCsv(): void
    {
        $contents = "Дата;Тип;Сумма;Контрагент\n2026-01-15;доход;1500,50;ООО Ромашка\n";

        $document = $this->parser->parse($contents, 'data.csv');

        self::assertSame(['Дата', 'Тип', 'Сумма', 'Контрагент'], $document->columns);
        self::assertSame('UTF-8', $document->detectedEncoding);
        self::assertSame(';', $document->detectedDelimiter);
        self::assertSame(1, $document->rowCount());
        self::assertSame(2, $document->rows[0]->rowNumber);
        self::assertSame('2026-01-15', $document->rows[0]->valueAt(0));
        self::assertSame('ООО Ромашка', $document->rows[0]->valueAt(3));
    }

    public function testDetectsCommaDelimiter(): void
    {
        $contents = "date,type,amount\n2026-01-15,income,100\n";

        $document = $this->parser->parse($contents, 'data.csv');

        self::assertSame(',', $document->detectedDelimiter);
        self::assertSame(['date', 'type', 'amount'], $document->columns);
    }

    public function testStripsUtf8Bom(): void
    {
        $contents = "\xEF\xBB\xBFДата;Сумма\n2026-01-01;100\n";

        $document = $this->parser->parse($contents, 'bom.csv');

        self::assertSame('Дата', $document->columns[0]);
    }

    public function testConvertsWindows1251(): void
    {
        $utf8 = "Дата;Тип;Сумма\n2026-01-15;доход;100\n";
        $contents = mb_convert_encoding($utf8, 'Windows-1251', 'UTF-8');

        $document = $this->parser->parse($contents, 'cp1251.csv');

        self::assertSame('Windows-1251', $document->detectedEncoding);
        self::assertSame(['Дата', 'Тип', 'Сумма'], $document->columns);
        self::assertSame('доход', $document->rows[0]->valueAt(1));
    }

    public function testSkipsEmptyRowsPreservingNumbers(): void
    {
        $contents = "Дата;Сумма\n2026-01-01;100\n\n2026-01-02;200\n";

        $document = $this->parser->parse($contents, 'holes.csv');

        self::assertSame(2, $document->rowCount());
        self::assertSame(2, $document->rows[0]->rowNumber);
        self::assertSame(4, $document->rows[1]->rowNumber);
    }

    public function testHeaderOnlyHasNoRows(): void
    {
        $document = $this->parser->parse("Дата;Сумма\n", 'header.csv');

        self::assertSame(['Дата', 'Сумма'], $document->columns);
        self::assertSame(0, $document->rowCount());
    }

    public function testRejectsBinaryContent(): void
    {
        $this->expectException(ImportUnsupportedFileException::class);

        $this->parser->parse("PK\x03\x04\x00\x00payload", 'binary.bin');
    }

    public function testRejectsEmptyFile(): void
    {
        $this->expectException(ImportUnsupportedFileException::class);

        $this->parser->parse('', 'empty.csv');
    }

    public function testSupportsEverythingExceptZip(): void
    {
        self::assertFalse($this->parser->supports("PK\x03\x04rest", 'file.xlsx'));
        self::assertTrue($this->parser->supports("date;amount\n1;2\n", 'file.csv'));
        self::assertTrue($this->parser->supports('plain text', 'file.txt'));
    }
}
