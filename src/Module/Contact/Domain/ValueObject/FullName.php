<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\ValueObject;

use InvalidArgumentException;

use function mb_strlen;
use function preg_replace;
use function trim;

/**
 * ФИО контакта: нормализованный пробельный формат.
 */
final class FullName
{
    private function __construct(
        private readonly string $value,
    ) {
    }

    public static function normalize(string $raw): self
    {
        $normalized = trim(preg_replace('/\s+/u', ' ', $raw) ?? '');

        if (mb_strlen($normalized) < 2) {
            throw new InvalidArgumentException('Укажите ФИО контакта.');
        }

        return new self($normalized);
    }

    public function value(): string
    {
        return $this->value;
    }
}
