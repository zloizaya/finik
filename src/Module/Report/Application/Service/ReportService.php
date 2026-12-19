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

use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface;
use App\Module\Invoice\Domain\ValueObject\InvoicePeriodTotals;
use App\Module\Vat\Domain\ValueObject\VatBookAggregateRow;
use App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface;
use App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface;
use App\Module\FixedAsset\Domain\Repository\FixedAssetRepositoryInterface;
use App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Shared\Domain\Money\Rounding;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Transaction\Domain\ValueObject\AccountCardEntry;
use App\Module\Transaction\Domain\ValueObject\CategoryBalanceAggregate;
use App\Module\Transaction\Domain\ValueObject\CategoryTurnoverAggregate;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\Report\Domain\ValueObject\ReportWarningCollector;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Tax\Application\Service\TaxServiceInterface;
use App\Module\Vat\Domain\Enum\VatInvoiceKind;
use App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface;
use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;

use function array_filter;
use function array_key_exists;
use function array_values;
use function in_array;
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
        private readonly CurrencyRateRepositoryInterface $currencyRateRepository,
        private readonly SettingsServiceInterface $settingsService,
        private readonly VatInvoiceRepositoryInterface $vatInvoiceRepository,
        private readonly FixedAssetRepositoryInterface $fixedAssetRepository,
        private readonly DepreciationEntryRepositoryInterface $depreciationEntryRepository,
        private readonly PayrollPaymentRepositoryInterface $payrollPaymentRepository,
        private readonly TaxServiceInterface $taxService,
        private readonly CategoryRepositoryInterface $categoryRepository,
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
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        string $method = 'cash',
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        $rateResolver = $this->rateResolver($baseCurrency, $to);
        $warnings = new ReportWarningCollector();
        $isAccrual = $method === 'accrual';
        // Агрегаты тянутся GROUP BY-строками (готовые суммы), без гидратации
        // сущностей — иначе на десятках тысяч операций PHP падает по памяти.
        // Метод начисления: оплаты по счетам (invoice_payments) исключаются —
        // их выручка/расход уже признаны по дате выставления счёта.
        $totals = $this->transactionRepository->aggregatePeriodTotals($from, $to, $projectId, $legalEntityFilter, $isAccrual, $departmentId);

        $income = 0;
        $expense = 0;
        $incomeByCategory = [];
        $expenseByCategory = [];
        $incomeByArticle = [];
        $expenseByArticle = [];

        foreach ($totals as $row) {
            // Переводы между своими кошельками в расчёт не входят — конвертировать
            // их незачем (иначе в `warnings` попадали бы суммы, на отчёт не влияющие).
            $amount = $this->toBase(
                $row->total,
                $row->currency,
                $baseCurrency,
                new DateTimeImmutable($row->date),
                $rateResolver,
                $warnings,
                $row->count,
            );

            if ($row->type === Transaction::TYPE_INCOME) {
                $income += $amount;
                $this->addToCategoryTotals($incomeByCategory, $row->categoryId, $row->categoryName, $amount);
                $this->addToArticleTotals($incomeByArticle, $row->articleId, $row->articleName, $amount);
            } else {
                $expense += $amount;
                $this->addToCategoryTotals($expenseByCategory, $row->categoryId, $row->categoryName, $amount);
                $this->addToArticleTotals($expenseByArticle, $row->articleId, $row->articleName, $amount);
            }
        }

        if ($isAccrual) {
            // Метод начисления: счета покупателей (receivable) дают выручку,
            // счета поставщиков (payable) — расход по дате выставления.
            // У счета нет категории — строка идёт как «Без категории».
            foreach ($this->invoiceRepository->aggregateIssuedByPeriod($from, $to, $projectId, $legalEntityFilter, $departmentId) as $row) {
                $amount = $this->toBase(
                    $row->total,
                    $row->currency,
                    $baseCurrency,
                    new DateTimeImmutable($row->date),
                    $rateResolver,
                    $warnings,
                    $row->count,
                );

                if ($row->kind === 'receivable') {
                    $income += $amount;
                    $this->addToCategoryTotals($incomeByCategory, null, null, $amount);
                    $this->addToArticleTotals($incomeByArticle, null, null, $amount);
                } else {
                    $expense += $amount;
                    $this->addToCategoryTotals($expenseByCategory, null, null, $amount);
                    $this->addToArticleTotals($expenseByArticle, null, null, $amount);
                }
            }
        }

        $profit = $income - $expense;
        $ebitda = $this->calculateEbitda($profit, $from, $to, $legalEntityFilter, $method, $warnings);
        $warningList = $warnings->toArray();

        return [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'baseCurrency' => $baseCurrency,
            'method' => $method,
            'income' => $income,
            'expense' => $expense,
            'profit' => $profit,
            'ebitda' => $ebitda['ebitda'],
            'ebitdaMarginPercent' => $income > 0 ? Rounding::halfUp($ebitda['ebitda'] * 100, $income) : null,
            'amortization' => $ebitda['amortization'],
            'taxes' => $ebitda['taxes'],
            'incomeByCategory' => array_values($incomeByCategory),
            'expenseByCategory' => array_values($expenseByCategory),
            'incomeByArticle' => array_values($incomeByArticle),
            'expenseByArticle' => array_values($expenseByArticle),
            'methodology' => [
                'amortizationIncluded' => true,
                'taxesIncluded' => true,
                'taxesBasis' => 'cash',
                'interestsIncluded' => false,
            ],
            'warnings' => $warningList,
        ];
    }

    /**
     * EBITDA = прибыль + амортизация + налоги. Амортизация не создаёт
     * Transaction (только DepreciationEntry), поэтому add-back не двойной.
     *
     * @param list<int>|null $legalEntityFilter
     *
     * @return array{ebitda: int, amortization: int, taxes: int, interests: int}
     */
    private function calculateEbitda(
        int $profit,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter,
        string $method,
        ReportWarningCollector $warnings,
    ): array {
        $amortization = 0;
        foreach ($this->depreciationEntryRepository->sumByAssets($from, $to) as $assetId => $row) {
            if ($legalEntityFilter !== null) {
                $asset = $this->fixedAssetRepository->findById($assetId);
                if ($asset === null || !in_array($asset->getLegalEntityId(), $legalEntityFilter, true)) {
                    continue;
                }
            }
            $amortization += $row['amount'];
        }

        $taxes = 0;
        $tax = $this->taxService->calculate($from->format('Y-m-d'), $to->format('Y-m-d'), $legalEntityFilter);
        if (array_key_exists('taxAmount', $tax)) {
            $taxes = (int) $tax['taxAmount'];
        } else {
            $warnings->addCustom('ebitda.tax_amount_missing', 'RUB', 'RUB', $to);
        }

        if ($method === 'accrual') {
            $warnings->addCustom('ebitda.tax_basis_cash', 'RUB', 'RUB', $to);
        }

        return [
            'ebitda' => $profit + $amortization + $taxes,
            'amortization' => $amortization,
            'taxes' => $taxes,
            'interests' => 0,
        ];
    }

    public function cashFlow(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        string $method = 'cash',
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        $rateResolver = $this->rateResolver($baseCurrency, $to);
        $warnings = new ReportWarningCollector();
        $totals = $this->transactionRepository->aggregatePeriodTotals($from, $to, $projectId, $legalEntityFilter, false, $departmentId);

        $operating = 0;

        foreach ($totals as $row) {
            // Переводы не меняют суммарный остаток — в расчёт не входят.
            $amount = $this->toBase(
                $row->total,
                $row->currency,
                $baseCurrency,
                new DateTimeImmutable($row->date),
                $rateResolver,
                $warnings,
                $row->count,
            );

            if ($row->type === Transaction::TYPE_INCOME) {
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
            'method' => $method,
            'operating' => $operating,
            'investing' => 0,
            'financing' => 0,
            'netChange' => $operating,
            'warnings' => $warnings->toArray(),
        ];
    }

    public function balanceSheet(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        string $method = 'cash',
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        $rateResolver = $this->rateResolver($baseCurrency, $asOf);
        $warnings = new ReportWarningCollector();
        $wallets = $this->walletRepository->findAll();

        if ($legalEntityFilter !== null) {
            // Список кошельков фильтруется по юрлицу в PHP (таблица wallet без
            // запроса к БД); null-кошельки не входят в строгий фильтр.
            $wallets = array_values(array_filter(
                $wallets,
                static fn (Wallet $wallet): bool => in_array($wallet->getLegalEntityId(), $legalEntityFilter, true),
            ));
        }

        // Агрегация остатков и исторической стоимости в SQL: знаковые суммы по
        // кошельку/валюте/дню вместо загрузки всех сущностей (60k+ строк убили бы память).
        $balances = $this->transactionRepository->sumSignedByWalletsUpTo($asOf, null, $projectId, $legalEntityFilter, $departmentId);
        $costRows = $this->transactionRepository->aggregateSignedByWalletDateUpTo($asOf, $projectId, $legalEntityFilter, $departmentId);
        /** @var array<int, list<\App\Module\Transaction\Domain\ValueObject\WalletDateTotals>> $costByWallet */
        $costByWallet = [];

        foreach ($costRows as $row) {
            $costByWallet[$row->walletId][] = $row;
        }

        $assets = 0;
        $historicalCost = 0;
        $walletData = [];
        $assetsByCurrency = [];

        foreach ($wallets as $wallet) {
            /** @var int $walletId */
            $walletId = $wallet->getId();
            $balance = $balances[$walletId] ?? 0;
            $currency = $wallet->getCurrency();

            $balanceBase = $this->toBase($balance, $currency, $baseCurrency, $asOf, $rateResolver, $warnings);
            $cost = $this->walletHistoricalCostAsOf($costByWallet[$walletId] ?? [], $asOf, $baseCurrency, $rateResolver, $warnings);
            $resolved = $rateResolver->resolve($currency, $baseCurrency, $asOf);
            $rate = $currency === $baseCurrency || $resolved === null ? null : $resolved['rate'];

            $assets += $balanceBase;
            $historicalCost += $cost;
            $assetsByCurrency[$currency] = ($assetsByCurrency[$currency] ?? 0) + $balance;

            $walletData[] = [
                'id' => $walletId,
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

        foreach ($this->fixedAssetRepository->findAll(projectId: $projectId, legalEntityFilter: $legalEntityFilter, departmentId: $departmentId) as $asset) {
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
        // Портфель «кошельки + ОС»: курсовая разница сравнивает только его
        // с исторической стоимостью (ДЗ/КЗ — остатки счетов, исторической
        // стоимости у них нет).
        $portfolioAssets = $assets;
        $receivables = 0;
        $payables = 0;

        if ($method === 'accrual') {
            foreach ($this->invoiceRepository->aggregateOutstandingByCounterparty($asOf, 'receivable', $projectId, $legalEntityFilter, $departmentId) as $row) {
                $receivables += $this->toBase($row->total, $row->currency, $baseCurrency, $asOf, $rateResolver, $warnings, $row->count);
                // ДЗ увеличивает активы в валюте счета (балансовый отчёт по
                // каждой валюте обязан остаться в согласии с итогом assets).
                $assetsByCurrency[$row->currency] = ($assetsByCurrency[$row->currency] ?? 0) + $row->total;
            }

            $payables = $this->outstandingInBase('payable', $asOf, $baseCurrency, $rateResolver, $warnings, $projectId, $legalEntityFilter, $departmentId);
            $assets += $receivables;
        }

        ksort($assetsByCurrency);
        $byCurrency = [];
        foreach ($assetsByCurrency as $currency => $amount) {
            $byCurrency[] = ['currency' => $currency, 'amount' => $amount];
        }

        $liabilities = $payables;

        return [
            'asOf' => $asOf->format('Y-m-d'),
            'baseCurrency' => $baseCurrency,
            'method' => $method,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $assets - $liabilities,
            'receivables' => $receivables,
            'payables' => $payables,
            'assetsByCurrency' => $byCurrency,
            // Курсовая разница не считается, если часть активов не пересчитана:
            // сравнивать неполную текущую оценку с неполной исторической стоимостью
            // бессмысленно — вернём null и предупреждение в `warnings`.
            'exchangeDifference' => $warnings->isEmpty() ? $portfolioAssets - $historicalCost : null,
            'wallets' => $walletData,
            'fixedAssets' => $fixedAssetData,
            'warnings' => $warnings->toArray(),
        ];
    }

    /**
     * Непогашенная задолженность по счетам (kind) в базовой валюте на дату —
     * для балансового отчёта в методе начисления.
     */
    private function outstandingInBase(
        string $kind,
        DateTimeImmutable $asOf,
        string $baseCurrency,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
        ?int $projectId,
        ?array $legalEntityFilter,
        ?int $departmentId = null,
    ): int {
        $total = 0;

        foreach ($this->invoiceRepository->aggregateOutstandingByCounterparty($asOf, $kind, $projectId, $legalEntityFilter, $departmentId) as $row) {
            $total += $this->toBase($row->total, $row->currency, $baseCurrency, $asOf, $rateResolver, $warnings, $row->count);
        }

        return $total;
    }

    /**
     * Историческая стоимость остатка кошелька в базовой валюте: каждая группа
     * «кошелёк/валюта/день» пересчитывается по курсу на её дату.
     *
     * @param list<\App\Module\Transaction\Domain\ValueObject\WalletDateTotals> $rows
     */
    private function walletHistoricalCostAsOf(
        array $rows,
        DateTimeImmutable $asOf,
        string $baseCurrency,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
    ): int {
        $cost = 0;

        foreach ($rows as $row) {
            $cost += $this->toBase(
                $row->total,
                $row->currency,
                $baseCurrency,
                new DateTimeImmutable($row->date),
                $rateResolver,
                $warnings,
                $row->count,
            );
        }

        return $cost;
    }

    public function trialBalance(
        DateTimeImmutable $asOf,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        $from ??= $asOf->modify('first day of this month')->setTime(0, 0);
        $to ??= $asOf;
        $warnings = new ReportWarningCollector();

        $openingRows = $this->transactionRepository->aggregateCategoryBalanceAsOf(
            $from->modify('-1 day'),
            $legalEntityFilter,
            $departmentId,
        );
        $turnoverRows = $this->transactionRepository->aggregateCategoryTurnover(
            $from,
            $to,
            $legalEntityFilter,
            $departmentId,
        );

        /** @var array<int, array{categoryId:int,categoryName:string,type:string,openingBalance:int,debit:int,credit:int}> $rows */
        $rows = [];

        $openingRate = $this->rateResolver($baseCurrency, $from->modify('-1 day'));
        foreach ($openingRows as $row) {
            $key = $row->categoryId;
            $rows[$key] ??= [
                'categoryId' => $key,
                'categoryName' => $row->categoryName,
                'type' => $row->type === 'income' ? 'income' : 'expense',
                'openingBalance' => 0,
                'debit' => 0,
                'credit' => 0,
            ];
            $converted = $this->toBase(
                abs($row->balance),
                $row->currency,
                $baseCurrency,
                $from->modify('-1 day'),
                $openingRate,
                $warnings,
            );
            $creditPositive = $row->balance < 0 ? -$converted : $converted;
            $rows[$key]['openingBalance'] -= $creditPositive;
        }

        $turnoverRate = $this->rateResolver($baseCurrency, $to);
        foreach ($turnoverRows as $row) {
            $key = $row->categoryId;
            $rows[$key] ??= [
                'categoryId' => $key,
                'categoryName' => $row->categoryName,
                'type' => $row->type === 'income' ? 'income' : 'expense',
                'openingBalance' => 0,
                'debit' => 0,
                'credit' => 0,
            ];
            $rows[$key]['debit'] += $this->toBase(
                $row->debit,
                $row->currency,
                $baseCurrency,
                $to,
                $turnoverRate,
                $warnings,
            );
            $rows[$key]['credit'] += $this->toBase(
                $row->credit,
                $row->currency,
                $baseCurrency,
                $to,
                $turnoverRate,
                $warnings,
            );
        }

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'categoryId' => $row['categoryId'],
                'categoryName' => $row['categoryName'],
                'type' => $row['type'],
                'openingBalance' => $row['openingBalance'],
                'debit' => $row['debit'],
                'credit' => $row['credit'],
                'closingBalance' => $row['openingBalance'] + $row['debit'] - $row['credit'],
            ];
        }

        usort(
            $result,
            static fn (array $a, array $b): int => [$a['type'] === 'income' ? 0 : 1, $a['categoryName']]
                <=> [$b['type'] === 'income' ? 0 : 1, $b['categoryName']],
        );

        return [
            'asOf' => $asOf->format('Y-m-d'),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'baseCurrency' => $baseCurrency,
            'rows' => $result,
            'warnings' => $warnings->toArray(),
            'methodology' => [
                'transfersExcluded' => true,
                'dividendsAsExpense' => true,
                'openingBeforeFrom' => true,
                'openingRateDate' => 'from-1',
                'turnoverRateDate' => 'to',
                'closingComputedAs' => 'opening+debit-credit',
            ],
        ];
    }

    public function accountCard(
        int $categoryId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?string $baseCurrency = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $category = $this->categoryRepository->findById($categoryId)
            ?? throw new CategoryNotFoundException();
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        $warnings = new ReportWarningCollector();

        $openingRate = $this->rateResolver($baseCurrency, $from->modify('-1 day'));
        $openingBalance = 0;
        foreach ($this->transactionRepository->aggregateCategoryBalanceAsOf(
            $from->modify('-1 day'),
            $legalEntityFilter,
            $departmentId,
        ) as $row) {
            if ($row->categoryId !== $categoryId) {
                continue;
            }
            $converted = $this->toBase(
                abs($row->balance),
                $row->currency,
                $baseCurrency,
                $from->modify('-1 day'),
                $openingRate,
                $warnings,
            );
            $openingBalance += $row->balance < 0 ? -$converted : $converted;
        }

        $entries = [];
        $runningBalance = $openingBalance;
        foreach ($this->transactionRepository->findByCategoryAndPeriod(
            $categoryId,
            $from,
            $to,
            $legalEntityFilter,
            $departmentId,
        ) as $entry) {
            $converted = $this->toBase(
                $entry->amount,
                $entry->currency,
                $baseCurrency,
                $entry->date,
                $this->rateResolver($baseCurrency, $entry->date),
                $warnings,
            );
            $runningBalance += $entry->type === 'income' ? $converted : -$converted;
            $entries[] = [
                'transactionId' => $entry->transactionId,
                'date' => $entry->date->format('Y-m-d'),
                'type' => $entry->type,
                'amount' => $converted,
                'currency' => $entry->currency,
                'originalAmount' => $entry->amount,
                'description' => $entry->description,
                'counterpartyName' => $entry->counterpartyName,
                'runningBalance' => $runningBalance,
            ];
        }

        return [
            'categoryId' => $categoryId,
            'categoryName' => $category->getName(),
            'type' => $category->getType() === 'income' ? 'income' : 'expense',
            'openingBalance' => $openingBalance,
            'entries' => $entries,
            'closingBalance' => $runningBalance,
            'warnings' => $warnings->toArray(),
        ];
    }

    /**
     * @param array<int, array{categoryId: int|null, categoryName: string, amount: int}> $totals
     */
    private function addToCategoryTotals(
        array &$totals,
        ?int $categoryId,
        ?string $categoryName,
        int $amount,
    ): void {
        $key = $categoryId ?? 0;

        if (!isset($totals[$key])) {
            $totals[$key] = [
                'categoryId' => $categoryId,
                'categoryName' => $categoryName ?? 'Без категории',
                'amount' => 0,
            ];
        }

        $totals[$key]['amount'] += $amount;
    }

    /**
     * @param array<int, array{articleId: int|null, articleName: string, amount: int}> $totals
     */
    private function addToArticleTotals(
        array &$totals,
        ?int $articleId,
        ?string $articleName,
        int $amount,
    ): void {
        $key = $articleId ?? 0;

        if (!isset($totals[$key])) {
            $totals[$key] = [
                'articleId' => $articleId,
                'articleName' => $articleName ?? 'Без статьи',
                'amount' => 0,
            ];
        }

        $totals[$key]['amount'] += $amount;
    }

    public function receivables(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        string $method = 'cash',
    ): array {
        return $this->buildArAp($asOf, 'receivable', $baseCurrency, $projectId, $legalEntityFilter, $method, $departmentId);
    }

    public function payables(
        DateTimeImmutable $asOf,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        string $method = 'cash',
    ): array {
        return $this->buildArAp($asOf, 'payable', $baseCurrency, $projectId, $legalEntityFilter, $method, $departmentId);
    }

    public function agingReport(
        DateTimeImmutable $asOf,
        string $kind,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        string $method = 'cash',
    ): array {
        return $this->buildArAp($asOf, $kind, $baseCurrency, $projectId, $legalEntityFilter, $method, $departmentId);
    }

    public function vatReport(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
        string $method = 'accrual',
    ): array {
        $warnings = new ReportWarningCollector();

        if ($method === 'cash') {
            // Кассовый метод: книга строится из операций с НДС по датам операций.
            $bookRows = $this->transactionBookRows($from, $to, $legalEntityFilter, $departmentId, $warnings);
            $sales = $this->bookTotals($bookRows['sales']);
            $purchases = $this->bookTotals($bookRows['purchases']);
        } else {
            $sales = $this->bookTotals(
                $this->vatInvoiceRepository->aggregateBookTotals($from, $to, VatInvoiceKind::SALE->value),
            );
            $purchases = $this->bookTotals(
                $this->vatInvoiceRepository->aggregateBookTotals($from, $to, VatInvoiceKind::PURCHASE->value),
            );
        }

        return [
            'period' => [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ],
            'currency' => self::VAT_REPORT_CURRENCY,
            'method' => $method,
            'sales' => $sales,
            'purchases' => $purchases,
            'payableVat' => $purchases['vatAmount'] - $sales['vatAmount'],
            'byTransactions' => $this->vatByTransactions($from, $to, $warnings, $legalEntityFilter, $departmentId),
            'warnings' => $warnings->toArray(),
        ];
    }

    /**
     * Строки книги НДС в кассовом методе: операции со ставкой, приведённые к
     * рублям по курсу на дату операции. Разрезы ставки/контрагента — из
     * операций; операция без контрагента попадает в группу counterpartyId = 0.
     * Сетевой/базовый счётчик (`itemsCount`) отдаётся только нетто — иначе
     * предупреждение по паре+дате задвоилось бы (НДС и брутто той же строки).
     *
     * @return array{sales: list<VatBookAggregateRow>, purchases: list<VatBookAggregateRow>}
     */
    private function transactionBookRows(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $legalEntityFilter,
        ?int $departmentId,
        ReportWarningCollector $warnings,
    ): array {
        $rateResolver = new ReportRateResolver($this->currencyService, $this->currencyRateRepository, self::VAT_REPORT_CURRENCY, $to);
        $rows = ['sales' => [], 'purchases' => []];

        foreach ($this->transactionRepository->aggregatePeriodVat($from, $to, $legalEntityFilter, $departmentId) as $row) {
            if ($row->type === Transaction::TYPE_INCOME) {
                $key = 'sales';
            } elseif ($row->type === Transaction::TYPE_EXPENSE) {
                $key = 'purchases';
            } else {
                continue;
            }

            $date = new DateTimeImmutable($row->date);
            $currency = $row->currency;

            $rows[$key][] = new VatBookAggregateRow(
                $row->vatRate,
                $row->counterpartyId ?? 0,
                $row->count,
                $this->toBase($row->net, $currency, self::VAT_REPORT_CURRENCY, $date, $rateResolver, $warnings, $row->count),
                $this->toBase($row->vat, $currency, self::VAT_REPORT_CURRENCY, $date, $rateResolver, $warnings, 0),
                $this->toBase($row->gross, $currency, self::VAT_REPORT_CURRENCY, $date, $rateResolver, $warnings, 0),
            );
        }

        return $rows;
    }

    /**
     * Итоги книги продаж/покупок по счетам-фактурам. В книгу попадают
     * только статусы issued и paid (черновики и отменённые исключены —
     * это уже учтено в SQL-агрегации).
     *
     * @param list<\App\Module\Vat\Domain\ValueObject\VatBookAggregateRow> $rows
     * @return array{
     *     count: int,
     *     netAmount: int,
     *     vatAmount: int,
     *     grossAmount: int,
     *     byRate: list<array{vatRate: int, count: int, netAmount: int, vatAmount: int, grossAmount: int}>,
     *     byCounterparty: list<array{counterpartyId: int, counterpartyName: string|null, count: int, netAmount: int, vatAmount: int, grossAmount: int}>
     * }
     */
    private function bookTotals(array $rows): array
    {
        $byRate = [];
        $byCounterparty = [];
        $count = 0;
        $netAmount = 0;
        $vatAmount = 0;
        $grossAmount = 0;

        foreach ($rows as $row) {
            $count += $row->count;
            $netAmount += $row->netAmount;
            $vatAmount += $row->vatAmount;
            $grossAmount += $row->grossAmount;

            $rate = $row->vatRate;
            if (!array_key_exists($rate, $byRate)) {
                $byRate[$rate] = [
                    'vatRate' => $rate,
                    'count' => 0,
                    'netAmount' => 0,
                    'vatAmount' => 0,
                    'grossAmount' => 0,
                ];
            }
            $byRate[$rate]['count'] += $row->count;
            $byRate[$rate]['netAmount'] += $row->netAmount;
            $byRate[$rate]['vatAmount'] += $row->vatAmount;
            $byRate[$rate]['grossAmount'] += $row->grossAmount;

            $counterpartyId = $row->counterpartyId;
            if (!array_key_exists($counterpartyId, $byCounterparty)) {
                $byCounterparty[$counterpartyId] = [
                    'counterpartyId' => $counterpartyId,
                    // Группа 0 — операция без контрагента (кассовый метод).
                    'counterpartyName' => $counterpartyId > 0
                        ? $this->counterpartyRepository->findById($counterpartyId)?->getName()
                        : null,
                    'count' => 0,
                    'netAmount' => 0,
                    'vatAmount' => 0,
                    'grossAmount' => 0,
                ];
            }
            $byCounterparty[$counterpartyId]['count'] += $row->count;
            $byCounterparty[$counterpartyId]['netAmount'] += $row->netAmount;
            $byCounterparty[$counterpartyId]['vatAmount'] += $row->vatAmount;
            $byCounterparty[$counterpartyId]['grossAmount'] += $row->grossAmount;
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
     * @return array{
     *     sales: array{count: int, netAmount: int, vatAmount: int, grossAmount: int},
     *     purchases: array{count: int, netAmount: int, vatAmount: int, grossAmount: int}
     * }
     */
    private function vatByTransactions(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ReportWarningCollector $warnings,
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $rateResolver = new ReportRateResolver($this->currencyService, $this->currencyRateRepository, self::VAT_REPORT_CURRENCY, $to);
        $result = [
            'sales' => ['count' => 0, 'netAmount' => 0, 'vatAmount' => 0, 'grossAmount' => 0],
            'purchases' => ['count' => 0, 'netAmount' => 0, 'vatAmount' => 0, 'grossAmount' => 0],
        ];

        foreach ($this->transactionRepository->aggregatePeriodVat($from, $to, $legalEntityFilter, $departmentId) as $row) {
            if ($row->type === Transaction::TYPE_INCOME) {
                $key = 'sales';
            } elseif ($row->type === Transaction::TYPE_EXPENSE) {
                $key = 'purchases';
            } else {
                continue;
            }

            $date = new DateTimeImmutable($row->date);
            $currency = $row->currency;

            $result[$key]['count'] += $row->count;
            $result[$key]['netAmount'] += $this->toBase(
                $row->net,
                $currency,
                self::VAT_REPORT_CURRENCY,
                $date,
                $rateResolver,
                $warnings,
                $row->count,
            );
            // Нетто/НДС/брутто — три поля одной операции: считаем позицию один раз.
            $result[$key]['vatAmount'] += $this->toBase(
                $row->vat,
                $currency,
                self::VAT_REPORT_CURRENCY,
                $date,
                $rateResolver,
                $warnings,
                0,
            );
            $result[$key]['grossAmount'] += $this->toBase(
                $row->gross,
                $currency,
                self::VAT_REPORT_CURRENCY,
                $date,
                $rateResolver,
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
     *     method: string,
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
* }>
     * }
     */
    private function buildArAp(
        DateTimeImmutable $asOf,
        string $kind,
        ?string $baseCurrency = null,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        string $method = 'cash',
        ?int $departmentId = null,
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        $rateResolver = $this->rateResolver($baseCurrency, $asOf);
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

        foreach ($this->invoiceRepository->aggregateOutstandingByCounterparty($asOf, $kind, $projectId, $legalEntityFilter, $departmentId) as $row) {
            // Просрочка/бакеты конвертируются по тому же курсу, что и итог;
            // при отсутствии курса предупреждение фиксируется один раз — на
            // итоговой сумме ряда (совместимо с прежним форматом warnings).
            $resolved = $rateResolver->resolve($row->currency, $baseCurrency, $asOf);
            $buckets = ['d0_30' => 0, 'd31_60' => 0, 'd61_90' => 0, 'd90plus' => 0];
            $bucketSources = ['d0_30' => $row->d0_30, 'd31_60' => $row->d31_60, 'd61_90' => $row->d61_90, 'd90plus' => $row->d90plus];

            if (strtoupper($row->currency) === $baseCurrency || $resolved !== null) {
                $amount = $this->toBase($row->total, $row->currency, $baseCurrency, $asOf, $rateResolver, $warnings, $row->count);
                $overdueAmount = $this->toBase($row->overdue, $row->currency, $baseCurrency, $asOf, $rateResolver, $warnings, 0);

                foreach ($bucketSources as $bucket => $bucketAmount) {
                    $buckets[$bucket] = $this->toBase($bucketAmount, $row->currency, $baseCurrency, $asOf, $rateResolver, $warnings, 0);
                }
            } else {
                $warnings->add($row->currency, $baseCurrency, $asOf, $row->total, $row->count);
                $amount = 0;
                $overdueAmount = 0;
            }

            if (!isset($groups[$row->counterpartyId])) {
                $counterparty = $this->counterpartyRepository->findById($row->counterpartyId);
                $groups[$row->counterpartyId] = [
                    'counterpartyId' => $row->counterpartyId,
                    'counterpartyName' => $counterparty?->getName() ?? 'Контрагент #' . $row->counterpartyId,
                    'amount' => 0,
                    'overdueAmount' => 0,
                    'buckets' => ['d0_30' => 0, 'd31_60' => 0, 'd61_90' => 0, 'd90plus' => 0],
                ];
            }

            $groups[$row->counterpartyId]['amount'] += $amount;
            $groups[$row->counterpartyId]['overdueAmount'] += $overdueAmount;

            foreach ($buckets as $bucket => $value) {
                $groups[$row->counterpartyId]['buckets'][$bucket] += $value;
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
            'method' => $method,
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

    private function rateResolver(string $baseCurrency, DateTimeImmutable $onOrBefore): ReportRateResolver
    {
        return new ReportRateResolver($this->currencyService, $this->currencyRateRepository, $baseCurrency, $onOrBefore);
    }

    /**
     * Пересчитывает сумму в базовую валюту по курсу на указанную дату.
     *
     * Если курс пары задан в обратном направлении (RUB→USD при известном USD→RUB),
     * сумма пересчитывается по обратной формуле — без потери точности. Курсы
     * Кэшируются в пределах одного построения отчёта (состояние сервиса
     * не изменяется, превоходящий кэш-резолвер передаётся явно).
     *
     * Если курса нет, сумма не входит в итог (возвращается 0), а факт
     * пропуска фиксируется в `$warnings` — отчёт остаётся рабочим, но
     * недобор сумм виден в `warnings` ответа.
     *
     */
    private function toBase(
        int $amount,
        string $currency,
        string $base,
        DateTimeImmutable $date,
        ReportRateResolver $rateResolver,
        ReportWarningCollector $warnings,
        int $itemsCount = 1,
    ): int {
        if (strtoupper($currency) === $base) {
            return $amount;
        }

        $resolved = $rateResolver->resolve($currency, $base, $date);
        if ($resolved === null) {
            $warnings->add($currency, $base, $date, $amount, $itemsCount);

            return 0;
        }

        return $resolved['inverted']
            ? Rounding::halfUp($amount * self::MINOR_UNITS, $resolved['rate'])
            : Rounding::halfUp($amount * $resolved['rate'], self::MINOR_UNITS);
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
        ?array $legalEntityFilter = null,
        ?int $departmentId = null,
    ): array {
        $baseCurrency = $this->resolveBaseCurrency($baseCurrency);
        $rateResolver = $this->rateResolver($baseCurrency, $to);
        $warnings = new ReportWarningCollector();

        $gross = 0;
        $ndfl = 0;
        $contributions = 0;
        $net = 0;
        $paid = 0;
        $calculated = 0;
        $byEmployee = [];

        foreach ($this->payrollPaymentRepository->aggregateOverlapping($from, $to, $legalEntityFilter, $departmentId) as $row) {
            $employeeId = $row->employeeId;
            $currency = $row->currency;
            $date = new DateTimeImmutable($row->periodEnd);

            $grossBase = $this->toBase($row->gross, $currency, $baseCurrency, $date, $rateResolver, $warnings, $row->count);
            $ndflBase = $this->toBase($row->ndfl, $currency, $baseCurrency, $date, $rateResolver, $warnings, 0);
            $contributionsBase = $this->toBase($row->contributions, $currency, $baseCurrency, $date, $rateResolver, $warnings, 0);
            $netBase = $this->toBase($row->net, $currency, $baseCurrency, $date, $rateResolver, $warnings, 0);

            $gross += $grossBase;
            $ndfl += $ndflBase;
            $contributions += $contributionsBase;
            $net += $netBase;

            $paid += $row->paidCount;
            $calculated += $row->calculatedCount;

            if (!isset($byEmployee[$employeeId])) {
                $byEmployee[$employeeId] = [
                    'employeeId' => $employeeId,
                    'employeeName' => $row->employeeName,
                    'position' => $row->position,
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
            $byEmployee[$employeeId]['payments'] += $row->count;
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
            'totalCost' => $gross + $contributions,
            'byEmployee' => array_values($byEmployee),
            'warnings' => $warnings->toArray(),
        ];
    }

}