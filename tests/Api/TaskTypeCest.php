<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Support\ApiTester;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function bin2hex;
use function dirname;
use function exec;
use function implode;
use function is_array;
use function json_decode;
use function random_bytes;
use function rawurlencode;

/**
 * Справочник типов задач: CRUD, RBAC, usageCount, backfill старых описаний.
 */
final class TaskTypeCest
{
    /** @var list<int> */
    private array $typeIds = [];

    /** @var list<int> */
    private array $taskIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        foreach ($this->taskIds as $taskId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/tasks/' . $taskId);
        }
        foreach ($this->typeIds as $typeId) {
            $I->haveHttpHeader('Content-Type', 'application/json');
            $I->sendDELETE('/task-types/' . $typeId);
        }
        $this->taskIds = [];
        $this->typeIds = [];
    }

    public function createUpdateDeleteType(ApiTester $I): void
    {
        $name = 'Тип ' . bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/task-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseJsonMatchesJsonPath('$.data[0].usageCount');

        $I->sendPOST('/task-types', ['name' => $name, 'color' => '#123ABC']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $I->seeResponseContainsJson([
            'data' => ['name' => $name, 'color' => '#123ABC', 'isActive' => true, 'usageCount' => 0],
        ]);
        $typeId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->typeIds[] = $typeId;

        $I->sendPOST('/task-types', ['name' => mb_strtolower($name)]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/task-types', ['name' => 'Плохой цвет ' . bin2hex(random_bytes(2)), 'color' => 'red']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/task-types/' . $typeId, [
            'name' => $name . ' (архив)',
            'color' => '#654321',
            'isActive' => false,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => ['name' => $name . ' (архив)', 'color' => '#654321', 'isActive' => false],
        ]);

        $I->sendGET('/task-types');
        $I->seeResponseContainsJson(['data' => [['id' => $typeId, 'isActive' => false]]]);
        $I->sendGET('/task-types?active=true');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeResponseContainsJson(['data' => [['id' => $typeId]]]);

        $I->sendDELETE('/task-types/' . $typeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->typeIds = [];
    }

    public function usedTypeCannotBeDeletedAndReportsUsage(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/task-types', ['name' => 'Используемый ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $typeId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->typeIds[] = $typeId;

        $I->sendPOST('/tasks', ['title' => 'Задача с используемым типом', 'typeId' => $typeId]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $taskId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->taskIds[] = $taskId;

        $I->sendDELETE('/task-types/' . $typeId);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeResponseContainsJson(['usageCount' => 1]);

        $I->sendDELETE('/tasks/' . $taskId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->taskIds = [];

        $I->sendDELETE('/task-types/' . $typeId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->typeIds = [];
    }

    public function typeCrudIsAdminOnly(ApiTester $I): void
    {
        $this->loginAs($I, 'accountant@finik.local', 'acc123');
        $I->sendGET('/task-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/task-types', ['name' => 'Тип бухгалтера']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->sendGET('/task-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/task-types', ['name' => 'Тип менеджера']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
    }

    public function invalidTypeRequestsAreRejected(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/task-types', ['name' => '']);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/task-types', ['name' => 'Неактивный ' . bin2hex(random_bytes(4))]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $inactiveTypeId = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->typeIds[] = $inactiveTypeId;
        $I->sendPATCH('/task-types/' . $inactiveTypeId, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendPOST('/tasks', ['title' => 'Задача с неактивным типом', 'typeId' => $inactiveTypeId]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPATCH('/task-types/99999999', ['name' => 'Неизвестный']);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendDELETE('/task-types/99999999');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function disabledModuleBlocksTaskTypeRoutes(ApiTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');

        try {
            $I->sendPATCH('/modules/task', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson(['key' => 'task', 'enabled' => false]);

            $I->sendGET('/task-types');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);

            $I->sendGET('/tasks');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);
        } finally {
            $I->sendPATCH('/modules/task', ['enabled' => true]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->sendGET('/task-types');
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    /**
     * Проверяем реальную миграцию: старые описания "Тип: …" после
     * rollback/up должны получить type_id, а текст описания — не измениться.
     */
    public function backfillMapsLegacyDescriptionMetadata(ApiTester $I): void
    {
        $marker = 'backfill-' . bin2hex(random_bytes(4));
        $legacy = [
            'Звонок' => "Позвонить клиенту\n\nТип: Звонок · Время: 10:00",
            'Письмо' => "Тип: Письмо",
            'Встреча' => "Обсудить условия\n\nТип: Встреча",
            'Другое' => "Тип: Другое",
            'Неизвестный' => "Тип: Неизвестный",
            'Без метки' => "Описание без метаданных",
        ];

        $I->haveHttpHeader('Content-Type', 'application/json');
        foreach ($legacy as $label => $description) {
            $I->sendPOST('/tasks', [
                'title' => $marker . ' ' . $label,
                'description' => $description,
            ]);
            $I->seeResponseCodeIs(HttpCode::CREATED);
            $this->taskIds[] = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        }

        $yii = dirname(__DIR__, 2) . '/yii';
        // Последние миграции — generalize custom fields и deal_custom_fields,
        // перед ними task_types. Откатываем все три, чтобы проверить backfill.
        foreach ([1, 2, 3] as $_) {
            exec($yii . ' migrate:down --no-interaction 2>&1', $downOutput, $downCode);
            Assert::assertSame(0, $downCode, implode("\n", $downOutput));
        }

        try {
            foreach ([1, 2, 3] as $_) {
                exec($yii . ' migrate:up --no-interaction 2>&1', $upOutput, $upCode);
                Assert::assertSame(0, $upCode, implode("\n", $upOutput));
            }
            $upApplied = true;
        } finally {
            if (!isset($upApplied)) {
                exec($yii . ' migrate:up --no-interaction 2>&1');
                exec($yii . ' migrate:up --no-interaction 2>&1');
                exec($yii . ' migrate:up --no-interaction 2>&1');
            }
        }

        $I->sendGET('/task-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decodedTypes = json_decode($I->grabResponse(), true);
        $types = is_array($decodedTypes) && is_array($decodedTypes['data'] ?? null) ? $decodedTypes['data'] : [];
        $typeIds = [];
        foreach ($types as $type) {
            $typeIds[(string) ($type['name'] ?? '')] = (int) ($type['id'] ?? 0);
        }
        foreach (['Звонок', 'Письмо', 'Встреча', 'Другое'] as $name) {
            Assert::assertArrayHasKey($name, $typeIds);
        }

        $I->sendGET('/tasks?q=' . rawurlencode($marker));
        $I->seeResponseCodeIs(HttpCode::OK);
        $decodedTasks = json_decode($I->grabResponse(), true);
        $tasks = is_array($decodedTasks) && is_array($decodedTasks['data'] ?? null) ? $decodedTasks['data'] : [];
        $byTitle = [];
        foreach ($tasks as $task) {
            $byTitle[(string) ($task['title'] ?? '')] = $task;
        }

        $expected = [
            'Звонок' => $typeIds['Звонок'],
            'Письмо' => $typeIds['Письмо'],
            'Встреча' => $typeIds['Встреча'],
            'Другое' => $typeIds['Другое'],
            'Неизвестный' => null,
            'Без метки' => null,
        ];
        foreach ($expected as $label => $expectedTypeId) {
            $task = $byTitle[$marker . ' ' . $label] ?? null;
            Assert::assertIsArray($task, 'Backfilled task is missing: ' . $label);
            Assert::assertSame($expectedTypeId, $task['taskTypeId'] ?? null, 'Unexpected backfill result: ' . $label);
            Assert::assertSame($legacy[$label], $task['description'] ?? null, 'Description changed: ' . $label);
        }
    }

    private function loginAs(ApiTester $I, string $email, string $password): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amBearerAuthenticated((string) ($I->grabDataFromResponseByJsonPath('$.data.token')[0] ?? ''));
    }
}
