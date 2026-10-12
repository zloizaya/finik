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

use App\Module\Report\Domain\Service\CustomerAnalyticsServiceInterface;
use App\Module\Report\Domain\ValueObject\CustomerCohort;
use App\Module\Report\Domain\ValueObject\CustomerCohortReport;
use App\Module\Report\Domain\ValueObject\CustomerProfitability;
use App\Module\Report\Domain\ValueObject\CustomerProfitabilityReport;
use App\Module\Report\Domain\ValueObject\ReportWarningCollector;
use App\Module\Transaction\Domain\ValueObject\CounterpartyPeriodAggregate;
use App\Shared\Domain\Money\Rounding;
use DateTimeImmutable;

/**
 * Чистые расчёты отчётов по клиентам: рентабельность и когорты.
 *
 * Никаких обращений к БД — только агрегаты `CounterpartyPeriodAggregate` и
 * колбэк резолюции курса (см. `CustomerAnalyticsService`), поэтому логику
 * можно юнит-тестирувать детерминированно, включая «нет курса».
 */
final class CustomerAnalyticsCalculator
{
    private const MINOR_UNITS = Rounding::MINOR_UNITS;

    /**
     * Рентабельность клиентов: по одной строке на контрагента.
     *
     * Сортировка: `margin` (по возрастанию маржи — сначала убыточные, по
     * умолчанию), `income` (по убыванию дохода); `ltv` в этом отчёте LTV не
     * считается — значение отображается как `margin` (решение этапа P1).
     *
     * @param list<CounterpartyPeriodAggregate> $rows
     * @param callable(string, DateTimeImmutable): ?array{rate: int, inverted: bool} $resolveRate
     *        resolveRate(валюта, дата) — null, если курса нет
     *
     * @return list<CustomerProfitability>
     */
    private function buildProfitability(
        string $baseCurrency,
        array $rows,
        callable $resolveRate,
        string $sort,
        ReportWarningCollector $warnings,
    ): array {
        /** @var array<int, array{name: string, income: int, expense: int, count: int, first: ?string, last: ?string, missing: bool}> $acc */
        $acc = [];

        foreach ($rows as $row) {
            $id = $row->counterpartyId;

            if (!isset($acc[$id])) {
                $acc[$id] = [
                    'name' => $row->counterpartyName,
                    'income' => 0,
                    'expense' => 0,
                    'count' => 0,
                    'first' => null,
                    'last' => null,
                    'missing' => false,
                ];
            }

            $date = new DateTimeImmutable($row->date);
            $converted = $this->convert($row->amount, $row->currency, $date, $baseCurrency, $resolveRate, $warnings);

            if ($row->type === 'income') {
                $acc[$id]['count']++;
                if ($acc[$id]['first'] === null || $row->date < $acc[$id]['first']) {
                    $acc[$id]['first'] = $row->date;
                }
                if ($acc[$id]['last'] === null || $row->date > $acc[$id]['last']) {
                    $acc[$id]['last'] = $row->date;
                }
                if ($converted === null) {
                    $acc[$id]['missing'] = true;
                } else {
                    $acc[$id]['income'] += $converted;
                }
            } elseif ($converted === null) {
                $acc[$id]['missing'] = true;
            } else {
                $acc[$id]['expense'] += $converted;
            }
        }

        $result = [];

        foreach ($acc as $id => $item) {
            $margin = $item['income'] - $item['expense'];
            $result[] = new CustomerProfitability(
                counterpartyId: $id,
                counterpartyName: $item['name'],
                income: $item['income'],
                directExpense: $item['expense'],
                margin: $margin,
                marginPercent: $item['income'] > 0 ? Rounding::halfUp($margin * 100, $item['income']) : null,
                invoiceCount: $item['count'],
                avgInvoiceAmount: $item['count'] > 0 ? Rounding::halfUp($item['income'], $item['count']) : 0,
                firstIncomeAt: $item['first'],
                lastIncomeAt: $item['last'],
                lifetimeDays: $this->lifetimeDays($item['first'], $item['last']),
                currency: $baseCurrency,
                warning: $item['missing'] ? 'currency_rate_unavailable' : null,
            );
        }

        usort(
            $result,
            $sort === 'income'
                ? static fn (CustomerProfitability $a, CustomerProfitability $b): int =>
                    $b->income <=> $a->income ?: $a->counterpartyId <=> $b->counterpartyId
                : static fn (CustomerProfitability $a, CustomerProfitability $b): int =>
                    $a->margin <=> $b->margin ?: $a->counterpartyId <=> $b->counterpartyId,
        );

        return $result;
    }

