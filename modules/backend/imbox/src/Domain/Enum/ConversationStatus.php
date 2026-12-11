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

enum ConversationStatus: string
{
    case OPEN = 'open';
    case CLOSED = 'closed';
    case NEEDS_REPLY = 'needs_reply';
    case NO_REPLY_NEEDED = 'no_reply_needed';

    public static function fromApi(?string $value): self
    {
        return self::tryFrom(strtolower(trim((string) $value))) ?? self::OPEN;
    }

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Открыта',
            self::CLOSED => 'Закрыта',
            self::NEEDS_REPLY => 'Требует ответа',
            self::NO_REPLY_NEEDED => 'Ответ не нужен',
        };
    }
}
