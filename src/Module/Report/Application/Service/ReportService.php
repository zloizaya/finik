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

use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Enum\InvoiceStatus;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;

use function array_key_exists;
use function ksort;
use function round;
use function strtoupper;

final class ReportService implements ReportServiceInterface
{
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly WalletRepositoryInterface $walletRepository,
        private readonly InvoiceRepositoryInterface $invoiceRepository,
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
        private readonly CurrencyServiceInterface $currencyService,
        private readonly SettingsServiceInterface $settingsService,
    ) {
    }

    /** Минорных единиц в одной major-единице валюты (копейки в рубле). */
    private const MINOR_UNITS = 100;

    public function incomeStatement(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        /** @var array<string, array{rate: int, inverted: bool}|null> $rateCache */
        $rateCache = [];
        $transactions = $this->transactionRepository->findByPeriod($from, $to);

        $income = 0;
        $expense = 0;
        $incomeByCategory = [];
        $expenseByCategory = [];

        foreach ($transactions as $transaction) {
            $amount = $this->toBase(
                $transaction->getAmount(),
                $transaction->getWallet()->getCurrency(),
                $baseCurrency,
                $transaction->getDate(),
                $rateCache,
            );

            if ($transaction->getType() === Transaction::TYPE_INCOME) {
                $income += $amount;
                $this->addToCategoryTotals($incomeByCategory, $transaction, $amount);
            } elseif ($transaction->getType() === Transaction::TYPE_EXPENSE) {
                $expense += $amount;
                $this->addToCategoryTotals($expenseByCategory, $transaction, $amount);
            }
        }

        return [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'baseCurrency' => $baseCurrency,
            'income' => $income,
            'expense' => $expense,
            'profit' => $income - $expense,
            'incomeByCategory' => array_values($incomeByCategory),
            'expenseByCategory' => array_values($expenseByCategory),
        ];
    }

    public function cashFlow(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        /** @var array<string, array{rate: int, inverted: bool}|null> $rateCache */
        $rateCache = [];
        $transactions = $this->transactionRepository->findByPeriod($from, $to);

        $operating = 0;

        foreach ($transactions as $transaction) {
            $amount = $this->toBase(
                $transaction->getAmount(),
                $transaction->getWallet()->getCurrency(),
                $baseCurrency,
                $transaction->getDate(),
                $rateCache,
            );

            if ($transaction->getType() === Transaction::TYPE_INCOME) {
                $operating += $amount;
            } elseif ($transaction->getType() === Transaction::TYPE_EXPENSE) {
                $operating -= $amount;
            }
        }

        return [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'baseCurrency' => $baseCurrency,
            'operating' => $operating,
            'investing' => 0,
            'financing' => 0,
            'netChange' => $operating,
        ];
    }

    public function balanceSheet(DateTimeImmutable $asOf, ?string $baseCurrency = null): array
    {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        /** @var array<string, array{rate: int, inverted: bool}|null> $rateCache */
        $rateCache = [];
        $wallets = $this->walletRepository->findAll();

        $assets = 0;
        $historicalCost = 0;
        $walletData = [];
        $assetsByCurrency = [];

        foreach ($wallets as $wallet) {
            $balance = $this->walletBalanceAsOf($wallet, $asOf);
            $currency = $wallet->getCurrency();

            $balanceBase = $this->toBase($balance, $currency, $baseCurrency, $asOf, $rateCache);
            $cost = $this->walletHistoricalCostAsOf($wallet, $asOf, $baseCurrency, $rateCache);
            $resolved = $this->resolvedRate($currency, $baseCurrency, $asOf, $rateCache);
            $rate = $currency === $baseCurrency || $resolved === null ? null : $resolved['rate'];

            $assets += $balanceBase;
            $historicalCost += $cost;
            $assetsByCurrency[$currency] = ($assetsByCurrency[$currency] ?? 0) + $balance;

            $walletData[] = [
                'id' => $wallet->getId() ?? 0,
                'name' => $wallet->getName(),
                'currency' => $currency,
                'balance' => $balance,
                'balanceBase' => $balanceBase,
                'rate' => $rate,
                'historicalCost' => $cost,
            ];
        }

        ksort($assetsByCurrency);
        $byCurrency = [];
        foreach ($assetsByCurrency as $currency => $amount) {
            $byCurrency[] = ['currency' => $currency, 'amount' => $amount];
        }

        return [
            'asOf' => $asOf->format('Y-m-d'),
            'baseCurrency' => $baseCurrency,
            'assets' => $assets,
            'liabilities' => 0,
            'equity' => $assets,
            'assetsByCurrency' => $byCurrency,
            'exchangeDifference' => $assets - $historicalCost,
            'wallets' => $walletData,
        ];
    }

    /**
     * Историческая стоимость остатка кошелька в базовой валюте: каждая операция
     * пересчитывается по курсу на её дату.
     *
     * @param array<string, array{rate: int, inverted: bool}|null> $rateCache
     */
    private function walletHistoricalCostAsOf(
        Wallet $wallet,
        DateTimeImmutable $asOf,
        string $baseCurrency,
        array &$rateCache,
    ): int {
        $currency = $wallet->getCurrency();
        $cost = 0;

        foreach ($this->transactionRepository->findByWalletUpTo($wallet->getId() ?? 0, $asOf) as $transaction) {
            $amount = match ($transaction->getType()) {
                Transaction::TYPE_INCOME, Transaction::TYPE_TRANSFER => $transaction->getAmount(),
                Transaction::TYPE_EXPENSE => -1 * $transaction->getAmount(),
                default => 0,
            };

            $cost += $this->toBase(
                $amount,
                $currency,
                $baseCurrency,
                $transaction->getDate(),
                $rateCache,
            );
        }

        return $cost;
    }

    private function walletBalanceAsOf(Wallet $wallet, DateTimeImmutable $asOf): int
    {
        $balance = 0;

        foreach ($this->transactionRepository->findByWalletUpTo($wallet->getId() ?? 0, $asOf) as $transaction) {
            $balance += match ($transaction->getType()) {
                Transaction::TYPE_INCOME, Transaction::TYPE_TRANSFER => $transaction->getAmount(),
                Transaction::TYPE_EXPENSE => -1 * $transaction->getAmount(),
                default => 0,
            };
        }

        return $balance;
    }

    /**
     * @param array<int, array{categoryId: int|null, categoryName: string, amount: int}> $totals
     */
    private function addToCategoryTotals(
        array &$totals,
        Transaction $transaction,
        int $amount,
    ): void {
        $category = $transaction->getCategory();
        $key = $category?->getId() ?? 0;

        if (!isset($totals[$key])) {
            $totals[$key] = [
                'categoryId' => $category?->getId(),
                'categoryName' => $category?->getName() ?? 'Без категории',
                'amount' => 0,
            ];
        }

        $totals[$key]['amount'] += $amount;
    }

    public function receivables(DateTimeImmutable $asOf, ?string $baseCurrency = null): array
    {
        return $this->buildArAp($asOf, 'receivable', $baseCurrency);
    }

    public function payables(DateTimeImmutable $asOf, ?string $baseCurrency = null): array
    {
        return $this->buildArAp($asOf, 'payable', $baseCurrency);
    }

    public function agingReport(DateTimeImmutable $asOf, string $kind, ?string $baseCurrency = null): array
    {
        return $this->buildArAp($asOf, $kind, $baseCurrency);
    }

    /**
     * @return array{
     *     asOf: string,
     *     kind: string,
     *     baseCurrency: string,
     *     total: int,
     *     byCounterparty: list<array{
     *         counterpartyId: int,
     *         counterpartyName: string,
     *         amount: int,
     *         overdueAmount: int,
     *         buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
     *     }>
     * }
     *
     * @param array<string, array{rate: int, inverted: bool}|null> $rateCache
     */
    private function buildArAp(DateTimeImmutable $asOf, string $kind, ?string $baseCurrency = null): array
    {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        /** @var array<string, array{rate: int, inverted: bool}|null> $rateCache */
        $rateCache = [];

        /** @var array<int, array{
         *     counterpartyId: int,
         *     counterpartyName: string,
         *     amount: int,
         *     overdueAmount: int,
         *     buckets: array{d0_30: int, d31_60: int, d61_90: int, d90plus: int}
         * }> $groups
         */
        $groups = [];

        foreach ($this->invoiceRepository->findAll(kind: $kind) as $invoice) {
            $status = $invoice->getStatus();
            if ($status === InvoiceStatus::DRAFT->value
                || $status === InvoiceStatus::PAID->value
                || $status === InvoiceStatus::CANCELLED->value
            ) {
                continue;
            }

            $outstanding = $invoice->getOutstanding();
            if ($outstanding <= 0) {
                continue;
            }

            $outstanding = $this->toBase(
                $outstanding,
                $invoice->getCurrency(),
                $baseCurrency,
                $asOf,
                $rateCache,
            );

            $counterpartyId = $invoice->getCounterpartyId();

            if (!isset($groups[$counterpartyId])) {
                $counterparty = $this->counterpartyRepository->findById($counterpartyId);
                $groups[$counterpartyId] = [
                    'counterpartyId' => $counterpartyId,
                    'counterpartyName' => $counterparty?->getName() ?? 'Контрагент #' . $counterpartyId,
                    'amount' => 0,
                    'overdueAmount' => 0,
                    'buckets' => ['d0_30' => 0, 'd31_60' => 0, 'd61_90' => 0, 'd90plus' => 0],
                ];
            }

            $groups[$counterpartyId]['amount'] += $outstanding;

            $dueAt = $invoice->getDueAt();
            if ($dueAt === null || $dueAt >= $asOf) {
                continue;
            }

            $groups[$counterpartyId]['overdueAmount'] += $outstanding;

            $bucket = $this->overdueBucket($dueAt, $asOf);
            switch ($bucket) {
                case 'd0_30':
                    $groups[$counterpartyId]['buckets']['d0_30'] += $outstanding;
                    break;
                case 'd31_60':
                    $groups[$counterpartyId]['buckets']['d31_60'] += $outstanding;
                    break;
                case 'd61_90':
                    $groups[$counterpartyId]['buckets']['d61_90'] += $outstanding;
                    break;
                case 'd90plus':
                    $groups[$counterpartyId]['buckets']['d90plus'] += $outstanding;
                    break;
            }
        }

        ksort($groups);

        $total = 0;
        $list = [];
        foreach ($groups as $group) {
            $total += $group['amount'];
            $list[] = $group;
        }

        return [
            'asOf' => $asOf->format('Y-m-d'),
            'kind' => $kind,
            'baseCurrency' => $baseCurrency,
            'total' => $total,
            'byCounterparty' => $list,
        ];
    }

    /**
     * Базовая валюта отчёта: явный параметр или дефолт из настроек (`currency.default`).
     */
    private function resolveBaseCurrency(?string $baseCurrency): string
    {
        if ($baseCurrency === null || $baseCurrency === '') {
            return $this->settingsService->getDefaultCurrency();
        }

        return strtoupper($baseCurrency);
    }

    /**
     * Пересчитывает сумму в базовую валюту по курсу на указанную дату.
     *
     * Если курс пары задан в обратном направлении (RUB→USD при известном USD→RUB),
     * сумма пересчитывается по обратной формуле — без потери точности. Курсы
     * кэшируются в пределах одного построения отчёта (`$rateCache` передаётся
     * по ссылке, состояние сервиса не изменяется).
     *
     * @param array<string, array{rate: int, inverted: bool}|null> $rateCache
     */
    private function toBase(
        int $amount,
        string $currency,
        string $base,
        DateTimeImmutable $date,
        array &$rateCache,
    ): int {
        if (strtoupper($currency) === $base) {
            return $amount;
        }

        $resolved = $this->resolvedRate($currency, $base, $date, $rateCache);
        if ($resolved === null) {
            throw CurrencyRateNotAvailableException::forPair(
                strtoupper($currency),
                $base,
                $date->format('Y-m-d'),
            );
        }

        return $resolved['inverted']
            ? (int) round($amount * self::MINOR_UNITS / $resolved['rate'])
            : (int) round($amount * $resolved['rate'] / self::MINOR_UNITS);
    }

    /**
     * Курс пары для пересчёта: прямой (или кросс-курс), иначе — обратный.
     *
     * @param array<string, array{rate: int, inverted: bool}|null> $rateCache
     * @return array{rate: int, inverted: bool}|null
     */
    private function resolvedRate(
        string $from,
        string $to,
        DateTimeImmutable $date,
        array &$rateCache,
    ): ?array {
        $key = strtoupper($from) . ':' . $to . ':' . $date->format('Y-m-d');

        if (array_key_exists($key, $rateCache)) {
            return $rateCache[$key];
        }

        $direct = $this->currencyService->getRate($from, $to, $date);
        if ($direct !== null) {
            return $rateCache[$key] = ['rate' => $direct, 'inverted' => false];
        }

        $inverse = $this->currencyService->getRate($to, $from, $date);
        if ($inverse !== null) {
            return $rateCache[$key] = ['rate' => $inverse, 'inverted' => true];
        }

        $rateCache[$key] = null;

        return null;
    }

    /**
     * Бакет просрочки по количеству дней (dueAt < asOf): 1-30, 31-60, 61-90, 90+.
     */
    private function overdueBucket(DateTimeImmutable $dueAt, DateTimeImmutable $asOf): ?string
    {
        $due = $dueAt->setTime(0, 0, 0, 0);
        $asOf0 = $asOf->setTime(0, 0, 0, 0);
        $days = intdiv((int) ($asOf0->getTimestamp() - $due->getTimestamp()), 86400);

        if ($days <= 0) {
            return null;
        }
        if ($days <= 30) {
            return 'd0_30';
        }
        if ($days <= 60) {
            return 'd31_60';
        }
        if ($days <= 90) {
            return 'd61_90';
        }

        return 'd90plus';
    }
}