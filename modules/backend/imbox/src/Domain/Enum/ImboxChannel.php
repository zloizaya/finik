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

enum ImboxChannel: string
{
    case TELEGRAM = 'telegram';
    case WHATSAPP = 'whatsapp';
    case VIBER = 'viber';
    case WEBSITE = 'website';
    case AMOCRM = 'amocrm';
    case MAX = 'max';
    case OTHER = 'other';

    public static function fromApi(?string $value): self
    {
        $normalized = strtolower(trim((string) $value));

        return match ($normalized) {
            'telegram', 'tg', 'telegroup' => self::TELEGRAM,
            'whatsapp', 'wa', 'wazzup', 'com.wazzup24.wz', 'wazzup24.wz', 'whatsgroup' => self::WHATSAPP,
            'viber' => self::VIBER,
            'website', 'site', 'web' => self::WEBSITE,
            'amocrm', 'amo', 'kommo' => self::AMOCRM,
            'max', 'maxbot', 'maxgroup', 'ru.mobilon.services', 'mobilon.services', 'ru.mobilon.max' => self::MAX,
            default => self::OTHER,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::TELEGRAM => 'Telegram',
            self::WHATSAPP => 'WhatsApp',
            self::VIBER => 'Viber',
            self::WEBSITE => 'Сайт',
            self::AMOCRM => 'amoCRM',
            self::MAX => 'MAX',
            self::OTHER => 'Другое',
        };
    }
}
