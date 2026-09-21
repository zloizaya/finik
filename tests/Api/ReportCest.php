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
            '2026-09-05',
            $incomeCategoryId,
        );
        $expenseId = $this->createTransaction(
            $I,
            $walletId,
            'expense',
            40000,
            '2026-09-10',
            $expenseCategoryId,
        );
        $outsideId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            99000,
            '2026-08-20',
            $incomeCategoryId,
        );

        $I->sendGET('/reports/income-statement?from=2026-09-01&to=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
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
            '2026-09-05',
            $incomeCategoryId,
        );
        $expenseId = $this->createTransaction(
            $I,
            $fromWalletId,
            'expense',
            20000,
            '2026-09-10',
            $expenseCategoryId,
        );

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'amount' => 10000,
            'date' => '2026-09-12',
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transferId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];

        $I->sendGET('/reports/cash-flow?from=2026-09-01&to=2026-09-30');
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
            '2026-09-05',
            $incomeCategoryId,
        );
        $expenseId = $this->createTransaction(
            $I,
            $walletId,
            'expense',
            45000,
            '2026-09-10',
            $expenseCategoryId,
        );
        $afterDateId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            33000,
            '2026-10-01',
            $incomeCategoryId,
        );

        $I->sendGET('/reports/balance-sheet?asOf=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'asOf' => '2026-09-30',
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
}