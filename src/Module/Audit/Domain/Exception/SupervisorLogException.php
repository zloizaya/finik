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
 */

namespace App\Module\Audit\Domain\Exception;

use RuntimeException;

final class SupervisorLogException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $httpStatusCode = 503,
    ) {
        parent::__construct($message);
    }

    public function getHttpStatusCode(): int
    {
        return $this->httpStatusCode;
    }

    public static function unavailable(string $reason = ''): self
    {
        return new self(
            'Supervisor недоступен' . ($reason !== '' ? ': ' . $reason : '.'),
            503,
        );
    }

    public static function processNotFound(string $name): self
    {
        return new self('Процесс Supervisor «' . $name . '» не найден.', 404);
    }

    public static function invalidStream(string $stream): self
    {
        return new self('Неизвестный поток лога: ' . $stream . '. Ожидается stdout или stderr.', 422);
    }

    public static function invalidValue(string $field, string $message): self
    {
        return new self('Параметр ' . $field . ': ' . $message, 422);
    }
}
