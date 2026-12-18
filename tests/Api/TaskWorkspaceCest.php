<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function bin2hex;
use function random_bytes;

/**
 * Рабочие пространства задач: CRUD, дефолтное пространство, конфликты и RBAC.
 */
final class TaskWorkspaceCest
{
    /** @var list<int> */
    private array $workspaceIds = [];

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
        foreach ($this->workspaceIds as $workspaceId) {
            $I->sendDELETE('/task-workspaces/' . $workspaceId);
        }
        $this->taskIds = [];
        $this->workspaceIds = [];
    }

    public function createUpdateDeleteWorkspace(ApiTester $I): void
    {
        $name = 'Пространство ' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/task-workspaces');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data[0].tasksCount');
        $I->seeResponseContainsJson(['data' => [['isDefault' => true]]]);

        $I->sendPOST('/task-workspaces', [
            'name' => $name,
            'description' => 'Описание',
            'color' => '#123ABC',
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => $name,
                'description' => 'Описание',
                'color' => '#123ABC',
                'isDefault' => false,
                'tasksCount' => 0,
            ],
        ]);
        $workspaceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->workspaceIds[] = $workspaceId;

        $I->sendPOST('/task-workspaces', ['name' => mb_strtolower($name)]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/task-workspaces', [
            'name' => 'Плохой цвет ' . bin2hex(random_bytes(2)),
            'color' => 'red',
        ]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/task-workspaces/' . $workspaceId, [
            'name' => $name . ' (обновлено)',
            'description' => null,
            'color' => '#654321',
            'sortOrder' => 50,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'name' => $name . ' (обновлено)',
                'description' => null,
                'color' => '#654321',
                'sortOrder' => 50,
            ],
        ]);

        $I->sendDELETE('/task-workspaces/' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->workspaceIds = [];
    }

    public function usedAndDefaultWorkspacesCannotBeDeleted(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendGET('/task-workspaces');
        $workspaces = $I->grabDataFromResponseByJsonPath('$.data')[0] ?? [];
        $defaultId = 0;
        foreach ($workspaces as $workspace) {
            if (($workspace['isDefault'] ?? false) === true) {
                $defaultId = (int) $workspace['id'];
                break;
            }
        }
        Assert::assertGreaterThan(0, $defaultId, 'Default task workspace is missing.');

        $I->sendDELETE('/task-workspaces/' . $defaultId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/task-workspaces', ['name' => 'Используемое ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $workspaceId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->workspaceIds[] = $workspaceId;

        $I->sendPOST('/tasks', ['title' => 'Задача в пространстве', 'workspaceId' => $workspaceId]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $taskId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->taskIds[] = $taskId;

        $I->sendDELETE('/task-workspaces/' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['usageCount' => 1]);

        $I->sendDELETE('/tasks/' . $taskId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->taskIds = [];

        $I->sendDELETE('/task-workspaces/' . $workspaceId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->workspaceIds = [];
    }

    public function workspaceMutationsAreAdminOnly(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $name = 'Недопустимое ' . bin2hex(random_bytes(4));

        foreach ([['accountant@finik.local', 'acc123'], ['manager@finik.local', 'mng123']] as [$email, $password]) {
            $this->loginAs($I, $email, $password);
            $I->sendGET('/task-workspaces');
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->sendPOST('/task-workspaces', ['name' => $name]);
            $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        }
    }

    public function invalidWorkspaceRequestsAreRejected(ApiTester $I): void
    {

        $I->sendPOST('/task-workspaces', ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/task-workspaces/99999999', ['name' => 'Неизвестное']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/task-workspaces/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/tasks', ['title' => 'Неверное пространство', 'workspaceId' => 99_999_999]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $token = $I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? '';
        $I->amBearerAuthenticated((string) $token);
    }
}
