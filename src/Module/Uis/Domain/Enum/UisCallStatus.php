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

namespace App\Module\Uis\Domain\Enum;

enum UisCallStatus: string
{
    case RINGING = 'ringing';
    case ANSWERED = 'answered';
    case COMPLETED = 'completed';
    case MISSED = 'missed';
    case FAILED = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::RINGING => 'Звонит',
            self::ANSWERED => 'Разговор',
            self::COMPLETED => 'Завершён',
            self::MISSED => 'Пропущен',
            self::FAILED => 'Ошибка',
        };
    }

    public static function fromApi(?string $value): self
    {
        $normalized = strtolower(trim((string) $value));

        return match (true) {
            in_array($normalized, ['ring', 'ringing', 'dialing', 'calling'], true) => self::RINGING,
            in_array($normalized, ['answer', 'answered', 'talking', 'in_progress'], true) => self::ANSWERED,
            in_array($normalized, ['complete', 'completed', 'ended', 'finished', 'hangup'], true) => self::COMPLETED,
            in_array($normalized, ['missed', 'no_answer', 'noanswer', 'canceled', 'cancelled'], true) => self::MISSED,
            in_array($normalized, ['failed', 'error', 'rejected', 'busy'], true) => self::FAILED,
            default => self::RINGING,
        };
    }
}
