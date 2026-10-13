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

namespace App\Module\Report\Application\Service;

use App\Module\Report\Domain\Service\AnomalyDetectionServiceInterface;
use App\Module\Report\Domain\ValueObject\AnomalyItem;
use App\Module\Report\Domain\ValueObject\FrequencyAnomaly;
use App\Module\Transaction\Domain\ValueObject\ExpenseCandidateRow;
use App\Module\Transaction\Domain\ValueObject\ExpenseDailyCount;
use App\Module\Transaction\Domain\ValueObject\ExpenseGroupStats;

/**
 * Объяснимая статистика вместо чёрного ящика (TZ N5.3).
 *
 * Аномальная сумма: `|amount − mean| > k·σ` по группе (категория или
 * контрагент) в той же валюте; всплеск частоты: `count > mean_count +
 * k·σ_count` по дневным счётчикам baseline. Обе проверки — чистая
 * арифметика на готовых SQL-агрегатах, без обращения к БД.
 *
 * Одна операция даёт максимум один item: сначала категория, и только если
 * она не сработала — контрагент (дублирование одного и того же выстрела в
 * двух разрезах лишь шумит).
 */
final class AnomalyDetector
{
    /** Множитель порога по умолчанию (k·σ). */
    public const DEFAULT_K = AnomalyDetectionServiceInterface::DEFAULT_K;

    /** Минимум наблюдений baseline, чтобы доверяться σ. */
    public const MIN_SAMPLE_SIZE = 5;

    /** Минимум операций в день, чтобы говорить о всплеске частоты. */
    public const MIN_BURST_COUNT = 2;

    public const REASON_AMOUNT = 'amount_deviation';

    public const REASON_FREQUENCY = 'frequency_burst';

    public const SCOPE_CATEGORY = 'category';

    public const SCOPE_COUNTERPARTY = 'counterparty';

    /**
     * Аномальные суммы: |amount − mean| > k·σ (целочисленно, копейки).
     *
     * σ = 0 (baseline из одинаковых сумм) → порог 0 → любое отличие от
     * среднего считается аномалией; `deviation` при этом `null` (σ-единица
     * не определена). Группы с sampleSize < MIN_SAMPLE_SIZE пропускаются —
     * по пяти наблюдениям σ недостоверен.
     *
     * @param list<ExpenseCandidateRow> $candidates
     * @param list<ExpenseGroupStats>   $categoryStats
     * @param list<ExpenseGroupStats>   $counterpartyStats
     *
     * @return list<AnomalyItem>
     */
    public function detectAmounts(
        array $candidates,
        array $categoryStats,
        array $counterpartyStats,
        int $k,
    ): array {
        $categoryIndex = [];
        foreach ($categoryStats as $stat) {
            $categoryIndex[$stat->groupId . ':' . $stat->currency] = $stat;
        }

        $counterpartyIndex = [];
        foreach ($counterpartyStats as $stat) {
            $counterpartyIndex[$stat->groupId . ':' . $stat->currency] = $stat;
        }

        $items = [];

        foreach ($candidates as $row) {
            $item = null;

            if ($row->categoryId !== null) {
                $item = $this->amountItem(
                    $row,
                    $categoryIndex[$row->categoryId . ':' . $row->currency] ?? null,
                    self::SCOPE_CATEGORY,
                    $k,
                );
            }

            if ($item === null && $row->counterpartyId !== null) {
                $item = $this->amountItem(
                    $row,
                    $counterpartyIndex[$row->counterpartyId . ':' . $row->currency] ?? null,
                    self::SCOPE_COUNTERPARTY,
                    $k,
                );
            }

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Всплески частоты одного разреза: count > mean_count + k·σ_count.
     *
     * `baseline` — разреженные дни окна baseline (пустые дни = 0, их число
     * добивается до `baselineDays`); `analyzed` — дни проверяемого окна.
     *
     * @param list<ExpenseDailyCount> $baseline
     * @param list<ExpenseDailyCount> $analyzed
     *
     * @return list<FrequencyAnomaly>
     */
    public function detectFrequencyScope(
        array $baseline,
        array $analyzed,
        int $k,
        int $baselineDays,
        string $scope,
    ): array {
        /** @var array<int, list<int>> $baselineCounts */
        $baselineCounts = [];
        /** @var array<int, string|null> $names */
        $names = [];

        foreach ($baseline as $row) {
            $baselineCounts[$row->groupId][] = $row->count;
            $names[$row->groupId] ??= $row->groupName;
        }

        /** @var array<int, array{mean: float, stddev: float}> $stats */
        $stats = [];
        foreach ($baselineCounts as $groupId => $values) {
            $stats[$groupId] = $this->dailyStats($values, $baselineDays);
        }

        $items = [];

        foreach ($analyzed as $row) {
            if ($row->count < self::MIN_BURST_COUNT) {
                continue;
            }

            $stat = $stats[$row->groupId] ?? ['mean' => 0.0, 'stddev' => 0.0];
            if ($row->count <= $stat['mean'] + $k * $stat['stddev']) {
                continue;
            }

            $items[] = new FrequencyAnomaly(
                $row->date,
                $scope,
                $row->groupId,
                $row->groupName ?? $names[$row->groupId] ?? null,
                $row->count,
                round($stat['mean'], 2),
                round($stat['stddev'], 2),
                $baselineDays,
                self::REASON_FREQUENCY,
            );
        }

        return $items;
    }

    private function amountItem(
        ExpenseCandidateRow $row,
        ?ExpenseGroupStats $stat,
        string $scope,
        int $k,
    ): ?AnomalyItem {
        if ($stat === null || $stat->sampleSize < self::MIN_SAMPLE_SIZE) {
            return null;
        }

        $deviation = $row->amount - $stat->mean;
        if (abs($deviation) <= $k * $stat->stddev) {
            return null;
        }

        return new AnomalyItem(
            $row->id,
            $row->date,
            $scope,
            $row->categoryId,
            $row->categoryName,
            $row->counterpartyId,
            $row->counterpartyName,
            $row->amount,
            $row->currency,
            $stat->mean,
            $stat->stddev,
            $stat->stddev > 0 ? round($deviation / $stat->stddev, 2) : null,
            $stat->sampleSize,
            self::REASON_AMOUNT,
            $row->description,
        );
    }

    /**
     * Среднее и σ дневных счётчиков по окну baseline: незаполненные дни
     * считаются нулевыми (mean = сумма / baselineDays), σ — sample
     * (деление на n − 1), как STDDEV_SAMP в суммах.
     *
     * @param list<int> $values Дни baseline, где были операции
     *
     * @return array{mean: float, stddev: float}
     */
    private function dailyStats(array $values, int $days): array
    {
        if ($days < 1) {
            return ['mean' => 0.0, 'stddev' => 0.0];
        }

        $mean = array_sum($values) / $days;

        $sumSquares = 0.0;
        foreach ($values as $value) {
            $delta = $value - $mean;
            $sumSquares += $delta * $delta;
        }
        $missing = $days - count($values);
        $sumSquares += $missing * $mean * $mean;

        $variance = $days > 1 ? $sumSquares / ($days - 1) : 0.0;

        return ['mean' => $mean, 'stddev' => $variance > 0.0 ? sqrt($variance) : 0.0];
    }
}
