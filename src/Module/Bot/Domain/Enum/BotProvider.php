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

namespace App\Module\Bot\Domain\Enum;

/**
 * Мессенджеры с поддержкой ботов.
 *
 * Код совпадает с `BotProviderInterface::getCode()` и сегментом `{provider}`
 * в URL `POST /bot/webhook/{provider}/{secret}`.
 */
enum BotProvider: string
{
    case TELEGRAM = 'telegram';
    case MAX = 'max';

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

    public function label(): string
    {
        return match ($this) {
            self::TELEGRAM => 'Telegram',
            self::MAX => 'MAX',
        };
    }

    /**
     * Заголовок, которым мессенджер подписывает webhook-запрос.
     *
     * Telegram: https://core.telegram.org/bots/webhooks#secret-token
     */
    public function secretHeader(): string
    {
        return match ($this) {
            self::TELEGRAM => 'X-Telegram-Bot-Api-Secret-Token',
            self::MAX => 'X-Max-Bot-Secret',
        };
    }
}