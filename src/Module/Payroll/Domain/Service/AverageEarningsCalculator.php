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

namespace App\Module\Payroll\Domain\Service;

use App\Module\Payroll\Domain\ValueObject\AverageEarningsInput;
use App\Module\Payroll\Domain\ValueObject\AverageEarningsResult;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;
use InvalidArgumentException;

use function array_key_exists;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function max;
use function min;
use function sprintf;

/**
 * Средний заработок за N предшествующих календарных месяцев:
 * - отпускные: 29,3 дня за полный месяц (293 десятых) и пропорционально
 *   отработанным/оплаченным дням за неполный; исключаемые строки/выплаты/периоды
 *   берутся из политики;
 * - выходное пособие: средний дневной = заработок / рабочие дни окна (календарь
 *   передан сервисом как `workingDaysInWindow`).
 *
 * Ручные override: сумма базы (`manualEarningsKopecks`) и средний дневной
 * (`manualAverageDailyKopecks`, приоритет выше).
 */
final class AverageEarningsCalculator
{
    public function calculate(AverageEarningsInput $input): AverageEarningsResult
    {
        $windowStart = $input->windowStart->setTime(0, 0, 0);
        $windowEnd = $input->windowEnd->setTime(0, 0, 0);
        if ($windowStart > $windowEnd) {
            throw new InvalidArgumentException('Average earnings window start must not be after end.');
        }
        if ($input->months < 1) {
            throw new InvalidArgumentException('Average earnings months must be positive.');
        }

        $warnings = [];
        $excludedPaymentIds = $input->excludedPaymentIds;
        $excludedLineCodes = $input->excludedLineCodes;
        $excludedRanges = self::parseRanges($input->excludedPeriods);

        /** @var array<string, array<string, true>> $coveredByMonth */
        $coveredByMonth = [];
        /** @var array<string, array{year: int, month: int, daysInMonth: int, coveredDays: int, weightTenths: int}> $monthInfo */
        $monthInfo = [];
        $cursor = new DateTimeImmutable($windowStart->format('Y-m-01'));
        $windowLastMonth = new DateTimeImmutable($windowEnd->format('Y-m-01'));
        while ($cursor <= $windowLastMonth) {
            $key = $cursor->format('Y-m');
            $monthInfo[$key] = [
                'year' => (int) $cursor->format('Y'),
                'month' => (int) $cursor->format('n'),
                'daysInMonth' => (int) $cursor->format('t'),
                'coveredDays' => 0,
                'weightTenths' => 0,
            ];
            $cursor = $cursor->modify('+1 month');
        }

        $totalEarnings = 0;
        $paymentsDetail = [];
        $excludedPayments = [];

        foreach ($input->payments as $payment) {
            if ($payment->status === 'cancelled') {
                $excludedPayments[] = [
                    'paymentId' => $payment->id,
                    'reason' => 'cancelled',
                    'amountKopecks' => $payment->grossKopecks,
                ];
                continue;
            }
            if (in_array($payment->id, $excludedPaymentIds, true)) {
                $excludedPayments[] = [
                    'paymentId' => $payment->id,
                    'reason' => 'policy_excluded_payment',
                    'amountKopecks' => $payment->grossKopecks,
                ];
                $warnings[] = sprintf('payment_%d_excluded_by_policy', $payment->id);
                continue;
            }

            $rawStart = $payment->periodStart->setTime(0, 0, 0);
            $rawEnd = $payment->periodEnd->setTime(0, 0, 0);
            if ($rawStart > $rawEnd) {
                continue;
            }
            $overlapStart = max($rawStart, $windowStart);
            $overlapEnd = min($rawEnd, $windowEnd);
            if ($overlapStart > $overlapEnd) {
                continue;
            }

            $included = max(0, $payment->grossKopecks);
            $lineExcluded = 0;
            $lines = $payment->breakdown['lines'] ?? null;
            if (is_array($lines)) {
                foreach ($lines as $line) {
                    if (!is_array($line)) {
                        continue;
                    }
                    $code = $line['code'] ?? null;
                    $amount = $line['amount'] ?? null;
                    if (is_string($code) && is_int($amount) && in_array($code, $excludedLineCodes, true)) {
                        $lineExcluded += max(0, $amount);
                    }
                }
            }
            if ($lineExcluded > 0) {
                $included = max(0, $included - $lineExcluded);
                $warnings[] = sprintf('payment_%d_excluded_lines:%d_kopecks', $payment->id, $lineExcluded);
            }

            $totalPeriodDays = self::daysInclusive($rawStart, $rawEnd);
            $overlapDays = self::daysInclusive($overlapStart, $overlapEnd);
            if ($overlapDays < $totalPeriodDays) {
                $included = Rounding::halfUp($included * $overlapDays, $totalPeriodDays);
            }

            $coveredDates = [];
            $date = $overlapStart;
            while ($date <= $overlapEnd) {
                if (!self::inRanges($date, $excludedRanges)) {
                    $coveredDates[] = $date->format('Y-m-d');
                }
                $date = $date->modify('+1 day');
            }
            $keptDays = count($coveredDates);
            if ($keptDays < $overlapDays) {
                $included = $keptDays > 0
                    ? Rounding::halfUp($included * $keptDays, $overlapDays)
                    : 0;
                if ($keptDays === 0) {
                    $excludedPayments[] = [
                        'paymentId' => $payment->id,
                        'reason' => 'excluded_period',
                        'amountKopecks' => $payment->grossKopecks,
                    ];
                    continue;
                }
            }

            $totalEarnings += $included;
            foreach ($coveredDates as $dateKey) {
                $monthKey = substr($dateKey, 0, 7);
                if (!isset($coveredByMonth[$monthKey])) {
                    $coveredByMonth[$monthKey] = [];
                }
                $coveredByMonth[$monthKey][$dateKey] = true;
            }

            $paymentsDetail[] = [
                'paymentId' => $payment->id,
                'periodStart' => $rawStart->format('Y-m-d'),
                'periodEnd' => $rawEnd->format('Y-m-d'),
                'grossKopecks' => $payment->grossKopecks,
                'includedKopecks' => $included,
                'coveredDays' => $keptDays,
                'lineExcludedKopecks' => $lineExcluded,
            ];
        }

        $denominatorTenths = 0;
        $monthsDetail = [];
        if ($input->workingDaysInWindow !== null) {
            $denominatorDays = max(0, $input->workingDaysInWindow);
            $denominatorTenths = $denominatorDays * 10;
            foreach ($monthInfo as $key => $info) {
                $covered = isset($coveredByMonth[$key]) ? count($coveredByMonth[$key]) : 0;
                $monthsDetail[] = [
                    'month' => $key,
                    'daysInMonth' => $info['daysInMonth'],
                    'coveredDays' => $covered,
                    'weightTenths' => 0,
                ];
            }
        } else {
            foreach ($monthInfo as $key => $info) {
                $covered = isset($coveredByMonth[$key]) ? count($coveredByMonth[$key]) : 0;
                $weight = $covered > 0
                    ? Rounding::halfUp($input->daysPerMonthTenths * $covered, $info['daysInMonth'])
                    : 0;
                $denominatorTenths += $weight;
                $monthsDetail[] = [
                    'month' => $key,
                    'daysInMonth' => $info['daysInMonth'],
                    'coveredDays' => $covered,
                    'weightTenths' => $weight,
                ];
            }
            $denominatorDays = Rounding::halfUp($denominatorTenths, 10);
        }

        $earnings = $totalEarnings;
        if ($input->manualEarningsKopecks !== null) {
            $earnings = max(0, $input->manualEarningsKopecks);
            $warnings[] = 'manual_average_earnings_used';
            if ($denominatorTenths <= 0) {
                if ($input->workingDaysInWindow === null) {
                    $denominatorTenths = $input->months * $input->daysPerMonthTenths;
                    $denominatorDays = Rounding::halfUp($denominatorTenths, 10);
                } else {
                    $warnings[] = 'average_denominator_is_zero';
                }
            }
        }

        if ($earnings === 0 && $input->manualAverageDailyKopecks === null) {
            $warnings[] = 'average_earnings_zero';
        }

        if ($input->workingDaysInWindow !== null) {
            $averageDaily = $denominatorDays > 0
                ? Rounding::halfUp($earnings, $denominatorDays)
                : 0;
        } else {
            $averageDaily = $denominatorTenths > 0
                ? Rounding::halfUp($earnings * 10, $denominatorTenths)
                : 0;
        }

        if ($input->manualAverageDailyKopecks !== null) {
            $averageDaily = max(0, $input->manualAverageDailyKopecks);
            $warnings[] = 'manual_average_daily_used';
        }

        $breakdown = [
            'windowStart' => $windowStart->format('Y-m-d'),
            'windowEnd' => $windowEnd->format('Y-m-d'),
            'monthsCount' => $input->months,
            'daysPerMonthTenths' => $input->daysPerMonthTenths,
            'workingDaysInWindow' => $input->workingDaysInWindow,
            'earningsKopecks' => $earnings,
            'autoEarningsKopecks' => $totalEarnings,
            'denominatorDays' => $denominatorDays,
            'denominatorTenths' => $denominatorTenths,
            'averageDailyKopecks' => $averageDaily,
            'manualEarningsKopecks' => $input->manualEarningsKopecks,
            'manualAverageDailyKopecks' => $input->manualAverageDailyKopecks,
            'excludedLineCodes' => $excludedLineCodes,
            'excludedPaymentIds' => $excludedPaymentIds,
            'excludedPeriods' => $input->excludedPeriods,
            'payments' => $paymentsDetail,
            'excludedPayments' => $excludedPayments,
            'months' => $monthsDetail,
            'warnings' => $warnings,
        ];

        return new AverageEarningsResult(
            $earnings,
            $averageDaily,
            $denominatorTenths,
            $denominatorDays,
            $monthsDetail,
            $excludedPayments,
            $warnings,
            $breakdown,
        );
    }

    private static function daysInclusive(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        if ($from > $to) {
            return 0;
        }

        return (int) $from->diff($to)->days + 1;
    }

    /**
     * @param list<array{from: string, to: string}> $ranges
     * @return list<array{from: DateTimeImmutable, to: DateTimeImmutable}>
     */
    private static function parseRanges(array $ranges): array
    {
        $result = [];
        foreach ($ranges as $range) {
            $from = DateTimeImmutable::createFromFormat('!Y-m-d', $range['from']);
            $to = DateTimeImmutable::createFromFormat('!Y-m-d', $range['to']);
            if ($from === false || $to === false) {
                throw new InvalidArgumentException('Excluded period must contain valid Y-m-d dates.');
            }
            $result[] = ['from' => $from, 'to' => $to];
        }

        return $result;
    }

    /**
     * @param list<array{from: DateTimeImmutable, to: DateTimeImmutable}> $ranges
     */
    private static function inRanges(DateTimeImmutable $date, array $ranges): bool
    {
        foreach ($ranges as $range) {
            if ($date >= $range['from'] && $date <= $range['to']) {
                return true;
            }
        }

        return false;
    }
}
