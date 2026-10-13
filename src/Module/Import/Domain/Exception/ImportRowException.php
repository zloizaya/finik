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

namespace App\Module\Import\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Ошибка одной строки файла (не разбор даты/суммы, несоответствие валюты и т.п.).
 * НЕ прерывает импорт: сервис ловит исключение, дописывает `row N: reason`
 * в список ошибок сессии и продолжает со следующей строки (принцип
 * CommerceMlParser — ошибка элемента не останавливает разбор документа).
 *
 * `getMessage()` возвращает ТОЛЬКО причину; номер строки хранится отдельно —
 * сервис сам собирает финальную строку `row {N}: {reason}`.
 */
#[UserException]
final class ImportRowException extends RuntimeException
{
    public function __construct(
        private readonly int $rowNumber,
        string $reason,
    ) {
        parent::__construct($reason);
    }

    public static function forRow(int $rowNumber, string $reason): self
    {
        return new self($rowNumber, $reason);
    }

    public function getRowNumber(): int
    {
        return $this->rowNumber;
    }
}
