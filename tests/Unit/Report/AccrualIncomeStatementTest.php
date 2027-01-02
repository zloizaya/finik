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

use App\Module\FixedAsset\Domain\Entity\FixedAsset;
use App\Module\FixedAsset\Domain\Enum\DepreciationMethod;
use App\Module\Invoice\Domain\ValueObject\CounterpartyOutstandingAggregate;
use App\Module\Invoice\Domain\ValueObject\InvoicePeriodTotals;
use App\Module\Report\Application\Service\ReportService;
use App\Module\Tax\Application\Service\TaxServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\ValueObject\TransactionPeriodTotals;
use Codeception\Test\Unit;
use DateTimeImmutable;

/**
 * Метод начисления в P&L и балансовом отчёте:
 * - cash — выручка/расход по датам операций, счета не учитываются;
 * - accrual — операции без привязки к счетам + выставленные счета
 *   (receivable → доход, payable → расход по Invoice.issuedAt).
 *
 * Вместо createMock — фейковые репозитории (house style проекта): незадействованные
 * методы возвращают пустые значения, активные — фиксируют вызовы и аргументы.
 */
final class AccrualIncomeStatementTest extends Unit
{
    private FakeTransactionRepository $transactions;

    private FakeInvoiceRepository $invoices;

    private FakeTaxService $taxes;

    private FakeFixedAssetRepository $assets;

    private FakeDepreciationEntryRepository $depreciation;

    private ReportService $service;

    protected function _before(): void
    {
        $this->transactions = new FakeTransactionRepository();
        $this->invoices = new FakeInvoiceRepository();
        $this->taxes = new FakeTaxService();
        $this->assets = new FakeFixedAssetRepository();
        $this->depreciation = new FakeDepreciationEntryRepository();

        $this->service = new ReportService(
            $this->transactions,
            new FakeWalletRepository(),
            $this->invoices,
            new FakeCounterpartyRepository(),
            new AccrualFakeCurrencyService(),
            new FakeCurrencyRateRepository(),
            new FakeSettingsService(),
            new FakeVatInvoiceRepository(),
            $this->assets,
            $this->depreciation,
            new FakePayrollPaymentRepository(),
            $this->taxes,
            new FakeCategoryRepository(),
        );
    }

    public function testCashMethodCountsTransactionsOnly(): void
    {
        $this->transactions->periodTotals = [
            self::row(Transaction::TYPE_INCOME, 10, 'Продажи', '2026-09-05', 100_000),
            self::row(Transaction::TYPE_EXPENSE, 20, 'Аренда', '2026-09-10', 40_000),
        ];

        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertSame('cash', $report['method']);
        // Кассовый метод не исключает привязанные оплаты — они и есть факт.
        self::assertFalse($this->transactions->lastUnlinkedOnly);
        // Счета вообще не запрашивались.
        self::assertSame(0, $this->invoices->issuedCalls);

        self::assertSame(100_000, $report['income']);
        self::assertSame(40_000, $report['expense']);
        self::assertSame(60_000, $report['profit']);
        self::assertSame(
            [['categoryId' => 10, 'categoryName' => 'Продажи', 'amount' => 100_000]],
            $report['incomeByCategory'],
        );
        self::assertSame([], $report['warnings']);
    }

    public function testEbitdaWithoutAssetsAndTaxesEqualsProfit(): void
    {
        $this->transactions->periodTotals = [
            self::row(Transaction::TYPE_INCOME, 10, 'Продажи', '2026-09-05', 100_000),
            self::row(Transaction::TYPE_EXPENSE, 20, 'Аренда', '2026-09-10', 20_000),
        ];

        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertSame(80_000, $report['profit']);
        self::assertSame(80_000, $report['ebitda']);
        self::assertSame(80, $report['ebitdaMarginPercent']);
        self::assertSame(0, $report['amortization']);
        self::assertSame(0, $report['taxes']);
        self::assertSame([
            'amortizationIncluded' => true,
            'taxesIncluded' => true,
            'taxesBasis' => 'cash',
            'interestsIncluded' => false,
        ], $report['methodology']);
    }

