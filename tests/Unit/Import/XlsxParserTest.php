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
use App\Module\Import\Infrastructure\Parser\XlsxParser;
use Codeception\Test\Unit;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as SharedDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

use function file_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * XLSX-парсер: колонки, даты (Excel-серийники с дат-форматом), формулы,
 * пропуск пустых строк с номерами листа.
 */
final class XlsxParserTest extends Unit
{
    private XlsxParser $parser;

    protected function _before(): void
    {
        $this->parser = new XlsxParser();
    }

    public function testParsesWorkbookWithDates(): void
    {
        $spreadsheet = $this->buildWorkbook();
        $document = $this->parser->parse($this->saveToString($spreadsheet), 'data.xlsx');
        $spreadsheet->disconnectWorksheets();

        self::assertNull($document->detectedEncoding);
        self::assertNull($document->detectedDelimiter);
        self::assertSame(['Дата', 'Тип', 'Сумма', 'Описание'], $document->columns);
        self::assertSame(2, $document->rowCount());
        // Дата-серийник с форматом ячейки конвертируется в Y-m-d, а не в «46037».
        self::assertSame('2026-01-15', $document->rows[0]->valueAt(0));
        self::assertSame('доход', $document->rows[0]->valueAt(1));
        self::assertSame('1500', $document->rows[0]->valueAt(2));
        // Строка 3 пустая → пропущена, у следующей сохранён номер листа.
        self::assertSame(4, $document->rows[1]->rowNumber);
        self::assertSame('2026-02-01', $document->rows[1]->valueAt(0));
    }

    public function testCalculatesFormulaCells(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'amount');
        $sheet->setCellValue('A2', '=1000+500');

        $document = $this->parser->parse($this->saveToString($spreadsheet), 'formula.xlsx');

        self::assertSame('1500', $document->rows[0]->valueAt(0));

        $spreadsheet->disconnectWorksheets();
    }

    public function testRejectsGarbageWithZipSignature(): void
    {
        $this->expectException(ImportUnsupportedFileException::class);

        $this->parser->parse("PK\x03\x04this-is-not-a-workbook", 'fake.xlsx');
    }

    public function testSupportsOnlyZipContents(): void
    {
        self::assertTrue($this->parser->supports("PK\x03\x04xl/workbook.xml", 'f.xlsx'));
        self::assertFalse($this->parser->supports("date;amount\n", 'f.csv'));
    }

    private function buildWorkbook(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', 'Дата');
        $sheet->setCellValue('B1', 'Тип');
        $sheet->setCellValue('C1', 'Сумма');
        $sheet->setCellValue('D1', 'Описание');

        // Явный серийник + дат-формат: DefaultValueBinder этой версии PhpSpreadsheet
        // пишет DateTimeInterface строкой, а не числом-серийником.
        $sheet->setCellValueExplicit('A2', SharedDate::PHPToExcel(new DateTimeImmutable('2026-01-15')), DataType::TYPE_NUMERIC);
        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
        $sheet->setCellValue('B2', 'доход');
        $sheet->setCellValue('C2', 1500);
        $sheet->setCellValue('D2', 'Первая строка');

        // Строка 3 полностью пустая — должна быть пропущена парсером.
        $sheet->setCellValueExplicit('A4', SharedDate::PHPToExcel(new DateTimeImmutable('2026-02-01')), DataType::TYPE_NUMERIC);
        $sheet->getStyle('A4')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
        $sheet->setCellValue('B4', 'расход');
        $sheet->setCellValue('C4', 700);
        $sheet->setCellValue('D4', 'Вторая строка');

        return $spreadsheet;
    }

    private function saveToString(Spreadsheet $spreadsheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-xlsx-');
        self::assertNotFalse($path);

        (new Xlsx($spreadsheet))->save($path);

        $contents = file_get_contents($path);
        unlink($path);

        self::assertNotFalse($contents);

        return $contents;
    }
}
