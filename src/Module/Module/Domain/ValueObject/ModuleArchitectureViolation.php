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

namespace App\Module\Module\Domain\ValueObject;

use function sprintf;

/**
 * Нарушение границ модулей, найденное при статическом анализе исходников.
 */
final readonly class ModuleArchitectureViolation
{
    public function __construct(
        public string $layer,
        public string $module,
        public string $importedModule,
        public string $importedClass,
        public string $file,
        public int $line,
    ) {
    }

    /**
     * Стабильный ключ для baseline-файла: строка и номер не входят,
     * чтобы перестановки кода не ломали сравнение.
     */
    public function signature(): string
    {
        return sprintf(
            '%s|%s|%s|%s',
            $this->layer,
            $this->module,
            $this->file,
            $this->importedClass,
        );
    }

    public function describe(): string
    {
        return sprintf(
            '%s "%s" imports %s (%s:%d)',
            $this->layer,
            $this->module,
            $this->importedClass,
            $this->file,
            $this->line,
        );
    }
}
