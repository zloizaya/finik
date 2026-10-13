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

use App\Module\Report\Domain\ValueObject\AnomalyReport;
use DateTimeImmutable;

/**
 * Детектор аномалий расходов (TZ N5.3): среднее/σ по категориям и
 * контрагентам за 90 дней до окна, аномалия — |amount − mean| > k·σ
 * или всплеск частоты операций. Ответ объясняет каждую аномалию
 * (mean, stddev, deviation, sampleSize, reason).
 */
interface AnomalyDetectionServiceInterface
{
    /** Множитель порога k·σ по умолчанию. */
    public const DEFAULT_K = 3;

    /** Дней baseline — окно статистики до исследуемого периода. */
    public const BASELINE_DAYS = 90;

    /** Окно по умолчанию — последние 30 дней. */
    public const DEFAULT_PERIOD_DAYS = 30;

    /** Максимальная длина проверяемого окна. */
    public const MAX_PERIOD_DAYS = 365;

    /**
     * Проверяет расходы `[from, to]` на аномалии относительно baseline
     * `[from − 90 дней, from − 1 день]`.
     *
     * @param int         $k                 Множитель порога (1..10), по умолчанию 3
     * @param int|null    $categoryId        Фильтр населения выборки по категории
     * @param int|null    $counterpartyId    Фильтр населения выборки по контрагенту
     * @param list<int>|null $legalEntityFilter Допустимые юрлица (null — все)
     *
     * @throws \InvalidArgumentException Невалидный период (from > to или > 365 дней)
     */
    public function detect(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $k = 3,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): AnomalyReport;
}
