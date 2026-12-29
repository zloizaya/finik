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
 * Файл не является корректным OOXML-документом (DOCX/XLSX) или HTML-шаблоном:
 * это не архив/HTML, в нём нет обязательных частей, плейсхолдеры записаны
 * кривым синтаксисом или HTML содержит небезопасную разметку.
 */
#[UserException]
final class DocumentTemplateInvalidDocumentException extends RuntimeException
{
    public static function notAnArchive(string $fileName): self
    {
        return new self("Template file '{$fileName}' is not a valid DOCX/XLSX document.");
    }

    public static function missingPart(string $part): self
    {
        return new self("Template document is missing required part '{$part}'.");
    }

    public static function malformedPlaceholder(string $token): self
    {
        return new self("Malformed placeholder '{$token}': expected the {{key.name}} form.");
    }

    public static function unsafeHtml(string $reason): self
    {
        return new self("HTML template contains unsafe markup: {$reason}");
    }

    public static function malformedHtml(string $fileName): self
    {
        return new self("Template file '{$fileName}' is not a valid HTML document.");
    }
}