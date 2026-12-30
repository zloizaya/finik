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

final readonly class PaymentScheduleCest
{
    public function createScheduledPayment(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'out',
            'description' => 'Аренда офиса',
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'dueDate' => '2026-10-15',
                'amount' => 50000,
                'direction' => 'out',
                'status' => 'planned',
                'outstanding' => 50000,
                'description' => 'Аренда офиса',
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->sendDELETE("/scheduled-payments/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createScheduledPaymentValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', ['amount' => 50000, 'direction' => 'out']);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createScheduledPaymentInvalidDirectionFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'wrong',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createScheduledPaymentUnknownWalletFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'out',
            'walletId' => 999999999,
        ]);

        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function listScheduledPayments(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-11-01',
            'amount' => 75000,
            'direction' => 'in',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/scheduled-payments', ['direction' => 'in', 'from' => '2026-11-01', 'to' => '2026-11-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                [
                    'id' => $id,
                    'dueDate' => '2026-11-01',
                    'amount' => 75000,
                    'direction' => 'in',
                ],
            ],
        ]);

        $I->sendDELETE("/scheduled-payments/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function listScheduledPaymentsInvalidFilterFails(ApiTester $I): void
    {
        $I->sendGET('/scheduled-payments', ['direction' => 'up', 'status' => 'zzz']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateScheduledPayment(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'out',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/scheduled-payments/{$id}", [
            'dueDate' => '2026-10-20',
            'amount' => 60000,
            'description' => 'Обновлено',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['dueDate' => '2026-10-20', 'amount' => 60000, 'description' => 'Обновлено'],
        ]);

        $I->sendDELETE("/scheduled-payments/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateScheduledPaymentNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/scheduled-payments/999999999', ['description' => 'x']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function cancelScheduledPayment(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'out',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/scheduled-payments/{$id}", ['cancel' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['status' => 'cancelled'],
        ]);

        $I->sendDELETE("/scheduled-payments/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function paymentCalendarReturnsForecast(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/reports/payment-calendar', ['from' => '2026-10-01', 'to' => '2026-10-07']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['rows' => [0 => ['date' => '2026-10-01']]],
        ]);
    }

    public function paymentCalendarInvalidRangeFails(ApiTester $I): void
    {
        $I->sendGET('/reports/payment-calendar', ['from' => '2026-10-31', 'to' => '2026-10-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function paymentCalendarMissingParamsFails(ApiTester $I): void
    {
        $I->sendGET('/reports/payment-calendar');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function paymentCalendarOpeningMatchesActualBalanceAndActiveWallets(ApiTester $I): void
    {
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');
        $monthEnd = date('Y-m-t');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Календарь 900', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/wallets', ['name' => 'Архивный кошелёк', 'currency' => 'RUB', 'isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $inactiveWalletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 836909,
            'date' => $monthStart,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $incomeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 746909,
            'date' => $today,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $expenseId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $inactiveWalletId,
            'amount' => 50000,
            'date' => $monthStart,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $inactiveTxId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/reports/payment-calendar', [
            'from' => $monthStart,
            'to' => $monthEnd,
            'walletId' => $walletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        // Проверяем точные значения остатка и метаданных.
        $data = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertSame(90000, $data['rows'][0]['openingBalance']);
        $I->assertSame(0, $data['totals']['totalInflow']);
        $I->assertSame(0, $data['totals']['totalOutflow']);
        $I->assertSame(90000, $data['totals']['closingBalance']);
        $I->assertSame(90000, $data['meta']['actualBalance']);
        $I->assertSame($today, $data['meta']['openingBalanceDate']);
        $I->assertSame('RUB', $data['meta']['baseCurrency']);
        $I->assertCount(1, $data['meta']['wallets']);
        $I->assertSame($walletId, $data['meta']['wallets'][0]['id']);
        $I->assertSame(90000, $data['meta']['wallets'][0]['balance']);

        $I->sendGET('/reports/payment-calendar', ['from' => $monthStart, 'to' => $monthEnd]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $allData = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $walletIds = array_column($allData['meta']['wallets'], 'id');
        $I->assertNotContains($inactiveWalletId, $walletIds);

        $I->sendDELETE("/transactions/{$incomeId}");
        $I->sendDELETE("/transactions/{$expenseId}");
        $I->sendDELETE("/transactions/{$inactiveTxId}");
        $I->sendDELETE("/wallets/{$walletId}");
        $I->sendDELETE("/wallets/{$inactiveWalletId}");
    }

    public function markPaidWithTransaction(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк платежей', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', ['name' => 'Категория платежей', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $categoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'out',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $scheduledId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 50000,
            'date' => '2026-10-15',
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transactionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/scheduled-payments/{$scheduledId}/mark-paid", [
            'transactionId' => $transactionId,
            'amount' => 50000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['status' => 'paid', 'paidAmount' => 50000, 'outstanding' => 0],
        ]);

        $I->sendDELETE("/scheduled-payments/{$scheduledId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/transactions/{$transactionId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/categories/{$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function markPaidPartialThenOverpayFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк частичных', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', ['name' => 'Категория частичных', 'type' => 'expense']);
        $categoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 100000,
            'direction' => 'out',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
        ]);
        $scheduledId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 40000,
            'date' => '2026-10-15',
            'categoryId' => $categoryId,
        ]);
        $txId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/scheduled-payments/{$scheduledId}/mark-paid", [
            'transactionId' => $txId,
            'amount' => 40000,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['status' => 'partially_paid', 'paidAmount' => 40000, 'outstanding' => 60000],
        ]);

        $I->sendPOST("/scheduled-payments/{$scheduledId}/mark-paid", [
            'transactionId' => $txId,
            'amount' => 70000,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/scheduled-payments/{$scheduledId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/categories/{$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function markPaidOnCancelledFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'out',
        ]);
        $scheduledId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/scheduled-payments/{$scheduledId}", ['cancel' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST("/scheduled-payments/{$scheduledId}/mark-paid", [
            'transactionId' => 1,
            'amount' => 1000,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/scheduled-payments/{$scheduledId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function markPaidUnknownTransactionFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2026-10-15',
            'amount' => 50000,
            'direction' => 'out',
        ]);
        $scheduledId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/scheduled-payments/{$scheduledId}/mark-paid", [
            'transactionId' => 999999999,
            'amount' => 50000,
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/scheduled-payments/{$scheduledId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function getUnknownScheduledPaymentReturns404(ApiTester $I): void
    {
        $I->sendGET('/scheduled-payments/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function deleteUnknownScheduledPaymentReturns404(ApiTester $I): void
    {
        $I->sendDELETE('/scheduled-payments/999999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function listRequiresAuth(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/scheduled-payments');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }
}