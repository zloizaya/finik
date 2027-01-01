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
use App\Tests\Support\Helper\BankStub;
use Codeception\Util\HttpCode;
use DateTimeImmutable;

use function bin2hex;
use function count;
use function dirname;
use function exec;
use function is_array;
use function random_bytes;
use function substr;

/**
 * Тесты модуля Bank: подключения, выписки, справочник контрагентов.
 *
 * @group bank
 */
final readonly class BankCest
{
    private const DATE = '2026-09-01';

    /**
     * @return array<string, string>
     */
    private function credentials(): array
    {
        return [
            'client_id' => 'stub-client-id',
            'client_secret' => 'stub-client-secret',
            'refresh_token' => 'stub-refresh-token',
        ];
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Bank wallet', 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @return array{connectionId: int, walletId: int}
     */
    private function createConnection(ApiTester $I, ?int $walletId = null, ?string $accountNumber = null): array
    {
        $walletId ??= $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => $walletId,
            'externalAccountNumber' => $accountNumber ?? $this->uniqueAccountNumber(),
            'displayName' => 'Расчётный счёт',
            'isActive' => true,
            'credentials' => $this->credentials(),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $connectionId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        return ['connectionId' => $connectionId, 'walletId' => $walletId];
    }

    private function uniqueAccountNumber(): string
    {
        return substr(bin2hex(random_bytes(10)), 0, 20);
    }

    private function sync(
        ApiTester $I,
        int $connectionId,
        string $from = self::DATE,
        string $to = self::DATE,
    ): void {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', [
            'connectionId' => $connectionId,
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $operations
     */
    private function configureOperations(array $operations): void
    {
        (new BankStub())->configure(['operations' => $operations]);
    }

    private function cleanup(ApiTester $I, int $connectionId, int $walletId): void
    {
        $this->deleteWalletTransactions($I, $walletId);

        $I->sendDELETE("/bank/connections/{$connectionId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function deleteContactsBySearch(ApiTester $I, string $search): void
    {
        $I->sendGET('/contacts?search=' . rawurlencode($search) . '&perPage=100');
        $I->seeResponseCodeIs(HttpCode::OK);

        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
        if ($matches === [] || !is_array($matches[0])) {
            return;
        }

        foreach ($matches[0] as $contact) {
            if (!is_array($contact) || !isset($contact['id'])) {
                continue;
            }
            $I->sendDELETE('/contacts/' . (int) $contact['id']);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    private function deleteWalletTransactions(ApiTester $I, int $walletId): void
    {
        $I->sendGET("/transactions?walletId={$walletId}&perPage=200");
        $I->seeResponseCodeIs(HttpCode::OK);

        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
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
        (new BankStub())->clear();
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function providersIndexListsProviders(ApiTester $I): void
    {
        $I->sendGET('/bank/providers');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['code' => 'sber']]]);

        $providers = $I->grabDataFromResponseByJsonPath('$.data');
        $fields = $I->grabDataFromResponseByJsonPath('$.data[0].fields');
        $I->assertNotEmpty($providers);
        $I->assertNotEmpty($fields[0] ?? []);
    }

    public function providersIndexRequiresAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/bank/providers');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function providersIndexAvailableToManager(ApiTester $I): void
    {
        $token = $this->loginAsManager($I);

        $I->amBearerAuthenticated($token);
        $I->sendGET('/bank/providers');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['code' => 'sber']]]);
    }

    public function providersIndexRequiresAuthenticationForAnonymous(ApiTester $I): void
    {
        $this->providersIndexRequiresAuthentication($I);
    }

    public function connectionsCRUDFlow(ApiTester $I): void
    {
        $ids = $this->createConnection($I);

        $I->sendGET('/bank/connections');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $ids['connectionId']]]]);

        $I->sendGET('/bank/connections/' . $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $ids['connectionId'],
                'providerCode' => 'sber',
                'walletId' => $ids['walletId'],
                'displayName' => 'Расчётный счёт',
                'isActive' => true,
            ],
        ]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/bank/connections/' . $ids['connectionId'], [
            'displayName' => 'Новое имя',
            'isActive' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['displayName' => 'Новое имя', 'isActive' => false]]);

        $I->sendGET('/bank/connections/' . $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['displayName' => 'Новое имя', 'isActive' => false]]);

        $I->sendDELETE('/bank/connections/' . $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/bank/connections/' . $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE("/wallets/{$ids['walletId']}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createConnectionMasksSecretCredentials(ApiTester $I): void
    {
        $ids = $this->createConnection($I);

        $I->sendGET('/bank/connections/' . $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'credentials' => [
                    'client_id' => 'stub-client-id',
                    'client_secret' => '***',
                    'refresh_token' => '***',
                ],
            ],
        ]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function createConnectionRequiresCredentials(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => $walletId,
            'externalAccountNumber' => $this->uniqueAccountNumber(),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createConnectionUnknownProviderFails(ApiTester $I): void
    {
        $walletId = $this->createWallet($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'unknown-bank',
            'walletId' => $walletId,
            'externalAccountNumber' => $this->uniqueAccountNumber(),
            'credentials' => $this->credentials(),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createConnectionWalletNotFoundFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => 999999999,
            'externalAccountNumber' => $this->uniqueAccountNumber(),
            'credentials' => $this->credentials(),
        ]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createConnectionDuplicateAccountFails(ApiTester $I): void
    {
        $accountNumber = $this->uniqueAccountNumber();
        $first = $this->createConnection($I, null, $accountNumber);

        $secondWalletId = $this->createWallet($I);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => $secondWalletId,
            'externalAccountNumber' => $accountNumber,
            'credentials' => $this->credentials(),
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/wallets/{$secondWalletId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanup($I, $first['connectionId'], $first['walletId']);
    }

    public function createConnectionRequiresAuthentication(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => 1,
            'externalAccountNumber' => $this->uniqueAccountNumber(),
            'credentials' => $this->credentials(),
        ]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function createConnectionRequiresAdminRole(ApiTester $I): void
    {
        $token = $this->loginAsManager($I);

        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/connections', [
            'providerCode' => 'sber',
            'walletId' => 1,
            'externalAccountNumber' => $this->uniqueAccountNumber(),
            'credentials' => $this->credentials(),
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function connectionsListAndDeleteRequireAdminRole(ApiTester $I): void
    {
        $token = $this->loginAsManager($I);

        $I->amBearerAuthenticated($token);
        $I->sendGET('/bank/connections');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendDELETE('/bank/connections/1');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function updateConnectionNotFoundFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/bank/connections/999999999', ['displayName' => 'X']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function updateConnectionClearsDisplayNameWithEmptyString(ApiTester $I): void
    {
        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/bank/connections/' . $ids['connectionId'], ['displayName' => '']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['displayName' => null]]);

        $I->sendGET('/bank/connections/' . $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['displayName' => null]]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function updateConnectionKeepsSecretsWhenEmptyValues(ApiTester $I): void
    {
        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/bank/connections/' . $ids['connectionId'], [
            'credentials' => ['client_secret' => '', 'refresh_token' => ''],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/bank/connections/' . $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'credentials' => [
                    'client_id' => 'stub-client-id',
                    'client_secret' => '***',
                    'refresh_token' => '***',
                ],
            ],
        ]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function testConnectionReturnsOk(ApiTester $I): void
    {
        $ids = $this->createConnection($I);

        $I->sendPOST('/bank/connections/' . $ids['connectionId'] . '/test');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['ok' => true]]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function testConnectionFailsOnAuthenticationError(ApiTester $I): void
    {
        $ids = $this->createConnection($I);
        (new BankStub())->configure(['auth' => 'fail']);

        $I->sendPOST('/bank/connections/' . $ids['connectionId'] . '/test');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function testConnectionNotFoundFails(ApiTester $I): void
    {
        $I->sendPOST('/bank/connections/999999999/test');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function syncImportsNewOperations(ApiTester $I): void
    {
        $this->configureOperations([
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
        $ids = $this->createConnection($I);

        $this->sync($I, $ids['connectionId']);

        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'success',
                'operationsImported' => 3,
                'operationsSkipped' => 0,
            ],
        ]);

        $I->sendGET('/transactions?walletId=' . $ids['walletId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['type' => 'expense', 'counterpartyName' => 'ООО Ромашка']]],
        ]);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['type' => 'expense', 'counterpartyName' => 'ИП Иванов']]],
        ]);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['type' => 'income', 'counterpartyName' => 'ООО Покупатель']]],
        ]);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['description' => 'Оплата аренды за сентябрь']]],
        ]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function syncRoutesIndividualsToContactsAndLinksTransaction(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $personName = 'Иванов Иван ' . $suffix;
        $this->configureOperations([
            [
                'operationId' => 'st-person-' . $suffix,
                'date' => self::DATE,
                'amount' => -750,
                'recipientName' => $personName,
                'paymentPurpose' => 'Оплата услуг',
            ],
        ]);
        $ids = $this->createConnection($I);

        try {
            $this->sync($I, $ids['connectionId']);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson(['data' => ['operationsImported' => 1, 'operationsSkipped' => 0]]);

            $I->sendGET('/contacts?search=' . rawurlencode($personName) . '&perPage=100');
            $I->seeResponseCodeIs(HttpCode::OK);
            $contacts = $this->responseData($I);
            $I->assertCount(1, $contacts);
            $contactId = (int) ($contacts[0]['id'] ?? 0);
            $I->assertGreaterThan(0, $contactId);

            $I->sendGET('/counterparties?search=' . rawurlencode($suffix));
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->assertCount(0, $this->responseData($I));

            $I->sendGET('/transactions?walletId=' . $ids['walletId']);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'items' => [[
                        'type' => 'expense',
                        'amount' => 750,
                        'counterpartyName' => null,
                        'contactId' => $contactId,
                        'contactName' => $personName,
                    ]],
                ],
            ]);

            // Повторный импорт не создаёт дубликат контакта.
            $this->sync($I, $ids['connectionId']);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson(['data' => ['operationsImported' => 0, 'operationsSkipped' => 1]]);
            $I->sendGET('/contacts?search=' . rawurlencode($personName) . '&perPage=100');
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->assertCount(1, $this->responseData($I));
        } finally {
            $this->deleteContactsBySearch($I, $personName);
            $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
        }
    }

    public function correspondentsSyncRoutesIndividualsToContacts(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $companyName = 'ООО Компания-' . $suffix;
        $personName = 'Сидоров Сидор ' . $suffix;
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        (new BankStub())->configure([
            'correspondents' => [
                ['externalId' => 'corp-' . $suffix, 'name' => $companyName, 'inn' => $inn],
                ['externalId' => 'person-' . $suffix, 'name' => $personName],
            ],
        ]);
        $ids = $this->createConnection($I);

        try {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'status' => 'success',
                    'created' => 1,
                    'updated' => 0,
                    'contactsCreated' => 1,
                    'contactsUpdated' => 0,
                    'failed' => 0,
                ],
            ]);

            $I->sendGET('/counterparties?search=' . rawurlencode($suffix));
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->assertCount(1, $this->responseData($I));

            $I->sendGET('/contacts?search=' . rawurlencode($personName) . '&perPage=100');
            $I->seeResponseCodeIs(HttpCode::OK);
            $contacts = $this->responseData($I);
            $I->assertCount(1, $contacts);

            $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson([
                'data' => [
                    'created' => 0,
                    'updated' => 0,
                    'contactsCreated' => 0,
                    'contactsUpdated' => 1,
                    'failed' => 0,
                ],
            ]);
            $I->sendGET('/contacts?search=' . rawurlencode($personName) . '&perPage=100');
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->assertCount(1, $this->responseData($I));
        } finally {
            $this->deleteContactsBySearch($I, $personName);
            $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
        }
    }

    public function syncSkipsAlreadyImported(ApiTester $I): void
    {
        $this->configureOperations([
            [
                'operationId' => 'st-sk-1',
                'date' => self::DATE,
                'amount' => -1500,
                'recipientName' => 'ООО Ромашка',
                'paymentPurpose' => 'Аренда',
            ],
        ]);
        $ids = $this->createConnection($I);

        $this->sync($I, $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 1, 'operationsSkipped' => 0]]);

        $this->sync($I, $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 0, 'operationsSkipped' => 1]]);

        $I->sendGET('/transactions?walletId=' . $ids['walletId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertEquals(1, $this->transactionsCount($I));

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function syncHandlesMultiDayPeriod(ApiTester $I): void
    {
        $this->configureOperations([
            ['operationId' => 'd1-op', 'date' => self::DATE, 'amount' => -100, 'recipientName' => 'А', 'paymentPurpose' => 'P1'],
            ['operationId' => 'd2-op', 'date' => '2026-09-02', 'amount' => -200, 'recipientName' => 'Б', 'paymentPurpose' => 'P2'],
        ]);
        $ids = $this->createConnection($I);

        $this->sync($I, $ids['connectionId'], '2026-09-01', '2026-09-02');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 2, 'operationsSkipped' => 0]]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function syncHandlesPagination(ApiTester $I): void
    {
        (new BankStub())->configure([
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
        $ids = $this->createConnection($I);

        $this->sync($I, $ids['connectionId']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operationsImported' => 5, 'operationsSkipped' => 0]]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function syncWithInvalidConnectionReturnsNotFound(ApiTester $I): void
    {
        $this->configureOperations([]);

        $this->sync($I, 999999999);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function syncWithDateRangeExceeding5YearsFails(ApiTester $I): void
    {
        $this->configureOperations([]);
        $ids = $this->createConnection($I);

        $this->sync($I, $ids['connectionId'], '2019-09-01', '2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function syncPeriodBoundaryAllowsLastFiveYears(ApiTester $I): void
    {
        $this->configureOperations([]);
        $ids = $this->createConnection($I);

        $today = new DateTimeImmutable('today');
        $fiveYearsAgo = $today->modify('-5 years');
        $dayOver = $fiveYearsAgo->modify('-1 day');

        $this->sync($I, $ids['connectionId'], $fiveYearsAgo->format('Y-m-d'), $today->format('Y-m-d'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'success', 'operationsImported' => 0]]);

        $this->sync($I, $ids['connectionId'], $dayOver->format('Y-m-d'), $today->format('Y-m-d'));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function syncWithReversedRangeFails(ApiTester $I): void
    {
        $this->configureOperations([]);
        $ids = $this->createConnection($I);

        $this->sync($I, $ids['connectionId'], '2026-09-30', '2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function syncRequiresAuthentication(ApiTester $I): void
    {
        $this->configureOperations([]);
        $I->deleteHeader('Authorization');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', ['connectionId' => 1, 'from' => self::DATE, 'to' => self::DATE]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    public function syncRequiresAdminRole(ApiTester $I): void
    {
        $this->configureOperations([]);
        $token = $this->loginAsManager($I);

        $I->amBearerAuthenticated($token);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', ['connectionId' => 1, 'from' => self::DATE, 'to' => self::DATE]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function syncRequiresConnectionIdAndDates(ApiTester $I): void
    {
        $this->configureOperations([]);
        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/statements/sync', ['connectionId' => $ids['connectionId']]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/bank/statements/sync', ['connectionId' => $ids['connectionId'], 'from' => 'not-a-date', 'to' => self::DATE]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function correspondentsSyncImportsNewCorrespondents(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        (new BankStub())->configure([
            'correspondents' => [
                ['externalId' => 'ext-1-' . $suffix, 'name' => 'ООО Ромашка-' . $suffix, 'inn' => '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT), 'accountNumber' => '40702810100000000001'],
                ['externalId' => 'ext-2-' . $suffix, 'name' => 'ИП Иванов-' . $suffix, 'inn' => null],
            ],
        ]);
        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'success', 'created' => 2, 'updated' => 0, 'failed' => 0]]);

        $I->sendGET('/counterparties?search=' . $suffix);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertEquals(2, count($this->responseData($I)));

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function correspondentsSyncUpdatesExisting(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $stub = new BankStub();
        $stub->configure([
            'correspondents' => [
                ['externalId' => 'upd-' . $suffix, 'name' => 'ООО Старое имя', 'inn' => $inn],
            ],
        ]);
        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1, 'updated' => 0]]);

        $stub->configure([
            'correspondents' => [
                ['externalId' => 'upd-' . $suffix, 'name' => 'ООО Новое имя', 'inn' => $inn],
            ],
        ]);

        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 0, 'updated' => 1, 'failed' => 0]]);

        $I->sendGET('/counterparties?search=' . $inn);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['name' => 'ООО Новое имя']]]]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function correspondentsSyncRequiresConnectionId(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/correspondents/sync', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function correspondentsSyncDryRunDoesNotPersist(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        (new BankStub())->configure([
            'correspondents' => [
                ['externalId' => 'dry-' . $suffix, 'name' => 'ООО Dry-' . $suffix, 'inn' => '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT)],
            ],
        ]);
        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId'], 'dryRun' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'success', 'created' => 1, 'updated' => 0, 'failed' => 0]]);

        $I->sendGET('/counterparties?search=' . $suffix);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->assertEquals(0, count($this->responseData($I)));

        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['created' => 1]]);

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function correspondentsSyncWithInvalidConnectionReturnsNotFound(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function statementImportLinksCorrespondent(ApiTester $I): void
    {
        (new BankStub())->configure([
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

        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->sync($I, $ids['connectionId']);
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

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
    }

    public function correspondentTransactionsReturnsLinkedOperations(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $inn = '77' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        (new BankStub())->configure([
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

        $ids = $this->createConnection($I);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/bank/correspondents/sync', ['connectionId' => $ids['connectionId']]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/counterparties?search=' . $inn);
        $I->seeResponseCodeIs(HttpCode::OK);
        $correspondentId = (int) ($I->grabDataFromResponseByJsonPath('$.data.items[0].id')[0] ?? 0);
        $I->assertGreaterThan(0, $correspondentId);

        $this->sync($I, $ids['connectionId']);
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

        $this->cleanup($I, $ids['connectionId'], $ids['walletId']);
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
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
        return is_array($matches[0] ?? null) ? count($matches[0]) : 0;
    }

    /**
     * @return array<int, mixed>
     */
    private function responseData(ApiTester $I): array
    {
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items');
        return is_array($matches[0] ?? null) ? $matches[0] : [];
    }
}