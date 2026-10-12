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

namespace App\Module\Import\Domain\ValueObject;

/**
 * Результат парсинга файла: заголовок (первая строка) + данные.
 * `detectedEncoding`/`detectedDelimiter` заполняет CSV-парсер
 * (`Windows-1251` / `;` / `,` / `\t`), у XLSX — null.
 */
final readonly class ParsedDocument
{
    /**
     * @param list<string> $columns Заголовки первой строки (trim, пустые → '')
     * @param list<ParsedRow> $rows Данные без пустых строк
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public ?string $detectedEncoding = null,
        public ?string $detectedDelimiter = null,
    ) {
    }

    public function rowCount(): int
    {
        return count($this->rows);
    }
}
