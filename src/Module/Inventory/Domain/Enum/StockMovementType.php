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

/**
 * Тип складского движения.
 *
 * Товар приходит (in), уходит (out) или пересчитывается инвентаризацией
 * (adjustment — знакопеременная разница «факт − учёт»).
 */
enum StockMovementType: string
{
    /** Приход: количество положительное, unitCost обязателен (входная цена). */
    case IN = 'in';

    /** Расход: количество положительное, unitCost — списанная себестоимость. */
    case OUT = 'out';

    /** Инвентаризация: количество знакопеременное (разница с текущим остатком). */
    case ADJUSTMENT = 'adjustment';

    /** Влияние движения на остаток: in +, out −, adjustment — как задано. */
    public function sign(): int
    {
        return match ($this) {
            self::IN => 1,
            self::OUT => -1,
            self::ADJUSTMENT => 1,
        };
    }

    /** Требуется ли положительное количество (для расхода — модуль количества). */
    public function requiresPositiveQuantity(): bool
    {
        return $this !== self::ADJUSTMENT;
    }

    /** Принимает ли движение знакопеременное количество. */
    public function allowsNegativeQuantity(): bool
    {
        return $this === self::ADJUSTMENT;
    }

    /** Складывается ли количество в остаток «как есть» (без смены знака). */
    public function isSigned(): bool
    {
        return $this === self::ADJUSTMENT;
    }
}
