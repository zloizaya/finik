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

final readonly class TransactionCest
{
    private function createWalletAndIncomeCategory(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк для теста', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    public function createIncomeTransaction(ApiTester $I): void
    {
        $walletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 150000,
            'date' => '2026-09-01',
            'categoryId' => 9,
            'description' => 'Оплата по счёту',
            'vatRate' => 20,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'type' => 'income',
                'amount' => 150000,
                'walletId' => $walletId,
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/transactions/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupWallet($I, $walletId);
    }

    public function filtersTransactionsByAmount(ApiTester $I): void
    {
        $walletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 150000,
            'date' => '2026-09-01',
            'description' => 'Фильтр по сумме',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/transactions?walletId={$walletId}&amountFrom=150000&amountTo=150000");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'total' => 1,
                'items' => [
                    [
                        'amount' => 150000,
                        'createdByType' => 'user',
                    ],
                ],
            ],
        ]);

        $I->sendGET("/transactions?walletId={$walletId}&amountFrom=150001");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['total' => 0]]);

        $I->sendDELETE("/transactions/{$transactionId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupWallet($I, $walletId);
    }

    public function createExpenseCategoryMismatchFails(ApiTester $I): void
    {
        $walletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 100,
            'date' => '2026-09-01',
            'categoryId' => 9,
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanupWallet($I, $walletId);
    }

    public function createTransactionValidationFails(ApiTester $I): void
    {
        $walletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 0,
            'date' => '01-09-2026',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanupWallet($I, $walletId);
    }

    public function transferUpdatesBalances(ApiTester $I): void
    {
        $fromWalletId = $this->createWalletAndIncomeCategory($I);
        $toWalletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $fromWalletId,
            'amount' => 100000,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $incomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => 40000,
            'date' => '2026-09-03',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseIsJson();

        $outgoingId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];

        $I->sendGET("/wallets/{$fromWalletId}/balance");
        $I->seeResponseContainsJson(['data' => ['balance' => 60000]]);

        $I->sendGET("/wallets/{$toWalletId}/balance");
        $I->seeResponseContainsJson(['data' => ['balance' => 40000]]);

        $I->sendDELETE("/transactions/{$outgoingId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/wallets/{$fromWalletId}/balance");
        $I->seeResponseContainsJson(['data' => ['balance' => 100000]]);

        $I->sendGET("/wallets/{$toWalletId}/balance");
        $I->seeResponseContainsJson(['data' => ['balance' => 0]]);

        $I->sendDELETE("/transactions/{$incomeId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupWallet($I, $fromWalletId);
        $this->cleanupWallet($I, $toWalletId);
    }

    public function transferToSameWalletFails(ApiTester $I): void
    {
        $walletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $walletId,
            'toWalletId' => $walletId,
            'amount' => 100,
            'date' => '2026-09-03',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanupWallet($I, $walletId);
    }

    public function updateTransaction(ApiTester $I): void
    {
        $walletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 32000,
            'date' => '2026-09-02',
            'description' => 'Продукты',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/transactions/{$id}", ['amount' => 1000, 'description' => 'Хлеб']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['amount' => 1000, 'description' => 'Хлеб']]);

        $I->sendDELETE("/transactions/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupWallet($I, $walletId);
    }

    public function updateTransferFails(ApiTester $I): void
    {
        $fromWalletId = $this->createWalletAndIncomeCategory($I);
        $toWalletId = $this->createWalletAndIncomeCategory($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => 100,
            'date' => '2026-09-03',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $outgoingId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];

        $I->sendPATCH("/transactions/{$outgoingId}", ['amount' => 200]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/transactions/{$outgoingId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupWallet($I, $fromWalletId);
        $this->cleanupWallet($I, $toWalletId);
    }

    public function viewNotFound(ApiTester $I): void
    {
        $I->sendGET('/transactions/999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    private function cleanupWallet(ApiTester $I, int $walletId): void
    {
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}