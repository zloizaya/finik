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

namespace App\Module\Bank\Domain\Exception;

use DateTimeImmutable;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class BankInvalidPeriodException extends \RuntimeException
{
    public static function forReversedRange(DateTimeImmutable $from, DateTimeImmutable $to): self
    {
        return new self(
            'Date "from" must not be later than "to" ('
            . $from->format('Y-m-d')
            . ' / '
            . $to->format('Y-m-d')
            . ').',
        );
    }

    public static function forTooOldRange(int $years): self
    {
        return new self(
            'Банк предоставляет выписки только за последние '
            . $years
            . ' лет (с '
            . (new DateTimeImmutable())->modify('-' . $years . ' years')->format('Y-m-d')
            . ').',
        );
    }
}