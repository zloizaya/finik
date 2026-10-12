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

namespace App\Module\Import\Domain\Service;

use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\ValueObject\ParsedDocument;

/**
 * Парсер файла импорта. Реализации: `CsvParser`, `XlsxParser`.
 * `supports()` решает, кто берёт файл (по сигнатуре), остальные получают отказ.
 */
interface ImportParserInterface
{
    /** ZIP-сигнатура (PK\x03\x04) — признак XLSX/zip-архива. */
    public const ZIP_SIGNATURE = "PK\x03\x04";

    public function supports(string $contents, string $fileName): bool;

    /**
     * @throws ImportUnsupportedFileException файл не поддерживается / пуст
     */
    public function parse(string $contents, string $fileName): ParsedDocument;
}
