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

namespace App\Module\Notification\Domain\Enum;

/**
 * Канал доставки уведомления.
 *
 * - `in_app` — только база (inbox в интерфейсе, статус `sent` сразу);
 * - `email` — symfony/mailer (DSN в `MAILER_DSN`);
 * - `telegram` — HTTP API Telegram (токен в `TELEGRAM_BOT_TOKEN`);
 * - `webhook` — произвольный HTTP-эндпоинт (`NOTIFICATION_WEBHOOK_URL`).
 */
enum NotificationChannel: string
{
    case IN_APP = 'in_app';
    case EMAIL = 'email';
    case TELEGRAM = 'telegram';
    case WEBHOOK = 'webhook';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }

    /**
     * Каналы, требующие внешней инфраструктуры (для in-app достаточно БД).
     */
    public function requiresExternalDelivery(): bool
    {
        return $this !== self::IN_APP;
    }
}
