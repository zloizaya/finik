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

use function escapeshellarg;
use function exec;
use function implode;
use function is_array;
use function json_decode;

/**
 * Управленческий регистр двойной записи: счета, проводки, периоды, правила
 * и оборотно-сальдовая ведомость.
 */
final class AccountingCest
{
    private ?int $accountId = null;

    public function _after(ApiTester $I): void
    {
        if ($this->accountId === null) {
            return;
        }

        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendDELETE('/accounting/accounts/' . $this->accountId);
        $this->accountId = null;
    }

    public function accountCrud(ApiTester $I): void
    {
        $code = 'T' . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/accounting/accounts', [
            'code' => $code,
            'name' => 'Тестовый счёт',
            'accountType' => 'expense',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $accountId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->accountId = $accountId;
        $I->assertGreaterThan(0, $accountId);
        $I->seeResponseContainsJson([
            'data' => ['code' => $code, 'name' => 'Тестовый счёт', 'accountType' => 'expense', 'isActive' => true],
        ]);

        $I->sendPOST('/accounting/accounts', [
            'code' => $code,
            'name' => 'Дубликат',
            'accountType' => 'asset',
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/accounting/accounts', [
            'code' => 'BADTYPE',
            'name' => 'Плохой тип',
            'accountType' => 'unknown',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $accounts = $this->accounts($I);
        $cash = $this->findAccount($accounts, '50');
        $bank = $this->findAccount($accounts, '51');
        $I->assertNotNull($cash);
        $I->assertNotNull($bank);
        $I->assertSame('asset', $cash['accountType']);

        $I->sendPATCH('/accounting/accounts/' . $accountId, [
            'name' => 'Тестовый счёт (обновлён)',
            'parentId' => $bank['id'],
            'isActive' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $accountId,
                'name' => 'Тестовый счёт (обновлён)',
                'parentId' => $bank['id'],
                'isActive' => false,
            ],
        ]);

        $I->sendDELETE('/accounting/accounts/' . $bank['id']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendDELETE('/accounting/accounts/' . $accountId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->accountId = null;
    }

    public function manualEntryPostAndReverse(ApiTester $I): void
    {
        $accounts = $this->accounts($I);
        $cash = $this->findAccount($accounts, '50');
        $bank = $this->findAccount($accounts, '51');
        $I->assertNotNull($cash);
        $I->assertNotNull($bank);

        $entryDate = '2026-01-15';
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/accounting/entries', [
            'entryDate' => $entryDate,
            'description' => 'Тестовая ручная проводка',
            'lines' => [
                ['accountId' => $cash['id'], 'debit' => 10_000, 'credit' => 0, 'currency' => 'RUB'],
                ['accountId' => $bank['id'], 'debit' => 0, 'credit' => 10_000, 'currency' => 'RUB'],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $entryId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $entryId);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $entryId,
                'entryDate' => $entryDate,
                'description' => 'Тестовая ручная проводка',
                'status' => 'draft',
                'eventType' => 'manual',
                'lines' => [
                    ['accountCode' => '50', 'debit' => 10_000, 'credit' => 0],
                    ['accountCode' => '51', 'debit' => 0, 'credit' => 10_000],
                ],
            ],
        ]);

        // Дебет ≠ кредит.
        $I->sendPOST('/accounting/entries', [
            'entryDate' => $entryDate,
            'description' => 'Несбалансированная проводка',
            'lines' => [
                ['accountId' => $cash['id'], 'debit' => 10_000],
                ['accountId' => $bank['id'], 'credit' => 9_000],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/accounting/entries/' . $entryId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $entryId, 'status' => 'draft']]);

        $I->sendPOST('/accounting/entries/' . $entryId . '/post');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $entryId, 'status' => 'posted']]);

        $I->sendPOST('/accounting/entries/' . $entryId . '/post');
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendGET('/accounting/trial-balance?from=2026-01-01&to=2026-01-31&currency=RUB');
        $I->seeResponseCodeIs(HttpCode::OK);
        $rows = $this->rows($I);
        $cashRow = $this->findRow($rows, '50');
        $bankRow = $this->findRow($rows, '51');
        $I->assertNotNull($cashRow);
        $I->assertNotNull($bankRow);
        $I->assertGreaterThanOrEqual(10_000, $cashRow['turnoverDebit']);
        $I->assertGreaterThanOrEqual(10_000, $bankRow['turnoverCredit']);

        $I->sendPOST('/accounting/entries/' . $entryId . '/reverse');
        $I->seeResponseCodeIs(HttpCode::OK);
        $reversalId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $I->assertGreaterThan(0, $reversalId);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'posted',
                'reversalOfId' => $entryId,
            ],
        ]);

        $I->sendGET('/accounting/entries/' . $entryId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $entryId, 'status' => 'reversed']]);

        $I->sendGET('/accounting/entries?status=reversed&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['id' => $entryId, 'status' => 'reversed']]]]);
    }

    public function periodsCloseAndReopen(ApiTester $I): void
    {
        $periodId = $this->createPeriodFixture('2050-01');
        $I->assertGreaterThan(0, $periodId);

        $I->sendGET('/accounting/periods');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $periodId, 'period' => '2050-01', 'status' => 'open']]]);

        $I->sendPOST('/accounting/periods/' . $periodId . '/close');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $periodId, 'status' => 'closed']]);

        // Закрытый период запрещает ручную проводку.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $accounts = $this->accounts($I);
        $cash = $this->findAccount($accounts, '50');
        $bank = $this->findAccount($accounts, '51');
        $I->sendPOST('/accounting/entries', [
            'entryDate' => '2050-01-15',
            'description' => 'Проводка в закрытом периоде',
            'lines' => [
                ['accountId' => $cash['id'], 'debit' => 100],
                ['accountId' => $bank['id'], 'credit' => 100],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/accounting/periods/' . $periodId . '/reopen');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $periodId, 'status' => 'open']]);

        $I->sendPOST('/accounting/periods/999999/close');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function rulesCanBeUpdated(ApiTester $I): void
    {
        $I->sendGET('/accounting/rules');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true);
        $rules = is_array($data) && is_array($data['data'] ?? null) ? $data['data'] : [];
        $wonRule = null;
        foreach ($rules as $rule) {
            if (is_array($rule) && ($rule['eventType'] ?? null) === 'deal.won') {
                $wonRule = $rule;
                break;
            }
        }

        $I->assertNotNull($wonRule);
        $ruleId = (int) $wonRule['id'];
        $I->assertSame('62.01', $wonRule['debitAccount']['code']);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/accounting/rules/' . $ruleId, ['isActive' => true]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $ruleId, 'eventType' => 'deal.won', 'isActive' => true]]);

        $I->sendPATCH('/accounting/rules/' . $ruleId, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $ruleId, 'isActive' => false]]);

        $I->sendPATCH('/accounting/rules/' . $ruleId, ['isActive' => true, 'applyVat' => true]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/accounting/rules/' . $ruleId, ['isActive' => false]);
    }

    public function roleAccess(ApiTester $I): void
    {
        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/accounting/accounts');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/accounting/entries');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendGET('/accounting/trial-balance?from=2026-01-01&to=2026-01-31');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/accounting/accounts');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/accounting/entries');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/accounting/trial-balance?from=2026-01-01&to=2026-01-31');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/accounting/periods');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/accounting/rules');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/accounting/accounts', [
            'code' => 'ROLE',
            'name' => 'Недоступный счёт',
            'accountType' => 'asset',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/accounting/rules/1', ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function accounts(ApiTester $I): array
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/accounting/accounts');
        $I->seeResponseCodeIs(HttpCode::OK);

        $data = json_decode($I->grabResponse(), true);

        return is_array($data) && is_array($data['data'] ?? null) ? array_values($data['data']) : [];
    }

    /**
     * @param list<array<string, mixed>> $accounts
     *
     * @return array<string, mixed>|null
     */
    private function findAccount(array $accounts, string $code): ?array
    {
        foreach ($accounts as $account) {
            if (($account['code'] ?? null) === $code) {
                return $account;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(ApiTester $I): array
    {
        $data = json_decode($I->grabResponse(), true);

        return is_array($data) && is_array($data['data']['items'] ?? null)
            ? array_values($data['data']['items'])
            : [];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, mixed>|null
     */
    private function findRow(array $rows, string $code): ?array
    {
        foreach ($rows as $row) {
            if (($row['code'] ?? null) === $code) {
                return $row;
            }
        }

        return null;
    }

    private function createPeriodFixture(string $period): int
    {
        $script = <<<'PHP'
$dsn = sprintf(
    'pgsql:host=%s;port=%s;dbname=%s',
    getenv('DB_HOST') ?: 'db',
    getenv('DB_PORT') ?: '5432',
    getenv('POSTGRES_DB') ?: 'finance_test',
);
$pdo = new PDO($dsn, getenv('POSTGRES_USER') ?: 'finance', getenv('POSTGRES_PASSWORD') ?: 'finance');
$stmt = $pdo->prepare(
    "INSERT INTO accounting_periods (period, status, created_at)
     VALUES (:period, 'open', now())
     ON CONFLICT (period) DO UPDATE
     SET status = 'open', closed_at = NULL, closed_by = NULL, updated_at = now()
     RETURNING id",
);
$stmt->execute(['period' => $argv[1]]);
echo $stmt->fetchColumn();
PHP;

        exec('php -r ' . escapeshellarg($script) . ' ' . escapeshellarg($period), $output, $code);

        return $code === 0 ? (int) ($output[0] ?? 0) : 0;
    }
}
