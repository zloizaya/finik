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

namespace App\Tests\Unit\Report;

use App\Module\Report\Application\Service\AnomalyDetector;
use App\Module\Transaction\Domain\ValueObject\ExpenseCandidateRow;
use App\Module\Transaction\Domain\ValueObject\ExpenseDailyCount;
use App\Module\Transaction\Domain\ValueObject\ExpenseGroupStats;
use Codeception\Test\Unit;

/**
 * Чистая арифметика детектора аномалий: k·σ по суммам и всплески частоты.
 * Вся математика здесь — на VO, без БД.
 */
final class AnomalyDetectorTest extends Unit
{
    private AnomalyDetector $detector;

    protected function _setUp(): void
    {
        $this->detector = new AnomalyDetector();
    }

    public function testFlagsAmountBeyondThreshold(): void
    {
        // σ = 707 (ROUND(STDDEV_SAMP)), k = 3 → порог 2121;
        // 15000 − 10000 = 5000 > 2121 → аномалия, deviation = 5000/707.
        $items = $this->detector->detectAmounts(
            [$this->candidate(1, 15000, 7)],
            [$this->stats(7, 10000, 707, 6)],
            [],
            3,
        );

        $this->assertCount(1, $items);
        $item = $items[0];
        $this->assertSame(AnomalyDetector::REASON_AMOUNT, $item->reason);
        $this->assertSame(AnomalyDetector::SCOPE_CATEGORY, $item->scope);
        $this->assertSame(10000, $item->mean);
        $this->assertSame(707, $item->stddev);
        $this->assertSame(7.07, $item->deviation);
        $this->assertSame(6, $item->sampleSize);
    }

    public function testKeepsAmountWithinThreshold(): void
    {
        $items = $this->detector->detectAmounts(
            [$this->candidate(1, 10500, 7)],
            [$this->stats(7, 10000, 707, 6)],
            [],
            3,
        );

        $this->assertSame([], $items);
    }

    public function testZeroSigmaFlagsAnyDifferenceWithoutDeviation(): void
    {
        // baseline из одинаковых сумм: σ = 0 → порог 0 → любое отличие
        // аномалия, σ-единица не определена (deviation = null).
        $items = $this->detector->detectAmounts(
            [$this->candidate(1, 12000, 7)],
            [$this->stats(7, 10000, 0, 6)],
            [],
            3,
        );

        $this->assertCount(1, $items);
        $this->assertNull($items[0]->deviation);

        $identical = $this->detector->detectAmounts(
            [$this->candidate(1, 10000, 7)],
            [$this->stats(7, 10000, 0, 6)],
            [],
            3,
        );
        $this->assertSame([], $identical);
    }

    public function testSkipsSmallSample(): void
    {
        // sampleSize < 5 → σ недостоверен, кандидат не проверяется.
        $items = $this->detector->detectAmounts(
            [$this->candidate(1, 999999, 7)],
            [$this->stats(7, 10000, 0, 4)],
            [],
            3,
        );

        $this->assertSame([], $items);
    }

    public function testCategoryWinsOverCounterparty(): void
    {
        // Сработала категория → контрагент не дублирует ту же аномалию
        // вторым item'ом.
        $candidate = new ExpenseCandidateRow(
            1,
            '2026-10-01',
            50000,
            7,
            'Аренда',
            42,
            'ООО Ромашка',
            null,
            'RUB',
        );

        $items = $this->detector->detectAmounts(
            [$candidate],
            [$this->stats(7, 10000, 1000, 10)],
            [$this->stats(42, 10000, 1000, 10)],
            3,
        );

        $this->assertCount(1, $items);
        $this->assertSame(AnomalyDetector::SCOPE_CATEGORY, $items[0]->scope);
    }

    public function testFallsBackToCounterpartyWhenCategoryIsQuiet(): void
    {
        // Категория в пределах порога → проверяется контрагент.
        $candidate = new ExpenseCandidateRow(
            1,
            '2026-10-01',
            50000,
            7,
            'Канцелярия',
            42,
            'ООО Ромашка',
            null,
            'RUB',
        );

        $items = $this->detector->detectAmounts(
            [$candidate],
            [$this->stats(7, 50000, 1000, 10)],
            [$this->stats(42, 10000, 1000, 10)],
            3,
        );

        $this->assertCount(1, $items);
        $this->assertSame(AnomalyDetector::SCOPE_COUNTERPARTY, $items[0]->scope);
        $this->assertSame(42, $items[0]->counterpartyId);
    }

