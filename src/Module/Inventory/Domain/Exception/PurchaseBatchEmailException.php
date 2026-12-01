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

namespace App\Module\Inventory\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

#[UserException]
final class PurchaseBatchEmailException extends \RuntimeException
{
    private bool $deliveryFailure = false;

    public static function missingRecipient(): self
    {
        return new self('Email recipient is required: supply one explicitly or set an e-mail for the supplier.');
    }

    public static function invalidRecipient(string $recipient): self
    {
        return new self('Invalid email recipient: ' . $recipient . '.');
    }

    public static function deliveryFailed(string $message): self
    {
        $exception = new self('Failed to send purchase batch email: ' . $message);
        $exception->deliveryFailure = true;

        return $exception;
    }

    public function isDeliveryFailure(): bool
    {
        return $this->deliveryFailure;
    }
}
