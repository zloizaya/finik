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

use function array_unique;
use function array_merge;
use function bin2hex;
use function ctype_digit;
use function is_array;
use function is_int;
use function is_string;
use function random_bytes;

/**
 * Этап N2: заявки на оплату с бюджетным светофором, маршруты согласования,
 * approve/reject/pay (immediate и schedule). Данные уникальны на прогон.
 *
 * Маршруты согласования глобальны для общей тестовой БД — каждый тест
 * начинает с очистки всех маршрутов (иначе остатки от упавшего прогона
 * «съедали» бы авто-согласование). Оплаченные заявки не удаляются через API
 * (DELETE запрещён для approved/paid), они остаются сиротами — на
 * детерминированность тестов это не влияет: проверки идут по своим id через
 * JSONPath, а не по суммарным спискам.
 */
final readonly class PaymentRequestCest
{
    private const PERIOD_START = '2031-09-01';
    private const PERIOD_END = '2031-09-30';

    public function _before(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->clearApprovalRoutes($I);
    }

    public function createDraftWithBudgetAndTrafficLight(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $walletId = $this->createWallet($I, 'Кошелёк заявки ' . $suffix);
        $categoryId = $this->createCategory($I, 'Расход заявки ' . $suffix, 'expense');
        $projectId = $this->createProject($I, 'Проект заявки ' . $suffix);
        $budgetId = $this->createBudget($I, 1000000, $categoryId, $projectId);

        $I->sendPOST('/payment-requests', [
            'amount' => 120000,
            'currency' => 'RUB',
            'dueDate' => '2031-09-10',
            'projectId' => $projectId,
            'budgetId' => $budgetId,
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'description' => 'Оплата подрядчику',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Светофор зелёный: лимит 1 000 000, spent/committed = 0, остаток после
        // заявки 880 000 >= резерв 300 000.
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'draft',
                'amount' => 120000,
                'currency' => 'RUB',
                'dueDate' => '2031-09-10',
                'projectId' => $projectId,
                'budgetId' => $budgetId,
                'walletId' => $walletId,
                'categoryId' => $categoryId,
                'description' => 'Оплата подрядчику',
                'trafficLight' => [
                    'level' => 'green',
                    'budgetAmount' => 1000000,
                    'spent' => 0,
                    'committed' => 0,
                    'available' => 1000000,
                    'requestedAmount' => 120000,
                    'availableAfter' => 880000,
                ],
            ],
        ]);
        // Номер уникален по дате (PR-YYYYMMDD-NNN) — формат, а не значение.
        $number = (string) $I->grabDataFromResponseByJsonPath('$.data.number')[0];
        Assert::assertMatchesRegularExpression('/^PR-\d{8}-\d{3}$/', $number);

        // Детальная карточка: approvals пока пусты (draft), светофор есть.
        $I->sendGET("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'approvals' => []]]);

        // Отдельный эндпоинт светофора.
        $I->sendGET("/payment-requests/{$id}/traffic-light");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['level' => 'green', 'availableAfter' => 880000]]);

        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupBudget($I, $budgetId);
        $this->cleanupCategories($I, [$categoryId]);
        $this->cleanupWallets($I, [$walletId]);
        $this->cleanupProjects($I, [$projectId]);
    }

    public function createValidationFails(ApiTester $I): void
    {
        $I->sendPOST('/payment-requests', ['currency' => 'RUB', 'dueDate' => '2031-09-10', 'amount' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payment-requests', ['amount' => 100, 'currency' => 'RUB']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payment-requests', ['amount' => 100, 'currency' => 'XXX', 'dueDate' => '2031-09-10']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/payment-requests', ['amount' => 100, 'currency' => 'RUB', 'dueDate' => 'not-a-date']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function previewTrafficLightComputesLevels(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $categoryId = $this->createCategory($I, 'Превью ' . $suffix, 'expense');
        $projectId = $this->createProject($I, 'Проект превью ' . $suffix);
        $budgetId = $this->createBudget($I, 100000, $categoryId, $projectId);

        // Зелёный: остаток после заявки 90 000 >= резерв 30 000.
        $I->sendGET('/payment-requests/traffic-light-preview', ['amount' => 10000, 'budgetId' => $budgetId, 'dueDate' => '2031-09-10']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['level' => 'green', 'availableAfter' => 90000]]);

        // Жёлтый: 25 000 между 0 и резервом.
        $I->sendGET('/payment-requests/traffic-light-preview', ['amount' => 75000, 'budgetId' => $budgetId, 'dueDate' => '2031-09-10']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['level' => 'yellow', 'availableAfter' => 25000]]);

        // Красный: кратно превышает лимит.
        $I->sendGET('/payment-requests/traffic-light-preview', ['amount' => 150000, 'budgetId' => $budgetId, 'dueDate' => '2031-09-10']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['level' => 'red', 'availableAfter' => -50000]]);

        // Параметры обязательны.
        $I->sendGET('/payment-requests/traffic-light-preview', ['amount' => 10000, 'budgetId' => $budgetId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Неизвестный бюджет -> 404.
        $I->sendGET('/payment-requests/traffic-light-preview', ['amount' => 10000, 'budgetId' => 9999999, 'dueDate' => '2031-09-10']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $this->cleanupBudget($I, $budgetId);
        $this->cleanupCategories($I, [$categoryId]);
        $this->cleanupProjects($I, [$projectId]);
    }

    public function committedApprovedRequestsShiftTrafficLight(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $categoryId = $this->createCategory($I, 'Committed ' . $suffix, 'expense');
        $projectId = $this->createProject($I, 'Проект committed ' . $suffix);
        // Лимит 400 000, резерв 120 000.
        $budgetId = $this->createBudget($I, 400000, $categoryId, $projectId);

        $requestA = $this->createRequest($I, [
            'amount' => 100000,
            'dueDate' => '2031-09-05',
            'projectId' => $projectId,
            'budgetId' => $budgetId,
            'categoryId' => $categoryId,
        ]);

        $requestB = $this->createRequest($I, [
            'amount' => 200000,
            'dueDate' => '2031-09-20',
            'projectId' => $projectId,
            'budgetId' => $budgetId,
            'categoryId' => $categoryId,
        ]);

        // B без учёта A: остаток после заявки 200 000 >= 120 000 — зелёный.
        $I->sendGET("/payment-requests/{$requestB}/traffic-light");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['level' => 'green', 'committed' => 0, 'availableAfter' => 200000]]);

        // Согласуем A (маршрут на менеджера) — теперь B видит committed 100 000
        // и остаток 100 000 < резерв 120 000 — жёлтый.
        $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'role' => 'manager']]);
        $this->submitAndApproveAsManager($I, $requestA);

        $I->sendGET("/payment-requests/{$requestB}/traffic-light");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'level' => 'yellow',
                'committed' => 100000,
                'available' => 300000,
                'availableAfter' => 100000,
            ],
        ]);

        // A согласован, но не оплачен.
        $I->sendGET("/payment-requests/{$requestA}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved', 'statusLabel' => 'Согласована']]);

        // Подчистка: обе draft/rejected удаляются, approved — сирота.
        $I->sendDELETE("/payment-requests/{$requestB}");
        $I->seeResponseCodeIs(HttpCode::OK);

        // Подчистка бюджета/категории/проекта — под admin (менеджер участником
        // проекта не является, удаление проекта ему 403).
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $this->cleanupBudget($I, $budgetId);
        $this->cleanupCategories($I, [$categoryId]);
        $this->cleanupProjects($I, [$projectId]);
    }

    public function submitWithoutRouteAutoApproves(ApiTester $I): void
    {
        $id = $this->createRequest($I, ['amount' => 5000, 'dueDate' => '2031-09-15']);

        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);

        // Повторный submit уже невозможен.
        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Оплатить — перейдёт в paid (без кошелька у заявки -> 422).
        $I->sendPOST("/payment-requests/{$id}/pay", ['mode' => 'immediate']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function managerApprovesViaRoleStep(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $routeId = $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'role' => 'manager']]);
        $id = $this->createRequest($I, ['amount' => 60000, 'dueDate' => '2031-09-18', 'description' => 'На согласование ' . $suffix]);

        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'pending']]);

        // Шаг согласования назначен менеджеру.
        $managerId = (string) $this->userIdFor($I, 'manager@finik.local', 'mng123');
        $I->sendGET("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'approvals' => [
                    ['order' => 1, 'mode' => 'any', 'status' => 'pending', 'approverId' => $managerId],
                ],
            ],
        ]);

        // Автор (admin) не в шаге согласования -> 409.
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $I->sendPOST("/payment-requests/{$id}/approve", ['comment' => 'Сам себя']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Менеджер согласует.
        $this->approveAsManager($I, $id);

        $I->sendGET("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'status' => 'approved',
                'approvals' => [
                    ['status' => 'approved', 'comment' => 'Согласовано', 'decidedVia' => 'web'],
                ],
            ],
        ]);
    }

    public function rejectThenPaySkipped(ApiTester $I): void
    {
        $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'role' => 'manager']]);
        $id = $this->createRequest($I, ['amount' => 30000, 'dueDate' => '2031-09-25']);

        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);

        $I->sendPOST("/payment-requests/{$id}/reject", ['comment' => 'Нет средств']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'rejected']]);

        // Отклонённую оплатить нельзя.
        $I->sendPOST("/payment-requests/{$id}/pay", ['mode' => 'immediate']);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Повторное решение по решённой заявке — конфликт.
        $I->sendPOST("/payment-requests/{$id}/reject");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);

        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function payImmediateCreatesExpenseTransaction(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $walletId = $this->createWallet($I, 'Кошелёк оплаты ' . $suffix);
        $categoryId = $this->createCategory($I, 'Оплата ' . $suffix, 'expense');
        $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'role' => 'manager']]);
        $id = $this->createRequest($I, [
            'amount' => 120000,
            'dueDate' => '2031-09-10',
            'walletId' => $walletId,
            'categoryId' => $categoryId,
            'description' => 'Оплатить сразу ' . $suffix,
        ]);

        $this->submitAndApproveAsManager($I, $id);

        $I->sendPOST("/payment-requests/{$id}/pay", ['mode' => 'immediate', 'paidAt' => '2031-09-11']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['status' => 'paid', 'statusLabel' => 'Оплачена', 'scheduledPaymentId' => null, 'paidAt' => '2031-09-11T00:00:00+00:00'],
        ]);

        // Создана расходная операция на сумме заявки в тот же кошелёк.
        $I->sendGET('/transactions?walletId=' . $walletId . '&from=2031-09-10&to=2031-09-10');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['total' => 1]]);
        $I->seeResponseContainsJson(['data' => ['items' => [['type' => 'expense', 'amount' => 120000]]]]);

        // Общую сумму проверить по списку нельзя: кошелёк уникален на прогон —
        // остатся только полный clean под admin.
        $this->cleanupTransactionsByWallet($I, $walletId);
        $this->cleanupCategories($I, [$categoryId]);
        $this->cleanupWallets($I, [$walletId]);
    }

    public function payScheduleCreatesScheduledPayment(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $walletId = $this->createWallet($I, 'Кошелёк планирования ' . $suffix);
        $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'role' => 'manager']]);
        $id = $this->createRequest($I, [
            'amount' => 80000,
            'dueDate' => '2031-09-21',
            'walletId' => $walletId,
            'description' => 'Запланировать ' . $suffix,
        ]);

        $this->submitAndApproveAsManager($I, $id);

        $I->sendPOST("/payment-requests/{$id}/pay", ['mode' => 'schedule']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'paid']]);

        $scheduledId = (int) $I->grabDataFromResponseByJsonPath('$.data.scheduledPaymentId')[0];
        Assert::assertGreaterThan(0, $scheduledId);

        // Плановый платёж: исходящий, на дату заявки, со статусом planned.
        $I->sendGET("/scheduled-payments/{$scheduledId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['id' => $scheduledId, 'direction' => 'out', 'amount' => 80000, 'dueDate' => '2031-09-21', 'status' => 'planned'],
        ]);

        // Оплаченная заявка удалению не подлежит.
        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Подчистка плана и кошелька (оплата-платёж без транзакций).
        $I->sendDELETE("/scheduled-payments/{$scheduledId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->cleanupWallets($I, [$walletId]);
    }

    public function updateOnlyForDraftAndValidation(ApiTester $I): void
    {
        $id = $this->createRequest($I, ['amount' => 1000, 'dueDate' => '2031-09-05']);

        $I->sendPATCH("/payment-requests/{$id}/submit-do-nothing", []);
        // Несуществующий роут — 404 от маршрутизатора.
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // PATCH пуст — 422.
        $I->sendPATCH("/payment-requests/{$id}", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH("/payment-requests/{$id}", ['amount' => 250000, 'description' => 'Изменено']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['amount' => 250000, 'description' => 'Изменено']]);

        // Очистка nullable-поля пустой строкой.
        $I->sendPATCH("/payment-requests/{$id}", ['description' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['description' => null]]);

        // Невалидная сумма.
        $I->sendPATCH("/payment-requests/{$id}", ['amount' => 0]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Неизвестная заявка.
        $I->sendPATCH('/payment-requests/9999999', ['amount' => 100]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // После submit редактирование недоступно.
        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPATCH("/payment-requests/{$id}", ['amount' => 111]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Согласованную авто-заявку удалить нельзя — approved не входит в удаляемые статусы.
        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function deleteAllowedOnlyInTemporaryStatuses(ApiTester $I): void
    {
        $this->createRoute($I, [['order' => 1, 'mode' => 'any', 'role' => 'manager']]);

        // Пока draft — удаляется.
        $id = $this->createRequest($I, ['amount' => 2000, 'dueDate' => '2031-09-08']);
        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        // После submit (pending) удаляется.
        $id = $this->createRequest($I, ['amount' => 3000, 'dueDate' => '2031-09-09']);
        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'pending']]);
        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);

        // После approve (approved) — нет.
        $id = $this->createRequest($I, ['amount' => 4000, 'dueDate' => '2031-09-12']);
        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendPOST("/payment-requests/{$id}/approve");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    public function approvalRouteCrud(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $currentUserId = $this->userIdFor($I, 'admin@finik.local', 'secret123');

        $I->sendPOST('/approval-routes', [
            'name' => 'Маршрут ' . $suffix,
            'condition' => ['amount' => ['from' => 100000]],
            'steps' => [
                ['order' => 1, 'mode' => 'all', 'role' => 'manager'],
                ['order' => 2, 'mode' => 'any', 'userId' => $currentUserId],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $routeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson(['data' => ['steps' => [['order' => 1], ['order' => 2]]]]);

        // Без имени -> 422.
        $I->sendPOST('/approval-routes', ['steps' => [['order' => 1, 'mode' => 'any', 'role' => 'manager']]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Невалидные шаги.
        $I->sendPOST('/approval-routes', ['name' => 'Пустой ' . $suffix, 'steps' => []]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Список.
        $I->sendGET('/approval-routes?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath("\$.data.items[?(@.id == {$routeId})]");

        // Просмотр.
        $I->sendGET("/approval-routes/{$routeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'Маршрут ' . $suffix, 'isActive' => true]]);

        // PATCH: имя, активность, шаги.
        $I->sendPATCH("/approval-routes/{$routeId}", [
            'name' => 'Маршрут-обновлён ' . $suffix,
            'isActive' => false,
            'steps' => [['order' => 1, 'mode' => 'any', 'role' => 'manager']],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['name' => 'Маршрут-обновлён ' . $suffix, 'isActive' => false]]);

        // PATCH пуст -> 422.
        $I->sendPATCH("/approval-routes/{$routeId}", []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        // Удаление.
        $I->sendDELETE("/approval-routes/{$routeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET("/approval-routes/{$routeId}");
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function managerCanManageEverythingAccountantReadsOnly(ApiTester $I): void
    {
        $suffix = $this->suffix();

        // Менеджер создаёт заявку и маршрут (префиксы payment-request/approval-route).
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);

        $I->sendPOST('/payment-requests', ['amount' => 7000, 'currency' => 'RUB', 'dueDate' => '2031-09-14', 'description' => 'От менеджера ' . $suffix]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $I->sendPOST('/approval-routes', ['name' => 'Менеджерский ' . $suffix, 'steps' => [['order' => 1, 'mode' => 'any', 'role' => 'accountant']]]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $routeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        // Бухгалтер: читает заявки и светофор, согласует — но не создаёт.
        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);

        $I->sendGET('/payment-requests?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET("/payment-requests/{$id}/traffic-light");
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/payment-requests', ['amount' => 100, 'currency' => 'RUB', 'dueDate' => '2031-09-14']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Маршруты бухгалтер не видит вовсе.
        $I->sendGET('/approval-routes');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Админ чистит. Заявку удалит (draft, менеджер оставил в черновике).
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);

        $I->sendDELETE("/approval-routes/{$routeId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE("/payment-requests/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function twoStepAllModeRequiresAllApprovals(ApiTester $I): void
    {
        $suffix = $this->suffix();
        $this->createRoute($I, [
            ['order' => 1, 'mode' => 'all', 'role' => 'manager'],
            ['order' => 2, 'mode' => 'all', 'role' => 'accountant'],
        ]);
        $id = $this->createRequest($I, ['amount' => 99999, 'dueDate' => '2031-09-28', 'description' => 'Двухшаговый ' . $suffix]);

        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'pending']]);

        // Первый шаг — менеджер; бухгалтер раньше времени не может.
        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendPOST("/payment-requests/{$id}/approve");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        // Менеджер проходит первый шаг — заявка ещё pending.
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendPOST("/payment-requests/{$id}/approve");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'pending']]);

        // Бухгалтер проходит второй шаг — заявка согласована.
        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendPOST("/payment-requests/{$id}/approve");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);

        // Повтор под админом: уже решена -> 409.
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $I->sendPOST("/payment-requests/{$id}/approve");
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    // ---------------------------------------------------------------------
    // Хелперы
    // ---------------------------------------------------------------------

    private function suffix(): string
    {
        return bin2hex(random_bytes(6));
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
    }

    private function userIdFor(ApiTester $I, string $email, string $password): string
    {
        $token = $this->loginAs($I, $email, $password);
        $I->amBearerAuthenticated($token);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
    }

    /**
     * Отправка на согласование + согласование менеджером (маршрут уже создан).
     */
    private function submitAndApproveAsManager(ApiTester $I, int $id): void
    {
        $I->sendPOST("/payment-requests/{$id}/submit");
        $I->seeResponseCodeIs(HttpCode::OK);

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendPOST("/payment-requests/{$id}/approve", ['comment' => 'Согласовано']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'approved']]);
    }

    /**
     * Согласовать уже поданную заявку менеджером и вернуть admin-токен.
     */
    private function approveAsManager(ApiTester $I, int $requestId): void
    {
        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendPOST("/payment-requests/{$requestId}/approve", ['comment' => 'Согласовано']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
    }

    /**
     * @param list<array<string, mixed>> $steps
     */
    private function createRoute(ApiTester $I, array $steps): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/approval-routes', [
            'name' => 'Маршрут ' . $this->suffix(),
            'steps' => $steps,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /** @param array<string, mixed> $overrides */
    private function createRequest(ApiTester $I, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/payment-requests', array_merge([
            'amount' => 10000,
            'currency' => 'RUB',
            'dueDate' => '2031-09-10',
        ], $overrides));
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

    private function createProject(ApiTester $I, string $name): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/projects', ['name' => $name]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function createBudget(ApiTester $I, int $limit, int $categoryId, int $projectId): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/budgets', [
            'limit' => $limit,
            'periodStart' => self::PERIOD_START,
            'periodEnd' => self::PERIOD_END,
            'categoryId' => $categoryId,
            'projectId' => $projectId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * Все маршруты согласования — глобальное состояние; чистим перед каждым
     * тестом, чтобы авто-согласование и скоуп маршрутов были предсказуемы.
     */
    private function clearApprovalRoutes(ApiTester $I): void
    {
        $I->sendGET('/approval-routes?perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);

        $ids = [];
        $matches = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        foreach ((array) $matches as $match) {
            if (is_int($match) || (is_string($match) && ctype_digit($match))) {
                $ids[] = (int) $match;
            } elseif (is_array($match)) {
                foreach ($match as $id) {
                    if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                        $ids[] = (int) $id;
                    }
                }
            }
        }

        foreach (array_unique($ids) as $id) {
            $I->sendDELETE("/approval-routes/{$id}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    private function cleanupBudget(ApiTester $I, int $budgetId): void
    {
        $I->sendDELETE("/budgets/{$budgetId}");
        $I->seeResponseCodeIs(HttpCode::OK);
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

    private function cleanupTransactionsByWallet(ApiTester $I, int $walletId): void
    {
        $I->sendGET('/transactions?walletId=' . $walletId . '&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        $transactionIds = [];
        foreach ((array) $ids as $match) {
            if (is_int($match) || (is_string($match) && ctype_digit($match))) {
                $transactionIds[] = (int) $match;
            } elseif (is_array($match)) {
                foreach ($match as $transactionId) {
                    if (is_int($transactionId) || (is_string($transactionId) && ctype_digit($transactionId))) {
                        $transactionIds[] = (int) $transactionId;
                    }
                }
            }
        }

        foreach (array_unique($transactionIds) as $transactionId) {
            $I->sendDELETE("/transactions/{$transactionId}");
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }
}