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

namespace App\Module\Transaction\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Происхождение операции: пользователь, банковская выгрузка или система.
 */
final readonly class TransactionOrigin
{
    public const TYPE_USER = 'user';
    public const TYPE_BANK = 'bank';
    public const TYPE_SYSTEM = 'system';

    private function __construct(
        public string $sourceType,
        public ?int $createdByUserId = null,
        public ?int $bankConnectionId = null,
    ) {
    }

    public static function user(int $userId): self
    {
        return new self(self::TYPE_USER, $userId);
    }

    public static function bank(int $bankConnectionId): self
    {
        if ($bankConnectionId <= 0) {
            throw new InvalidArgumentException('Bank connection id must be positive.');
        }

        return new self(self::TYPE_BANK, null, $bankConnectionId);
    }

    public static function system(): self
    {
        return new self(self::TYPE_SYSTEM);
    }
}
