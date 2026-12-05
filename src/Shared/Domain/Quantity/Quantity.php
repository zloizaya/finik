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

namespace App\Shared\Domain\Quantity;

use App\Shared\Domain\Money\Rounding;
use InvalidArgumentException;

use function explode;
use function intdiv;
use function ltrim;
use function preg_match;
use function rtrim;
use function str_contains;
use function str_pad;
use function str_replace;
use function trim;

/**
 * Количество с точностью до 4 знаков. Внутри — масштабированное целое
 * (×10 000), чтобы не использовать float при расчёте суммы строки.
 */
final readonly class Quantity
{
    private const SCALE = 10000;

    private function __construct(
        private string $value,
        private int $scaled,
    ) {
    }

    public static function fromString(string $value): self
    {
        $value = trim(str_replace(',', '.', $value));
        if (preg_match('/^\d{1,11}(?:\.\d{1,4})?$/', $value) !== 1) {
            throw new InvalidArgumentException('Quantity must be a positive decimal with up to 4 digits.');
        }

        $parts = str_contains($value, '.') ? explode('.', $value, 2) : [$value];
        $integer = $parts[0];
        $fraction = rtrim($parts[1] ?? '', '0');
        $scaled = (int) $integer * self::SCALE;
        if ($fraction !== '') {
            $scaled += (int) str_pad($fraction, 4, '0');
        }

        if ($scaled <= 0) {
            throw new InvalidArgumentException('Quantity must be positive.');
        }

        $canonical = ltrim($integer, '0');
        $canonical = $canonical === '' ? '0' : $canonical;
        if ($fraction !== '') {
            $canonical .= '.' . $fraction;
        }

        return new self($canonical, $scaled);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function toScaled(): int
    {
        return $this->scaled;
    }

    /**
     * Стоимость строки в копейках: quantity × price, half-up.
     */
    public function multiplyKopecks(int $unitPrice): int
    {
        if ($unitPrice < 0) {
            throw new InvalidArgumentException('Price must not be negative.');
        }
        if ($unitPrice === 0) {
            return 0;
        }
        if ($this->scaled > intdiv(PHP_INT_MAX, $unitPrice)) {
            throw new InvalidArgumentException('Quantity × price is too large.');
        }

        return Rounding::halfUp($this->scaled * $unitPrice, self::SCALE);
    }
}
