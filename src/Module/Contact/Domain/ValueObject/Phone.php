<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Domain\ValueObject;

use InvalidArgumentException;

use function preg_replace;
use function sprintf;
use function strlen;
use function substr;

/**
 * Телефон контакта. Хранится нормализованным: `+7XXXXXXXXXX`.
 */
final readonly class Phone
{
    private function __construct(
        public string $value,
    ) {
    }

    /** Принимает `+7 (999) 123-45-67`, `89991234567`, `9991234567`. */
    public static function normalize(string $raw): self
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digits) === 11 && ($digits[0] === '7' || $digits[0] === '8')) {
            return new self('+7' . substr($digits, 1));
        }

        if (strlen($digits) === 10) {
            return new self('+7' . $digits);
        }

        throw new InvalidArgumentException('Телефон должен содержать 10 или 11 цифр.');
    }

    public static function fromNullable(?string $raw): ?self
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        return self::normalize($raw);
    }

    /** Человекочитаемый вид: `+7 (999) 123-45-67`. */
    public function format(): string
    {
        $digits = substr($this->value, 2);

        return sprintf(
            '+7 (%s) %s-%s-%s',
            substr($digits, 0, 3),
            substr($digits, 3, 3),
            substr($digits, 6, 2),
            substr($digits, 8, 2),
        );
    }
}