    public function testEbitdaMarginIsNullWhenIncomeIsZero(): void
    {
        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertSame(0, $report['income']);
        self::assertSame(0, $report['ebitda']);
        self::assertNull($report['ebitdaMarginPercent']);
    }

    public function testEbitdaAddsAmortizationAndTaxes(): void
    {
        $this->transactions->periodTotals = [
            self::row(Transaction::TYPE_INCOME, 10, 'Продажи', '2026-09-05', 100_000),
        ];
        $this->depreciation->sums = [7 => ['amount' => 5_000, 'entries' => 1, 'from' => '2026-09-01', 'to' => '2026-09-30']];
        $this->taxes->result = ['taxAmount' => 6_000];

        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertSame(100_000, $report['profit']);
        self::assertSame(5_000, $report['amortization']);
        self::assertSame(6_000, $report['taxes']);
        self::assertSame(111_000, $report['ebitda']);
        self::assertSame(111, $report['ebitdaMarginPercent']);
        self::assertSame('2026-09-01', $this->taxes->lastFrom);
        self::assertSame('2026-09-30', $this->taxes->lastTo);
    }

    public function testEbitdaFiltersAmortizationByLegalEntity(): void
    {
        $this->assets->assets = [
            7 => self::asset(1),
            8 => self::asset(2),
        ];
        $this->depreciation->sums = [
            7 => ['amount' => 5_000, 'entries' => 1, 'from' => '2026-09-01', 'to' => '2026-09-30'],
            8 => ['amount' => 7_000, 'entries' => 1, 'from' => '2026-09-01', 'to' => '2026-09-30'],
        ];

        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
            null,
            null,
            [1],
        );

