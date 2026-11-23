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

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST("/tasks/{$one}/move", ['status' => 'done']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'done', 'boardPosition' => 1]]);

        $I->sendPOST("/tasks/{$two}/move", ['status' => 'done']);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/tasks/board');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data.columns.done');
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

    public function unauthorizedIsRejected(ApiTester $I): void
    {
        $I->deleteHeader('Authorization');
        $I->sendGET('/tasks');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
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
