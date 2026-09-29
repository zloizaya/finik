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

namespace App\Module\Vat\Domain\Service;

use App\Module\Vat\Domain\ValueObject\VatBreakdown;

interface VatServiceInterface
{
    /**
     * Разбивка суммы на net/vat/gross.
     *
     * При $included = true $amount — итоговая сумма с НДС, при $included = false —
     * сумма без НДС. Округление до целой минорной единицы — полуокругление вверх.
     */
    public function extractVat(int $amount, int $rate, bool $included): VatBreakdown;

    /** Сумма НДС, начисленная сверх суммы без НДС. */
    public function calculateVat(int $net, int $rate): int;
}
