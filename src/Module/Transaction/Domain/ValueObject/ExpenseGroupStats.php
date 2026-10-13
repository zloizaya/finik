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
 * Статистика расходов группы (категории/контрагента) за окно baseline:
 * среднее и стандартное отклонение (sample stddev), число наблюдений.
 *
 * `mean`/`stddev` — целые копейки: округление выполняется в SQL
 * (`ROUND(...)::bigint`, half-away-from-zero), сравнение с порогом k·σ
 * в детекторе аномалий идёт целочисленно (правило «float в денежной
 * арифметике запрещён»).
 */
final readonly class ExpenseGroupStats
{
    public function __construct(
        public int $groupId,
        public string $currency,
        public int $mean,
        public int $stddev,
        public int $sampleSize,
    ) {
    }
}
