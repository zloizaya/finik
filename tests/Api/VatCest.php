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

use function bin2hex;
use function random_bytes;

/**
 * Тесты расчёта НДС в операциях (G1): vatIncluded / vatAmount / netAmount / grossAmount.
 */
final readonly class VatCest
{
    public function createIncomeWithVatIncludedInAmount(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, [
            'type' => 'income',
            'amount' => 12200,
            'date' => '2026-09-20',
            'vatRate' => 20,
            'vatIncluded' => true,
        ]);

        // 122.00 вкл. НДС 20% → НДС = 122.00 * 20/120 = 20.33, нетто = 101.67
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $transactionId,
                'vatRate' => 20,
                'vatIncluded' => true,
                'vatAmount' => 2033,
                'netAmount' => 10167,
                'grossAmount' => 12200,
            ],
        ]);

        $this->cleanup($I, $transactionId, $walletId);
    }

    public function createExpenseWithVatAddedOnTop(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, [
            'type' => 'expense',
            'amount' => 10000,
            'date' => '2026-09-20',
            'vatRate' => 22,
            'vatIncluded' => false,
        ]);

        // 100.00 + НДС 22% сверху = 122.00
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $transactionId,
                'vatRate' => 22,
                'vatIncluded' => false,
                'vatAmount' => 2200,
                'netAmount' => 10000,
                'grossAmount' => 12200,
            ],
        ]);

        $this->cleanup($I, $transactionId, $walletId);
    }

    public function createWithoutVatRateHasNoVatAmount(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, [
            'type' => 'income',
            'amount' => 5000,
            'date' => '2026-09-20',
        ]);

        $I->seeResponseContainsJson([
            'data' => [
                'id' => $transactionId,
                'vatRate' => null,
                'vatAmount' => null,
                'netAmount' => 5000,
                'grossAmount' => 5000,
            ],
        ]);

        $this->cleanup($I, $transactionId, $walletId);
    }

    public function createWithZeroVatRateKeepsZeroVat(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, [
            'type' => 'expense',
            'amount' => 7500,
            'date' => '2026-09-20',
            'vatRate' => 0,
        ]);

        $I->seeResponseContainsJson([
            'data' => [
                'id' => $transactionId,
                'vatRate' => 0,
                'vatAmount' => 0,
                'netAmount' => 7500,
                'grossAmount' => 7500,
            ],
        ]);

        $this->cleanup($I, $transactionId, $walletId);
    }

    public function updateAmountRecalculatesVat(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, [
            'type' => 'expense',
            'amount' => 10000,
            'date' => '2026-09-20',
            'vatRate' => 22,
            'vatIncluded' => false,
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/transactions/{$transactionId}", ['amount' => 20000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'amount' => 20000,
                'vatAmount' => 4400,
                'netAmount' => 20000,
                'grossAmount' => 24400,
            ],
        ]);

        $this->cleanup($I, $transactionId, $walletId);
    }

    public function updateVatIncludedSwapsNetAndGross(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, [
            'type' => 'expense',
            'amount' => 20000,
            'date' => '2026-09-20',
            'vatRate' => 22,
            'vatIncluded' => false,
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/transactions/{$transactionId}", ['vatIncluded' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        // 200.00 вкл. НДС 22% → НДС = 200.00 * 22/122 = 36.07
        $I->seeResponseContainsJson([
            'data' => [
                'vatIncluded' => true,
                'vatAmount' => 3607,
                'netAmount' => 16393,
                'grossAmount' => 20000,
            ],
        ]);

        $I->sendPATCH("/transactions/{$transactionId}", ['vatIncluded' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'vatIncluded' => false,
                'vatAmount' => 4400,
                'netAmount' => 20000,
                'grossAmount' => 24400,
            ],
        ]);

        $this->cleanup($I, $transactionId, $walletId);
    }

    public function updateVatRateRecalculatesVat(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);
        $transactionId = $this->createTransaction($I, $walletId, [
            'type' => 'expense',
            'amount' => 20000,
            'date' => '2026-09-20',
            'vatRate' => 22,
            'vatIncluded' => false,
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/transactions/{$transactionId}", ['vatRate' => 0]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'vatRate' => 0,
                'vatAmount' => 0,
                'netAmount' => 20000,
                'grossAmount' => 20000,
            ],
        ]);

        $this->cleanup($I, $transactionId, $walletId);
    }

    public function createWithInvalidVatIncludedTypeFails(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => 'income',
            'walletId' => $walletId,
            'amount' => 10000,
            'date' => '2026-09-20',
            'vatRate' => 20,
            'vatIncluded' => 'да',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', [
            'name' => 'Кошелёк НДС-' . bin2hex(random_bytes(2)),
            'currency' => 'RUB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createTransaction(ApiTester $I, int $walletId, array $payload): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', ['walletId' => $walletId] + $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function cleanup(ApiTester $I, int $transactionId, int $walletId): void
    {
        $I->sendDELETE("/transactions/{$transactionId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}
