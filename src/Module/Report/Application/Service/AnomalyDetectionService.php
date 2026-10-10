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
use App\Module\Report\Domain\ValueObject\AnomalyReport;
use App\Module\Report\Domain\ValueObject\FrequencyAnomaly;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use DateTimeImmutable;
use InvalidArgumentException;

use function usort;

/**
 * Сбор данных детектора аномалий: статистика baseline и кандидаты —
 * SQL-агрегаты (этап K), решения — в {@see AnomalyDetector}.
 *
 * Суммы сравниваются в исходной валюте операции (группировка агрегатов по
 * (группа, валюта)) — смешивать валюты в одном σ бессмысленно, конвертация
 * и `warnings` тут не нужны. Частота — поведенческий признак, считается
 * без разбивки по валютам.
 */
final class AnomalyDetectionService implements AnomalyDetectionServiceInterface
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactions,
        private readonly AnomalyDetector $detector,
    ) {
    }

    public function detect(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $k = 3,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        ?array $legalEntityFilter = null,
    ): AnomalyReport {
        $from = $from->setTime(0, 0, 0);
        $to = $to->setTime(0, 0, 0);

        if ($from > $to) {
            throw new InvalidArgumentException('Anomaly period start must not be later than end.');
        }

        if ($from->diff($to)->days >= self::MAX_PERIOD_DAYS) {
            throw new InvalidArgumentException('Anomaly period must not exceed 365 days.');
        }

        $baselineTo = $from->modify('-1 day');
        $baselineFrom = $from->modify('-' . self::BASELINE_DAYS . ' days');

        $categoryStats = $this->transactions->aggregateExpenseStatsByCategory(
            $baselineFrom,
            $baselineTo,
            $categoryId,
            $counterpartyId,
            $legalEntityFilter,
        );
        $counterpartyStats = $this->transactions->aggregateExpenseStatsByCounterparty(
            $baselineFrom,
            $baselineTo,
            $categoryId,
            $counterpartyId,
            $legalEntityFilter,
        );
        $candidates = $this->transactions->findExpenseCandidates(
            $from,
            $to,
            $categoryId,
            $counterpartyId,
            $legalEntityFilter,
        );

        $items = $this->detector->detectAmounts($candidates, $categoryStats, $counterpartyStats, $k);

        $baselineCategory = $this->transactions->aggregateExpenseDailyCountsByCategory(
            $baselineFrom,
            $baselineTo,
            $categoryId,
            $counterpartyId,
            $legalEntityFilter,
        );
        $analyzedCategory = $this->transactions->aggregateExpenseDailyCountsByCategory(
            $from,
            $to,
            $categoryId,
            $counterpartyId,
            $legalEntityFilter,
        );
        $baselineCounterparty = $this->transactions->aggregateExpenseDailyCountsByCounterparty(
            $baselineFrom,
            $baselineTo,
            $categoryId,
            $counterpartyId,
            $legalEntityFilter,
        );
        $analyzedCounterparty = $this->transactions->aggregateExpenseDailyCountsByCounterparty(
            $from,
            $to,
            $categoryId,
            $counterpartyId,
            $legalEntityFilter,
        );

        $frequency = [
            ...$this->detector->detectFrequencyScope(
                $baselineCategory,
                $analyzedCategory,
                $k,
                self::BASELINE_DAYS,
                AnomalyDetector::SCOPE_CATEGORY,
            ),
            ...$this->detector->detectFrequencyScope(
                $baselineCounterparty,
                $analyzedCounterparty,
                $k,
                self::BASELINE_DAYS,
                AnomalyDetector::SCOPE_COUNTERPARTY,
            ),
        ];

        usort(
            $frequency,
            static fn (FrequencyAnomaly $a, FrequencyAnomaly $b): int =>
                [$a->date, $a->scope, $a->groupId] <=> [$b->date, $b->scope, $b->groupId],
        );

        return new AnomalyReport(
            $from->format('Y-m-d'),
            $to->format('Y-m-d'),
            $k,
            $baselineFrom->format('Y-m-d'),
            $baselineTo->format('Y-m-d'),
            $items,
            $frequency,
            count($candidates),
        );
    }
}
