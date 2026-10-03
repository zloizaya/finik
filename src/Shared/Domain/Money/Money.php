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

final readonly class Money
{
    public function __construct(private int $kopecks) {}

    public static function fromKopecks(int $kopecks): self
    {
        return new self($kopecks);
    }

    public function toKopecks(): int
    {
        return $this->kopecks;
    }

    public function isPositive(): bool
    {
        return $this->kopecks > 0;
    }

    public function negate(): self
    {
        return new self(-1 * $this->kopecks);
    }

    public static function fromRubles(float|int $rubles): self
    {
        $kopecks = (int) round(((float) $rubles) * 100);
        return new self($kopecks);
    }

    public function add(self $other): self
    {
        return new self($this->kopecks + $other->kopecks);
    }

    public function subtract(self $other): self
    {
        return new self($this->kopecks - $other->kopecks);
    }

    public function toRublesString(): string
    {
        $sign = $this->kopecks < 0 ? '-' : '';
        $abs = abs($this->kopecks);
        $rub = intdiv($abs, 100);
        $kop = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
        return $sign . $rub . '.' . $kop;
    }


    public function getAmount(): int
    {
        return $this->kopecks;
    }

}
