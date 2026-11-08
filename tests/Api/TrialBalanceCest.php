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

final readonly class TrialBalanceCest
{
    public function trialBalanceComputesOpeningTurnoverAndClosing(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Кошелёк ОСВ');
        $incomeId = $this->createCategory($I, 'ТестОСВДоход', 'income');
        $expenseId = $this->createCategory($I, 'ТестОСВРасход', 'expense');
        $transactions = [
            $this->createTransaction($I, $walletId, 'income', 50_000, '2031-06-20', $incomeId),
            $this->createTransaction($I, $walletId, 'expense', 30_000, '2031-06-25', $expenseId),
            $this->createTransaction($I, $walletId, 'income', 20_000, '2031-07-05', $incomeId),
            $this->createTransaction($I, $walletId, 'expense', 10_000, '2031-07-10', $expenseId),
        ];

        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $this->data($I);

        $I->assertSame('2031-07-01', $data['from']);
        $I->assertSame('2031-07-31', $data['to']);
        $I->assertSame('RUB', $data['baseCurrency']);
        $I->assertTrue($data['methodology']['transfersExcluded']);
        $I->assertSame('opening+debit-credit', $data['methodology']['closingComputedAs']);

        $rows = [];
        foreach ($data['rows'] as $row) {
            $rows[$row['categoryId']] = $row;
        }

        $I->assertSame(-50_000, $rows[$incomeId]['openingBalance']);
        $I->assertSame(0, $rows[$incomeId]['debit']);
        $I->assertSame(20_000, $rows[$incomeId]['credit']);
        $I->assertSame(-70_000, $rows[$incomeId]['closingBalance']);
        $I->assertSame(30_000, $rows[$expenseId]['openingBalance']);
        $I->assertSame(10_000, $rows[$expenseId]['debit']);
        $I->assertSame(0, $rows[$expenseId]['credit']);
        $I->assertSame(40_000, $rows[$expenseId]['closingBalance']);

        foreach ($rows as $row) {
            $I->assertSame(
                $row['openingBalance'] + $row['debit'] - $row['credit'],
                $row['closingBalance'],
            );
        }

        $this->cleanup($I, $transactions, [$incomeId, $expenseId], $walletId);
    }

    public function accountCardShowsOpeningEntriesAndRunningBalance(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Кошелёк карточки');
        $expenseId = $this->createCategory($I, 'ТестКарточкаРасход', 'expense');
        $transactions = [
            $this->createTransaction($I, $walletId, 'expense', 30_000, '2031-06-20', $expenseId),
            $this->createTransaction($I, $walletId, 'expense', 10_000, '2031-07-10', $expenseId),
        ];

        $I->sendGET('/reports/account-card?categoryId=' . $expenseId . '&from=2031-07-01&to=2031-07-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $this->data($I);

        $I->assertSame($expenseId, $data['categoryId']);
        $I->assertSame(-30_000, $data['openingBalance']);
        $I->assertCount(1, $data['entries']);
        $I->assertSame(10_000, $data['entries'][0]['amount']);
        $I->assertSame(10_000, $data['entries'][0]['originalAmount']);
        $I->assertSame(-40_000, $data['entries'][0]['runningBalance']);
        $I->assertSame(-40_000, $data['closingBalance']);

        $this->cleanup($I, $transactions, [$expenseId], $walletId);
    }

    public function transfersAreExcludedFromTrialBalance(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I, 'Кошелёк ОСВ A');
        $toWalletId = $this->createWallet($I, 'Кошелёк ОСВ B');

        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $before = $this->data($I)['rows'];

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
            'amount' => 40_000,
            'date' => '2031-07-03',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $outgoingId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];
        $incomingId = (int) $I->grabDataFromResponseByJsonPath('$.data[1].id')[0];
        $I->assertGreaterThan(0, $outgoingId);
        $I->assertGreaterThan(0, $incomingId);

        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31&baseCurrency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $this->data($I);
        $I->assertSame($before, $data['rows']);
    }

    public function invalidPeriodAndUnknownCategoryReturnErrors(ApiTester $I): void
    {
        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-31&to=2031-07-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/account-card?categoryId=999999&from=2031-07-01&to=2031-07-31');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function legalEntityAndDepartmentFilters(ApiTester $I): void
    {
        $entityA = $this->createLegalEntity($I);
        $entityB = $this->createLegalEntity($I);
        $walletA = $this->createWallet($I, 'ОСВ Юрлицо A', ['legalEntityId' => $entityA]);
        $walletB = $this->createWallet($I, 'ОСВ Юрлицо B', ['legalEntityId' => $entityB]);
        $categoryA = $this->createCategory($I, 'ТестОСВЛЕ A', 'income');
        $categoryB = $this->createCategory($I, 'ТестОСВЛЕ B', 'income');
        $transactionA = $this->createTransaction($I, $walletA, 'income', 10_000, '2031-07-05', $categoryA);
        $transactionB = $this->createTransaction($I, $walletB, 'income', 20_000, '2031-07-05', $categoryB);

        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31&legalEntityId=' . $entityA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $rows = $this->rowsByCategory($I);
        $I->assertArrayHasKey($categoryA, $rows);
        $I->assertArrayNotHasKey($categoryB, $rows);

        // Фильтр по подразделению внутри выбранного юрлица.
        $departmentA = $this->createDepartment($I, 'ОСВ Подразделение A', $entityA);
        $departmentB = $this->createDepartment($I, 'ОСВ Подразделение B', $entityA);
        $categoryC = $this->createCategory($I, 'ТестОСВОтдел C', 'expense');
        $categoryD = $this->createCategory($I, 'ТестОСВОтдел D', 'expense');
        $transactionC = $this->createTransaction($I, $walletA, 'expense', 5_000, '2031-07-06', $categoryC, $departmentA);
        $transactionD = $this->createTransaction($I, $walletA, 'expense', 7_000, '2031-07-06', $categoryD, $departmentB);

        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31&legalEntityId=' . $entityA . '&departmentId=' . $departmentA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $departmentRows = $this->rowsByCategory($I);
        $I->assertArrayHasKey($categoryC, $departmentRows);
        $I->assertArrayNotHasKey($categoryD, $departmentRows);

        $this->cleanup(
            $I,
            [$transactionA, $transactionB, $transactionC, $transactionD],
            [$categoryA, $categoryB, $categoryC, $categoryD],
            $walletA,
            $walletB,
        );
        $I->sendDELETE('/departments/' . $departmentA);
        $I->sendDELETE('/departments/' . $departmentB);
        $I->sendDELETE('/legal-entities/' . $entityA);
        $I->sendDELETE('/legal-entities/' . $entityB);
    }

    public function baseCurrencyWithoutRateAddsWarnings(ApiTester $I): void
    {
        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31&baseCurrency=JPY');
        $I->seeResponseCodeIs(HttpCode::OK);
        $data = $this->data($I);

        $I->assertSame('JPY', $data['baseCurrency']);
        $I->assertNotEmpty($data['warnings']);
        $I->assertSame('currency_rate_unavailable', $data['warnings'][0]['code']);
    }

    public function rbacAllowsManagerAndAccountantButNotViewer(ApiTester $I): void
    {
        $this->login($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31');
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->login($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31');
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->login($I, 'admin@finik.local', 'secret123');
        $suffix = $this->suffix();
        $role = 'viewer_' . $suffix;

        $I->sendPOST('/rbac/roles', [
            'name' => $role,
            'description' => 'Read-only test role without report permissions',
            'permissions' => [],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $email = $role . '@finik.test';
        $I->sendPOST('/users', [
            'email' => $email,
            'password' => 'viewer123',
            'role' => $role,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $userId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        $this->login($I, $email, 'viewer123');
        $I->sendGET('/reports/trial-balance?asOf=2031-07-31&from=2031-07-01&to=2031-07-31');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->login($I, 'admin@finik.local', 'secret123');
        $I->sendDELETE('/users/' . $userId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/rbac/roles/' . $role);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /** @return array<int, array<string, mixed>> */
    private function rowsByCategory(ApiTester $I): array
    {
        $rows = [];
        foreach ($this->data($I)['rows'] as $row) {
            $rows[(int) $row['categoryId']] = $row;
        }

        return $rows;
    }

    private function createLegalEntity(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/legal-entities', ['name' => 'ОСВ Юрлицо ' . $this->suffix()]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createDepartment(ApiTester $I, string $name, int $legalEntityId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/departments', ['name' => $name . ' ' . $this->suffix(), 'legalEntityId' => $legalEntityId]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function login(ApiTester $I, string $email, string $password): void
    {
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) $I->grabDataFromResponseByJsonPath('$.data.token')[0]);
    }

    private function suffix(): string
    {
        return bin2hex(random_bytes(4));
    }

    /** @return array<string, mixed> */
    private function data(ApiTester $I): array
    {
        $decoded = json_decode((string) $I->grabResponse(), true, 512, JSON_THROW_ON_ERROR);
        $I->assertIsArray($decoded);
        $I->assertArrayHasKey('data', $decoded);
        $I->assertIsArray($decoded['data']);

        return $decoded['data'];
    }

    private function createWallet(ApiTester $I, string $name, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', array_merge(['name' => $name, 'currency' => 'RUB'], $overrides));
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
        ?int $departmentId = null,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => $type,
            'amount' => $amount,
            'date' => $date,
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'description' => 'Тест ОСВ',
            ...($departmentId !== null ? ['departmentId' => $departmentId] : []),
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /** @param list<int> $transactionIds @param list<int> $categoryIds */
    private function cleanup(ApiTester $I, array $transactionIds, array $categoryIds, int ...$walletIds): void
    {
        foreach ($transactionIds as $id) {
            $I->sendDELETE('/transactions/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        foreach ($categoryIds as $id) {
            $I->sendDELETE('/categories/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        foreach ($walletIds as $id) {
            $I->sendDELETE('/wallets/' . $id);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }
}
