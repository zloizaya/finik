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

namespace App\Module\Import\Infrastructure\Parser;

use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\Service\ImportParserInterface;
use App\Module\Import\Domain\ValueObject\ImportRow;
use App\Module\Import\Domain\ValueObject\ParsedDocument;
use App\Module\Import\Domain\ValueObject\ParsedRow;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as SharedDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

use function file_put_contents;
use function is_bool;
use function is_file;
use function is_float;
use function is_int;
use function is_string;
use function mb_strtolower;
use function preg_replace;
use function str_contains;
use function str_starts_with;
use function strpos;
use function strip_tags;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;

/**
 * Парсер банковской выписки XLSX (формат «Statement» из интернет-банка).
 *
 * Отличия от табличного XLSX: многострочная шапка (заголовки на строке ~8,
 * «Приход»/«Расход» — на следующей под шапкой «Обороты»), данные начинаются
 * позже, хвост — итоги без дат. `supports()` отличает файл от обычной книги
 * по заголовку «Дата операции» внутри zip (без полной загрузки листа).
 *
 * Одна операция с ненулевым оборотом = одна нормализованная строка
 * (`Дата`, `Тип`, `Сумма`, `Контрагент`, `ИНН контрагента`, `Назначение
 * платежа`); ИНН очищается от КПП после запятой.
 */
final class BankStatementXlsxParser implements ImportParserInterface
{
    /** Стандартные колонки нормализованного документа. */
    public const COLUMNS = ['Дата', 'Тип', 'Сумма', 'Контрагент', 'ИНН контрагента', 'Назначение платежа'];

    private const DATE_HEADER = 'дата операции';
    private const INCOME_HEADER = 'приход';
    private const EXPENSE_HEADER = 'расход';

    public function supports(string $contents, string $fileName): bool
    {
        if (!str_starts_with($contents, ImportParserInterface::ZIP_SIGNATURE)) {
            return false;
        }

        return $this->zipContainsStatementHeader($contents);
    }

