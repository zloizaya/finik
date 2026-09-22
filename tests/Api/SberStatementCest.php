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
use App\Tests\Support\Helper\SberStub;
use Codeception\Util\HttpCode;

use function bin2hex;
use function dirname;
use function exec;
use function random_bytes;
use function substr;

/**
 * Тесты синхронизации выписок SberAPI в транзакции Finik.
 *
 * @group sber
 */
final readonly class SberStatementCest
{
    private const DATE = '2026-09-01';

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Sber wallet', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @return array{accountId: int, walletId: int}
     */
    private function createAccount(ApiTester $I): array
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/sber/accounts', [
            'walletId' => $walletId,
            'accountNumber' => $this->uniqueAccountNumber(),
            'bankName' => 'СберБанк',
            'isActive' => true,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $accountId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        return ['accountId' => $accountId, 'walletId' => $walletId];
    }

    private function uniqueAccountNumber(): string
    {
        return substr(bin2hex(random_bytes(10)), 0, 20);
    }

    private function sync(
        ApiTester $I,
        int $accountId,
        string $from = self::DATE,
        string $to = self::DATE,
    ): void {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/sber/sync', ['accountId' => $accountId, 'from' => $from, 'to' => $to]);
    }

    /**
     * @param array<int, array<string, mixed>> $operations
     */
    private function configureOperations(ApiTester $I, array $operations): void
    {
        (new SberStub())->configure(['operations' => $operations]);
    }

    private function cleanup(ApiTester $I, int $accountId, int $walletId): void
    {
        $this->deleteWalletTransactions($I, $walletId);

        $I->sendDELETE("/sber/accounts/{$accountId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function deleteWalletTransactions(ApiTester $I, int $walletId): void
    {
        $I->sendGET("/transactions?walletId={$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $matches = $I->grabDataFromResponseByJsonPath('$.data');
        if ($matches === [] || !is_array($matches[0])) {
            return;
        }

        foreach ($matches[0] as $transaction) {
            if (!is_array($transaction) || !isset($transaction['id'])) {
                continue;
            }
            $I->sendDELETE('/transactions/' . (int) $transaction['id']);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    public function _after(ApiTester $I): void
    {
        (new SberStub())->clear();
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function syncImportsNewOperations(ApiTester $I): void
    {
        $this->configureOperations($I, [
            [
                'operationId' => 'st-imp-1',
                'date' => self::DATE,
                'amount' => -1500,
                'recipientName' => 'ООО Ромашка',
                'paymentPurpose' => "Оплата аренды\r\nза сентябрь",
            ],
            [
                'operationId' => 'st-imp-2',
                'date' => self::DATE,
                'amount' => -250,
                'recipientName' => 'ИП Иванов',
                'paymentPurpose' => 'Электричество',
            ],
            [
                'operationId' => 'st-imp-3',
                'date' => self::DATE,
                'amount' => 5000,
                'payerName' => 'ООО Покупатель',
                'paymentPurpose' => 'Оплата товара',
            ],
        ]);
        $ids = $this->createAccount($I);

        $this->sync($I, $ids['accountId']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'status' => 'success',
                'operationsImported' => 3,
                'operationsSkipped' => 0,
            ],
        ]);

        $I->sendGET('/transactions?walletId=' . $ids['walletId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['type' => 'expense', 'counterpartyName' => 'ООО Ромашка']]]);
        $I->seeResponseContainsJson(['data' => [['type' => 'expense', 'counterpartyName' => 'ИП Иванов']]]);
        $I->seeResponseContainsJson(['data' => [['type' => 'income', 'counterpartyName' => 'ООО Покупатель']]]);
        $I->seeResponseContainsJson(['data' => [['description' => 'Оплата аренды за сентябрь']]]);

        $this->cleanup($I, $ids['accountId'], $ids['walletId']);
    }

    public function syncSkipsAlreadyImported(ApiTester $I): void
    {
        $this->configureOperations($I, [
            [
                'operationId' => 'st-sk-1',
                'date' => self::DATE,
                'amount' => -1500,
                'recipientName' => 'ООО Ромашка',
                'paymentPurpose' => 'Аренда',
            ],
        ]);
        $ids = $this->createAccount($I);

        $this->sync($I, $ids['accountId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 1, 'operationsSkipped' => 0]]);

        $this->sync($I, $ids['accountId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 0, 'operationsSkipped' => 1]]);

        $I->sendGET('/transactions?walletId=' . $ids['walletId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertEquals(1, $this->transactionsCount($I));

        $this->cleanup($I, $ids['accountId'], $ids['walletId']);
    }

    public function syncHandlesPagination(ApiTester $I): void
    {
        (new SberStub())->configure([
            'paginated' => [
                self::DATE => [
                    [
                        ['operationId' => 'st-pg-1', 'date' => self::DATE, 'amount' => -100, 'recipientName' => 'А', 'paymentPurpose' => 'P1'],
                        ['operationId' => 'st-pg-2', 'date' => self::DATE, 'amount' => -200, 'recipientName' => 'Б', 'paymentPurpose' => 'P2'],
                        ['operationId' => 'st-pg-3', 'date' => self::DATE, 'amount' => -300, 'recipientName' => 'В', 'paymentPurpose' => 'P3'],
                    ],
                    [
                        ['operationId' => 'st-pg-4', 'date' => self::DATE, 'amount' => 400, 'payerName' => 'Г', 'paymentPurpose' => 'P4'],
                        ['operationId' => 'st-pg-5', 'date' => self::DATE, 'amount' => -500, 'recipientName' => 'Д', 'paymentPurpose' => 'P5'],
                    ],
                ],
            ],
        ]);
        $ids = $this->createAccount($I);

        $this->sync($I, $ids['accountId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 5, 'operationsSkipped' => 0]]);

        $this->cleanup($I, $ids['accountId'], $ids['walletId']);
    }

    public function syncWithInvalidAccountReturnsNotFound(ApiTester $I): void
    {
        $this->configureOperations($I, []);

        $this->sync($I, 999999999);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function syncWithDateRangeExceeding5YearsFails(ApiTester $I): void
    {
        $this->configureOperations($I, []);
        $ids = $this->createAccount($I);

        $this->sync($I, $ids['accountId'], '2019-09-01', '2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanup($I, $ids['accountId'], $ids['walletId']);
    }

    public function syncWithReversedRangeFails(ApiTester $I): void
    {
        $this->configureOperations($I, []);
        $ids = $this->createAccount($I);

        $this->sync($I, $ids['accountId'], '2026-09-30', '2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanup($I, $ids['accountId'], $ids['walletId']);
    }

    public function syncRequiresAuthentication(ApiTester $I): void
    {
        $this->configureOperations($I, []);
        $I->deleteHeader('Authorization');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/sber/sync', ['accountId' => 1, 'from' => self::DATE, 'to' => self::DATE]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function syncRequiresAdminRole(ApiTester $I): void
    {
        $this->configureOperations($I, []);
        $token = $this->loginAsManager($I);

        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/sber/sync', ['accountId' => 1, 'from' => self::DATE, 'to' => self::DATE]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function accountsListAndDeleteRequireAdminRole(ApiTester $I): void
    {
        $token = $this->loginAsManager($I);

        $I->amBearerAuthenticated($token);
        $I->sendGET('/sber/accounts');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendDELETE('/sber/accounts/1');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function statementImportLinksCorrespondent(ApiTester $I): void
    {
        (new SberStub())->configure([
            'correspondents' => [
                [
                    'externalId' => 'st-corr-1',
                    'name' => 'ООО Ромашка',
                    'inn' => '7701123456',
                    'accountNumber' => '40702810100000000001',
                ],
            ],
            'operations' => [
                [
                    'operationId' => 'st-link-1',
                    'date' => self::DATE,
                    'amount' => -12000,
                    'recipientName' => 'ООО Ромашка',
                    'recipientInn' => '7701123456',
                    'paymentPurpose' => 'Аренда помещения',
                ],
            ],
        ]);

        $I->sendPOST('/counterparties/sync');
        $I->seeResponseCodeIs(HttpCode::OK);

        $ids = $this->createAccount($I);

        $this->sync($I, $ids['accountId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 1]]);

        $I->sendGET('/transactions?walletId=' . $ids['walletId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'type' => 'expense',
                    'counterpartyName' => 'ООО Ромашка',
                    'amount' => 12000,
                    'description' => 'Аренда помещения',
                ],
            ],
        ]);

        $this->cleanup($I, $ids['accountId'], $ids['walletId']);
    }

    public function correspondentTransactionsReturnsLinkedOperations(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . substr(bin2hex(random_bytes(4)), 0, 8);
        (new SberStub())->configure([
            'correspondents' => [
                [
                    'externalId' => 'tx-corr-' . $suffix,
                    'name' => 'ООО Ромашка',
                    'inn' => $inn,
                    'accountNumber' => '40702810100000000001',
                ],
            ],
            'operations' => [
                [
                    'operationId' => 'tx-link-' . $suffix,
                    'date' => self::DATE,
                    'amount' => -12000,
                    'recipientName' => 'ООО Ромашка',
                    'recipientInn' => $inn,
                    'paymentPurpose' => 'Аренда помещения',
                ],
            ],
        ]);

        $I->sendPOST('/counterparties/sync');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/counterparties?search=' . $inn);
        $I->seeResponseCodeIs(HttpCode::OK);
        $correspondentId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        $I->assertGreaterThan(0, $correspondentId);

        $ids = $this->createAccount($I);

        $this->sync($I, $ids['accountId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 1]]);

        $I->sendGET("/counterparties/{$correspondentId}/transactions");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                [
                    'type' => 'expense',
                    'counterpartyName' => 'ООО Ромашка',
                    'amount' => 12000,
                ],
            ],
        ]);

        $I->sendGET('/counterparties/99999999/transactions');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanup($I, $ids['accountId'], $ids['walletId']);
    }

    private function loginAsManager(ApiTester $I): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => 'manager@finik.local', 'password' => 'mng123']);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function transactionsCount(ApiTester $I): int
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data');
        return is_array($matches[0] ?? null) ? count($matches[0]) : 0;
    }
}