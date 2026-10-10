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

namespace App\Module\Transaction\Domain\ValueObject;

/**
 * Поступления и расходы одного дня в валюте кошелька (SQL-агрегат для
 * прогноза): inflow = income + входящие переводы, outflow = expense +
 * исходящие переводы; обе суммы положительные, копейки. Строки группируются
 * по (дата, валюта) — в суммарном прогнозе участвуют кошельки в разных
 * валютах, каждая группа конвертируется отдельно.
 */
final readonly class TransactionInOutTotals
{
    public function __construct(
        /** Y-m-d */
        public string $date,
        public int $inflow,
        public int $outflow,
        /** Валюта кошелька (ISO 4217, uppercase) */
        public string $currency,
    ) {
    }
}
