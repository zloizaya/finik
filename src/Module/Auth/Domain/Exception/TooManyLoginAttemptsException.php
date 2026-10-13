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

namespace App\Module\Auth\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Превышен лимит неудачных попыток входа (429).
 *
 * `UserException` — @final, наследовать нельзя; паттерн проекта:
 * атрибут + RuntimeException.
 */
#[UserException]
final class TooManyLoginAttemptsException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $retryAfterSeconds,
    ) {
        parent::__construct($message);
    }

    public static function create(int $retryAfterSeconds): self
    {
        return new self(
            'Too many login attempts. Try again later.',
            $retryAfterSeconds,
        );
    }

    public function getRetryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
