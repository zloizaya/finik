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
 * Строка SQL-агрегата оборота по контрагенту за период
 * (`TransactionRepositoryInterface::aggregateTurnoverByCounterparty`).
 *
 * Суммы — без конвертации, в валюте кошелька операции: агрегат сгруппирован
 * по «контрагент × валюта», пересчёт в базовую валюту делает потребитель.
 */
final readonly class CounterpartyTurnoverRow
{
    public function __construct(
        public int $counterpartyId,
        public string $counterpartyName,
        public string $currency,
        public int $inflow,
        public int $outflow,
    ) {
    }

    public function turnover(): int
    {
        return $this->inflow + $this->outflow;
    }
}
