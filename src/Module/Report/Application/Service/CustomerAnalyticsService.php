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

use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Report\Domain\Service\CustomerAnalyticsServiceInterface;
use App\Module\Report\Domain\ValueObject\CustomerCohortReport;
use App\Module\Report\Domain\ValueObject\CustomerProfitabilityReport;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;

use InvalidArgumentException;

/**
 * Сбор данных для отчётов по клиентам: SQL-агрегаты операций по
 * контрагентам (день × тип × валюта) + первые оплаты (когорты); чистая
 * арифметика — в `CustomerAnalyticsCalculator`.
 *
 * Конвертация в базовую валюту — локальным `ReportRateResolver` (как в
 * прочих отчётах): при отсутствии курса сумма считается нулевой, пропуск
 * попадает в `warnings`, в рентабельности — и в построчный `warning`.
 */
final class CustomerAnalyticsService implements CustomerAnalyticsServiceInterface
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CustomerAnalyticsCalculator $calculator,
        private readonly CurrencyServiceInterface $currencyService,
        private readonly CurrencyRateRepositoryInterface $currencyRateRepository,
        private readonly SettingsServiceInterface $settingsService,
    ) {
    }

    public function profitability(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $counterpartyId = null,
        string $sort = 'margin',
    ): CustomerProfitabilityReport {
        if ($from > $to) {
            throw new InvalidArgumentException('From date must not be later than to date.');
        }

        $base = strtoupper($baseCurrency ?? $this->settingsService->getDefaultCurrency());
        $rateResolver = new ReportRateResolver($this->currencyService, $this->currencyRateRepository, $base, $to);

        $rows = $this->transactionRepository->aggregateByCounterpartyPeriod(
            $from,
            $to,
            $counterpartyId !== null ? [$counterpartyId] : null,
            null,
            $projectId,
            $legalEntityFilter,
        );

        return $this->calculator->profitability(
            $from,
            $to,
            $base,
            $rows,
            static fn (string $currency, DateTimeImmutable $date): ?array => $rateResolver->resolve($currency, $base, $date),
            $sort,
        );
    }

    public function cohorts(
        int $monthsBack = self::DEFAULT_MONTHS,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
    ): CustomerCohortReport {
        $monthsBack = max(1, min($monthsBack, self::MAX_MONTHS));
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $base = strtoupper($baseCurrency ?? $this->settingsService->getDefaultCurrency());
        $rateResolver = new ReportRateResolver($this->currencyService, $this->currencyRateRepository, $base, $today);

        $windowFrom = new DateTimeImmutable($today->format('Y-m-01'))
            ->modify('-' . ($monthsBack - 1) . ' months');

        $rows = $this->transactionRepository->aggregateByCounterpartyPeriod(
            $windowFrom,
            $today,
            null,
            null,
            null,
            $legalEntityFilter,
        );
        $firstIncome = $this->transactionRepository->firstIncomeByCounterparty($legalEntityFilter);

        return $this->calculator->cohorts(
            $today,
            $monthsBack,
            $base,
            $rows,
            $firstIncome,
            static fn (string $currency, DateTimeImmutable $date): ?array => $rateResolver->resolve($currency, $base, $date),
        );
    }
}
