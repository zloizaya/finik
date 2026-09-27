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

final readonly class BudgetCest
{
    public function createBudget(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'Бюджетная категория', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $categoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
            'thresholdPercent' => 80,
            'categoryId' => $categoryId,
        ]);

        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'limit' => 1000000,
                'periodStart' => '2026-09-01',
                'periodEnd' => '2026-09-30',
                'categoryId' => $categoryId,
            ],
        ]);

        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendDELETE("/budgets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/categories/{$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function createBudgetValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 0,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function createBudgetInvalidPeriodFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 100,
            'periodStart' => '2026-09-30',
            'periodEnd' => '2026-09-01',
        ]);

        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function usageCalculatedFromExpenses(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'Бюджетная категория usage', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetCategoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/categories', ['name' => 'Другая категория', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $otherCategoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/wallets', ['name' => 'Кошелёк бюджета', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
            'categoryId' => $budgetCategoryId,
        ]);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 300000,
            'date' => '2026-09-05',
            'categoryId' => $budgetCategoryId,
        ]);
        $expenseId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 500000,
            'date' => '2026-09-06',
            'categoryId' => $otherCategoryId,
        ]);
        $otherCategoryExpenseId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 900000,
            'date' => '2026-10-15',
            'categoryId' => $budgetCategoryId,
        ]);
        $outsideExpenseId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['spent' => 300000, 'limit' => 1000000, 'percent' => 30, 'thresholdExceeded' => false],
        ]);

        $I->sendPATCH("/budgets/{$budgetId}", ['thresholdPercent' => 20]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/budgets/{$budgetId}/usage");
        $I->seeResponseContainsJson(['data' => ['thresholdExceeded' => true]]);

        foreach ([$expenseId, $otherCategoryExpenseId, $outsideExpenseId] as $transactionId) {
            $I->sendDELETE("/transactions/{$transactionId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/categories/{$budgetCategoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/categories/{$otherCategoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateOnlyOnePeriodBoundFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 100000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
        ]);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/budgets/{$id}", ['periodStart' => '2026-10-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/budgets/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function updateBudgetClearsCategory(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/categories', ['name' => 'Бюджет категория clear', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $categoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/budgets', [
            'limit' => 100000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPATCH("/budgets/{$budgetId}", ['categoryId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['categoryId' => null, 'categoryName' => null]]);

        $I->sendGET("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['categoryId' => null]]);

        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/categories/{$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function viewNotFound(ApiTester $I): void
    {
        $I->sendGET('/budgets/999999/usage');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->seeResponseContainsJson(['status' => 'failed']);
    }

    public function planVsFactReturnsVariance(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/categories', ['name' => 'План-факт категория', 'type' => 'expense']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $categoryId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/wallets', ['name' => 'Кошелёк план-факт', 'currency' => 'RUB']);
        $walletId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-10-31',
            'categoryId' => $categoryId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/budgets/{$budgetId}/plan", ['planAmount' => 200000]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->sendPOST('/transactions', [
            'type' => 'expense',
            'walletId' => $walletId,
            'amount' => 50000,
            'date' => '2026-09-10',
            'categoryId' => $categoryId,
        ]);
        $txId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/budgets/{$budgetId}/plan-vs-fact", ['from' => '2026-09-01', 'to' => '2026-10-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'planned' => 400000,
                'actual' => 50000,
                'variance' => 350000,
                'byPeriod' => [
                    0 => ['periodStart' => '2026-09-01', 'planned' => 200000, 'actual' => 50000],
                    1 => ['periodStart' => '2026-10-01', 'planned' => 200000, 'actual' => 0],
                ],
            ],
        ]);

        $I->sendDELETE("/transactions/{$txId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/categories/{$categoryId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/wallets/{$walletId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function planVsFactValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/budgets/{$budgetId}/plan-vs-fact", ['from' => '2026-09-30', 'to' => '2026-09-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendGET("/budgets/{$budgetId}/plan-vs-fact");
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function setPlanAndGetPlan(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/budgets/{$budgetId}/plan", ['planAmount' => 200000]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/budgets/{$budgetId}/plan");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => ['planAmount' => 200000, 'plans' => []],
        ]);

        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function setPlanToNullClearsIt(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/budgets/{$budgetId}/plan", ['planAmount' => 200000]);
        $I->sendPOST("/budgets/{$budgetId}/plan", ['planAmount' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/budgets/{$budgetId}/plan");
        $I->seeResponseContainsJson(['data' => ['planAmount' => null]]);

        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function setPlanValidationFails(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2026-09-01',
            'periodEnd' => '2026-09-30',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/budgets/{$budgetId}/plan", ['planAmount' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendPOST("/budgets/{$budgetId}/plan", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function planVariancePercentComputed(ApiTester $I): void
    {
        // Период 2019 года намеренно «пустой»: сценарий проверяет процент
        // отклонения при нулевом факте, а общая тестовая БД содержит операции
        // за текущий месяц (иначе тест зависит от чужих fixtures).
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 1000000,
            'periodStart' => '2019-01-01',
            'periodEnd' => '2019-01-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/budgets/{$budgetId}/plan", ['planAmount' => 200000]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/budgets/{$budgetId}/plan-vs-fact", ['from' => '2019-01-01', 'to' => '2019-01-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'status' => 'success',
            'data' => [
                'variancePercent' => 100,
                'byPeriod' => [0 => ['variancePercent' => 100]],
            ],
        ]);

        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }
}