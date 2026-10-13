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

use function fclose;
use function fopen;
use function fwrite;
use function mb_check_encoding;
use function mb_convert_encoding;
use function rewind;
use function str_contains;
use function str_starts_with;
use function substr_count;
use function substr;
use function trim;

/**
 * CSV-парсер: кодировка (UTF-8 / Windows-1251), разделитель (`;`/`,`/`\t`),
 * BOM, пропуск пустых строк с сохранением оригинальных номеров.
 *
 * Разделитель определяется по первой строке (частотный эвристик); при равенстве
 * счётчиков побеждает `;` — русские выгрузки из Excel/1С по умолчанию с `;`.
 */
final class CsvParser implements ImportParserInterface
{
    public const ENCODING_UTF8 = 'UTF-8';
    public const ENCODING_WINDOWS_1251 = 'Windows-1251';

    public function supports(string $contents, string $fileName): bool
    {
        // Zip-контент (XLSX) — не наш; всё остальное пробуем как CSV.
        return !str_starts_with($contents, ImportParserInterface::ZIP_SIGNATURE);
    }

    public function parse(string $contents, string $fileName): ParsedDocument
    {
        // NUL-байты = бинарь (UTF-16, exe…); cp1251 «проглатывает» почти всё,
        // поэтому проверяем ДО определения кодировки.
        if (str_contains($contents, "\0")) {
            throw ImportUnsupportedFileException::forReason(
                'Unsupported file type: binary content (save the file as UTF-8 CSV or XLSX).',
            );
        }

        $encoding = self::ENCODING_UTF8;

        if (!mb_check_encoding($contents, self::ENCODING_UTF8)) {
            if (!mb_check_encoding($contents, self::ENCODING_WINDOWS_1251)) {
                throw ImportUnsupportedFileException::forReason(
                    'Unsupported file type: cannot detect text encoding (expected UTF-8 or Windows-1251).',
                );
            }

            $converted = mb_convert_encoding($contents, self::ENCODING_UTF8, self::ENCODING_WINDOWS_1251);

            if ($converted === false) {
                throw ImportUnsupportedFileException::forReason(
                    'Unsupported file type: cannot convert Windows-1251 to UTF-8.',
                );
            }

            $contents = $converted;
            $encoding = self::ENCODING_WINDOWS_1251;
        }

        // UTF-8 BOM мешает считать первый заголовок — срезаем.
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        if (trim($contents) === '') {
            throw ImportUnsupportedFileException::forReason('File is empty.');
        }

        $delimiter = $this->detectDelimiter($contents);

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw ImportUnsupportedFileException::forReason('Failed to open temporary stream.');
        }

        fwrite($stream, $contents);
        rewind($stream);

        $columns = [];
        $rows = [];
        $rowNumber = 0;

        try {
            // escape: '' — RFC4180 (обратный слэш не спецсимвол); null length — без лимита.
            while (true) {
                $cells = fgetcsv($stream, null, $delimiter, '"', '');

                if (!is_array($cells)) {
                    break;
                }

                $rowNumber++;

                $values = [];

                foreach ($cells as $cell) {
                    $values[] = $cell ?? '';
                }

                if ($rowNumber === 1) {
                    $columns = [];

                    foreach ($values as $value) {
                        $columns[] = trim($value);
                    }

                    continue;
                }

                if ($this->isEmptyRow($values)) {
                    continue;
                }

                $rows[] = new ParsedRow($rowNumber, $values);
            }
        } finally {
            fclose($stream);
        }

        if ($columns === []) {
            throw ImportUnsupportedFileException::forReason('File has no columns.');
        }

        return new ParsedDocument($columns, $rows, $encoding, $delimiter);
    }

    /**
     * Полностью пустая строка (все ячейки после trim) — не данные.
     *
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

    private function detectDelimiter(string $contents): string
    {
        $firstLine = strstr($contents, "\n", true);

        if ($firstLine === false) {
            $firstLine = $contents;
        }

        $counts = [
            ';' => substr_count($firstLine, ';'),
            ',' => substr_count($firstLine, ','),
            "\t" => substr_count($firstLine, "\t"),
        ];

        $best = ';';

        foreach ([';', ',', "\t"] as $candidate) {
            if ($counts[$candidate] > $counts[$best]) {
                $best = $candidate;
            }
        }

        return $best;
    }
}
