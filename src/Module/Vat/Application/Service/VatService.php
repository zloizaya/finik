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

namespace App\Module\Vat\Application\Service;

use App\Module\Vat\Domain\Exception\VatInvalidRateException;
use App\Module\Vat\Domain\Service\VatServiceInterface;
use App\Module\Vat\Domain\ValueObject\VatBreakdown;

use function abs;
use function intdiv;

final readonly class VatService implements VatServiceInterface
{
    /** Минорных единиц в одной major-единице валюты (копейки в рубле). */
    private const MINOR_UNITS = 100;

    private const MAX_RATE = 100;

    public function extractVat(int $amount, int $rate, bool $included): VatBreakdown
    {
        $this->assertRate($rate);

        if ($rate === 0) {
            return new VatBreakdown($amount, 0, $amount);
        }

        if ($included) {
            $net = (int) round($amount * 100.0 / (100.0 + $rate));
            $vat = $amount - $net;

            return new VatBreakdown($net, $vat, $amount);
        }

        $vat = $this->calculateVat($amount, $rate);

        return new VatBreakdown($amount, $vat, $amount + $vat);
    }

    public function calculateVat(int $net, int $rate): int
    {
        $this->assertRate($rate);

        return $this->halfUp($net * $rate, self::MINOR_UNITS);
    }

    private function assertRate(int $rate): void
    {
        if ($rate < 0 || $rate > self::MAX_RATE) {
            throw VatInvalidRateException::forRate($rate);
        }
    }

    /**
     * Деление с полуокруглением вверх по модулю (знак результата сохраняется).
     */
    private function halfUp(int $value, int $divisor): int
    {
        if ($divisor <= 0) {
            return 0;
        }

        $sign = $value < 0 ? -1 : 1;

        return $sign * intdiv(abs($value) * 2 + $divisor, $divisor * 2);
    }
}
