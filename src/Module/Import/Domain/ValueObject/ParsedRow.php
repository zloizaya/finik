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
 * Сырая строка файла после парсера: номер строки в файле + ячейки как есть.
 * Номера строк «плотные»: парсеры отбрасывают полностью пустые строки,
 * но сохраняют оригинальный номер (CSV — счётчик записей, XLSX — номер листа).
 */
final readonly class ParsedRow
{
    /** @param list<string> $values */
    public function __construct(
        public int $rowNumber,
        public array $values,
    ) {
    }

    public function valueAt(int $index): ?string
    {
        return $this->values[$index] ?? null;
    }
}
