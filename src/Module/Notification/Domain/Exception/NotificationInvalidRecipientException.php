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

namespace App\Module\Notification\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

/**
 * У правила указан канал, требующий явных получателей (email/telegram/webhook),
 * но список получателей пуст.
 */
#[UserException]
final class NotificationInvalidRecipientException extends RuntimeException
{
    public static function forChannel(string $channel): self
    {
        return new self("Channel {$channel} requires at least one recipient.");
    }

    public static function forUnsafeUrl(string $url, string $reason): self
    {
        return new self("Unsafe webhook recipient '{$url}': {$reason}");
    }
}
