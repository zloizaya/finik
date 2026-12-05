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

namespace App\Module\Imbox\Domain\Enum;

/**
 * Источник, из которого Finik импортирует беседу.
 *
 * Провайдер отличается от канала: например, беседа из Wazzup может иметь
 * канал whatsapp, а напрямую импортированная из amoCRM — telegram.
 */
enum ImboxProvider: string
{
    case AMOCRM = 'amocrm';
    case TELEGRAM = 'telegram';
    case MAX = 'max';
    case WAZZUP = 'wazzup';
    case WEBSITE = 'website';
    case OTHER = 'other';

    public static function fromApi(?string $value): self
    {
        $normalized = strtolower(trim((string) $value));

        return match ($normalized) {
            'amocrm', 'amo', 'kommo' => self::AMOCRM,
            'telegram', 'tg' => self::TELEGRAM,
            'max', 'maxbot' => self::MAX,
            'wazzup', 'wazzup24' => self::WAZZUP,
            'website', 'site', 'web' => self::WEBSITE,
            default => self::OTHER,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::AMOCRM => 'amoCRM',
            self::TELEGRAM => 'Telegram',
            self::MAX => 'MAX',
            self::WAZZUP => 'Wazzup',
            self::WEBSITE => 'Сайт',
            self::OTHER => 'Другое',
        };
    }
}
