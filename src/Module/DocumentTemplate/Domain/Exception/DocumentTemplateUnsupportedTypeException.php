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

namespace App\Module\DocumentTemplate\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Загружен файл неподдерживаемого типа. Принимаются DOCX, XLSX и HTML
 * (проверка идёт по содержимому, а не по расширению).
 */
#[UserException]
final class DocumentTemplateUnsupportedTypeException extends RuntimeException
{
    public static function forMimeType(string $mimeType): self
    {
        return new self("Unsupported template file type '{$mimeType}'. Expected DOCX, XLSX or HTML.");
    }

    /** @param list<string> $supported */
    public static function forExtension(array $supported): self
    {
        return new self('Template file must be one of: ' . implode(', ', $supported) . '.');
    }
}