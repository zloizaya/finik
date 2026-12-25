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

use RuntimeException;
use Throwable;

final class ProductionCalendarSourceUnavailableException extends RuntimeException
{
    public const CODE = 'calendar_source_unavailable';

    private function __construct(
        private readonly int $year,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Production calendar source is unavailable.', 0, $previous);
    }

    public static function forYear(int $year, ?Throwable $previous = null): self
    {
        return new self($year, $previous);
    }

    public function getYear(): int
    {
        return $this->year;
    }

    /** @return array{code: string, year: int} */
    public function toErrorData(): array
    {
        return ['code' => self::CODE, 'year' => $this->year];
    }
}