        self::assertSame(5_000, $report['amortization']);
        self::assertSame([1], $this->taxes->lastLegalEntityFilter);
    }

    public function testAccrualMethodAddsTaxBasisWarning(): void
    {
        $this->transactions->periodTotals = [
            self::row(Transaction::TYPE_INCOME, 10, 'Продажи', '2026-09-05', 100_000),
        ];
        $this->taxes->result = ['taxAmount' => 6_000];

        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
            null,
            null,
            null,
            null,
            'accrual',
        );

        self::assertSame(106_000, $report['ebitda']);
        self::assertSame('ebitda.tax_basis_cash', $report['warnings'][0]['code']);
        self::assertSame('2026-09-30', $report['warnings'][0]['date']);
    }

    public function testMissingTaxAmountProducesWarningAndZeroTax(): void
    {
        $this->transactions->periodTotals = [
            self::row(Transaction::TYPE_INCOME, 10, 'Продажи', '2026-09-05', 100_000),
        ];
        $this->taxes->result = [];

        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertSame(0, $report['taxes']);
        self::assertSame(100_000, $report['ebitda']);
        self::assertSame('ebitda.tax_amount_missing', $report['warnings'][0]['code']);
    }

    public function testAccrualMethodAddsIssuedInvoicesAndExcludesLinkedPayments(): void
    {
        $this->transactions->periodTotals = [
            // Непривязанная к счёту оплата: в accrual учитывается как есть.
            self::row(Transaction::TYPE_INCOME, 10, 'Продажи', '2026-09-05', 50_000),
            self::row(Transaction::TYPE_EXPENSE, 20, 'Аренда', '2026-09-10', 20_000),
        ];
        $this->invoices->issuedTotals = [
            new InvoicePeriodTotals('receivable', 'RUB', '2026-09-15', 2, 300_000),
            new InvoicePeriodTotals('payable', 'RUB', '2026-09-20', 1, 80_000),
        ];

        $report = $this->service->incomeStatement(
            new DateTimeImmutable('2026-09-01'),
            new DateTimeImmutable('2026-09-30'),
            null,
            null,
            null,
            null,
            'accrual',
        );

        self::assertSame('accrual', $report['method']);
        // Оплаты по счетам исключены из операций — иначе двойной счёт.
        self::assertTrue($this->transactions->lastUnlinkedOnly);
        self::assertSame(1, $this->invoices->issuedCalls);

        self::assertSame(350_000, $report['income']);
        self::assertSame(100_000, $report['expense']);
        self::assertSame(250_000, $report['profit']);

        // У счета нет категории — строка идёт как «Без категории».
        $uncategorizedIncome = array_values(array_filter(
            $report['incomeByCategory'],
            static fn (array $row): bool => $row['categoryId'] === null,
        ));
        self::assertCount(1, $uncategorizedIncome);
        self::assertSame('Без категории', $uncategorizedIncome[0]['categoryName']);
        self::assertSame(300_000, $uncategorizedIncome[0]['amount']);

        $uncategorizedExpense = array_values(array_filter(
            $report['expenseByCategory'],
            static fn (array $row): bool => $row['categoryId'] === null,
        ));
        self::assertCount(1, $uncategorizedExpense);
        self::assertSame(80_000, $uncategorizedExpense[0]['amount']);

        // Операции с категориями не смешаны со счетами.
        $categorizedIncome = array_values(array_filter(
            $report['incomeByCategory'],
            static fn (array $row): bool => $row['categoryId'] !== null,
        ));
        self::assertSame(50_000, $categorizedIncome[0]['amount']);
    }

    public function testBalanceSheetAccrualAddsReceivablesAndPayables(): void
    {
        $this->invoices->outstanding['receivable'] = [
            new CounterpartyOutstandingAggregate(1, 'RUB', 2, 120_000, 0, 0, 0, 0, 0),
        ];
        $this->invoices->outstanding['payable'] = [
            new CounterpartyOutstandingAggregate(2, 'RUB', 1, 50_000, 0, 0, 0, 0, 0),
        ];

        $report = $this->service->balanceSheet(
            new DateTimeImmutable('2026-09-30'),
            null,
            null,
            null,
            null,
            'accrual',
        );

        self::assertSame('accrual', $report['method']);
        // Кошельков и ОС нет — активы целиком из ДЗ.
        self::assertSame(120_000, $report['assets']);
        self::assertSame(120_000, $report['receivables']);
        self::assertSame(50_000, $report['payables']);
        self::assertSame(50_000, $report['liabilities']);
        self::assertSame(70_000, $report['equity']);
        self::assertSame([['currency' => 'RUB', 'amount' => 120_000]], $report['assetsByCurrency']);
        // Неполных пересчётов нет (RUB→RUB), историческая стоимость = 0.
        self::assertSame(0, $report['exchangeDifference']);
        self::assertSame(2, $this->invoices->outstandingCalls);
    }

    public function testBalanceSheetCashKeepsNoObligations(): void
    {
        $report = $this->service->balanceSheet(
            new DateTimeImmutable('2026-09-30'),
        );

        self::assertSame('cash', $report['method']);
        // Дебиторка/кредиторка не запрашивались вовсе.
        self::assertSame(0, $this->invoices->outstandingCalls);
        self::assertSame(0, $report['receivables']);
        self::assertSame(0, $report['payables']);
        self::assertSame(0, $report['liabilities']);
        self::assertSame(0, $report['assets']);
        self::assertSame(0, $report['equity']);
    }

    private static function asset(int $legalEntityId): FixedAsset
    {
        return new FixedAsset(
            'ОС ' . $legalEntityId,
            'INV-' . $legalEntityId,
            new DateTimeImmutable('2026-01-01'),
            100_000,
            0,
            12,
            DepreciationMethod::LINEAR,
            null,
            null,
            null,
            $legalEntityId,
        );
    }

    /**
     * @return TransactionPeriodTotals
     */
    private static function row(string $type, int $categoryId, string $categoryName, string $date, int $total): TransactionPeriodTotals
    {
        return new TransactionPeriodTotals($type, $categoryId, $categoryName, 'RUB', $date, $total, 1);
    }
}


final class FakeTransactionRepository implements \App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface
{
    /**
     * @var list<\App\Module\Transaction\Domain\ValueObject\TransactionPeriodTotals>
     */
    public array $periodTotals = [];

