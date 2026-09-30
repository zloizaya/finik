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

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;

final readonly class ReportCest
{
    /**
     * Отчёты агрегируют по всей БД, а сиды (`db:seed`) добавляют контрагентов со
     * счетами. `_after` чистит справочник после каждого теста, но без `_before`
     * первый тест прогоня видел бы сидовые данные — а порядок тестов случайный
     * (`shuffle: true`), и суммы жёстко зашиты в проверках.
     */
    public function _before(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function incomeStatementTotalsAndCategoryBreakdown(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Кошелёк P&L');
        $incomeCategoryId = $this->createCategory($I, 'ТестДоход', 'income');
        $expenseCategoryId = $this->createCategory($I, 'ТестРасход', 'expense');

        $incomeId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            120000,
            '2031-02-05',
            $incomeCategoryId,
        );
        $expenseId = $this->createTransaction(
            $I,
            $walletId,
            'expense',
            40000,
            '2031-02-10',
            $expenseCategoryId,
        );
        $outsideId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            99000,
            '2031-01-31',
            $incomeCategoryId,
        );

        // Отчётные агрегаты глобальные, поэтому каждый отчётный сценарий берёт
        // свой месяц (2031-02 / 2031-03 / 2031-04), а не общий с остальными.
        $I->sendGET('/reports/income-statement?from=2031-02-01&to=2031-02-28');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'period' => ['from' => '2031-02-01', 'to' => '2031-02-28'],
                'income' => 120000,
                'expense' => 40000,
                'profit' => 80000,
                'incomeByCategory' => [
                    ['categoryName' => 'ТестДоход', 'amount' => 120000],
                ],
                'expenseByCategory' => [
                    ['categoryName' => 'ТестРасход', 'amount' => 40000],
                ],
            ],
        ]);

        $this->cleanup(
            $I,
            [$incomeId, $expenseId, $outsideId],
            [$incomeCategoryId, $expenseCategoryId],
            $walletId,
        );
    }

    public function cashFlowIgnoresTransfers(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I, 'CashFlow A');
        $toWalletId = $this->createWallet($I, 'CashFlow B');
        $incomeCategoryId = $this->createCategory($I, 'ТестДоход2', 'income');
        $expenseCategoryId = $this->createCategory($I, 'ТестРасход2', 'expense');

        $incomeId = $this->createTransaction(
            $I,
            $fromWalletId,
            'income',
            50000,
            '2031-03-05',
            $incomeCategoryId,
        );
        $expenseId = $this->createTransaction(
            $I,
            $fromWalletId,
            'expense',
            20000,
            '2031-03-10',
            $expenseCategoryId,
        );

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'amount' => 10000,
            'date' => '2031-03-12',
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transferId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];

        $I->sendGET('/reports/cash-flow?from=2031-03-01&to=2031-03-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['operating' => 30000, 'investing' => 0, 'financing' => 0, 'netChange' => 30000],
        ]);

        $I->sendDELETE("/transactions/{$transferId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanup(
            $I,
            [$incomeId, $expenseId],
            [$incomeCategoryId, $expenseCategoryId],
            $fromWalletId,
            $toWalletId,
        );
    }

    public function balanceSheetAggregatesWalletBalances(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Баланс кошелёк');
        $incomeCategoryId = $this->createCategory($I, 'ТестДоход3', 'income');
        $expenseCategoryId = $this->createCategory($I, 'ТестРасход3', 'expense');

        $incomeId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            150000,
            '2031-04-05',
            $incomeCategoryId,
        );
        $expenseId = $this->createTransaction(
            $I,
            $walletId,
            'expense',
            45000,
            '2031-04-10',
            $expenseCategoryId,
        );
        $afterDateId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            33000,
            '2031-05-01',
            $incomeCategoryId,
        );

        $I->sendGET('/reports/balance-sheet?asOf=2031-04-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'asOf' => '2031-04-30',
                'liabilities' => 0,
                'wallets' => [
                    ['name' => 'Баланс кошелёк', 'currency' => 'RUB', 'balance' => 105000],
                ],
            ],
        ]);
        $I->canSeeResponseJsonMatchesJsonPath('$.data.assets');
        $I->canSeeResponseJsonMatchesJsonPath('$.data.equity');

        $this->cleanup(
            $I,
            [$incomeId, $expenseId, $afterDateId],
            [$incomeCategoryId, $expenseCategoryId],
            $walletId,
        );
    }

    public function reportPeriodValidationFails(ApiTester $I): void
    {
        $I->sendGET('/reports/income-statement');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/reports/cash-flow?from=2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/reports/income-statement?from=not-a-date&to=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/reports/income-statement?from=2026-09-30&to=2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function balanceSheetValidationFails(ApiTester $I): void
    {
        $I->sendGET('/reports/balance-sheet');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/reports/balance-sheet?asOf=bad-date');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function receivablesReportShowsWhoOwes(ApiTester $I): void
    {
        $cpA = $this->createCounterparty($I, 'Должник А - Отчёт');
        $cpB = $this->createCounterparty($I, 'Должник Б - Отчёт');

        $a1 = $this->createInvoice($I, 'ДБТА-1', $cpA, 'receivable', 100000, null, true);
        $a2 = $this->createInvoice($I, 'ДБТА-2', $cpA, 'receivable', 50000, '2026-08-01', true);
        $b1 = $this->createInvoice($I, 'ДБТБ-1', $cpB, 'receivable', 200000, '2026-09-22', true);
        $draft = $this->createInvoice($I, 'ДБТА-ЧЕРН', $cpA, 'receivable', 70000);
        $cancelled = $this->createInvoice($I, 'ДБТБ-ОТМ', $cpB, 'receivable', 90000);
        $I->sendPOST("/invoices/{$cancelled}/cancel");
        $I->seeResponseCodeIs(HttpCode::OK);
        $payable = $this->createInvoice($I, 'ДБТБ-ВХ', $cpB, 'payable', 60000);

        $I->sendGET('/reports/receivables?asOf=2026-09-23');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'receivable',
                'total' => 350000,
                'byCounterparty' => [
                    ['counterpartyName' => 'Должник А - Отчёт', 'amount' => 150000, 'overdueAmount' => 50000],
                    ['counterpartyName' => 'Должник Б - Отчёт', 'amount' => 200000, 'overdueAmount' => 200000],
                ],
            ],
        ]);

        $this->cleanupInvoicesContracts($I, [$a1, $a2, $b1, $draft, $cancelled, $payable]);
    }

    public function payablesReportShowsOwedToCounterparties(ApiTester $I): void
    {
        $cpA = $this->createCounterparty($I, 'Поставщик А - Отчёт');
        $cpB = $this->createCounterparty($I, 'Поставщик Б - Отчёт');

        $p1 = $this->createInvoice($I, 'КРДТА-1', $cpA, 'payable', 120000, null, true);
        $p2 = $this->createInvoice($I, 'КРДТА-2', $cpA, 'payable', 30000, '2026-08-01', true);
        $p3 = $this->createInvoice($I, 'КРДТБ-1', $cpB, 'payable', 80000, '2026-09-25', true);
        $receivable = $this->createInvoice($I, 'КРДТА-ВХ', $cpA, 'receivable', 50000, null, true);

        $I->sendGET('/reports/payables?asOf=2026-09-23');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'payable',
                'total' => 230000,
                'byCounterparty' => [
                    ['counterpartyName' => 'Поставщик А - Отчёт', 'amount' => 150000, 'overdueAmount' => 30000],
                    ['counterpartyName' => 'Поставщик Б - Отчёт', 'amount' => 80000, 'overdueAmount' => 0],
                ],
            ],
        ]);

        $this->cleanupInvoicesContracts($I, [$p1, $p2, $p3, $receivable]);
    }

    public function agingReportBucketsByOverdueDays(ApiTester $I): void
    {
        $cp = $this->createCounterparty($I, 'Просрочка - Отчёт');

        $b1 = $this->createInvoice($I, 'AGE-1', $cp, 'receivable', 101000, '2026-09-10', true);
        $b2 = $this->createInvoice($I, 'AGE-2', $cp, 'receivable', 102000, '2026-08-01', true);
        $b3 = $this->createInvoice($I, 'AGE-3', $cp, 'receivable', 103000, '2026-07-10', true);
        $b4 = $this->createInvoice($I, 'AGE-4', $cp, 'receivable', 104000, '2026-06-01', true);
        $future = $this->createInvoice($I, 'AGE-5', $cp, 'receivable', 105000, '2026-10-20', true);

        $I->sendGET('/reports/aging?asOf=2026-09-30&kind=receivable');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'kind' => 'receivable',
                'total' => 515000,
                'byCounterparty' => [
                    [
                        'counterpartyName' => 'Просрочка - Отчёт',
                        'amount' => 515000,
                        'overdueAmount' => 410000,
                        'buckets' => ['d0_30' => 101000, 'd31_60' => 102000, 'd61_90' => 103000, 'd90plus' => 104000],
                    ],
                ],
            ],
        ]);

        $this->cleanupInvoicesContracts($I, [$b1, $b2, $b3, $b4, $future]);
    }

    public function arApReportsEmptyWhenNoInvoices(ApiTester $I): void
    {
        $I->sendGET('/reports/receivables?asOf=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0, 'byCounterparty' => []]]);

        $I->sendGET('/reports/payables?asOf=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 0, 'byCounterparty' => []]]);
    }

    public function arApReportValidationFails(ApiTester $I): void
    {
        $I->sendGET('/reports/receivables');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/reports/receivables?asOf=bad-date');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/aging?asOf=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/aging?asOf=2026-09-30&kind=bogus');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    private function createWallet(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => $name, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createCategory(ApiTester $I, string $name, string $type): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => $name, 'type' => $type]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createTransaction(
        ApiTester $I,
        int $walletId,
        string $type,
        int $amount,
        string $date,
        int $categoryId,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => $type,
            'amount' => $amount,
            'date' => $date,
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'description' => 'Тест',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function cleanup(
        ApiTester $I,
        array $transactionIds,
        array $categoryIds,
        int ...$walletIds,
    ): void {
        foreach ($transactionIds as $transactionId) {
            $I->sendDELETE("/transactions/{$transactionId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        foreach ($categoryIds as $categoryId) {
            $I->sendDELETE("/categories/{$categoryId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        foreach ($walletIds as $walletId) {
            $I->sendDELETE("/wallets/{$walletId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createInvoice(
        ApiTester $I,
        string $number,
        int $counterpartyId,
        string $kind,
        int $amount,
        ?string $dueAt = null,
        bool $send = false,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/invoices', [
            'number' => $number,
            'counterpartyId' => $counterpartyId,
            'kind' => $kind,
            'issuedAt' => '2026-09-01',
            'dueAt' => $dueAt,
            'amount' => $amount,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        if ($send) {
            $I->sendPOST("/invoices/{$invoiceId}/send");
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        return $invoiceId;
    }

    /** @param list<int> $invoiceIds */
    private function cleanupInvoicesContracts(ApiTester $I, array $invoiceIds): void
    {
        foreach ($invoiceIds as $invoiceId) {
            $I->sendDELETE("/invoices/{$invoiceId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }
}