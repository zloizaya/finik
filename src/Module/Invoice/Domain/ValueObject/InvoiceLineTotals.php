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

namespace App\Module\Invoice\Domain\ValueObject;

/**
 * Расчёт строки счёта после скидки строки и распределённой скидки счёта.
 * Все суммы — целые копейки, НДС включён в amount.
 */
final readonly class InvoiceLineTotals
{
    public function __construct(
        /** Позиция строки во входном списке (стабильный порядок). */
        public int $index,
        /** База строки: quantity × price. */
        public int $base,
        /** Скидка строки (процент от базы). */
        public int $discountAmount,
        /** Сумма строки после скидки строки. */
        public int $netAmount,
        /** Доля скидки счёта, распределённая на строку. */
        public int $allocatedInvoiceDiscount,
        /** Итоговая сумма строки после обеих скидок. */
        public int $amount,
        /** НДС, включённый в итоговую сумму строки. */
        public int $vatAmount,
    ) {
    }
}
