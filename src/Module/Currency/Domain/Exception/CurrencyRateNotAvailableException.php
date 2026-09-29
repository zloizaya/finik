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


namespace App\Module\Currency\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Нет курса для конвертации суммы: 422 (бизнес-правило отчёта/перевода).
 */
#[UserException]
final class CurrencyRateNotAvailableException extends \RuntimeException
{
    /** Машиночитаемый код для фронта: не хватает курса конвертации. */
    public const CODE = 'currency_rate_unavailable';

    private function __construct(
        string $message,
        private readonly string $from,
        private readonly string $to,
        private readonly string $date,
    ) {
        parent::__construct($message);
    }

    public static function forPair(string $from, string $to, string $date): self
    {
        return new self(
            "No currency rate available to convert {$from} to {$to} on {$date}.",
            $from,
            $to,
            $date,
        );
    }

    public function getFrom(): string
    {
        return $this->from;
    }

    public function getTo(): string
    {
        return $this->to;
    }

    public function getDate(): string
    {
        return $this->date;
    }

    /**
     * Структурированные детали ошибки для ответа API (`error_data`).
     *
     * @return array{code: string, from: string, to: string, date: string}
     */
    public function toErrorData(): array
    {
        return [
            'code' => self::CODE,
            'from' => $this->from,
            'to' => $this->to,
            'date' => $this->date,
        ];
    }
}
