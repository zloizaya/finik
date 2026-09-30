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
use App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\FixedAsset\Domain\Repository\FixedAssetRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Report\Domain\ValueObject\ReportWarningCollector;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Vat\Domain\Entity\VatInvoice;
use App\Module\Vat\Domain\Enum\VatInvoiceKind;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;

use function array_key_exists;
use function array_values;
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
        private readonly VatInvoiceRepositoryInterface $vatInvoiceRepository,
        private readonly FixedAssetRepositoryInterface $fixedAssetRepository,
        private readonly DepreciationEntryRepositoryInterface $depreciationEntryRepository,
        private readonly PayrollPaymentRepositoryInterface $payrollPaymentRepository,
    ) {
    }

    /** Минорных единиц в одной major-единице валюты (копейки в рубле). */
    private const MINOR_UNITS = 100;

    /** Валюта книги продаж/покупок (налоговая валюта — рубль). */
    private const VAT_REPORT_CURRENCY = 'RUB';

    public function incomeStatement(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        /** @var array<string, array{rate: int, inverted: bool}|null> $rateCache */
        $rateCache = [];
        $warnings = new ReportWarningCollector();
        $transactions = $this->transactionRepository->findByPeriod($from, $to);

        $income = 0;
        $expense = 0;
        $incomeByCategory = [];
        $expenseByCategory = [];

        foreach ($transactions as $transaction) {
            $type = $transaction->getType();
            if ($type !== Transaction::TYPE_INCOME && $type !== Transaction::TYPE_EXPENSE) {
                // Переводы между своими кошельками в расчёт не входят — конвертировать
                // их незачем (иначе в `warnings` попадали бы суммы, на отчёт не влияющие).
                continue;
            }

            $amount = $this->toBase(
                $transaction->getAmount(),
                $transaction->getWallet()->getCurrency(),
                $baseCurrency,
                $transaction->getDate(),
                $rateCache,
                $warnings,
            );

            if ($type === Transaction::TYPE_INCOME) {
                $income += $amount;
                $this->addToCategoryTotals($incomeByCategory, $transaction, $amount);
            } else {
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
            'warnings' => $warnings->toArray(),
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
        $warnings = new ReportWarningCollector();
        $transactions = $this->transactionRepository->findByPeriod($from, $to);

        $operating = 0;

        foreach ($transactions as $transaction) {
            $type = $transaction->getType();
            if ($type !== Transaction::TYPE_INCOME && $type !== Transaction::TYPE_EXPENSE) {
                // Переводы не меняют суммарный остаток — в расчёт не входят.
                continue;
            }

            $amount = $this->toBase(
                $transaction->getAmount(),
                $transaction->getWallet()->getCurrency(),
                $baseCurrency,
                $transaction->getDate(),
                $rateCache,
                $warnings,
            );

            if ($type === Transaction::TYPE_INCOME) {
                $operating += $amount;
            } else {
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
            'warnings' => $warnings->toArray(),
        ];
    }

    public function balanceSheet(DateTimeImmutable $asOf, ?string $baseCurrency = null): array
    {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        /** @var array<string, array{rate: int, inverted: bool}|null> $rateCache */
        $rateCache = [];
        $warnings = new ReportWarningCollector();
        $wallets = $this->walletRepository->findAll();

        $assets = 0;
        $historicalCost = 0;
        $walletData = [];
        $assetsByCurrency = [];

        foreach ($wallets as $wallet) {
            $balance = $this->walletBalanceAsOf($wallet, $asOf);
            $currency = $wallet->getCurrency();

            $balanceBase = $this->toBase($balance, $currency, $baseCurrency, $asOf, $rateCache, $warnings);
            $cost = $this->walletHistoricalCostAsOf($wallet, $asOf, $baseCurrency, $rateCache, $warnings);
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

        $fixedAssetData = [];
        $fixedAssetBookValue = 0;
        $accumulatedByAsset = $this->depreciationEntryRepository->sumByAssets(null, $asOf);

        foreach ($this->fixedAssetRepository->findAll() as $asset) {
            $id = $asset->getId() ?? 0;
            // Накопленная амортизация берётся из проводок на дату отчёта: текущее
            // значение карточки для исторического `asOf` не подходит.
            $accumulated = $accumulatedByAsset[$id]['amount'] ?? 0;
            $bookValue = $asset->getBookValueAsOf($asOf, $accumulated);

            $fixedAssetBookValue += $bookValue;
            $fixedAssetData[] = [
                'id' => $id,
                'name' => $asset->getName(),
                'inventoryNumber' => $asset->getInventoryNumber(),
                'acquiredAt' => $asset->getAcquiredAt()->format('Y-m-d'),
                'status' => $asset->getStatus(),
                'initialCost' => $asset->getInitialCost(),
                'residualValue' => $asset->getResidualValue(),
                'accumulatedDepreciation' => $accumulated,
                'bookValue' => $bookValue,
            ];
        }

        // ОС учитываются в базовой валюте: валюты у карточки нет (учёт ведётся
        // в валюте баланса), поэтому ни конвертации, ни влияния на курсовую
        // разницу — историческая стоимость совпадает с текущей.
        $assets += $fixedAssetBookValue;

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
            // Курсовая разница не считается, если часть активов не пересчитана:
            // сравнивать неполную текущую оценку с неполной исторической стоимостью
            // бессмысленно — вернём null и предупреждение в `warnings`.
            'exchangeDifference' => $warnings->isEmpty() ? $assets - $historicalCost : null,
            'wallets' => $walletData,
            'fixedAssets' => $fixedAssetData,
            'warnings' => $warnings->toArray(),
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
        ReportWarningCollector $warnings,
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
                $warnings,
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

    public function vatReport(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $sales = $this->bookTotals(
            $this->vatInvoiceRepository->findByPeriod($from, $to, VatInvoiceKind::SALE->value),
        );
        $purchases = $this->bookTotals(
            $this->vatInvoiceRepository->findByPeriod($from, $to, VatInvoiceKind::PURCHASE->value),
        );

        $rateCache = [];
        $warnings = new ReportWarningCollector();

        return [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'currency' => self::VAT_REPORT_CURRENCY,
            'sales' => $sales,
            'purchases' => $purchases,
            'payableVat' => $purchases['vatAmount'] - $sales['vatAmount'],
            'byTransactions' => $this->vatByTransactions($from, $to, $rateCache, $warnings),
            'warnings' => $warnings->toArray(),
        ];
    }

    /**
     * Итоги книги продаж/покупок по счетам-фактурам. В книгу попадают
     * только статусы issued и paid (черновики и отменённые исключены).
     *
     * @param list<VatInvoice> $invoices
     * @return array{
     *     count: int,
     *     netAmount: int,
     *     vatAmount: int,
     *     grossAmount: int,
     *     byRate: list<array{vatRate: int, count: int, netAmount: int, vatAmount: int, grossAmount: int}>,
     *     byCounterparty: list<array{counterpartyId: int, counterpartyName: string|null, count: int, netAmount: int, vatAmount: int, grossAmount: int}>
     * }
     */
    private function bookTotals(array $invoices): array
    {
        $byRate = [];
        $byCounterparty = [];
        $count = 0;
        $netAmount = 0;
        $vatAmount = 0;
        $grossAmount = 0;

        foreach ($invoices as $invoice) {
            if (!$invoice->isBooked()) {
                continue;
            }

            $count++;
            $netAmount += $invoice->getNetAmount();
            $vatAmount += $invoice->getVatAmount();
            $grossAmount += $invoice->getGrossAmount();

            $rate = $invoice->getVatRate();
            if (!array_key_exists($rate, $byRate)) {
                $byRate[$rate] = [
                    'vatRate' => $rate,
                    'count' => 0,
                    'netAmount' => 0,
                    'vatAmount' => 0,
                    'grossAmount' => 0,
                ];
            }
            $byRate[$rate]['count']++;
            $byRate[$rate]['netAmount'] += $invoice->getNetAmount();
            $byRate[$rate]['vatAmount'] += $invoice->getVatAmount();
            $byRate[$rate]['grossAmount'] += $invoice->getGrossAmount();

            $counterpartyId = $invoice->getCounterpartyId();
            if (!array_key_exists($counterpartyId, $byCounterparty)) {
                $byCounterparty[$counterpartyId] = [
                    'counterpartyId' => $counterpartyId,
                    'counterpartyName' => $this->counterpartyRepository
                        ->findById($counterpartyId)
                        ?->getName(),
                    'count' => 0,
                    'netAmount' => 0,
                    'vatAmount' => 0,
                    'grossAmount' => 0,
                ];
            }
            $byCounterparty[$counterpartyId]['count']++;
            $byCounterparty[$counterpartyId]['netAmount'] += $invoice->getNetAmount();
            $byCounterparty[$counterpartyId]['vatAmount'] += $invoice->getVatAmount();
            $byCounterparty[$counterpartyId]['grossAmount'] += $invoice->getGrossAmount();
        }

        ksort($byRate);
        ksort($byCounterparty);

        return [
            'count' => $count,
            'netAmount' => $netAmount,
            'vatAmount' => $vatAmount,
            'grossAmount' => $grossAmount,
            'byRate' => array_values($byRate),
            'byCounterparty' => array_values($byCounterparty),
        ];
    }

    /**
     * Сверка НДС по операциям (income/expense со ставкой НДС) за период,
     * приведённая к валюте отчёта по курсу на дату операции.
     *
     * @param array<string, array{rate: int, inverted: bool}|null> $rateCache
     * @return array{
     *     sales: array{count: int, netAmount: int, vatAmount: int, grossAmount: int},
     *     purchases: array{count: int, netAmount: int, vatAmount: int, grossAmount: int}
     * }
     */
    private function vatByTransactions(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        array &$rateCache,
        ReportWarningCollector $warnings,
    ): array {
        $result = [
            'sales' => ['count' => 0, 'netAmount' => 0, 'vatAmount' => 0, 'grossAmount' => 0],
            'purchases' => ['count' => 0, 'netAmount' => 0, 'vatAmount' => 0, 'grossAmount' => 0],
        ];

        foreach ($this->transactionRepository->findByPeriod($from, $to) as $transaction) {
            $vatAmount = $transaction->getVatAmount();
            if ($transaction->getVatRate() === null || $vatAmount === null) {
                continue;
            }

            if ($transaction->getType() === Transaction::TYPE_INCOME) {
                $key = 'sales';
            } elseif ($transaction->getType() === Transaction::TYPE_EXPENSE) {
                $key = 'purchases';
            } else {
                continue;
            }

            $date = $transaction->getDate();
            $currency = $transaction->getWallet()->getCurrency();

            $result[$key]['count']++;
            $result[$key]['netAmount'] += $this->toBase(
                $transaction->getNetAmount(),
                $currency,
                self::VAT_REPORT_CURRENCY,
                $date,
                $rateCache,
                $warnings,
            );
            // Нетто/НДС/брутто — три поля одной операции: считаем позицию один раз.
            $result[$key]['vatAmount'] += $this->toBase(
                $vatAmount,
                $currency,
                self::VAT_REPORT_CURRENCY,
                $date,
                $rateCache,
                $warnings,
                0,
            );
            $result[$key]['grossAmount'] += $this->toBase(
                $transaction->getGrossAmount(),
                $currency,
                self::VAT_REPORT_CURRENCY,
                $date,
                $rateCache,
                $warnings,
                0,
            );
        }

        return $result;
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
     *     }>,
     *     warnings: list<array{
     *         code: string,
     *         currency: string,
     *         baseCurrency: string,
     *         date: string,
     *         amount: int,
     *         itemsCount: int,
     *         truncated: bool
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
        $warnings = new ReportWarningCollector();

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
                $warnings,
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
            'warnings' => $warnings->toArray(),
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
     * Если курса нет, сумма не входит в итог (возвращается 0), а факт
     * пропуска фиксируется в `$warnings` — отчёт остаётся рабочим, но
     * недобор сумм виден в `warnings` ответа.
     *
     * @param array<string, array{rate: int, inverted: bool}|null> $rateCache
     */
    private function toBase(
        int $amount,
        string $currency,
        string $base,
        DateTimeImmutable $date,
        array &$rateCache,
        ReportWarningCollector $warnings,
        int $itemsCount = 1,
    ): int {
        if (strtoupper($currency) === $base) {
            return $amount;
        }

        $resolved = $this->resolvedRate($currency, $base, $date, $rateCache);
        if ($resolved === null) {
            $warnings->add($currency, $base, $date, $amount, $itemsCount);

            return 0;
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
     * Отчёт по ФОТ за период: начислено (gross), НДФЛ, страховые взносы, к выплате (net).
     *
     * В расчёт попадают начисления, период которых пересекается с [from, to] (статус
     * cancelled исключается). Суммы приводятся к базовой валюте по курсу на дату
     * окончания периода начисления; при отсутствии курса сумма не входит в итог,
     * а пропуск попадает в `warnings`.
     */
    public function payrollReport(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        /** @var array<string, array{rate: int, inverted: bool}|null> $rateCache */
        $rateCache = [];
        $warnings = new ReportWarningCollector();

        $gross = 0;
        $ndfl = 0;
        $contributions = 0;
        $net = 0;
        $paid = 0;
        $calculated = 0;
        $byEmployee = [];

        foreach ($this->payrollPaymentRepository->findOverlapping($from, $to) as $payment) {
            if ($payment->isCancelled()) {
                continue;
            }

            $employee = $payment->getEmployee();
            $employeeId = (int) $employee->getId();
            $currency = $payment->getCurrency();
            $date = $payment->getPeriodEnd();

            $grossBase = $this->toBase($payment->getGrossAmount(), $currency, $baseCurrency, $date, $rateCache, $warnings);
            $ndflBase = $this->toBase($payment->getNdfl(), $currency, $baseCurrency, $date, $rateCache, $warnings, 0);
            $contributionsBase = $this->toBase($payment->getContributions(), $currency, $baseCurrency, $date, $rateCache, $warnings, 0);
            $netBase = $this->toBase($payment->getNetAmount(), $currency, $baseCurrency, $date, $rateCache, $warnings, 0);

            $gross += $grossBase;
            $ndfl += $ndflBase;
            $contributions += $contributionsBase;
            $net += $netBase;
            $payment->isPaid() ? $paid++ : $calculated++;

            if (!isset($byEmployee[$employeeId])) {
                $byEmployee[$employeeId] = [
                    'employeeId' => $employeeId,
                    'employeeName' => $employee->getFullName(),
                    'position' => $employee->getPosition(),
                    'gross' => 0,
                    'ndfl' => 0,
                    'contributions' => 0,
                    'net' => 0,
                    'payments' => 0,
                ];
            }

            $byEmployee[$employeeId]['gross'] += $grossBase;
            $byEmployee[$employeeId]['ndfl'] += $ndflBase;
            $byEmployee[$employeeId]['contributions'] += $contributionsBase;
            $byEmployee[$employeeId]['net'] += $netBase;
            $byEmployee[$employeeId]['payments']++;
        }

        uasort(
            $byEmployee,
            static fn (array $a, array $b): int => $b['gross'] <=> $a['gross'] ?: $a['employeeName'] <=> $b['employeeName'],
        );

        return [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'baseCurrency' => $baseCurrency,
            'paymentsCount' => $paid + $calculated,
            'paidCount' => $paid,
            'calculatedCount' => $calculated,
            'gross' => $gross,
            'ndfl' => $ndfl,
            'contributions' => $contributions,
            'net' => $net,
            'totalCost' => $net + $contributions,
            'byEmployee' => array_values($byEmployee),
            'warnings' => $warnings->toArray(),
        ];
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