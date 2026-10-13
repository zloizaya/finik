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

use App\Module\Report\Domain\Enum\ForecastRiskLevel;
use App\Module\Report\Domain\ValueObject\ForecastCulprit;
use App\Module\Report\Domain\ValueObject\ForecastDay;
use App\Module\Report\Domain\ValueObject\ForecastEvent;
use App\Module\Report\Domain\ValueObject\ForecastResult;
use DateTimeImmutable;

use InvalidArgumentException;

/**
 * Чистая арифметика прогноза кассовых разрывов (без запросов к БД).
 *
 * День прогноза = фактическое движение первого дня (если он уже наступил)
 * либо среднее по своему дню недели за 90-дневное окно + плановые события
 * этого дня. Остаток перекатывается на следующий день.
 */
final class CashFlowForecastCalculator
{
    /** Запас меньше N средних дневных расходов — уровень warning. */
    public const WARNING_DAYS = 7;

    /**
     * @param int                        $openingBalance   Остаток на конец дня перед from
     * @param int                        $dayInflow        Фактические поступления дня from
     * @param int                        $dayOutflow       Фактические расходы дня from
     * @param array{inflow: array<int, int>, outflow: array<int, int>} $weekdayAverages
     *        Средние движения по дням недели (1..7, ISO), копейки
     * @param int                        $avgDailyOutflow  Средний дневной расход за 90 дней
     * @param list<ForecastEvent>        $events           События окна [from; from + days - 1]
     * @param list<array{code: string, currency: string, baseCurrency: string, date: string, amount: int, itemsCount: int, truncated: bool}> $warnings
     *        Пропуски конвертации (нет курса) — прокидываются в ForecastResult
     */
    public function calculate(
        DateTimeImmutable $from,
        int $days,
        ?int $walletId,
        int $openingBalance,
        int $dayInflow,
        int $dayOutflow,
        array $weekdayAverages,
        int $avgDailyOutflow,
        array $events,
        string $baseCurrency = 'RUB',
        array $warnings = [],
    ): ForecastResult {
        if ($days < 1) {
            throw new InvalidArgumentException('Forecast horizon must be at least 1 day.');
        }

        $from = $from->setTime(0, 0, 0);

        /** @var array<string, list<ForecastEvent>> $eventsByDate */
        $eventsByDate = [];
        foreach ($events as $event) {
            $eventsByDate[$event->date->format('Y-m-d')][] = $event;
        }

        $threshold = $avgDailyOutflow * self::WARNING_DAYS;
        $balance = $openingBalance;
        $minBalance = 0;
        $firstNegativeDate = null;
        /** @var list<ForecastDay> $daysList */
        $daysList = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $from->modify('+' . $i . ' days');
            $dateString = $date->format('Y-m-d');
            $dayEvents = $eventsByDate[$dateString] ?? [];

            $plannedInflow = 0;
            $plannedOutflow = 0;
            foreach ($dayEvents as $event) {
                if ($event->direction === 'in') {
                    $plannedInflow += $event->amount;
                } else {
                    $plannedOutflow += $event->amount;
                }
            }

            if ($i === 0) {
                $inflow = $dayInflow + $plannedInflow;
                $outflow = $dayOutflow + $plannedOutflow;
            } else {
                $dow = (int) $date->format('N');
                $inflow = ($weekdayAverages['inflow'][$dow] ?? 0) + $plannedInflow;
                $outflow = ($weekdayAverages['outflow'][$dow] ?? 0) + $plannedOutflow;
            }

            $opening = $balance;
            $closing = $opening + $inflow - $outflow;

            $riskLevel = match (true) {
                $closing < 0 => ForecastRiskLevel::CRITICAL,
                $closing < $threshold => ForecastRiskLevel::WARNING,
                default => ForecastRiskLevel::OK,
            };

            if ($riskLevel === ForecastRiskLevel::CRITICAL && $firstNegativeDate === null) {
                $firstNegativeDate = $dateString;
            }

            if ($i === 0 || $closing < $minBalance) {
                $minBalance = $closing;
            }

            $daysList[] = new ForecastDay(
                $dateString,
                $opening,
                $inflow,
                $outflow,
                $closing,
                $riskLevel,
            );

            $balance = $closing;
        }

        $culprits = [];
        if ($firstNegativeDate !== null) {
            foreach ($eventsByDate[$firstNegativeDate] ?? [] as $event) {
                $culprits[] = new ForecastCulprit(
                    $event->date->format('Y-m-d'),
                    $event->source,
                    $event->entityType,
                    $event->entityId,
                    $event->signedAmount(),
                );
            }
        }

        $lastDate = $from->modify('+' . ($days - 1) . ' days');

        return new ForecastResult(
            $from->format('Y-m-d'),
            $lastDate->format('Y-m-d'),
            $walletId,
            $days,
            $daysList,
            $firstNegativeDate,
            $minBalance,
            $culprits,
            $baseCurrency,
            $warnings,
        );
    }
}
