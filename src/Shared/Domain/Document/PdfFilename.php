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

namespace App\Shared\Domain\Document;

use DateTimeInterface;

use function implode;
use function preg_replace;
use function rawurlencode;
use function str_replace;
use function trim;

/**
 * Единое имя скачиваемого PDF: `{название} {номер} от {дата}.pdf`.
 *
 * Для HTTP-заголовка хранит ASCII-вариант и RFC 5987-вариант с UTF-8,
 * чтобы браузеры получали корректное кириллическое имя файла.
 */
final readonly class PdfFilename
{
    public function __construct(
        public string $displayName,
        public string $asciiName,
    ) {
    }

    public static function pdf(
        string $label,
        ?string $number,
        ?DateTimeInterface $date,
        string $asciiPrefix,
    ): self {
        $label = self::cleanPart($label);
        $number = self::cleanPart((string) $number);

        $displayParts = [$label];
        if ($number !== '') {
            $displayParts[] = $number;
        }
        if ($date !== null) {
            $displayParts[] = 'от';
            $displayParts[] = $date->format('d.m.Y');
        }
        $display = trim(implode(' ', $displayParts)) . '.pdf';

        $asciiParts = [self::asciiPart($asciiPrefix)];
        $asciiNumber = self::asciiPart($number);
        if ($asciiNumber !== '') {
            $asciiParts[] = $asciiNumber;
        }
        if ($date !== null) {
            $asciiParts[] = $date->format('Y-m-d');
        }
        $ascii = implode('_', $asciiParts) . '.pdf';

        return new self($display, $ascii);
    }

    public function contentDisposition(): string
    {
        $fallback = str_replace(['"', '\\', "\r", "\n"], '', $this->asciiName);

        return 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($this->displayName);
    }

    private static function cleanPart(string $value): string
    {
        $value = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value);
        return trim(preg_replace('/-+/', '-', $value) ?? $value, ' -.');
    }

    private static function asciiPart(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', $value) ?? '';
        $value = preg_replace('/-+/', '-', $value) ?? $value;

        return trim($value, '-_.');
    }
}
