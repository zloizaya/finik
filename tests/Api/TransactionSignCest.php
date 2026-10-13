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

/**
 * Негативные тесты знака сумм: API обязан отклонять не-положительные
 * amount для income/expense/transfer (422, валидация до записи в БД).
 * CHECK-констрейнты в БД — второй рубеж; прямые вставки в тестах не
 * проверяются (это тест валидации API, а не миграции).
 */
final readonly class TransactionSignCest
{
    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк знаковых сумм', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    public function incomeWithZeroAmountFails(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 0,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function incomeWithNegativeAmountFails(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => -100,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function expenseWithZeroAmountFails(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 0,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function expenseWithNegativeAmountFails(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => -50,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function transferWithZeroAmountFails(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк-получатель', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $toWalletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => 0,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function transferWithNegativeAmountFails(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк-получатель 2', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $toWalletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => -100,
            'date' => '2026-09-01',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }
}
