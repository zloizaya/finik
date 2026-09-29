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

namespace App\Module\Transaction\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * Некорректные параметры мультивалютного перевода (разные валюты кошельков
 * без `toAmount`/`rate`, несовпадение курса, нулевые значения).
 */
#[UserException]
final class TransactionInvalidTransferCurrencyException extends \RuntimeException
{
    public static function missingConversion(string $fromCurrency, string $toCurrency): self
    {
        return new self(
            "Transfer between wallets in different currencies ({$fromCurrency} → {$toCurrency}) "
            . 'requires toAmount and rate.',
        );
    }

    public static function unexpectedConversion(string $currency): self
    {
        return new self(
            "toAmount and rate are allowed only for transfers between wallets in different currencies, "
            . "but both wallets are in {$currency}.",
        );
    }

    public static function invalidRate(): self
    {
        return new self('Transfer rate must match toAmount and amount.');
    }

    public static function invalidToAmount(): self
    {
        return new self('Transfer toAmount must be greater than zero.');
    }
}
