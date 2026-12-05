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

namespace App\Module\Salebot\Domain\Enum;

enum SalebotEventType: string
{
    case CLIENT_CREATED = 'client_created';
    case MESSAGE_RECEIVED = 'message_received';
    case MESSAGE_SENT = 'message_sent';
    case DEAL_STAGE_CHANGED = 'deal_stage_changed';
    case TASK_CREATED = 'task_created';
    case UNKNOWN = 'unknown';

    public static function fromPayload(?string $value): self
    {
        return $value === null ? self::UNKNOWN : (self::tryFrom($value) ?? self::UNKNOWN);
    }
}
