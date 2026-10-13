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

namespace App\Shared\Domain\Money;

use InvalidArgumentException;

/**
 * Единая политика округления денежных значений.
 *
 * Все суммы в проекте — целые копейки; float-деление здесь недопустимо
 * (погрешность IEEE-754 на больших базах). Формула перенесена дословно из
 * `VatService::halfUp` — она используется во всех модулях (НДС, ФОТ, налоги,
 * оценка склада, отчёты, курсы), чтобы округления не разъезжались на копейку.
 */
final class Rounding
{
    /** Минорных единиц в одной major-единице (копейки в рубле). */
    public const MINOR_UNITS = 100;

    /**
     * Деление с полуокруглением вверх по модулю (half-up, не banker's);
     * знак результата сохраняется.
     *
     * @param int $value делимое (обычно копейки)
     * @param int $divisor делитель (> 0); <= 0 → 0 (защита от деления на ноль)
     */
    public static function halfUp(int $value, int $divisor): int
    {
        if ($divisor <= 0) {
            return 0;
        }

        $sign = $value < 0 ? -1 : 1;

        return $sign * intdiv(abs($value) * 2 + $divisor, $divisor * 2);
    }

    /**
     * Процент от суммы, half-up; знак суммы сохраняется.
     */
    public static function percentOf(int $amount, int $percent): int
    {
        return self::halfUp($amount * $percent, self::MINOR_UNITS);
    }

    /**
     * Проверка, что процент лежит в допустимом диапазоне 0..100.
     *
     * @throws InvalidArgumentException вне диапазона
     */
    public static function assertPercent(int $percent): void
    {
        if ($percent < 0 || $percent > 100) {
            throw new InvalidArgumentException(
                sprintf('Percent must be between 0 and 100, %d given.', $percent),
            );
        }
    }
}
