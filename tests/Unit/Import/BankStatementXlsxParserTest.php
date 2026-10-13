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
use App\Module\Import\Domain\ValueObject\ImportMapping;
use App\Module\Import\Infrastructure\Parser\BankStatementXlsxParser;
use Codeception\Test\Unit;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\RichText\TextElement;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

use function dirname;
use function file_exists;
use function file_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Парсер банковской выписки XLSX: двухуровневая шапка («Обороты» → Приход/Расход),
 * пропуск итогов, ИНН без КПП, сумма «как в файле».
 */
final class BankStatementXlsxParserTest extends Unit
{
    private BankStatementXlsxParser $parser;

    protected function _before(): void
    {
        $this->parser = new BankStatementXlsxParser();
    }

    public function testSupportsStatementHeaderInsideZip(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-stmt-');
        self::assertNotFalse($path);

        (new Xlsx($this->buildStatementWorkbook()))->save($path);
        $contents = (string) file_get_contents($path);
        unlink($path);

        self::assertTrue($this->parser->supports($contents, 'statement.xlsx'));
        self::assertFalse($this->parser->supports("PK\x03\x04plain-zip-without-header", 'fake.xlsx'));
        self::assertFalse($this->parser->supports("Дата операции\nПриход\n", 'stmt.csv'));
    }

    public function testParsesStatementWorkbook(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'finik-stmt-');
        self::assertNotFalse($path);

        (new Xlsx($this->buildStatementWorkbook()))->save($path);
        $document = $this->parser->parse((string) file_get_contents($path), 'statement.xlsx');
        unlink($path);

        self::assertSame(
            ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН контрагента', 'Назначение платежа'],
            $document->columns,
        );
        self::assertSame(3, $document->rowCount());

        // Приход: RichText-заголовки шапки, сумма «как в файле», ИНН без КПП.
        $income = $document->rows[0];
        self::assertSame('15.01.2026', $income->valueAt(0));
        self::assertSame('доход', $income->valueAt(1));
        self::assertSame('15000', $income->valueAt(2));
        self::assertSame('ООО "ЭКО-ПАРК"', $income->valueAt(3));
        self::assertSame('2301111766', $income->valueAt(4));
        self::assertSame('Оплата за абонентское обслуживание', $income->valueAt(5));

        // Расход: ИНН «7727406020, 770701001» → только первый фрагмент.
        $expense = $document->rows[1];
        self::assertSame('15.01.2026', $expense->valueAt(0));
        self::assertSame('расход', $expense->valueAt(1));
        self::assertSame('10381.24', $expense->valueAt(2));
        self::assertSame('Казначейство России', $expense->valueAt(3));
        self::assertSame('7727406020', $expense->valueAt(4));

        // Обе колонки нулевые → строка пропущена; итог без даты — тоже.
        $last = $document->rows[2];
        self::assertSame('16.01.2026', $last->valueAt(0));
        self::assertSame('доход', $last->valueAt(1));
        self::assertSame('4221.67', $last->valueAt(2));
    }

    public function testRejectsWorkbookWithoutStatementHeader(): void
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'Дата');
        $spreadsheet->getActiveSheet()->setCellValue('B1', 'Сумма');

        $path = tempnam(sys_get_temp_dir(), 'finik-generic-');
        self::assertNotFalse($path);

        (new Xlsx($spreadsheet))->save($path);
        $contents = (string) file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        $this->expectException(ImportUnsupportedFileException::class);

        $this->parser->parse($contents, 'generic.xlsx');
    }

    public function testParsesRealDemoFileWhenPresent(): void
    {
        $path = dirname(__DIR__, 3) . '/files_demo/Statement 40702810570010391067 01.01.2026-12.10.2026.xlsx';

        if (!file_exists($path)) {
            self::markTestSkipped('files_demo/Statement …xlsx not found.');
        }

        $document = $this->parser->parse((string) file_get_contents($path), 'statement.xlsx');

        self::assertSame(BankStatementXlsxParser::COLUMNS, $document->columns);
        self::assertSame(155, $document->rowCount());
        self::assertSame('15.01.2026', $document->rows[0]->valueAt(0));
        self::assertSame('доход', $document->rows[0]->valueAt(1));
        self::assertSame('15000', $document->rows[0]->valueAt(2));
        self::assertSame('2301111766', $document->rows[0]->valueAt(4));

        // Как и у Клиент-Банка, колонки подхватываются suggest() без правок UI.
        $mapping = ImportMapping::suggest($document->columns);

        self::assertSame(0, $mapping['date']);
        self::assertSame(1, $mapping['type']);
        self::assertSame(2, $mapping['amount']);
        self::assertSame(3, $mapping['counterpartyName']);
        self::assertSame(4, $mapping['counterpartyInn']);
        self::assertSame(5, $mapping['description']);
    }

    /**
     * Мини-книга в формате Statement: шапка на строке 2 («Дата\nоперации»),
     * подзаголовки Приход/Расход на строке 3, данные, итог без даты.
     */
    private function buildStatementWorkbook(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', 'Выписка по счёту 40702810570010391067');
        $sheet->setCellValue('A2', 'Дата' . "\n" . 'операции');

        $counterparty = new RichText();
        $counterparty->addText(new TextElement('Контрагент'));
        $sheet->setCellValue('B2', $counterparty);

        $sheet->setCellValue('C2', 'ИНН/КПП контрагента');
        $sheet->setCellValue('D2', 'Назначение платежа');
        $sheet->setCellValue('E2', 'Обороты');
        $sheet->setCellValue('E3', 'Приход');
        $sheet->setCellValue('F3', 'Расход');

        $sheet->setCellValue('A4', '15.01.2026');
        $sheet->setCellValue('B4', 'ООО "ЭКО-ПАРК"');
        $sheet->setCellValue('C4', '2301111766');
        $sheet->setCellValue('D4', 'Оплата за абонентское обслуживание');
        $sheet->setCellValue('E4', 15000);

        $sheet->setCellValue('A5', '15.01.2026');
        $sheet->setCellValue('B5', 'Казначейство России');
        $sheet->setCellValue('C5', '7727406020, 770701001');
        $sheet->setCellValue('D5', 'Налоги');
        $sheet->setCellValue('F5', 10381.24);

        // Обе суммы пустые — не операция.
        $sheet->setCellValue('A6', '16.01.2026');
        $sheet->setCellValue('B6', 'Кто-то');

        $sheet->setCellValue('A7', '16.01.2026');
        $sheet->setCellValue('B7', 'ООО НОВОСИСТЕМ');
        $sheet->setCellValue('C7', '7710311878');
        $sheet->setCellValue('D7', 'Агентский договор');
        $sheet->setCellValue('E7', '4221.67');

        // Итог без даты (текст в колонке контрагента) — пропускается.
        $sheet->setCellValue('B8', 'Итого оборотов');
        $sheet->setCellValue('E8', 19221.67);
        $sheet->setCellValue('F8', 10381.24);

        return $spreadsheet;
    }
}
