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

use InvalidArgumentException;

use function array_map;
use function in_array;
use function trim;

enum StockMovementType: string
{
    // Legacy-значения, используемые существующим API /stock-movements.
    case IN = 'in';
    case OUT = 'out';
    case ADJUSTMENT = 'adjustment';

    // Типы движений товарного учёта МойСклад.
    case SUPPLY = 'supply';
    case DEMAND = 'demand';
    case MOVE = 'move';
    case LOSS = 'loss';
    case ENTER = 'enter';
    case INVENTORY = 'inventory';
    case PURCHASE_RETURN = 'purchase_return';
    case SALES_RETURN = 'sales_return';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public static function fromApi(string $value): self
    {
        $normalized = trim($value);
        $type = self::tryFrom($normalized);
        if ($type === null) {
            throw new InvalidArgumentException('Неизвестный тип движения товара: ' . $value);
        }

        return $type;
    }

    public function sign(): int
    {
        return match ($this) {
            self::OUT,
            self::DEMAND,
            self::LOSS,
            self::PURCHASE_RETURN,
            self::MOVE => -1,
            default => 1,
        };
    }

    public function requiresPositiveQuantity(): bool
    {
        return !$this->allowsNegativeQuantity();
    }

    public function allowsNegativeQuantity(): bool
    {
        return $this === self::ADJUSTMENT || $this === self::INVENTORY;
    }

    public function isSigned(): bool
    {
        return $this->allowsNegativeQuantity();
    }

    public function isDecreasing(): bool
    {
        return in_array($this, [self::OUT, self::DEMAND, self::LOSS, self::PURCHASE_RETURN, self::MOVE], true);
    }

    public function isIncoming(): bool
    {
        return in_array($this, [self::IN, self::SUPPLY, self::ENTER, self::SALES_RETURN], true);
    }

    public function affectsDestination(): bool
    {
        return $this === self::MOVE;
    }
}
