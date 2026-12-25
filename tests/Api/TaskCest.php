<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

final readonly class TaskCest
{
    public function crudAndCompleteReopen(ApiTester $I): void
    {
        $id = $this->create($I, 'Задача CRUD');
        $I->sendGET("/tasks/{$id}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $id, 'title' => 'Задача CRUD', 'status' => 'todo']]);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH("/tasks/{$id}", ['title' => 'Обновлена', 'priority' => 'high']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['title' => 'Обновлена', 'priority' => 'high']]);

        $I->sendPOST("/tasks/{$id}/complete", []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'done']]);
        $I->sendPOST("/tasks/{$id}/complete", []);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST("/tasks/{$id}/reopen", []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'todo']]);
        $I->sendPOST("/tasks/{$id}/reopen", []);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
    }

    public function moveWithoutPositionGoesToEnd(ApiTester $I): void
    {
        $one = $this->create($I, 'Первая');
        $two = $this->create($I, 'Вторая');

        // `cancelled` не заполняется сидами — проверяем пустую колонку,
        // иначе позиция зависит от demo-задач и порядка тестов.
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/tasks/{$one}/move", ['status' => 'cancelled']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled', 'boardPosition' => 1]]);

        $I->sendPOST("/tasks/{$two}/move", ['status' => 'cancelled']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $workspaceId = $this->defaultWorkspaceId($I);
        $cancelledStageId = $this->stageIdByName($I, $workspaceId, 'Отменено');
        $I->sendGET('/tasks/board?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $columns = $I->grabDataFromResponseByJsonPath('$.data.columns')[0] ?? [];
        Assert::assertArrayHasKey((string) $cancelledStageId, $columns);
    }

    public function assignAndBulkStatus(ApiTester $I): void
    {
        $one = $this->create($I, 'Bulk 1');
        $two = $this->create($I, 'Bulk 2');

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/tasks/{$one}/assign", ['assignee_id' => 1]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['assigneeId' => 1]]);

        $I->sendPOST('/tasks/bulk-status', ['ids' => [$one, $two], 'status' => 'in_progress']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['updated' => 2]]);
    }

    public function controlsAndFilters(ApiTester $I): void
    {
        $id = $this->create($I, 'Контрольная задача');
        $I->sendGET('/tasks?status=todo&q=Контрольная');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $id]]]);
        $I->sendGET('/tasks/controls/overdue');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/tasks/controls/stale');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/tasks/controls/due-soon?days=3');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function allThreeRolesCanRead(ApiTester $I): void
    {
        foreach ([['manager@finik.local', 'mng123'], ['accountant@finik.local', 'acc123']] as [$email, $password]) {
            $I->amBearerAuthenticated($this->loginAs($I, $email, $password));
            $I->sendGET('/tasks');
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    /**
     * Без `task/view-all` список проекта не отдаёт чужие задачи,
     * а пагинированный ответ сохраняет серверные фильтры и сортировку.
     */
    public function projectVisibilityIsServerSide(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/projects', ['name' => 'Проект видимости задач']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $projectId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $adminTaskId = $this->create($I, 'Задача администратора', $projectId);
        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $accountantTaskId = $this->create($I, 'Задача бухгалтера', $projectId);

        $I->sendGET("/tasks?projectId={$projectId}&page=1&perPage=20&sort=priority&direction=desc");
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = $I->grabDataFromResponseByJsonPath('$.data.items[*].id');
        Assert::assertContains($accountantTaskId, array_map('intval', $ids));
        Assert::assertNotContains($adminTaskId, array_map('intval', $ids));

        $I->sendGET("/tasks/{$adminTaskId}");
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $I->sendGET("/tasks?projectId={$projectId}&page=1&perPage=20&mine=1");
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = array_map('intval', $I->grabDataFromResponseByJsonPath('$.data.items[*].id'));
        Assert::assertContains($adminTaskId, $ids);
        Assert::assertNotContains($accountantTaskId, $ids);

        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $permissions = $I->grabDataFromResponseByJsonPath('$.data.permissions')[0] ?? [];
        Assert::assertContains('task/view-all', $permissions);
    }

    public function taskTypeCanBeSetUpdatedAndFiltered(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/task-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $types = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        $typeId = null;
        $typeName = null;
        foreach ($types as $type) {
            if (($type['name'] ?? null) === 'Звонок') {
                $typeId = (int) $type['id'];
                $typeName = (string) $type['name'];
                break;
            }
        }
        Assert::assertNotNull($typeId, 'Seeded task type "Звонок" is missing.');

        $id = $this->create($I, 'Задача с типом');
        $I->sendGET("/tasks/{$id}");
        $I->seeResponseContainsJson(['data' => ['taskTypeId' => null, 'taskType' => null]]);

        $I->sendPATCH("/tasks/{$id}", ['typeId' => $typeId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'typeId' => $typeId,
                'taskTypeId' => $typeId,
                'taskType' => ['id' => $typeId, 'name' => $typeName],
            ],
        ]);

        $I->sendGET('/tasks?typeId=' . $typeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => [['id' => $id, 'taskTypeId' => $typeId]]]);

        $workspaceId = $this->defaultWorkspaceId($I);
        $todoStageId = $this->stageIdByName($I, $workspaceId, 'К выполнению');
        $I->sendGET('/tasks/board?typeId=' . $typeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['columns' => [(string) $todoStageId => [['id' => $id, 'taskType' => ['id' => $typeId, 'name' => $typeName]]]]],
        ]);

        $I->sendPATCH("/tasks/{$id}", ['due_date' => date('Y-m-d', strtotime('-1 day'))]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/tasks/controls/overdue');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['items' => [['id' => $id, 'taskTypeId' => $typeId, 'taskType' => ['id' => $typeId, 'name' => $typeName]]]],
        ]);

        $I->sendPATCH("/tasks/{$id}", ['typeId' => null]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['taskTypeId' => null, 'taskType' => null]]);
    }

    public function createWithTypeAndBackwardCompatibleWithoutType(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/task-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $typeId = (int) ($I->grabDataFromResponseByJsonPath('$.data[0].id')[0] ?? 0);
        Assert::assertGreaterThan(0, $typeId);

        $I->sendPOST('/tasks', ['title' => 'Задача с типом', 'typeId' => $typeId]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['title' => 'Задача с типом', 'taskTypeId' => $typeId]]);

        $I->sendPOST('/tasks', ['title' => 'Задача без типа']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson(['data' => ['title' => 'Задача без типа', 'taskTypeId' => null]]);
    }

    public function invalidTaskTypeIsRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/tasks', ['title' => 'Неизвестный тип', 'typeId' => 99_999_999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $id = $this->create($I, 'Задача для неверного типа');
        $I->sendPATCH("/tasks/{$id}", ['typeId' => 99_999_999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    public function workspaceDefaultsAndMineAssigneeFilter(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $adminId = (int) ($I->grabDataFromResponseByJsonPath('$.data.userId')[0] ?? 0);

        $I->sendGET('/task-workspaces');
        $I->seeResponseCodeIs(HttpCode::OK);
        $defaultId = 0;
        foreach (($I->grabDataFromResponseByJsonPath('$.data')[0] ?? []) as $workspace) {
            if (($workspace['isDefault'] ?? false) === true) {
                $defaultId = (int) $workspace['id'];
                break;
            }
        }
        Assert::assertGreaterThan(0, $defaultId, 'Default task workspace is missing.');

        // Создание без workspaceId кладёт задачу в дефолтное пространство.
        $defaultTaskId = $this->create($I, 'Задача по умолчанию');
        $I->sendGET("/tasks/{$defaultTaskId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['workspaceId' => $defaultId, 'workspaceName' => 'Общие задачи'],
        ]);

        // Задача без исполнителя не попадает в «Мои задачи» даже для автора.
        $I->sendGET('/tasks?mine=assignee');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertNotContains(
            $defaultTaskId,
            array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id')),
        );
        $I->sendGET('/tasks?mine=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertContains(
            $defaultTaskId,
            array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id')),
        );

        // После назначения исполнителем задача появляется в «Моих задачах».
        $I->sendPATCH("/tasks/{$defaultTaskId}", ['assignee_id' => $adminId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/tasks?mine=assignee');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertContains(
            $defaultTaskId,
            array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id')),
        );
        $I->sendGET('/tasks/board?mine=assignee');
        $I->seeResponseCodeIs(HttpCode::OK);
        $columns = $I->grabDataFromResponseByJsonPath('$.data.columns')[0] ?? [];
        $flatIds = [];
        foreach ($columns as $column) {
            foreach ($column as $task) {
                $flatIds[] = (int) $task['id'];
            }
        }
        Assert::assertContains($defaultTaskId, $flatIds);

        // Пространство фильтрует список и доску; задачу можно перенести.
        $I->sendPOST('/task-workspaces', ['name' => 'Фильтр ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $workspaceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendPOST('/tasks', ['title' => 'Задача пространства', 'workspaceId' => $workspaceId]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $workspaceTaskId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);

        $I->sendGET('/tasks?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $ids = array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id'));
        Assert::assertContains($workspaceTaskId, $ids);
        Assert::assertNotContains($defaultTaskId, $ids);

        $workspaceTodoStageId = $this->stageIdByName($I, $workspaceId, 'К выполнению');
        $I->sendGET('/tasks/board?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['columns' => [(string) $workspaceTodoStageId => [['id' => $workspaceTaskId, 'workspaceId' => $workspaceId]]]],
        ]);

        $I->sendPATCH("/tasks/{$workspaceTaskId}", ['workspaceId' => $defaultId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['workspaceId' => $defaultId]]);

        $I->sendDELETE("/tasks/{$workspaceTaskId}");
        $I->sendDELETE("/tasks/{$defaultTaskId}");
        $I->sendDELETE('/task-workspaces/' . $workspaceId);
    }

    public function multipleAssigneesAndLegacyPayload(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $adminId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $managerId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        $I->amBearerAuthenticated($adminToken);
        $I->sendPOST('/tasks', [
            'title' => 'Задача с несколькими исполнителями',
            'assigneeIds' => [$adminId, $managerId, $adminId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $taskId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $assignees = $I->grabDataFromResponseByJsonPath('$.data.assignees')[0] ?? [];
        Assert::assertSame([$adminId, $managerId], array_map(
            static fn(array $item): int => (int) $item['id'],
            $assignees,
        ));
        $I->seeResponseContainsJson(['data' => ['assigneeId' => $adminId]]);

        $I->sendPATCH("/tasks/{$taskId}", ['assigneeIds' => [$managerId], 'assignee_id' => $adminId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['assigneeId' => $managerId]]);

        $I->amBearerAuthenticated($managerToken);
        $I->sendGET('/tasks?mine=assignee');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertContains(
            $taskId,
            array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id')),
        );

        // Пустой список допустим: задача остаётся без исполнителей.
        $I->sendPATCH("/tasks/{$taskId}", ['assigneeIds' => []]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['assigneeId' => null, 'assignees' => []]]);

        $I->amBearerAuthenticated($adminToken);
        // Legacy-поле по-прежнему принимается.
        $I->sendPATCH("/tasks/{$taskId}", ['assignee_id' => $adminId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['assigneeId' => $adminId]]);

        $I->sendPATCH("/tasks/{$taskId}", ['assigneeIds' => [9999999]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE("/tasks/{$taskId}");
    }

    public function projectMembershipExpandsMineAndAllowsManagerEdit(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $accountantId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->amBearerAuthenticated($adminToken);
        $taskIds = [];
        $projectIds = [];
        foreach (['member', 'viewer', 'manager'] as $role) {
            $I->sendPOST('/projects', ['name' => 'Роль ' . $role . ' ' . bin2hex(random_bytes(3))]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $projectId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
            $projectIds[] = $projectId;

            $I->sendPOST("/projects/{$projectId}/members", [
                'userId' => (string) $accountantId,
                'role' => $role,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);

            $taskIds[$role] = $this->create($I, 'Задача проекта ' . $role, $projectId);
        }

        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/tasks?mine=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $mineOne = array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id'));
        foreach ($taskIds as $taskId) {
            Assert::assertContains($taskId, $mineOne);
        }

        foreach ($taskIds as $role => $taskId) {
            $I->sendGET('/tasks?mine=assignee');
            $I->seeResponseCodeIs(HttpCode::OK);
            Assert::assertContains(
                $taskId,
                array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id')),
            );

            $I->sendGET("/tasks/{$taskId}");
            $I->seeResponseCodeIs(HttpCode::OK);

            $I->sendPATCH("/tasks/{$taskId}", ['title' => 'Изменено ' . $role]);
            $I->seeResponseCodeIs($role === 'manager' ? HttpCode::OK : HttpCode::FORBIDDEN);
        }

        $I->amBearerAuthenticated($adminToken);
        foreach ($taskIds as $taskId) {
            $I->sendDELETE("/tasks/{$taskId}");
        }
        foreach ($projectIds as $projectId) {
            $I->sendDELETE("/projects/{$projectId}");
        }
    }

    public function managerAndObserverRolesControlMineVisibilityAndEditing(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $adminToken = $this->loginAs($I, 'admin@finik.local', 'secret123');
        $accountantToken = $this->loginAs($I, 'accountant@finik.local', 'acc123');

        $I->amBearerAuthenticated($adminToken);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $adminId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        $observerEmail = 'observer-' . bin2hex(random_bytes(4)) . '@example.com';
        $I->sendPOST('/users', [
            'email' => $observerEmail,
            'password' => 'pass123',
            'firstName' => 'Наблюдатель',
            'lastName' => 'Тестовый',
            'role' => 'accountant',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $observerId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];
        $observerToken = $this->loginAs($I, $observerEmail, 'pass123');

        $I->amBearerAuthenticated($accountantToken);
        $I->sendGET('/auth/me');
        $I->seeResponseCodeIs(HttpCode::OK);
        $accountantId = (int) $I->grabDataFromResponseByJsonPath('$.data.userId')[0];

        $I->sendGET('/tasks/user-options');
        $I->seeResponseCodeIs(HttpCode::OK);
        $userOptions = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        Assert::assertNotEmpty($userOptions);
        Assert::assertContains($accountantId, array_map(
            static fn(array $item): int => (int) $item['id'],
            $userOptions,
        ));

        $I->amBearerAuthenticated($adminToken);
        $I->sendPOST('/tasks', [
            'title' => 'Задача с руководителем и наблюдателями',
            'assigneeIds' => [$adminId],
            'managerId' => $accountantId,
            'observerIds' => [$observerId, $observerId],
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $taskId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $I->seeResponseContainsJson([
            'data' => [
                'managerId' => $accountantId,
                'assigneeId' => $adminId,
            ],
        ]);
        $observers = $I->grabDataFromResponseByJsonPath('$.data.observers')[0] ?? [];
        Assert::assertSame([$observerId], array_map(
            static fn(array $item): int => (int) $item['id'],
            $observers,
        ));
        Assert::assertNotEmpty($I->grabDataFromResponseByJsonPath('$.data.managerName')[0] ?? null);

        // Руководитель задачи видит её в «Моих задачах» и может редактировать/закрывать.
        $I->amBearerAuthenticated($accountantToken);
        foreach (['/tasks?mine=assignee', '/tasks?mine=1'] as $path) {
            $I->sendGET($path);
            $I->seeResponseCodeIs(HttpCode::OK);
            Assert::assertContains(
                $taskId,
                array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id')),
            );
        }
        $I->sendGET('/tasks/board?mine=assignee');
        $I->seeResponseCodeIs(HttpCode::OK);
        $boardColumns = $I->grabDataFromResponseByJsonPath('$.data.columns')[0] ?? [];
        $boardTaskIds = [];
        foreach ($boardColumns as $columnTasks) {
            foreach ($columnTasks as $boardTask) {
                $boardTaskIds[] = (int) $boardTask['id'];
            }
        }
        Assert::assertContains($taskId, $boardTaskIds);

        $I->sendGET("/tasks/{$taskId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPATCH("/tasks/{$taskId}", [
            'title' => 'Изменено руководителем задачи',
            'assigneeIds' => [$adminId],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['title' => 'Изменено руководителем задачи', 'assigneeId' => $adminId]]);
        $I->sendPOST("/tasks/{$taskId}/complete", []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST("/tasks/{$taskId}/reopen", []);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Наблюдатель видит задачу, но не может её менять.
        $I->amBearerAuthenticated($observerToken);
        foreach (['/tasks?mine=assignee', '/tasks?mine=1'] as $path) {
            $I->sendGET($path);
            $I->seeResponseCodeIs(HttpCode::OK);
            Assert::assertContains(
                $taskId,
                array_map('intval', $I->grabDataFromResponseByJsonPath('$.data[*].id')),
            );
        }
        $I->sendGET("/tasks/{$taskId}");
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPATCH("/tasks/{$taskId}", ['title' => 'Нельзя']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPOST("/tasks/{$taskId}/complete", []);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendDELETE("/tasks/{$taskId}");
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Валидация и очистка ролей.
        $I->amBearerAuthenticated($adminToken);
        $I->sendPATCH("/tasks/{$taskId}", ['managerId' => 9999999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPATCH("/tasks/{$taskId}", ['observerIds' => [9999999]]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->sendPATCH("/tasks/{$taskId}", ['managerId' => null, 'observerIds' => []]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['managerId' => null, 'managerName' => null, 'observers' => []],
        ]);

        $I->sendDELETE("/tasks/{$taskId}");
        $I->sendDELETE("/users/{$observerId}");
    }

    public function unauthorizedIsRejected(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/tasks');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    private function defaultWorkspaceId(ApiTester $I): int
    {
        $I->sendGET('/task-workspaces');
        $I->seeResponseCodeIs(HttpCode::OK);
        $workspaces = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        foreach ($workspaces as $workspace) {
            if (($workspace['isDefault'] ?? false) === true) {
                return (int) $workspace['id'];
            }
        }
        Assert::fail('Default task workspace not found.');
    }

    private function stageIdByName(ApiTester $I, int $workspaceId, string $name): int
    {
        $I->sendGET('/task-stages?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $stages = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        foreach ($stages as $stage) {
            if (($stage['name'] ?? null) === $name) {
                return (int) $stage['id'];
            }
        }
        Assert::fail("Task stage {$name} not found.");
    }

    private function create(ApiTester $I, string $title, ?int $projectId = null): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $payload = ['title' => $title, 'priority' => 'normal'];
        if ($projectId !== null) {
            $payload['project_id'] = $projectId;
        }
        $I->sendPOST('/tasks', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