    /**
     * Рентабельность клиентов: итоги за период + строки по контрагентам.
     *
     * @param list<CounterpartyPeriodAggregate> $rows
     * @param callable(string, DateTimeImmutable): ?array{rate: int, inverted: bool} $resolveRate
     *        resolveRate(валюта, дата) — null, если курса нет
     */
    public function profitability(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        string $baseCurrency,
        array $rows,
        callable $resolveRate,
        string $sort = 'margin',
    ): CustomerProfitabilityReport {
        $warnings = new ReportWarningCollector();
        $byCounterparty = $this->buildProfitability($baseCurrency, $rows, $resolveRate, $sort, $warnings);

        $income = 0;
        $expense = 0;

        foreach ($byCounterparty as $row) {
            $income += $row->income;
            $expense += $row->directExpense;
        }

        $margin = $income - $expense;

        return new CustomerProfitabilityReport(
            from: $from->format('Y-m-d'),
            to: $to->format('Y-m-d'),
            baseCurrency: $baseCurrency,
            methodology: CustomerAnalyticsServiceInterface::METHODOLOGY,
            income: $income,
            expense: $expense,
            margin: $margin,
            marginPercent: $income > 0 ? Rounding::halfUp($margin * 100, $income) : null,
            customers: count($byCounterparty),
            byCounterparty: $byCounterparty,
            warnings: $warnings->toArray(),
        );
    }

