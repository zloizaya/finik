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
 * Агрегат операций заданного типа, по категории/валюте/дню за период.
 * Строка SQL-агрегации: `SUM(amount)` + `COUNT(*) GROUP BY type/category/currency/DATE(date)`.
 */
final readonly class TransactionPeriodTotals
{
    public function __construct(
        public string $type,
        public ?int $categoryId,
        public ?string $categoryName,
        public string $currency,
        /** Y-m-d */
        public string $date,
        public int $total,
        public int $count,
        public ?int $articleId = null,
        public ?string $articleName = null,
    ) {
    }
}
