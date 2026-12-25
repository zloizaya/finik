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

namespace App\Module\Payroll\Domain\Exception;

use DateTimeImmutable;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class ProductionCalendarBaseMissingException extends \RuntimeException
{
    public const CODE = 'calendar_base_missing';

    private function __construct(
        string $message,
        private readonly int $year,
        private readonly ?string $date = null,
    ) {
        parent::__construct($message);
    }

    public static function forYear(int $year): self
    {
        return new self(
            sprintf('Production calendar base for %d is not configured.', $year),
            $year,
        );
    }

    public static function forDate(int $year, DateTimeImmutable $date): self
    {
        $formatted = $date->format('Y-m-d');

        return new self(
            sprintf('Production calendar base has no entry for %s.', $formatted),
            $year,
            $formatted,
        );
    }

    /**
     * @return array{code: string, year: int, date?: string}
     */
    public function toErrorData(): array
    {
        /** @var array{code: string, year: int, date?: string} $result */
        $result = ['code' => self::CODE, 'year' => $this->year];
        if ($this->date !== null) {
            $result['date'] = $this->date;
        }

        return $result;
    }
}