    public function testMissesStatsForOtherCurrency(): void
    {
        // Статистика есть только по RUB, кандидат в USD → сравнение
        // невозможно, аномалия не объявляется.
        $items = $this->detector->detectAmounts(
            [$this->candidate(1, 999999, 7, currency: 'USD')],
            [$this->stats(7, 10000, 0, 10)],
            [],
            3,
        );

        $this->assertSame([], $items);
    }

    public function testFlagsFrequencyBurstAgainstZeroFilledBaseline(): void
    {
        // baseline: 3 дня с одной операцией из 90 (пустые дни = 0);
        // 3 операции в один день >> mean + 3σ.
        $baseline = [
            new ExpenseDailyCount('2026-07-01', 7, 'Аренда', 1),
            new ExpenseDailyCount('2026-07-15', 7, 'Аренда', 1),
            new ExpenseDailyCount('2026-08-01', 7, 'Аренда', 1),
        ];
        $analyzed = [new ExpenseDailyCount('2026-10-01', 7, 'Аренда', 3)];

        $items = $this->detector->detectFrequencyScope($baseline, $analyzed, 3, 90, AnomalyDetector::SCOPE_CATEGORY);

        $this->assertCount(1, $items);
        $item = $items[0];
        $this->assertSame(AnomalyDetector::REASON_FREQUENCY, $item->reason);
        $this->assertSame(3, $item->count);
        $this->assertSame(90, $item->sampleSize);
        $this->assertSame('Аренда', $item->groupName);
        $this->assertLessThan(1.0, $item->meanCount + 3 * $item->stddevCount);
    }

    public function testSingleOperationIsNeverABurst(): void
    {
        // Одна операция в день — норма даже при пустом baseline:
        // MIN_BURST_COUNT = 2.
        $items = $this->detector->detectFrequencyScope(
            [],
            [new ExpenseDailyCount('2026-10-01', 7, 'Аренда', 1)],
            3,
            90,
            AnomalyDetector::SCOPE_CATEGORY,
        );

        $this->assertSame([], $items);
    }

    public function testKeepsSteadyDailyFrequency(): void
    {
        // baseline: ровно 1 операция каждый день 90 дней → mean = 1, σ = 0;
        // 1 операция в анализируемый день (и < MIN_BURST_COUNT) не всплеск,
        // а 2 операции — всплеск.
        $baseline = [];
        for ($day = 1; $day <= 90; $day++) {
            $baseline[] = new ExpenseDailyCount(
                (new \DateTimeImmutable('2026-07-01'))->modify("+{$day} days")->format('Y-m-d'),
                7,
                'Аренда',
                1,
            );
        }

        $steady = $this->detector->detectFrequencyScope(
            $baseline,
            [new ExpenseDailyCount('2026-10-01', 7, 'Аренда', 1)],
            3,
            90,
            AnomalyDetector::SCOPE_CATEGORY,
        );
        $this->assertSame([], $steady);

        $burst = $this->detector->detectFrequencyScope(
            $baseline,
            [new ExpenseDailyCount('2026-10-01', 7, 'Аренда', 2)],
            3,
            90,
            AnomalyDetector::SCOPE_CATEGORY,
        );
        $this->assertCount(1, $burst);
        $this->assertSame(2, $burst[0]->count);
        $this->assertSame(1.0, $burst[0]->meanCount);
        $this->assertSame(0.0, $burst[0]->stddevCount);
    }

    private function stats(int $groupId, int $mean, int $stddev, int $sampleSize): ExpenseGroupStats
    {
        return new ExpenseGroupStats($groupId, 'RUB', $mean, $stddev, $sampleSize);
    }

    private function candidate(
        int $id,
        int $amount,
        int $categoryId,
        string $currency = 'RUB',
    ): ExpenseCandidateRow {
        return new ExpenseCandidateRow(
            $id,
            '2026-10-01',
            $amount,
            $categoryId,
            'Категория',
            null,
            null,
            null,
            $currency,
        );
    }
}
