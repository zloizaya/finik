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

final readonly class ExportCest
{
    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function exportCsvContainsIncomeAndExpense(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Экспорт CSV');
        $incomeCategoryId = $this->createCategory($I, 'ТестЭкспДоход', 'income');
        $expenseCategoryId = $this->createCategory($I, 'ТестЭкспРасход', 'expense');

        $incomeCounterpartyId = $this->createCounterparty($I, 'ООО Ромашка', '7701234567');
        $expenseCounterpartyId = $this->createCounterparty($I, 'ИП Сидоров', null);

        $incomeId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            120000,
            '2026-09-05',
            $incomeCategoryId,
            'Оплата по договору',
            $incomeCounterpartyId,
            20,
        );
        $expenseId = $this->createTransaction(
            $I,
            $walletId,
            'expense',
            30000,
            '2026-09-10',
            $expenseCategoryId,
            'Доставка',
            $expenseCounterpartyId,
            null,
        );

        $I->sendGET('/export?from=2026-09-01&to=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'text/csv; charset=utf-8');
        $I->seeHttpHeader('Content-Disposition', 'attachment; filename="export_20260901_20260930.csv"');

        $I->seeResponseContains('date;amount;counterparty;purpose;vatRate');
        $I->seeResponseContains('2026-09-05;120000;ООО Ромашка;Оплата по договору;20');
        $I->seeResponseContains('2026-09-10;-30000;ИП Сидоров;Доставка;');

        $this->cleanup(
            $I,
            [$incomeId, $expenseId],
            [$incomeCategoryId, $expenseCategoryId],
            $walletId,
        );
    }

    public function exportJsonContainsRows(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Экспорт JSON');
        $incomeCategoryId = $this->createCategory($I, 'ТестЭкспДоход2', 'income');

        $counterpartyId = $this->createCounterparty($I, 'ООО Контрагент', '7701111222');

        $incomeId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            50000,
            '2026-09-05',
            $incomeCategoryId,
            'Оплата',
            $counterpartyId,
            22,
        );

        $I->sendGET('/export?from=2026-09-01&to=2026-09-30&format=json');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeHttpHeader('Content-Type', 'application/json; charset=utf-8');

        $I->seeResponseContainsJson([
            [
                'date' => '2026-09-05',
                'amount' => 50000,
                'counterparty' => 'ООО Контрагент',
                'purpose' => 'Оплата',
                'vatRate' => 22,
            ],
        ]);

        $this->cleanup(
            $I,
            [$incomeId],
            [$incomeCategoryId],
            $walletId,
        );
    }

    public function exportIgnoresTransfers(ApiTester $I): void
    {
        $fromWalletId = $this->createWallet($I, 'Экспорт пер A');
        $toWalletId = $this->createWallet($I, 'Экспорт пер B');
        $incomeCategoryId = $this->createCategory($I, 'ТестЭкспДоход3', 'income');

        $incomeId = $this->createTransaction(
            $I,
            $fromWalletId,
            'income',
            70000,
            '2026-09-05',
            $incomeCategoryId,
            'Оплата',
            null,
            null,
        );

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions/transfer', [
            'amount' => 30000,
            'date' => '2026-09-12',
            'fromWalletId' => $fromWalletId,
            'toWalletId' => $toWalletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $transferId = (int) $I->grabDataFromResponseByJsonPath('$.data[0].id')[0];

        $I->sendGET('/export?from=2026-09-01&to=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->dontSeeResponseContains('2026-09-12;30000;');
        $I->dontSeeResponseContains('2026-09-12;-30000;');

        $I->sendDELETE("/transactions/{$transferId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanup(
            $I,
            [$incomeId],
            [$incomeCategoryId],
            $fromWalletId,
            $toWalletId,
        );
    }

    public function exportNeutralizesCsvFormulaInjection(ApiTester $I): void
    {
        $walletId = $this->createWallet($I, 'Экспорт CSV-инъекция');
        $incomeCategoryId = $this->createCategory($I, 'ТестЭкспФормула', 'income');

        $counterpartyId = $this->createCounterparty($I, '=1+1', null);

        $incomeId = $this->createTransaction(
            $I,
            $walletId,
            'income',
            10000,
            '2026-09-15',
            $incomeCategoryId,
            '=2+2',
            $counterpartyId,
            null,
        );

        $I->sendGET('/export?from=2026-09-01&to=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::OK);

        // REPORT #13: опасные префиксы экранируются апострофом — Excel
        // интерпретирует значение как текст, а не как формулу.
        $I->seeResponseContains("'=1+1");
        $I->seeResponseContains("'=2+2");

        $this->cleanup(
            $I,
            [$incomeId],
            [$incomeCategoryId],
            $walletId,
        );
    }

    public function exportValidationFails(ApiTester $I): void
    {
        $I->sendGET('/export');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/export?from=2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/export?from=not-a-date&to=2026-09-30');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/export?from=2026-09-30&to=2026-09-01');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET('/export?from=2026-09-01&to=2026-09-30&format=xml');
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

    private function createCounterparty(ApiTester $I, string $name, ?string $inn): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', [
            'name' => $name,
            'inn' => $inn,
        ]);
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
        ?string $description,
        ?int $counterpartyId,
        ?int $vatRate,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/transactions', [
            'type' => $type,
            'amount' => $amount,
            'date' => $date,
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'description' => $description,
            'counterpartyId' => $counterpartyId,
            'vatRate' => $vatRate,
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