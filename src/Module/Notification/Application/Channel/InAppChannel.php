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

namespace App\Module\Notification\Application\Channel;

use App\Module\Notification\Domain\Entity\Notification;
use App\Module\Notification\Domain\Enum\NotificationChannel;
use App\Module\Notification\Domain\Service\NotificationChannelInterface;

/**
 * In-app канал: запись уже лежит в БД (inbox), доставка «мгновенная» —
 * внешних действий не требуется, поэтому статус сразу `sent`.
 */
final class InAppChannel implements NotificationChannelInterface
{
    public function getCode(): string
    {
        return NotificationChannel::IN_APP->value;
    }

    public function send(Notification $notification): void
    {
        $notification->markSent();
    }
}
