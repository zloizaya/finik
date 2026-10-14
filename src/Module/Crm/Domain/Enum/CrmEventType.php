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

namespace App\Module\Crm\Domain\Enum;

use function array_map;

/**
 * Тип события сделки, приходящего из CRM.
 *
 * `deal_stage_changed` обрабатывается только при включённой настройке
 * `crm.handle_stage_changed` (см. CrmSettingsServiceInterface).
 */
enum CrmEventType: string
{
    case DEAL_WON = 'deal_won';
    case DEAL_LOST = 'deal_lost';
    case DEAL_STAGE_CHANGED = 'deal_stage_changed';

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
            self::DEAL_WON => 'Сделка выиграна',
            self::DEAL_LOST => 'Сделка проиграна',
            self::DEAL_STAGE_CHANGED => 'Смена стадии сделки',
        };
    }
}
