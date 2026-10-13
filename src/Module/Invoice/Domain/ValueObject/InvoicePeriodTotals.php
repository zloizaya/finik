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
 * Агрегат выставленных счетов за период (метод начисления P&L):
 * сумма по kind/валюте/дате выставления.
 */
final readonly class InvoicePeriodTotals
{
    public function __construct(
        /** receivable|payable */
        public string $kind,
        public string $currency,
        /** Y-m-d — дата выставления счёта (issuedAt). */
        public string $date,
        public int $count,
        /** Сумма счётов в валюте счёта (копейки). */
        public int $total,
    ) {
    }
}
