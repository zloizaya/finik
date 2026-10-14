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

namespace App\Module\PaymentExecution\Domain\Exception;

use function sprintf;

/**
 * Недопустимая операция над платежом (409): заявка не в том статусе,
 * платеж уже подписан/исполнен и т.п.
 */
final class PaymentExecutionConflictException extends PaymentExecutionException
{
    public static function requestNotApproved(int $requestId, string $status): self
    {
        return new self(sprintf(
            'Payment request %d must be approved before bank submission (current status "%s").',
            $requestId,
            $status,
        ));
    }

    public static function alreadySubmitted(int $requestId): self
    {
        return new self(sprintf('Payment request %d is already submitted to bank.', $requestId));
    }

    public static function notSubmittable(int $requestId): self
    {
        return new self(sprintf(
            'Payment request %d cannot be submitted: no active bank submission found.',
            $requestId,
        ));
    }

    public static function alreadyFinal(string $status): self
    {
        return new self(sprintf(
            'Payment is already final (status "%s") and cannot be withdrawn.',
            $status,
        ));
    }

    public static function unknownTransition(string $from, string $to): self
    {
        return new self(sprintf(
            'Invalid payment status transition from "%s" to "%s".',
            $from,
            $to,
        ));
    }
}
