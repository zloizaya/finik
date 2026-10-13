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
use App\Module\Import\Domain\ValueObject\ParsedDocument;
use App\Module\Import\Domain\ValueObject\ParsedRow;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as SharedDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function str_starts_with;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;
use function file_put_contents;
use function is_file;

/**
 * XLSX-парсер на PhpSpreadsheet (пакет уже в зависимостях проекта).
 *
 * Даты: Excel хранит их числом-серийником с date-форматом ячейки —
 * конвертируем в `Y-m-d` через `SharedDate`, иначе колонка даты пришла бы
 * в маппинг как «45657». Формулы считаются; битая формула остаётся строкой
 * и позже даст ошибку строки, а не сбой парсинга файла.
 */
final class XlsxParser implements ImportParserInterface
{
    public function supports(string $contents, string $fileName): bool
    {
        return str_starts_with($contents, ImportParserInterface::ZIP_SIGNATURE);
    }

    public function parse(string $contents, string $fileName): ParsedDocument
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'finik-import-');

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
            return $this->readSheet($spreadsheet->getActiveSheet());
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function readSheet(Worksheet $sheet): ParsedDocument
    {
        $highestRow = $sheet->getHighestDataRow();

        if ($highestRow < 1) {
            throw ImportUnsupportedFileException::forReason('File has no columns.');
        }

        $highestColumn = $sheet->getHighestDataColumn();
        $lastColumnIndex = Coordinate::columnIndexFromString($highestColumn);

        $columns = [];
        $rows = [];

        for ($row = 1; $row <= $highestRow; $row++) {
            $values = [];

            for ($column = 1; $column <= $lastColumnIndex; $column++) {
                $coordinate = Coordinate::stringFromColumnIndex($column) . $row;
                $values[] = $this->cellToString($sheet->getCell($coordinate));
            }

            if ($row === 1) {
                foreach ($values as $value) {
                    $columns[] = trim($value);
                }

                continue;
            }

            if ($this->isEmptyRow($values)) {
                continue;
            }

            $rows[] = new ParsedRow($row, $values);
        }

        if ($columns === []) {
            throw ImportUnsupportedFileException::forReason('File has no columns.');
        }

        return new ParsedDocument($columns, $rows);
    }

    private function cellToString(Cell $cell): string
    {
        $value = $cell->getValue();

        if ($value === null) {
            return '';
        }

        if (is_string($value) && str_starts_with($value, '=')) {
            // Формула: считаем; битая формула — оставляем исходный текст (ошибка строки при импорте).
            try {
                $value = $cell->getCalculatedValue();
            } catch (Throwable) {
                // Оставляем $value как есть — в catch он не переприсваивался.
            }
        }

        return $this->scalarToString($cell, $value);
    }

    private function scalarToString(Cell $cell, mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            // Число с дат-форматом ячейки — это Excel-серийник даты.
            if (SharedDate::isDateTime($cell, $value)) {
                try {
                    return SharedDate::excelToDateTimeObject($value)->format('Y-m-d');
                } catch (Throwable) {
                    // Серийник вне диапазона — отдаём числом, строка уйдёт в ошибку импорта.
                }
            }

            // (string) 5000.0 === "5000" — float в копейках не «размножается».
            return (string) $value;
        }

        if (is_string($value)) {
            return $value;
        }

        return '';
    }

    /**
     * @param list<string> $values
     */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim($value) !== '') {
                return false;
            }
        }

        return true;
    }
}
