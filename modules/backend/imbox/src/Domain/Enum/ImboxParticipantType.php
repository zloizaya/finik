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

enum ImboxParticipantType: string
{
    case CLIENT = 'client';
    case USER = 'user';
    case BOT = 'bot';
    case SYSTEM = 'system';

    public static function fromApi(?string $type, ?int $userId = null): self
    {
        return match (strtolower(trim((string) $type))) {
            'internal' => self::USER,
            'bot' => self::BOT,
            'system' => self::SYSTEM,
            'external' => self::CLIENT,
            default => $userId !== null ? self::USER : self::CLIENT,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CLIENT => 'Клиент',
            self::USER => 'Сотрудник',
            self::BOT => 'Бот',
            self::SYSTEM => 'Система',
        };
    }
}
