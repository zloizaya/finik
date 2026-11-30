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

namespace App\Module\Inventory\Domain\Enum;

use function array_map;

/**
 * Статусы заявки на закупку.
 *
 * `new` — заявка создана и ждёт решения ответственного лица;
 * `approved` — согласована и видна закупщику; `in_procurement` — по ней уже
 * сформированы партии, но закуплено не всё; `closed` — все позиции закуплены.
 */
enum PurchaseRequestStatus: string
{
    case NEW = 'new';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case IN_PROCUREMENT = 'in_procurement';
    case CLOSED = 'closed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::NEW => 'Новая',
            self::APPROVED => 'Согласована',
            self::REJECTED => 'Отклонена',
            self::IN_PROCUREMENT => 'В закупке',
            self::CLOSED => 'Закрыта',
            self::CANCELLED => 'Отменена',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