    /**
     * Когортная матрица: строки на пары «когорта × месяц окна».
     *
     * Когорта — контрагенты, впервые оплатившие в месяц `cohortMonth` (по
     * первой income-операции за всё время). Окно — последние `$monthsBack`
     * месяцев до `$today` включительно; контрагенты с первой оплатой раньше
     * окна в когорты не попадают (их история в отчёт не входит). Расходы и
     * оплаты учитываются с месяца когорты (расходы раньше первой оплаты
     * не уменьшают её маржу — это осознанное ограничение метода).
     *
     * @param list<CounterpartyPeriodAggregate> $rows         Строки за окно когорт
     * @param array<int, string>                $firstIncome  counterpartyId => Y-m-d
     * @param callable(string, DateTimeImmutable): ?array{rate: int, inverted: bool} $resolveRate
     *        resolveRate(валюта, дата) — null, если курса нет
     */
    public function cohorts(
        DateTimeImmutable $today,
        int $monthsBack,
        string $baseCurrency,
        array $rows,
        array $firstIncome,
        callable $resolveRate,
    ): CustomerCohortReport {
        $currentMonth = new DateTimeImmutable($today->format('Y-m-01'));
        $months = [];

        for ($i = $monthsBack - 1; $i >= 0; $i--) {
            $months[] = $currentMonth->modify(sprintf('-%d month', $i))->format('Y-m-01');
        }

        /** @var array<string, true> $monthSet */
        $monthSet = array_flip($months);

        /** @var array<int, string> $cohortOf counterpartyId => cohortMonth (только когорты в окне) */
        $cohortOf = [];

        foreach ($firstIncome as $id => $date) {
            $cohort = substr($date, 0, 7) . '-01';
            if (isset($monthSet[$cohort])) {
                $cohortOf[$id] = $cohort;
            }
        }

        /** @var array<string, list<int>> $members */
        $members = [];
        foreach ($cohortOf as $id => $cohort) {
            $members[$cohort][] = $id;
        }

        /** @var array<string, array<string, int>> $income Когорта => месяц => доход (базовая валюта) */
        $income = [];
        /** @var array<string, array<string, int>> $expense Когорта => месяц => прямые расходы */
        $expense = [];
        /** @var array<string, array<string, array<int, true>>> $active Когорта => месяц => клиенты с любыми операциями */
        $active = [];
        /** @var array<string, array<string, array<int, true>>> $paid Когорта => месяц => клиенты с поступлениями */
        $paid = [];
        /** @var array<string, int> $cohortIncome Когорта => доход за окно */
        $cohortIncome = [];
        /** @var array<string, int> $cohortExpense Когорта => расходы за окно */
        $cohortExpense = [];

        $warnings = new ReportWarningCollector();

        foreach ($rows as $row) {
            if (!isset($cohortOf[$row->counterpartyId])) {
                continue;
            }

            $month = substr($row->date, 0, 7) . '-01';
            $cohort = $cohortOf[$row->counterpartyId];

            if (!isset($monthSet[$month]) || $month < $cohort) {
                continue;
            }

            $date = new DateTimeImmutable($row->date);
            $converted = $this->convert($row->amount, $row->currency, $date, $baseCurrency, $resolveRate, $warnings);
            // Нет курса — сумма не входит в когорту (как в остальных отчётах;
            // построчный warning здесь не предусмотрен — warnings отчёта).
            $converted = $converted ?? 0;

            if ($row->type === 'income') {
                $income[$cohort][$month] = ($income[$cohort][$month] ?? 0) + $converted;
                $paid[$cohort][$month][$row->counterpartyId] = true;
                $active[$cohort][$month][$row->counterpartyId] = true;
                $cohortIncome[$cohort] = ($cohortIncome[$cohort] ?? 0) + $converted;
            } else {
                $expense[$cohort][$month] = ($expense[$cohort][$month] ?? 0) + $converted;
                $active[$cohort][$month][$row->counterpartyId] = true;
                $cohortExpense[$cohort] = ($cohortExpense[$cohort] ?? 0) + $converted;
            }
        }

        ksort($members, SORT_STRING);

        $cells = [];

        foreach ($members as $cohort => $ids) {
            $newCustomers = count($ids);
            $cohortMargin = ($cohortIncome[$cohort] ?? 0) - ($cohortExpense[$cohort] ?? 0);
            $ltv = Rounding::halfUp($cohortMargin, $newCustomers);

            foreach ($months as $month) {
                if ($month < $cohort) {
                    continue;
                }

                $monthIncome = $income[$cohort][$month] ?? 0;
                $retained = isset($paid[$cohort][$month]) ? count($paid[$cohort][$month]) : 0;
                $activeCount = isset($active[$cohort][$month]) ? count($active[$cohort][$month]) : 0;

                $cells[] = new CustomerCohort(
                    cohortMonth: $cohort,
                    month: $month,
                    newCustomers: $newCustomers,
                    activeCustomers: $activeCount,
                    retainedCustomers: $retained,
                    retentionPercent: Rounding::halfUp($retained * 100, $newCustomers),
                    income: $monthIncome,
                    margin: $monthIncome - ($expense[$cohort][$month] ?? 0),
                    ltv: $ltv,
                );
            }
        }

        return new CustomerCohortReport(
            monthsFrom: $months[0],
            monthsTo: $today->format('Y-m-d'),
            baseCurrency: $baseCurrency,
            months: $months,
            cohorts: $cells,
            warnings: $warnings->toArray(),
        );
    }

    /**
     * Пересчёт суммы в базовую валюту (копии `ReportService::toBase`, но с
     * `null` вместо 0 при отсутствии курса — вызывающий код помечает строку).
     *
     * @param callable(string, DateTimeImmutable): ?array{rate: int, inverted: bool} $resolveRate
     */
    private function convert(
        int $amount,
        string $currency,
        DateTimeImmutable $date,
        string $baseCurrency,
        callable $resolveRate,
        ReportWarningCollector $warnings,
    ): ?int {
        if (strtoupper($currency) === $baseCurrency) {
            return $amount;
        }

        $resolved = $resolveRate($currency, $date);

        if ($resolved === null) {
            $warnings->add($currency, $baseCurrency, $date, $amount);

            return null;
        }

        return $resolved['inverted']
            ? Rounding::halfUp($amount * self::MINOR_UNITS, $resolved['rate'])
            : Rounding::halfUp($amount * $resolved['rate'], self::MINOR_UNITS);
    }

    /** Дней между первой и последней оплатой включительно (null, если оплат не было). */
    private function lifetimeDays(?string $first, ?string $last): ?int
    {
        if ($first === null || $last === null) {
            return null;
        }

        return (new DateTimeImmutable($first))->diff(new DateTimeImmutable($last))->days + 1;
    }
}