    public function parse(string $contents, string $fileName): ParsedDocument
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'finik-import-statement-');

        if ($temporaryPath === false) {
            throw ImportUnsupportedFileException::forReason('Failed to create temporary file.');
        }

        file_put_contents($temporaryPath, $contents);

        try {
            $spreadsheet = IOFactory::createReader('Xlsx')->load($temporaryPath);
        } catch (Throwable) {
            throw ImportUnsupportedFileException::forReason('File is not a valid XLSX workbook.');
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }

        try {
            return $this->readStatementSheet($spreadsheet->getActiveSheet());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /** Дешёвая проверка без PhpSpreadsheet: заголовок лежит в zip-частях книги. */
    private function zipContainsStatementHeader(string $contents): bool
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'finik-import-zip-');

        if ($temporaryPath === false) {
            return false;
        }

        file_put_contents($temporaryPath, $contents);

        try {
            $zip = new ZipArchive();

            if ($zip->open($temporaryPath) !== true) {
                return false;
            }

            try {
                foreach (['xl/sharedStrings.xml', 'xl/worksheets/sheet1.xml'] as $entry) {
                    $xml = $zip->getFromName($entry);

                    if (!is_string($xml)) {
                        continue;
                    }

                    // Текст в XML разрезан по RichText-фрагментам и переносам строк
                    // («Дата\nоперации») — вырезаем теги и схлопываем пробелы.
                    $plain = preg_replace('/\s+/', '', strip_tags($xml));

                    if (is_string($plain) && str_contains($plain, 'Датаоперации')) {
                        return true;
                    }
                }

                return false;
            } finally {
                $zip->close();
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function readStatementSheet(Worksheet $sheet): ParsedDocument
    {
        $highestRow = $sheet->getHighestDataRow();
        $lastColumnIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($highestRow < 1) {
            throw ImportUnsupportedFileException::forReason('File has no columns.');
        }

        [$headerRow, $layout] = $this->findHeader($sheet, $highestRow, $lastColumnIndex);

        if ($headerRow === null) {
            throw ImportUnsupportedFileException::forReason(
                'Bank statement header (Дата операции / Приход / Расход) not found.',
            );
        }

        $rows = [];

        for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
            $normalized = $this->normalizeRow($sheet, $row, $layout);

            if ($normalized !== null) {
                $rows[] = $normalized;
            }
        }

        if ($rows === []) {
            throw ImportUnsupportedFileException::forReason('Bank statement has no operations.');
        }

        return new ParsedDocument(self::COLUMNS, $rows, null, null);
    }

    /**
     * Ищет шапку: строка с «Дата операции»; «Приход»/«расход» — в ней же или
     * в следующей (двухуровневая шапка «Обороты»).
     *
     * @return array{?int, array{date: int, counterparty: int, inn: int, purpose: int, income: int, expense: int}}
     */
    private function findHeader(Worksheet $sheet, int $highestRow, int $lastColumnIndex): array
    {
        $scanLimit = $highestRow < 30 ? $highestRow : 30;

        for ($row = 1; $row <= $scanLimit; $row++) {
            $dateColumn = null;
            $counterpartyColumn = null;
            $innColumn = null;
            $purposeColumn = null;
            $incomeColumn = null;
            $expenseColumn = null;

            for ($column = 1; $column <= $lastColumnIndex; $column++) {
                $header = $this->normalizeHeader($sheet->getCell([$column, $row]));

                if ($header === self::DATE_HEADER) {
                    $dateColumn = $column;
                } elseif ($header === 'контрагент') {
                    $counterpartyColumn = $column;
                } elseif (str_contains($header, 'инн')) {
                    $innColumn = $column;
                } elseif (str_contains($header, 'назначение')) {
                    $purposeColumn = $column;
                } elseif ($header === self::INCOME_HEADER) {
                    $incomeColumn = $column;
                } elseif ($header === self::EXPENSE_HEADER) {
                    $expenseColumn = $column;
                }
            }

            // Подзаголовки «Приход»/«расход» могут быть в следующей строке шапки.
            if ($dateColumn !== null && ($incomeColumn === null || $expenseColumn === null) && $row < $highestRow) {
                for ($column = 1; $column <= $lastColumnIndex; $column++) {
                    $header = $this->normalizeHeader($sheet->getCell([$column, $row + 1]));

                    if ($incomeColumn === null && $header === self::INCOME_HEADER) {
                        $incomeColumn = $column;
                    }

                    if ($expenseColumn === null && $header === self::EXPENSE_HEADER) {
                        $expenseColumn = $column;
                    }
                }
            }

            if ($dateColumn !== null && $incomeColumn !== null && $expenseColumn !== null) {
                return [
                    $row,
                    [
                        'date' => $dateColumn,
                        'counterparty' => $counterpartyColumn ?? $dateColumn,
                        'inn' => $innColumn ?? $dateColumn,
                        'purpose' => $purposeColumn ?? $dateColumn,
                        'income' => $incomeColumn,
                        'expense' => $expenseColumn,
                    ],
                ];
            }
        }

        return [null, ['date' => 0, 'counterparty' => 0, 'inn' => 0, 'purpose' => 0, 'income' => 0, 'expense' => 0]];
    }

    /** Заголовок без регистра и переносов строк («Дата\nоперации» → «дата операции»). */
    private function normalizeHeader(Cell $cell): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($this->cellToString($cell))) ?? '');
    }

    /**
     * @param array{date: int, counterparty: int, inn: int, purpose: int, income: int, expense: int} $layout
     */
    private function normalizeRow(Worksheet $sheet, int $row, array $layout): ?ParsedRow
    {
        $date = trim($this->cellToString($sheet->getCell([$layout['date'], $row])));

        // Итоги/подвалы без даты — не операции.
        if ($date === '') {
            return null;
        }

        $incomeRaw = trim($this->cellToString($sheet->getCell([$layout['income'], $row])));
        $expenseRaw = trim($this->cellToString($sheet->getCell([$layout['expense'], $row])));

        // Сумма возвращается «как в файле» (рубли с копейками) — нормализацию
        // до копеек делает ImportRow::parseAmount на commit.
        if (($income = $this->parseAmountOrNull($incomeRaw)) !== null && $income > 0) {
            $type = 'доход';
            $amount = $incomeRaw;
        } elseif (($expense = $this->parseAmountOrNull($expenseRaw)) !== null && $expense > 0) {
            $type = 'расход';
            $amount = $expenseRaw;
        } else {
            // Обороты нулевые — строка не является операцией.
            return null;
        }

        $inn = trim($this->cellToString($sheet->getCell([$layout['inn'], $row])));

        // «ИНН, КПП» → только ИНН (первый фрагмент до запятой).
        if ($inn !== '') {
            $commaPosition = strpos($inn, ',');

            if ($commaPosition !== false) {
                $inn = trim(substr($inn, 0, $commaPosition));
            }
        }

        return new ParsedRow($row, [
            $date,
            $type,
            $amount,
            trim($this->cellToString($sheet->getCell([$layout['counterparty'], $row]))),
            $inn,
            trim($this->cellToString($sheet->getCell([$layout['purpose'], $row]))),
        ]);
    }

    /** «15000» / «10381.24» → копейки; мусор и ноль → null. */
    private function parseAmountOrNull(string $raw): ?int
    {
        $kopecks = ImportRow::parseAmount($raw);

        if ($kopecks === null || $kopecks <= 0) {
            return null;
        }

        return $kopecks;
    }

    private function cellToString(Cell $cell): string
    {
        $value = $cell->getValue();

        if ($value === null) {
            return '';
        }

        if ($value instanceof RichText) {
            return $value->getPlainText();
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_string($value)) {
            return str_starts_with($value, '=') ? (string) $cell->getCalculatedValue() : $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            if (SharedDate::isDateTime($cell, $value)) {
                try {
                    return SharedDate::excelToDateTimeObject($value)->format('Y-m-d');
                } catch (Throwable) {
                    // Серийник вне диапазона — отдаём числом.
                }
            }

            return (string) $value;
        }

        return '';
    }
}
