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

use function dirname;
use function exec;

/**
 * Акт сверки с контрагентом.
 */
final readonly class ReconciliationStatementCest
{
    private const INCOME_CATEGORY = 9;
    private const EXPENSE_CATEGORY = 2;

    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function emptyStatementReturnsZeroBalances(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I, 'ООО Пустой акт');

        $I->sendGET("/counterparties/{$counterpartyId}/reconciliation-statement?from=2026-01-01&to=2026-12-31");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'counterparty' => ['id' => $counterpartyId],
                'openingBalance' => 0,
                'closingBalance' => 0,
                'rows' => [],
                'totals' => ['income' => 0, 'expense' => 0, 'net' => 0],
            ],
        ]);
    }

    public function statementComputesOpeningAndClosingBalances(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I, 'ООО Акт сверки');
        $walletId = $this->createWallet($I);
        $openingTx = $this->createTransaction($I, $walletId, 'income', 10000, '2025-12-20', self::INCOME_CATEGORY, $counterpartyId);
        $periodTx = $this->createTransaction($I, $walletId, 'expense', 3000, '2026-06-15', self::EXPENSE_CATEGORY, $counterpartyId);

        $I->sendGET("/counterparties/{$counterpartyId}/reconciliation-statement?from=2026-01-01&to=2026-12-31");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'openingBalance' => 10000,
                'closingBalance' => 7000,
                'totals' => ['income' => 0, 'expense' => 3000, 'net' => -3000],
            ],
        ]);
        $rows = $I->grabDataFromResponseByJsonPath('$.data.rows');
        $I->assertCount(1, $rows[0]);
        $I->assertSame($periodTx, $rows[0][0]['transactionId']);
        $I->assertSame(-3000, $rows[0][0]['amount']);
        $I->assertSame(3000, $rows[0][0]['originalAmount']);
        $I->assertSame(7000, $rows[0][0]['runningBalance']);

        $this->cleanup($I, [$openingTx, $periodTx], $walletId);
    }

    public function invalidPeriodIsRejected(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I, 'ООО Плохой период');

        $I->sendGET("/counterparties/{$counterpartyId}/reconciliation-statement?from=2026-12-31&to=2026-01-01");
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function tooLongPeriodIsRejected(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I, 'ООО Долгий период');

        $I->sendGET("/counterparties/{$counterpartyId}/reconciliation-statement?from=2024-01-01&to=2026-12-31");
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_message' => 'Reconciliation statement period cannot exceed 2 years.']);
    }

    public function missingCounterpartyReturns404(ApiTester $I): void
    {
        $I->sendGET('/counterparties/99999999/reconciliation-statement?from=2026-01-01&to=2026-12-31');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function statementCanBeDownloadedAsPdf(ApiTester $I): void
    {
        $counterpartyId = $this->createCounterparty($I, 'ООО PDF акт');
        $walletId = $this->createWallet($I);
        $txId = $this->createTransaction($I, $walletId, 'income', 5000, '2026-02-01', self::INCOME_CATEGORY, $counterpartyId);

        $I->sendGET("/counterparties/{$counterpartyId}/reconciliation-statement?from=2026-01-01&to=2026-12-31&format=pdf");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/pdf');

        $this->cleanup($I, [$txId], $walletId);
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createWallet(ApiTester $I): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/wallets', ['name' => 'Кошелёк акта сверки', 'currency' => 'RUB']);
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
        int $counterpartyId,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => $type,
            'amount' => $amount,
            'date' => $date,
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'counterpartyId' => $counterpartyId,
            'description' => 'Операция акта сверки',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /** @param list<int> $transactionIds */
    private function cleanup(ApiTester $I, array $transactionIds, int $walletId): void
    {
        foreach ($transactionIds as $transactionId) {
            $I->sendDELETE("/transactions/{$transactionId}");
        }

        $I->sendDELETE("/wallets/{$walletId}");
    }
}
