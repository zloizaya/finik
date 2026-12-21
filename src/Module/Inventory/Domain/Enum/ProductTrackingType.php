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
use function strtoupper;
use function trim;

enum ProductTrackingType: string
{
    case NOT_TRACKED = 'NOT_TRACKED';
    case FOOD_SUPPLEMENT = 'FOOD_SUPPLEMENT';
    case MEDICAL_DEVICES = 'MEDICAL_DEVICES';
    case PET_FOOD = 'PET_FOOD';
    case AUTO_FLUIDS = 'AUTO_FLUIDS';
    case GROCERY = 'GROCERY';
    case CHEMISTRY = 'CHEMISTRY';

    public static function fromNullable(?string $value): ?self
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $normalized = strtoupper(trim($value));
        $case = self::tryFrom($normalized);
        if ($case === null) {
            throw new InvalidArgumentException('Недопустимый тип маркировки товара: ' . $value);
        }

        return $case;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::NOT_TRACKED => 'Не маркируется',
            self::FOOD_SUPPLEMENT => 'Пищевые добавки',
            self::MEDICAL_DEVICES => 'Медицинские изделия',
            self::PET_FOOD => 'Корма для животных',
            self::AUTO_FLUIDS => 'Автомобильные жидкости',
            self::GROCERY => 'Бакалея',
            self::CHEMISTRY => 'Химия',
        };
    }
}
