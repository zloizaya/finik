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
 * Агрегат НДС по операциям со ставкой, сгруппированный по
 * типу/валюте/дню/ставке/контрагенту (разрезы нужны книге в кассовом методе).
 */
final readonly class TransactionVatTotals
{
    public function __construct(
        public string $type,
        public string $currency,
        /** Y-m-d */
        public string $date,
        public int $count,
        public int $net,
        public int $vat,
        public int $gross,
        /** Ставка НДС операции (0..100); в SQL фильтруется IS NOT NULL. */
        public int $vatRate,
        /** Контрагент операции (null — операция без контрагента). */
        public ?int $counterpartyId,
    ) {
    }
}
