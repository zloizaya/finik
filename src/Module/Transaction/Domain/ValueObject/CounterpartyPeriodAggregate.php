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
 * Строка SQL-агрегата доходов/расходов по контрагенту за период
 * (`TransactionRepositoryInterface::aggregateByCounterpartyPeriod`).
 *
 * Группировка «контрагент × день × тип × валюта»: дневная гранулярность
 * нужна для пересчёта суммы в базовую валюту по курсу на дату операции
 * (как в остальных отчётах), а также для бакетизации в когорты по месяцам.
 *
 * Суммы — без конвертации, в копейках валюты кошелька; знак по конвенции
 * (income/expense — положительные), переводы в агрегат не попадают.
 */
final readonly class CounterpartyPeriodAggregate
{
    public function __construct(
        public int $counterpartyId,
        public string $counterpartyName,
        /** Дата операции, Y-m-d. */
        public string $date,
        /** Тип операции: income|expense. */
        public string $type,
        public string $currency,
        public int $amount,
        public int $count,
    ) {
    }
}
