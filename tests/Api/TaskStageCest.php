<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function array_map;
use function array_reverse;
use function bin2hex;
use function in_array;
use function mb_strtolower;
use function random_bytes;

/**
 * Стадии задач по рабочим пространствам: CRUD, reorder, изоляция, 409,
 * завершение/переоткрытие через указатели пространства и RBAC.
 */
final class TaskStageCest
{
    /** @var list<int> */
    private array $workspaceIds = [];

    /** @var list<int> */
    private array $stageIds = [];

    /** @var list<int> */
    private array $taskIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
        foreach ($this->taskIds as $taskId) {
            $I->sendDELETE('/tasks/' . $taskId);
        }
        foreach ($this->stageIds as $stageId) {
            $I->sendDELETE('/task-stages/' . $stageId);
        }
        foreach ($this->workspaceIds as $workspaceId) {
            $I->sendDELETE('/task-workspaces/' . $workspaceId);
        }
        $this->taskIds = [];
        $this->stageIds = [];
        $this->workspaceIds = [];
    }

    public function defaultWorkspaceStagesAndCrud(ApiTester $I): void
    {
        $workspaceId = $this->defaultWorkspaceId($I);
        $I->sendGET('/task-stages?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $stages = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        Assert::assertCount(5, $stages);
        $names = array_map(static fn(array $stage): string => (string) $stage['name'], $stages);
        Assert::assertContains('К выполнению', $names);
        Assert::assertContains('Готово', $names);
        Assert::assertContains('Отменено', $names);
        $originalOrder = array_map(static fn(array $stage): int => (int) $stage['id'], $stages);

        $name = 'Согласование ' . bin2hex(random_bytes(3));
        $I->sendPOST('/task-stages', [
            'workspaceId' => $workspaceId,
            'name' => $name,
            'color' => '#AA11BB',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'workspaceId' => $workspaceId,
                'name' => $name,
                'color' => '#AA11BB',
                'tasksCount' => 0,
            ],
        ]);
        $stageId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        Assert::assertGreaterThan(0, $stageId);
        $this->stageIds[] = $stageId;

        $I->sendPOST('/task-stages', [
            'workspaceId' => $workspaceId,
            'name' => mb_strtolower($name),
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/task-stages', [
            'workspaceId' => $workspaceId,
            'name' => 'Плохой цвет ' . bin2hex(random_bytes(2)),
            'color' => 'red',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/task-stages/' . $stageId, [
            'name' => $name . ' (обновлено)',
            'color' => '#123456',
            'sortOrder' => 55,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $stageId,
                'name' => $name . ' (обновлено)',
                'color' => '#123456',
                'sortOrder' => 55,
            ],
        ]);

        $I->sendGET('/task-stages?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $currentStages = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        $currentIds = array_map(static fn(array $stage): int => (int) $stage['id'], $currentStages);
        $reordered = array_reverse($currentIds);
        $I->sendPOST('/task-stages/reorder', [
            'workspaceId' => $workspaceId,
            'stageIds' => $reordered,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendGET('/task-stages?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $afterReorder = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        Assert::assertSame($reordered, array_map(static fn(array $stage): int => (int) $stage['id'], $afterReorder));

        $I->sendPOST('/task-stages/reorder', [
            'workspaceId' => $workspaceId,
            'stageIds' => [$stageId],
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/task-stages/' . $stageId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->stageIds = [];

        $I->sendGET('/task-stages?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $afterDelete = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        $remainingIds = array_map(static fn(array $stage): int => (int) $stage['id'], $afterDelete);
        // Возвращаем исходный относительный порядок, чтобы не влиять на другие тесты.
        $restore = [];
        foreach ($originalOrder as $id) {
            if (in_array($id, $remainingIds, true)) {
                $restore[] = $id;
            }
        }
        $I->sendPOST('/task-stages/reorder', [
            'workspaceId' => $workspaceId,
            'stageIds' => $restore,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function workspaceIsolationCompletionAndUsedStageDelete(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $workspaceName = 'Стадии ' . bin2hex(random_bytes(4));
        $I->sendPOST('/task-workspaces', ['name' => $workspaceName]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $workspaceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        Assert::assertGreaterThan(0, $workspaceId);
        $this->workspaceIds[] = $workspaceId;

        $I->sendGET('/task-stages?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $stages = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        Assert::assertCount(5, $stages);
        $firstStageId = (int) $stages[0]['id'];
        $doneStageId = $this->stageIdByName($I, $workspaceId, 'Готово');
        $cancelledStageId = $this->stageIdByName($I, $workspaceId, 'Отменено');

        $stageName = 'Этап ' . bin2hex(random_bytes(3));
        $I->sendPOST('/task-stages', [
            'workspaceId' => $workspaceId,
            'name' => $stageName,
            'color' => '#2A9D8F',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $customStageId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->stageIds[] = $customStageId;

        $I->sendPOST('/tasks', [
            'title' => 'Задача со стадией ' . bin2hex(random_bytes(3)),
            'workspaceId' => $workspaceId,
            'stageId' => $customStageId,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $taskId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->taskIds[] = $taskId;
        $I->seeResponseContainsJson([
            'data' => [
                'stageId' => $customStageId,
                'stage' => ['id' => $customStageId, 'name' => $stageName, 'color' => '#2A9D8F'],
            ],
        ]);

        $defaultWorkspaceId = $this->defaultWorkspaceId($I);
        $defaultStageId = $this->stageIdByName($I, $defaultWorkspaceId, 'В работе');
        $I->sendPOST('/tasks/' . $taskId . '/move', ['stageId' => $defaultStageId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/task-stages/' . $customStageId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/tasks/' . $taskId . '/move', ['stageId' => $firstStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/tasks/' . $taskId . '/complete', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['status' => 'done', 'stageId' => $doneStageId],
        ]);
        $I->sendPOST('/tasks/' . $taskId . '/reopen', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['status' => 'todo', 'stageId' => $firstStageId],
        ]);

        $I->sendPOST('/tasks/' . $taskId . '/move', ['stageId' => $cancelledStageId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['status' => 'cancelled', 'stageId' => $cancelledStageId]]);

        $I->sendDELETE('/tasks/' . $taskId);
        $this->taskIds = [];
        $I->sendDELETE('/task-stages/' . $customStageId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->stageIds = [];
    }

    public function managerReadsStagesButCannotMutate(ApiTester $I): void
    {
        $workspaceId = $this->defaultWorkspaceId($I);
        $stageId = $this->stageIdByName($I, $workspaceId, 'В работе');

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/task-stages?workspaceId=' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/task-stages', [
            'workspaceId' => $workspaceId,
            'name' => 'Недоступная ' . bin2hex(random_bytes(3)),
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendPATCH('/task-stages/' . $stageId, ['name' => 'Недоступно']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendDELETE('/task-stages/' . $stageId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    private function defaultWorkspaceId(ApiTester $I): int
    {
        $I->sendGET('/task-workspaces');
        $I->seeResponseCodeIs(HttpCode::OK);
        $workspaces = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        foreach ($workspaces as $workspace) {
            if (($workspace['isDefault'] ?? false) === true) {
                Assert::assertArrayHasKey('doneStageId', $workspace);
                Assert::assertArrayHasKey('cancelledStageId', $workspace);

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

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $token = (string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '');
        $I->amBearerAuthenticated($token);

        return $token;
    }
}
