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

namespace App\Module\Counterparty\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class CounterpartyValidationException extends \InvalidArgumentException
{
    public static function innRequired(): self
    {
        return new self('INN is required for enrichment.');
    }

    public static function invalidBulkLimit(int $limit): self
    {
        return new self("Bulk limit must be between 1 and 1000, got {$limit}.");
    }

    public static function invalidInn(string $inn): self
    {
        return new self("INN must contain 10 or 12 digits, got {$inn}.");
    }

    public static function invalidKpp(string $kpp): self
    {
        return new self("KPP must contain 9 digits, got {$kpp}.");
    }

    public static function invalidOgrn(string $ogrn): self
    {
        return new self("OGRN must contain 13 or 15 digits, got {$ogrn}.");
    }

    public static function invalidPeriod(string $from, string $to): self
    {
        return new self("Invalid period: {$from} — {$to}.");
    }

    public static function periodTooLong(): self
    {
        return new self('Reconciliation statement period cannot exceed 2 years.');
    }

    public static function sameCounterparty(): self
    {
        return new self('Canonical and merged counterparties must be different.');
    }

    public static function mergedCounterpartyIsDeleted(): self
    {
        return new self('Cannot merge deleted counterparty.');
    }
}
