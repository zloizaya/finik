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

namespace App\Module\PaymentRequest\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class PaymentRequestPaymentException extends RuntimeException
{
    public static function walletRequired(): self
    {
        return new self('Wallet is required for immediate payment.');
    }

    public static function unsupportedMode(string $mode): self
    {
        return new self(sprintf('Unsupported payment request payment mode "%s".', $mode));
    }

    public static function budgetNotFound(int $budgetId): self
    {
        return new self(sprintf('Budget %d not found.', $budgetId));
    }
}