    /** Последний переданный флаг unlinkedOnly (null — метод не вызывался). */
    public ?bool $lastUnlinkedOnly = null;
    public function findById(int $id): ?\App\Module\Transaction\Domain\Entity\Transaction { return null; }
    public function findByIds(array $ids): array { return []; }
    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array { return []; }
    public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, ?int $walletId = null, ?string $type = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, ?int $projectId = null, bool $includeDeleted = false, ?array $allowedWalletIds = null, ?array $legalEntityFilter = null, ?int $departmentId = null, ?int $amountFrom = null, ?int $amountTo = null, ?int $categoryId = null, ?int $counterpartyId = null, ?int $employeeId = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function findWithDeleted(int $id): ?\App\Module\Transaction\Domain\Entity\Transaction { return null; }
    public function findByWallet(int $walletId, bool $includeDeleted = false): array { return []; }
    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array { return []; }
    public function findByWalletAndPeriod(int $walletId, DateTimeImmutable $from, DateTimeImmutable $to, bool $includeDeleted = false): array { return []; }
    public function findByCategory(int $categoryId): array { return []; }
    public function findByWalletUpTo(int $walletId, DateTimeImmutable $asOf): array { return []; }
    public function findExpensesByPeriod(?int $categoryId, DateTimeImmutable $from, DateTimeImmutable $to): array { return []; }
    public function findExpensesByProject(int $projectId, DateTimeImmutable $from, DateTimeImmutable $to): array { return []; }
    public function findByTransferGroup(int $transferGroupId, bool $includeDeleted = false): array { return []; }
    public function findByCounterparty(int $counterpartyId): array { return []; }
    public function findByInvoice(int $invoiceId): array { return []; }
    public function save(\App\Module\Transaction\Domain\Entity\Transaction $transaction): void {}
    public function delete(\App\Module\Transaction\Domain\Entity\Transaction $transaction): void {}
    public function restore(\App\Module\Transaction\Domain\Entity\Transaction $transaction): void {}
    public function aggregatePeriodTotals(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
        bool $unlinkedOnly = false,
            ?int $departmentId = null,
    ): array {
        $this->lastUnlinkedOnly = $unlinkedOnly;

        return $this->periodTotals;
    }
    public function aggregateCategoryBalanceAsOf(DateTimeImmutable $asOf, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function aggregateCategoryTurnover(DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function findByCategoryAndPeriod(int $categoryId, DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function aggregatePeriodVat(DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function aggregateInOutByDate(DateTimeImmutable $from, DateTimeImmutable $to, ?int $walletId = null, ?array $legalEntityFilter = null): array { return []; }
    public function aggregateExpenseStatsByCategory(DateTimeImmutable $from, DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
    public function aggregateExpenseStatsByCounterparty(DateTimeImmutable $from, DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
    public function aggregateExpenseDailyCountsByCategory(DateTimeImmutable $from, DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
    public function aggregateExpenseDailyCountsByCounterparty(DateTimeImmutable $from, DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
    public function findExpenseCandidates(DateTimeImmutable $from, DateTimeImmutable $to, ?int $categoryId = null, ?int $counterpartyId = null, ?array $legalEntityFilter = null): array { return []; }
    public function findVatRetroCandidates(DateTimeImmutable $from, DateTimeImmutable $to, int $limit): array { return []; }
    public function aggregateTurnoverByCounterparty(DateTimeImmutable $from, DateTimeImmutable $to, ?array $walletIds = null): array { return []; }
    public function aggregateByCounterpartyPeriod(DateTimeImmutable $from, DateTimeImmutable $to, ?array $counterpartyIds = null, ?array $walletIds = null, ?int $projectId = null, ?array $legalEntityFilter = null): array { return []; }
    public function firstIncomeByCounterparty(?array $legalEntityFilter = null): array { return []; }
    public function aggregateExpenseByCategoryType(DateTimeImmutable $from, DateTimeImmutable $to, string $categoryType, ?array $legalEntityFilter = null): array { return []; }
    public function sumSignedByWallet(int $walletId): int { return 0; }
    public function sumSignedByWalletInPeriod(int $walletId, DateTimeImmutable $from, DateTimeImmutable $to): int { return 0; }
    public function sumSignedByWalletsUpTo(?DateTimeImmutable $asOf = null, ?int $walletId = null, ?int $projectId = null, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function aggregateSignedByWalletDateUpTo(DateTimeImmutable $asOf, ?int $projectId = null, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function sumExpensesTotal(?int $categoryId, DateTimeImmutable $from, DateTimeImmutable $to, ?int $projectId = null, ?array $legalEntityFilter = null): int { return 0; }
    public function sumByTypeInPeriod(string $type, DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null): int { return 0; }
}

final class FakeInvoiceRepository implements \App\Module\Invoice\Domain\Repository\InvoiceRepositoryInterface
{
    /**
     * @var list<\App\Module\Invoice\Domain\ValueObject\InvoicePeriodTotals>
     */
    public array $issuedTotals = [];

    public int $issuedCalls = 0;

    /**
     * @var array<string, list<\App\Module\Invoice\Domain\ValueObject\CounterpartyOutstandingAggregate>>
     */
    public array $outstanding = [];

    public int $outstandingCalls = 0;
    public function findById(int $id): ?\App\Module\Invoice\Domain\Entity\Invoice { return null; }
    public function findByIdForUpdate(int $id): ?\App\Module\Invoice\Domain\Entity\Invoice { return null; }
    public function findWithDeleted(int $id): ?\App\Module\Invoice\Domain\Entity\Invoice { return null; }
    public function findByCounterparty(int $counterpartyId): array { return []; }
    public function findOverdue(DateTimeImmutable $asOf): array { return []; }
    public function findUnpaid(): array { return []; }
    public function findByContract(int $contractId): array { return []; }
    public function findByDealId(int $dealId): array { return []; }
    public function findAll(?string $kind = null, ?string $status = null, ?int $counterpartyId = null, ?int $contractId = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, bool $includeDeleted = false, ?int $departmentId = null, ?int $dealId = null): array { return []; }
    public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, ?string $kind = null, ?string $status = null, ?int $counterpartyId = null, ?int $contractId = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, bool $includeDeleted = false, ?array $legalEntityFilter = null, ?array $allowedProjectIds = null, ?int $departmentId = null, ?string $q = null, array $counterpartyIds = [], array $contactIds = [], ?string $sort = null, ?string $order = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function existsNumber(?int $counterpartyId, string $number, ?int $exceptId = null, ?int $contactId = null): bool { return false; }
    public function save(\App\Module\Invoice\Domain\Entity\Invoice $invoice): void {}
    public function delete(\App\Module\Invoice\Domain\Entity\Invoice $invoice): void {}
    public function restore(\App\Module\Invoice\Domain\Entity\Invoice $invoice): void {}
    public function aggregateOutstandingByCounterparty(
        DateTimeImmutable $asOf,
        string $kind,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
            ?int $departmentId = null,
    ): array {
        $this->outstandingCalls++;

        return $this->outstanding[$kind] ?? [];
    }
    public function aggregateIssuedByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $projectId = null,
        ?array $legalEntityFilter = null,
            ?int $departmentId = null,
    ): array {
        $this->issuedCalls++;

        return $this->issuedTotals;
    }
    public function aggregateOutstandingDueUpTo(DateTimeImmutable $dueUpTo, string $kind, ?array $legalEntityFilter = null): array { return []; }
}

final class FakeSettingsService implements \App\Module\Settings\Domain\Service\SettingsServiceInterface
{
    public function getVatRate(): int { return 0; }
    public function setVatRate(int $rate): void {}
    public function getDefaultCurrency(): string { return 'RUB'; }
    public function setDefaultCurrency(string $currency): void {}
    public function getExportFormat(): string { return ''; }
    public function setExportFormat(string $format): void {}
    public function getBudgetWarningThreshold(): int { return 0; }
    public function getVatRetroRules(): array { return []; }
    public function has(string $key): bool { return false; }
    public function get(string $key): string|int { return ''; }
    public function set(string $key, string|int $value): void {}
    public function reset(string $key): void {}
    public function all(): array { return []; }
    public function describe(string $key): array { return []; }
}

final class FakeWalletRepository implements \App\Module\Wallet\Domain\Repository\WalletRepositoryInterface
{
    public function findById(int $id): ?\App\Module\Wallet\Domain\Entity\Wallet { return null; }
    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array { return []; }
    public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, bool $includeDeleted = false, ?array $allowedIds = null, ?array $legalEntityFilter = null, ?int $departmentId = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function findActive(): array { return []; }
    public function findWithDeleted(int $id): ?\App\Module\Wallet\Domain\Entity\Wallet { return null; }
    public function save(\App\Module\Wallet\Domain\Entity\Wallet $wallet): void {}
    public function delete(\App\Module\Wallet\Domain\Entity\Wallet $wallet): void {}
    public function restore(\App\Module\Wallet\Domain\Entity\Wallet $wallet): void {}
}

final class FakeCounterpartyRepository implements \App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface
{
    public function findById(int $id): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function findWithDeleted(int $id): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function findByExternalId(?string $externalId): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function findByInn(?string $inn): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }

    public function findByPhone(?string $phone): ?\App\Module\Counterparty\Domain\Entity\Counterparty
    {
        return null;
    }

    public function findByEmail(?string $email): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function findByOgrn(?string $ogrn): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function findMergeCandidates(?string $inn, ?string $ogrn, ?string $name): array { return []; }
    public function findAllActive(): array { return []; }
    public function findByMergedInto(int $canonicalId): array { return []; }
    public function isMerged(int $id): bool { return false; }

    public function existsEmail(string $email, ?int $exceptId = null): bool { return false; }
    public function findByName(?string $name): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function findByCompositeKey(?string $inn, ?string $accountNumber): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function save(\App\Module\Counterparty\Domain\Entity\Counterparty $counterparty): void {}
    public function delete(\App\Module\Counterparty\Domain\Entity\Counterparty $counterparty): void {}
    public function restore(\App\Module\Counterparty\Domain\Entity\Counterparty $counterparty): void {}
    public function searchPage(\App\Shared\Api\Pagination\PaginationParams $params, string $query, ?string $role = null, bool $includeDeleted = false, ?int $legalEntityId = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function resolveForOperation(?string $inn, ?string $name, ?string $email = null, ?string $ogrn = null): ?\App\Module\Counterparty\Domain\Entity\Counterparty { return null; }
    public function deleteAll(): void {}
}

final class AccrualFakeCurrencyService implements \App\Module\Currency\Domain\Service\CurrencyServiceInterface
{
    public function getRate(string $from, string $to, DateTimeImmutable $date): ?int { return null; }
    public function convert(int $amount, string $from, string $to, DateTimeImmutable $date): int { return 0; }
    public function listRates(\App\Shared\Api\Pagination\PaginationParams $params, ?string $currency = null, ?string $baseCurrency = null, ?DateTimeImmutable $date = null, ?string $source = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function saveManualRate(string $currency, string $baseCurrency, int $rate, DateTimeImmutable $rateDate): \App\Module\Currency\Domain\Entity\CurrencyRate { throw new \RuntimeException('not implemented'); }
    public function findById(int $id): ?\App\Module\Currency\Domain\Entity\CurrencyRate { return null; }
    public function updateManualRate(int $id, int $rate, ?DateTimeImmutable $rateDate = null): \App\Module\Currency\Domain\Entity\CurrencyRate { throw new \RuntimeException('not implemented'); }
    public function deleteRate(int $id): void {}
    public function importCbrRates(DateTimeImmutable $date): array { return []; }
    public function listCurrencies(bool $onlyActive = false): array { return []; }
    public function findCurrency(string $code): ?\App\Module\Currency\Domain\Entity\Currency { return null; }
    public function createCurrency(string $code, string $name, ?string $symbol = null, int $minorUnits = 2, bool $isActive = true, int $sortOrder = 0): \App\Module\Currency\Domain\Entity\Currency { throw new \RuntimeException('not implemented'); }
    public function updateCurrency(string $code, array $data): \App\Module\Currency\Domain\Entity\Currency { throw new \RuntimeException('not implemented'); }
    public function deleteCurrency(string $code): void {}
    public function listCodes(): array { return []; }
    public function getMinorUnits(string $code): int { return 2; }
}

final class FakeCurrencyRateRepository implements \App\Module\Currency\Domain\Repository\CurrencyRateRepositoryInterface
{
    public function findById(int $id): ?\App\Module\Currency\Domain\Entity\CurrencyRate { return null; }
    public function findByPairAndDate(string $currency, string $baseCurrency, DateTimeImmutable $rateDate): ?\App\Module\Currency\Domain\Entity\CurrencyRate { return null; }
    public function findLatest(string $currency, string $baseCurrency, DateTimeImmutable $onOrBefore): ?\App\Module\Currency\Domain\Entity\CurrencyRate { return null; }
    public function findBaseCurrencies(string $currency, DateTimeImmutable $onOrBefore): array { return []; }
    public function findPreloadRows(string $baseCurrency, DateTimeImmutable $onOrBefore): array { return []; }
    public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, ?string $currency = null, ?string $baseCurrency = null, ?DateTimeImmutable $date = null, ?string $source = null, ?int $departmentId = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function save(\App\Module\Currency\Domain\Entity\CurrencyRate $rate): void {}
    public function delete(\App\Module\Currency\Domain\Entity\CurrencyRate $rate): void {}
    public function deleteAll(): void {}
}

final class FakeVatInvoiceRepository implements \App\Module\Vat\Domain\Repository\VatInvoiceRepositoryInterface
{
    public function findById(int $id): ?\App\Module\Vat\Domain\Entity\VatInvoice { return null; }
    public function findWithDeleted(int $id): ?\App\Module\Vat\Domain\Entity\VatInvoice { return null; }
    public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, ?string $kind = null, ?string $status = null, ?int $counterpartyId = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, bool $includeDeleted = false, ?int $departmentId = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function findByPeriod(DateTimeImmutable $from, DateTimeImmutable $to, ?string $kind = null): array { return []; }
    public function findByCounterparty(int $counterpartyId): array { return []; }
    public function existsNumber(string $number, ?int $exceptId = null): bool { return false; }
    public function save(\App\Module\Vat\Domain\Entity\VatInvoice $invoice): void {}
    public function delete(\App\Module\Vat\Domain\Entity\VatInvoice $invoice): void {}
    public function restore(\App\Module\Vat\Domain\Entity\VatInvoice $invoice): void {}
    public function aggregateBookTotals(DateTimeImmutable $from, DateTimeImmutable $to, string $kind): array { return []; }
}

final class FakeFixedAssetRepository implements \App\Module\FixedAsset\Domain\Repository\FixedAssetRepositoryInterface
{
    /** @var array<int, FixedAsset> */
    public array $assets = [];

    public function findById(int $id): ?\App\Module\FixedAsset\Domain\Entity\FixedAsset { return $this->assets[$id] ?? null; }
    public function findWithDeleted(int $id): ?\App\Module\FixedAsset\Domain\Entity\FixedAsset { return null; }
    public function findAll(?string $status = null, ?string $method = null, ?int $walletId = null, ?int $projectId = null, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, ?string $status = null, ?string $method = null, ?int $walletId = null, ?array $legalEntityFilter = null, ?int $departmentId = null): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function findActiveForDepreciation(?DateTimeImmutable $asOf = null): array { return []; }
    public function existsInventoryNumber(string $inventoryNumber, ?int $exceptId = null): bool { return false; }
    public function save(\App\Module\FixedAsset\Domain\Entity\FixedAsset $asset): void {}
    public function deleteAll(): void {}
    public function delete(\App\Module\FixedAsset\Domain\Entity\FixedAsset $asset): void {}
    public function restore(\App\Module\FixedAsset\Domain\Entity\FixedAsset $asset): void {}
}

final class FakeDepreciationEntryRepository implements \App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface
{
    /** @var array<int, array{amount: int, entries: int, from: string, to: string}> */
    public array $sums = [];

    public function findByAsset(int $assetId): array { return []; }
    public function existsForPeriod(int $assetId, DateTimeImmutable $periodStart): bool { return false; }
    public function countByAsset(int $assetId): int { return 0; }
    public function sumByAssets(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array { return $this->sums; }
    public function save(\App\Module\FixedAsset\Domain\Entity\DepreciationEntry $entry): void {}
    public function deleteAll(): void {}
}

final class FakePayrollPaymentRepository implements \App\Module\Payroll\Domain\Repository\PayrollPaymentRepositoryInterface
{
    public function findById(int $id): ?\App\Module\Payroll\Domain\Entity\PayrollPayment { return null; }
    public function findByIdForUpdate(int $id): ?\App\Module\Payroll\Domain\Entity\PayrollPayment { return null; }
    public function findAll(?int $employeeId = null, ?string $status = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, ?int $departmentId = null): array { return []; }
    public function findPage(\App\Shared\Api\Pagination\PaginationParams $params, ?int $employeeId = null, ?string $status = null, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null, ?string $sort = null, string $order = 'asc'): \App\Shared\Api\Pagination\PaginatedResult { return \App\Shared\Api\Pagination\PaginatedResult::empty(1, 50); }
    public function findOverlapping(DateTimeImmutable $from, DateTimeImmutable $to): array { return []; }
    public function existsForEmployeeAndPeriod(int $employeeId, DateTimeImmutable $periodStart, DateTimeImmutable $periodEnd): bool { return false; }
    public function findYearForEmployee(int $employeeId, int $year, ?int $excludeId = null): array { return []; }
    public function hasPayments(int $employeeId): bool { return false; }
    public function save(\App\Module\Payroll\Domain\Entity\PayrollPayment $payment): void {}
    public function delete(\App\Module\Payroll\Domain\Entity\PayrollPayment $payment): void {}
    public function deleteAll(): void {}
    public function aggregateOverlapping(DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null, ?int $departmentId = null): array { return []; }
    public function aggregateUnpaidNet(DateTimeImmutable $from, DateTimeImmutable $to, ?array $legalEntityFilter = null): array { return []; }
    public function findByEmployeeForUpdate(int $employeeId): array { return []; }
}

final class FakeTaxService implements TaxServiceInterface
{
    /** @var array<string, mixed> */
    public array $result = ['taxAmount' => 0];

    public ?string $lastFrom = null;

    public ?string $lastTo = null;

    /** @var int|list<int>|null */
    public int|array|null $lastLegalEntityFilter = null;

    public function calculate(string $from, string $to, int|array|null $legalEntityId = null): array
    {
        $this->lastFrom = $from;
        $this->lastTo = $to;
        $this->lastLegalEntityFilter = $legalEntityId;

        return $this->result;
    }

    public function consolidated(string $from, string $to, int|array|null $legalEntityId = null): array
    {
        return [];
    }
}

/** Фейковый репозиторий категорий: отдаёт заданную категорию по id. */
final class FakeCategoryRepository implements \App\Module\Category\Domain\Repository\CategoryRepositoryInterface
{
    public ?\App\Module\Category\Domain\Entity\Category $category = null;

    public function findById(int $id): ?\App\Module\Category\Domain\Entity\Category
    {
        return $this->category;
    }

    public function findAll(bool $includeDeleted = false, ?int $departmentId = null): array
    {
        return $this->category === null ? [] : [$this->category];
    }

    public function findPage(
        \App\Shared\Api\Pagination\PaginationParams $params,
        ?string $type = null,
        bool $includeDeleted = false,
            ?int $departmentId = null,
    ): \App\Shared\Api\Pagination\PaginatedResult {
        return \App\Shared\Api\Pagination\PaginatedResult::empty();
    }

    public function findChildren(int $parentId): array
    {
        return [];
    }

    public function findRoot(): array
    {
        return [];
    }

    public function findByNameAndType(string $name, string $type): ?\App\Module\Category\Domain\Entity\Category
    {
        return null;
    }

    public function findWithDeleted(int $id): ?\App\Module\Category\Domain\Entity\Category
    {
        return $this->findById($id);
    }

    public function save(\App\Module\Category\Domain\Entity\Category $category): void
    {
        $this->category = $category;
    }

    public function delete(\App\Module\Category\Domain\Entity\Category $category): void
    {
    }

    public function restore(\App\Module\Category\Domain\Entity\Category $category): void
    {
    }
}
