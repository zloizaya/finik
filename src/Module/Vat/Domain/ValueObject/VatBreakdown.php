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

namespace App\Module\Vat\Domain\ValueObject;

/**
 * Разбивка суммы на три части: без НДС, НДС и итог.
 * Все значения — в минорных единицах валюты (копейки).
 */
final readonly class VatBreakdown
{
    public function __construct(
        public readonly int $net,
        public readonly int $vat,
        public readonly int $gross,
    ) {}

    /** Сумма без НДС. */
    public function getNet(): int
    {
        return $this->net;
    }

    /** Сумма НДС. */
    public function getVat(): int
    {
        return $this->vat;
    }

    /** Итоговая сумма с НДС. */
    public function getGross(): int
    {
        return $this->gross;
    }
}
