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

namespace App\Module\Report\Domain\Service;

use App\Module\Report\Domain\ValueObject\CustomerCohortReport;
use App\Module\Report\Domain\ValueObject\CustomerProfitabilityReport;
use DateTimeImmutable;

/**
 * Отчёты по клиентам (этап P1): рентабельность контрагентов и когорты
 * (Retention/LTV).
 *
 * Методология — `direct_costs_only`: доход = Σ income-операций контрагента,
 * прямые расходы = Σ expense-операций (косвенные не распределяются),
 * переводы между кошельками не участвуют.
 */
interface CustomerAnalyticsServiceInterface
{
    /** Методология отчёта (закреплена в ответе). */
    public const METHODOLOGY = 'direct_costs_only';

    /** Код строки-предупреждения: сумма не пересчитана — нет курса. */
    public const WARNING_NO_RATE = 'currency_rate_unavailable';

    /** Окно когорт по умолчанию — 12 месяцев. */
    public const DEFAULT_MONTHS = 12;

    /** Максимальное окно когорт. */
    public const MAX_MONTHS = 36;

    /**
     * Рентабельность клиентов за период [from, to].
     *
     * @param string|null          $baseCurrency     Базовая валюта (null — настройка `currency.default`)
     * @param int|null             $projectId        Ограничение проектом
     * @param list<int>|null       $legalEntityFilter Допустимые юрлица (null — все)
     * @param int|null             $counterpartyId   Ограничение одним контрагентом
     * @param string               $sort             margin|income|ltv (ltv → margin)
     *
     * @throws \InvalidArgumentException Невалидный период (from > to)
     */
    public function profitability(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $counterpartyId = null,
        string $sort = 'margin',
    ): CustomerProfitabilityReport;

    /**
     * Когортный анализ (Retention/LTV) за окно из $monthsBack месяцев
     * до текущего включительно. Когорта — контрагенты, впервые оплатившие
     * в этот месяц (по первой income-операции за всё время).
     *
     * @param int            $monthsBack         Окно в месяцах (1..MAX_MONTHS)
     * @param string|null    $baseCurrency       Базовая валюта (null — настройка)
     * @param list<int>|null $legalEntityFilter  Допустимые юрлица (null — все)
     */
    public function cohorts(
        int $monthsBack = self::DEFAULT_MONTHS,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
    ): CustomerCohortReport;
}
