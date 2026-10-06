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
 * Агрегат остатка к оплате по неоплаченным счетам контрагента в одной валюте,
 * разрез по бакетам просрочки на дату отчёта.
 */
final readonly class CounterpartyOutstandingAggregate
{
    public function __construct(
        public int $counterpartyId,
        public string $currency,
        public int $count,
        public int $total,
        public int $overdue,
        public int $d0_30,
        public int $d31_60,
        public int $d61_90,
        public int $d90plus,
    ) {
    }
}
