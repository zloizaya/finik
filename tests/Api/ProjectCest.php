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
use PHPUnit\Framework\Assert;

use function bin2hex;
use function random_bytes;

/**
 * Проекты: участники, план-факт по проекту и сквозной фильтр projectId
 * в отчётах. Данные уникальны на прогон и подчищаются в конце каждого теста —
 * объектные ограничения manager и глобальные агрегаты отчётов не должны
 * видеть чужие проекты.
 */
final readonly class ProjectCest
{
    private const CLEAN_MONTH_START = '2031-05-01';
    private const CLEAN_MONTH_END = '2031-05-31';

    /**
     * Отчёты агрегируют по всей БД; счета получают «outstanding» только после
     * `send`. Чистим справочник контрагентов до и после каждого теста — иначе
     * сиды `db:seed` повлияли бы на receivables/aging.
     */
    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        // Сиды контрагентов мешают счётчикам по проекту; справочник заново
        // восстанавливается после прогона через `yii db:seed`.
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function _after(ApiTester $I): void
    {
        exec('php ' . dirname(__DIR__, 2) . '/yii counterparty:clear 2>&1');
    }

    public function createProjectAllFields(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $projectId = $this->createProject($I, [
            'name' => 'Проект ' . $suffix,
            'code' => 'PR-' . $suffix,
            'status' => 'active',
            'startsAt' => '2026-01-01',
            'endsAt' => '2026-12-31',
            'budgetAmount' => 5000000,
            'currency' => 'RUB',
            'description' => 'Полный набор полей',
        ]);

        $I->seeResponseContainsJson([
            'data' => [
                'name' => 'Проект ' . $suffix,
                'code' => 'PR-' . $suffix,
                'status' => 'active',
                'startsAt' => '2026-01-01',
                'endsAt' => '2026-12-31',
                'budgetAmount' => 5000000,
                'currency' => 'RUB',
                'description' => 'Полный набор полей',
            ],
        ]);

        // Автор становится участником проекта (роль manager).
        $I->sendGET("/projects/{$projectId}/members");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['role' => 'manager']]]);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function createProjectDuplicateNameFails(ApiTester $I): void
    {
        $name = 'Дубль имени ' . $this->suffix();
        $projectId = $this->createProject($I, ['name' => $name]);

        $I->sendPOST('/projects', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['status' => 'failed']);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function createProjectDuplicateCodeFails(ApiTester $I): void
    {
        $code = 'DUP-' . $this->suffix();
        $projectId = $this->createProject($I, ['name' => 'Первый ' . $this->suffix(), 'code' => $code]);

        $I->sendPOST('/projects', ['name' => 'Второй ' . $this->suffix(), 'code' => $code]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function createProjectInvalidInputFails(ApiTester $I): void
    {
        $I->sendPOST('/projects', ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/projects', ['name' => 'x', 'status' => 'bogus']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/projects', ['name' => 'x', 'budgetAmount' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/projects', ['name' => 'x', 'startsAt' => 'not-a-date']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/projects', ['name' => 'x', 'startsAt' => '2026-12-31', 'endsAt' => '2026-01-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Несуществующий заказчик.
        $I->sendPOST('/projects', ['name' => 'x', 'customerId' => 9999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function listProjectsPagedAndFiltered(ApiTester $I): void
    {
        $a = $this->createProject($I, ['name' => 'Список A ' . $this->suffix()]);
        $b = $this->createProject($I, ['name' => 'Список B ' . $this->suffix()]);

        // Пагинация: структура стабильна, но общий total зависит от сирот
        // других прогонов в общей тестовой БД — проверяем только форму.
        $I->sendGET('/projects?perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['page' => 1, 'perPage' => 1]]);

        // Фильтр по статусу: ищем свои проекты, а не точные total.
        $I->sendPATCH("/projects/{$a}", ['status' => 'completed']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/projects?status=completed&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$a})]");

        $I->sendGET('/projects?status=active&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$b})]");

        $this->cleanupProjects($I, [$a, $b]);
    }

    public function searchAndBatchNamesByIds(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $alpha = $this->createProject($I, [
            'name' => 'Альфа ' . $suffix,
            'code' => 'AL-' . $suffix,
        ]);
        $beta = $this->createProject($I, [
            'name' => 'Бета ' . $suffix,
            'code' => 'BE-' . $suffix,
        ]);

        $I->sendGET('/projects', ['search' => 'Альфа ' . $suffix, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$alpha})]");
        $I->dontSeeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$beta})]");

        $I->sendGET('/projects', ['search' => 'AL-' . $suffix, 'perPage' => 200]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$alpha})]");

        $I->sendGET('/projects/names', ['ids' => "{$alpha},{$beta},9999999"]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $names = $I->grabDataFromResponseByJsonPath('$.data')[0];
        Assert::assertCount(2, $names);
        $I->seeResponseContainsJson([
            'data' => [
                ['id' => $alpha, 'name' => 'Альфа ' . $suffix, 'code' => 'AL-' . $suffix],
                ['id' => $beta, 'name' => 'Бета ' . $suffix, 'code' => 'BE-' . $suffix],
            ],
        ]);

        $I->sendGET('/projects/names', ['ids' => 'not-a-list']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Мягко удалённый проект исчезает из batch-выдачи.
        $I->sendDELETE("/projects/{$beta}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/projects/names', ['ids' => "{$alpha},{$beta}"]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseJsonMatchesJsonPath("\$.data[?(@.id == {$beta})]");

        $this->cleanupProjects($I, [$alpha]);
    }

    public function viewProjectReturnsDetailAndNotFound(ApiTester $I): void
    {
        $projectId = $this->createProject($I, ['name' => 'Деталь ' . $this->suffix()]);

        $I->sendGET("/projects/{$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success', 'data' => ['id' => $projectId]]);

        $I->sendGET('/projects/9999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function updateProjectChangesFields(ApiTester $I): void
    {
        $projectId = $this->createProject($I, ['name' => 'До ' . $this->suffix(), 'code' => 'U-' . $this->suffix()]);
        // Имя-цель тоже суффиксуем: глобальная уникальность name ломает
        // тест на сироте от любого прерванного прогона.
        $afterName = 'После ' . $this->suffix();

        $I->sendPATCH("/projects/{$projectId}", [
            'name' => $afterName,
            'status' => 'paused',
            'budgetAmount' => 700000,
            'description' => null,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['name' => $afterName, 'status' => 'paused', 'budgetAmount' => 700000, 'description' => null],
        ]);

        $I->sendPATCH('/projects/9999999', ['name' => 'x']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPATCH("/projects/{$projectId}", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function updateProjectPeriodAndTransactionProject(ApiTester $I): void
    {
        $projectId = $this->createProject($I, ['name' => 'Период ' . $this->suffix()]);

        // Даты приходят строками: сервис обязан их разобрать, а не упасть.
        $I->sendPATCH("/projects/{$projectId}", [
            'startsAt' => '2031-01-01',
            'endsAt' => '2031-12-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['startsAt' => '2031-01-01', 'endsAt' => '2031-12-31']]);

        $I->sendPATCH("/projects/{$projectId}", ['startsAt' => '2032-01-01', 'endsAt' => '2031-01-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $walletId = $this->createWallet($I, 'Кошелёк проекта ' . $this->suffix());
        $transactionId = $this->createTransaction($I, $walletId, 'expense', 10000, '2031-03-15', null);

        $I->sendPATCH("/transactions/{$transactionId}", ['projectId' => $projectId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/transactions/{$transactionId}");
        $I->seeResponseContainsJson(['data' => ['projectId' => $projectId]]);

        $I->sendPATCH("/transactions/{$transactionId}", ['projectId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/transactions/{$transactionId}");
        $I->seeResponseContainsJson(['data' => ['projectId' => null]]);

        $I->sendPATCH("/transactions/{$transactionId}", ['projectId' => 9999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanupTransactions($I, [$transactionId]);
        $this->cleanupWallets($I, [$walletId]);
        $this->cleanupProjects($I, [$projectId]);
    }

    public function budgetsAreFilteredByProject(ApiTester $I): void
    {
        $projectId = $this->createProject($I, ['name' => 'Бюджеты ' . $this->suffix()]);

        $I->sendPOST('/budgets', [
            'limit' => 100000,
            'periodStart' => '2031-01-01',
            'periodEnd' => '2031-12-31',
            'projectId' => $projectId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $withProject = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/budgets', [
            'limit' => 100000,
            'periodStart' => '2031-01-01',
            'periodEnd' => '2031-12-31',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $withoutProject = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/budgets?projectId={$projectId}&perPage=200");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$withProject})]");
        $I->dontSeeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$withoutProject})]");

        foreach ([$withProject, $withoutProject] as $budgetId) {
            $I->sendDELETE("/budgets/{$budgetId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $this->cleanupProjects($I, [$projectId]);
    }

    public function deleteAndRestoreProject(ApiTester $I): void
    {
        $projectId = $this->createProject($I, ['name' => 'Мусор ' . $this->suffix()]);

        $I->sendDELETE("/projects/{$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/projects/{$projectId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST("/projects/{$projectId}/restore");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/projects/{$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function addAndRemoveMember(ApiTester $I): void
    {
        $projectId = $this->createProject($I, ['name' => 'Участники ' . $this->suffix()]);
        $userId = (string) $this->currentUserId($I);

        // Автор уже участник — повторное добавление даёт 409.
        $I->sendPOST("/projects/{$projectId}/members", ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Добавляем того же пользователя с ролью viewer — конфликт независимо от роли.
        $I->sendPOST("/projects/{$projectId}/members", ['userId' => $userId, 'role' => 'viewer']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/projects/9999999/members', ['userId' => $userId]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST("/projects/{$projectId}/members", ['userId' => 9999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST("/projects/{$projectId}/members", ['userId' => $userId, 'role' => 'bogus']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Убираем автора из участников.
        $I->sendDELETE("/projects/{$projectId}/members/{$userId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendDELETE("/projects/{$projectId}/members/{$userId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function projectPlanVsFactUsesProjectBudget(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $walletId = $this->createWallet($I, 'Кошелёк ПВФ ' . $suffix);
        $incomeCategoryId = $this->createCategory($I, 'ПВФДоход ' . $suffix, 'income');
        $expenseCategoryId = $this->createCategory($I, 'ПВФРасход ' . $suffix, 'expense');

        $projectId = $this->createProject($I, [
            'name' => 'ПВФ ' . $suffix,
            'budgetAmount' => 1000000,
        ]);

        $incomeId = $this->createTransaction($I, $walletId, 'income', 120000, '2031-06-05', $incomeCategoryId, $projectId);
        $expenseId = $this->createTransaction($I, $walletId, 'expense', 40000, '2031-06-10', $expenseCategoryId, $projectId);

        $I->sendGET("/projects/{$projectId}/plan-vs-fact", ['from' => '2031-06-01', 'to' => '2031-06-30']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'plan' => 1000000,
                'income' => 120000,
                'expense' => 40000,
                'margin' => 80000,
                'marginPercent' => 67,
                'variance' => 960000,
                'outOfPlanCount' => 0,
                'byCategory' => [
                    ['categoryId' => $expenseCategoryId, 'type' => 'expense', 'plan' => 0, 'actual' => 40000],
                    ['categoryId' => $incomeCategoryId, 'type' => 'income', 'plan' => 0, 'actual' => 120000],
                ],
            ],
        ]);

        $I->sendGET("/projects/{$projectId}/plan-vs-fact", ['from' => '2031-06-30', 'to' => '2031-06-01']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $this->cleanupTransactions($I, [$incomeId, $expenseId]);
        $this->cleanupCategories($I, [$incomeCategoryId, $expenseCategoryId]);
        $this->cleanupWallets($I, [$walletId]);
        $this->cleanupProjects($I, [$projectId]);
    }

    public function projectPlanVsFactFlagsOutOfPlanExpenses(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $walletId = $this->createWallet($I, 'Кошелёк ПВФ2 ' . $suffix);
        $expenseCategoryId = $this->createCategory($I, 'ПВФАр ' . $suffix, 'expense');

        $projectId = $this->createProject($I, ['name' => 'ПВФ2 ' . $suffix]);

        $coveredId = $this->createTransaction($I, $walletId, 'expense', 40000, '2031-07-05', $expenseCategoryId, $projectId);
        $uncoveredId = $this->createTransaction($I, $walletId, 'expense', 5000, '2031-07-10', null, $projectId);

        // Бюджет проекта по одной категории — расход без категории вне плана.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 100000,
            'periodStart' => '2031-07-01',
            'periodEnd' => '2031-07-31',
            'categoryId' => $expenseCategoryId,
            'projectId' => $projectId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET("/projects/{$projectId}/plan-vs-fact", ['from' => '2031-07-01', 'to' => '2031-07-31']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'plan' => 100000,
                'expense' => 45000,
                'variance' => 55000,
                'outOfPlanCount' => 1,
                'outOfPlanAmount' => 5000,
                'outOfPlan' => [['id' => $uncoveredId, 'amount' => 5000]],
                'byCategory' => [
                    ['categoryId' => $expenseCategoryId, 'plan' => 100000, 'actual' => 40000],
                    ['categoryId' => null, 'categoryName' => 'Без категории', 'actual' => 5000],
                ],
            ],
        ]);

        $this->cleanupTransactions($I, [$coveredId, $uncoveredId]);
        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupCategories($I, [$expenseCategoryId]);
        $this->cleanupWallets($I, [$walletId]);
        $this->cleanupProjects($I, [$projectId]);
    }

    public function rBACManagerCreatesOwnProjectAndObjectsFilterByMembership(ApiTester $I): void
    {
        // Проект, созданный админом (manager не участник), manager не видит.
        $suffix = $this->suffix();
        $adminProjectId = $this->createProject($I, ['name' => 'Чужой ' . $suffix]);

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/projects', ['name' => 'Свой ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $managerProjectId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Список под manager: только его проекты (автор = участник).
        $I->sendGET('/projects?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['items' => [['name' => 'Свой ' . $suffix]]]]);
        $I->dontSeeResponseContainsJson(['data' => ['items' => [['name' => 'Чужой ' . $suffix]]]]);

        // Объектный скоуп: чужой проект manager не видит.
        $I->sendGET("/projects/{$adminProjectId}");
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Batch-имена тоже не раскрывают чужой проект.
        $I->sendGET('/projects/names', ['ids' => "{$adminProjectId},{$managerProjectId}"]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data[?(@.id == {$managerProjectId})]");
        $I->dontSeeResponseJsonMatchesJsonPath("\$.data[?(@.id == {$adminProjectId})]");

        // Вернёмся под admin для подчистки.
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);

        $this->cleanupProjects($I, [$managerProjectId, $adminProjectId]);
    }

    public function rBACAccountantReadOnly(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $projectId = $this->createProject($I, ['name' => 'Бухгалтер ' . $suffix]);

        $token = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($token);

        $I->sendGET('/projects?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        // Batch-имена доступны бухгалтерии на чтение.
        $I->sendGET('/projects/names', ['ids' => (string) $projectId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $projectId]]]);

        $I->sendPOST('/projects', ['name' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Вернёмся под admin для подчистки.
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);

        $I->sendGET("/projects/{$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->cleanupProjects($I, [$projectId]);
    }

    public function reportFiltersByProjectIdAcrossAllReports(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $walletId = $this->createWallet($I, 'Кошелёк фильтры ' . $suffix);
        $incomeCategoryId = $this->createCategory($I, 'ФДоход ' . $suffix, 'income');
        $expenseCategoryId = $this->createCategory($I, 'ФРасход ' . $suffix, 'expense');

        $projectId = $this->createProject($I, ['name' => 'Фильтр ' . $suffix]);

        // Базовые агрегаты периода ДО создания своих операций: общий отчёт
        // глобален и включает сирот упавших прогонов.
        $I->sendGET('/reports/income-statement?from=' . self::CLEAN_MONTH_START . '&to=' . self::CLEAN_MONTH_END);
        $I->seeResponseCodeIs(HttpCode::OK);
        $baseIncome = (int) $I->grabDataFromResponseByJsonPath('$.data.income')[0];
        $baseExpense = (int) $I->grabDataFromResponseByJsonPath('$.data.expense')[0];

        $I->sendGET('/reports/cash-flow?from=' . self::CLEAN_MONTH_START . '&to=' . self::CLEAN_MONTH_END);
        $I->seeResponseCodeIs(HttpCode::OK);
        $baseOperating = (int) $I->grabDataFromResponseByJsonPath('$.data.operating')[0];

        $pIncomeId = $this->createTransaction($I, $walletId, 'income', 200000, self::CLEAN_MONTH_START, $incomeCategoryId, $projectId);
        $pExpenseId = $this->createTransaction($I, $walletId, 'expense', 40000, '2031-05-10', $expenseCategoryId, $projectId);
        $oIncomeId = $this->createTransaction($I, $walletId, 'income', 99000, '2031-05-03', $incomeCategoryId);
        $oExpenseId = $this->createTransaction($I, $walletId, 'expense', 23000, '2031-05-15', $expenseCategoryId);

        // Общий отчёт вырос на величины всех своих операций (и проекта, и «чужих»).
        $I->sendGET('/reports/income-statement?from=' . self::CLEAN_MONTH_START . '&to=' . self::CLEAN_MONTH_END);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['income' => $baseIncome + 299000, 'expense' => $baseExpense + 63000]]);

        $I->sendGET('/reports/income-statement?from=' . self::CLEAN_MONTH_START . '&to=' . self::CLEAN_MONTH_END . "&projectId={$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        // Фильтр по проекту — только свои операции (чужие сироты имеют другой project_id).
        $I->seeResponseContainsJson(['data' => ['income' => 200000, 'expense' => 40000]]);

        // --- Cash flow (та же база против сирот). ---
        $I->sendGET('/reports/cash-flow?from=' . self::CLEAN_MONTH_START . '&to=' . self::CLEAN_MONTH_END);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operating' => $baseOperating + 236000, 'netChange' => $baseOperating + 236000]]);

        $I->sendGET('/reports/cash-flow?from=' . self::CLEAN_MONTH_START . '&to=' . self::CLEAN_MONTH_END . "&projectId={$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['operating' => 160000, 'netChange' => 160000]]);

        // --- Balance sheet: активы = только операции проекта. ---
        $I->sendGET('/reports/balance-sheet?asOf=' . self::CLEAN_MONTH_END . "&projectId={$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['assets' => 160000]]);
        $I->seeResponseContainsJson([
            'data' => ['wallets' => [['id' => $walletId, 'balanceBase' => 160000]]],
        ]);

        // --- Платёжный календарь (фиксированный кошелёк). ---
        // Доход/расход по дням календарь получает из плановых платежей; операции
        // участвуют только в открывающем остатке (их здесь нет — остаток 0).
        $calendar = self::CLEAN_MONTH_START . '&to=' . self::CLEAN_MONTH_END . "&walletId={$walletId}";

        // Общий календарь: оба плановых платежа периода.
        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2031-05-21',
            'amount' => 40000,
            'direction' => 'out',
            'walletId' => $walletId,
            'projectId' => $projectId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $spProjectId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/scheduled-payments', [
            'dueDate' => '2031-05-22',
            'amount' => 23000,
            'direction' => 'out',
            'walletId' => $walletId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $spOtherId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendGET('/reports/payment-calendar?from=' . $calendar);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['totals' => ['totalInflow' => 0, 'totalOutflow' => 63000, 'closingBalance' => -63000]]]);

        $I->sendGET('/reports/payment-calendar?from=' . $calendar . "&projectId={$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['totals' => ['totalInflow' => 0, 'totalOutflow' => 40000, 'closingBalance' => -40000]]]);

        // --- Дебиторка: счёт проекта. ---
        $counterpartyId = $this->createCounterparty($I, 'Покупатель ' . $suffix);
        $invoiceId = $this->createInvoice($I, 'PJ-' . $suffix, $counterpartyId, 'receivable', 700000, '2031-05-20', true, $projectId);
        $this->createInvoice($I, 'PJ2-' . $suffix, $counterpartyId, 'receivable', 100000, '2031-05-25', true);

        $I->sendGET('/reports/receivables?asOf=' . self::CLEAN_MONTH_END . "&projectId={$projectId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 700000]]);

        // --- План-факт бюджета проекта: факт только по проекту. ---
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => 300000,
            'periodStart' => self::CLEAN_MONTH_START,
            'periodEnd' => self::CLEAN_MONTH_END,
            'categoryId' => $expenseCategoryId,
            'projectId' => $projectId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $budgetId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST("/budgets/{$budgetId}/plan", ['planAmount' => 100000]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/budgets/{$budgetId}/plan-vs-fact", ['from' => self::CLEAN_MONTH_START, 'to' => self::CLEAN_MONTH_END]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['planned' => 100000, 'actual' => 63000]]);

        $I->sendGET("/budgets/{$budgetId}/plan-vs-fact", ['from' => self::CLEAN_MONTH_START, 'to' => self::CLEAN_MONTH_END, 'projectId' => $projectId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['planned' => 100000, 'actual' => 40000, 'variance' => 60000]]);

        // --- Подчистка. ---
        $I->sendDELETE("/scheduled-payments/{$spProjectId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/scheduled-payments/{$spOtherId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/invoices/{$invoiceId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupTransactions($I, [$pIncomeId, $pExpenseId, $oIncomeId, $oExpenseId]);
        $this->cleanupCategories($I, [$incomeCategoryId, $expenseCategoryId]);
        $this->cleanupWallets($I, [$walletId]);
        $this->cleanupProjects($I, [$projectId]);
    }

    public function reportInvalidProjectIdFails(ApiTester $I): void
    {
        $I->sendGET('/reports/income-statement?from=2031-08-01&to=2031-08-31&projectId=abc');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/balance-sheet?asOf=2031-08-31&projectId=-1');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendGET('/reports/payment-calendar?from=2031-08-01&to=2031-08-31&projectId=1.5');
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    // ---------------------------------------------------------------------
    // Хелперы
    // ---------------------------------------------------------------------

    private function suffix(): string
    {
        return bin2hex(random_bytes(6));
    }

    private function currentUserId(ApiTester $I): int
    {
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    /** @param array<string, mixed> $overrides */
    private function createProject(ApiTester $I, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/projects', array_merge(['name' => 'Проект'], $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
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

    private function createTransaction(
        ApiTester $I,
        int $walletId,
        string $type,
        int $amount,
        string $date,
        ?int $categoryId,
        ?int $projectId = null,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $payload = [
            'type' => $type,
            'amount' => $amount,
            'date' => $date,
            'walletId' => $walletId,
            'description' => 'Тест проекта',
        ];
        if ($categoryId !== null) {
            $payload['categoryId'] = $categoryId;
        }
        if ($projectId !== null) {
            $payload['projectId'] = $projectId;
        }

        $I->sendPOST('/transactions', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createCounterparty(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createInvoice(
        ApiTester $I,
        string $number,
        int $counterpartyId,
        string $kind,
        int $amount,
        string $dueAt,
        bool $send,
        ?int $projectId = null,
    ): int {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $payload = [
            'number' => $number,
            'counterpartyId' => $counterpartyId,
            'kind' => $kind,
            'issuedAt' => self::CLEAN_MONTH_START,
            'dueAt' => $dueAt,
            'amount' => $amount,
        ];
        if ($projectId !== null) {
            $payload['projectId'] = $projectId;
        }

        $I->sendPOST('/invoices', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $invoiceId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        if ($send) {
            $I->sendPOST("/invoices/{$invoiceId}/send");
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        return $invoiceId;
    }

    /** @param list<int> $transactionIds */
    private function cleanupTransactions(ApiTester $I, array $transactionIds): void
    {
        foreach ($transactionIds as $id) {
            $I->sendDELETE("/transactions/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    /** @param list<int> $categoryIds */
    private function cleanupCategories(ApiTester $I, array $categoryIds): void
    {
        foreach ($categoryIds as $id) {
            $I->sendDELETE("/categories/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    /** @param list<int> $walletIds */
    private function cleanupWallets(ApiTester $I, array $walletIds): void
    {
        foreach ($walletIds as $id) {
            $I->sendDELETE("/wallets/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    /** @param list<int> $projectIds */
    private function cleanupProjects(ApiTester $I, array $projectIds): void
    {
        foreach ($projectIds as $id) {
            $I->sendDELETE("/projects/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }
}