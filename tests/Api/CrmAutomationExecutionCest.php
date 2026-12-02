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

use function array_column;
use function array_merge;
use function bin2hex;
use function count;
use function exec;
use function random_bytes;
use function rawurlencode;
use function sprintf;

/**
 * PR2: dry-run, ручной запуск, журнал, runOnce и 422-пути условий/действий.
 */
final readonly class CrmAutomationExecutionCest
{
    public function dryRunManualRunAndLog(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $dealId = $this->firstDealId($I);
        $name = $this->uniqueName('Execution');
        $ruleId = $this->createRule($I, $name, [
            'conditions' => [
                ['field' => 'amount', 'operator' => 'gte', 'value' => 0],
            ],
            'actions' => [
                ['type' => 'create_task', 'params' => ['title' => 'Автозадача ' . $name]],
            ],
        ]);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/test', ['entityId' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['matched' => true, 'conditionsValid' => true]]);
        $planned = $I->grabDataFromResponseByJsonPath('$.data.plannedActions')[0];
        $I->assertCount(1, $planned);
        $I->assertTrue($planned[0]['valid']);

        $I->haveHttpHeader('Idempotency-Key', 'manual-' . bin2hex(random_bytes(8)));
        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/run', ['entityId' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $jobId = (int) $I->grabDataFromResponseByJsonPath('$.data.jobId')[0];
        $I->assertGreaterThan(0, $jobId);

        $this->runJob($I, $jobId);

        $I->sendGET('/crm/automation/logs?ruleId=' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $logs = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertNotEmpty($logs);
        $I->assertSame('success', $logs[0]['status']);
        $I->assertTrue($logs[0]['matchedConditions']);
        $I->assertCount(1, $logs[0]['actionsResult']);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function actionFailureProducesPartial(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $dealId = $this->firstDealId($I);
        $ruleId = $this->createRule($I, $this->uniqueName('Partial'), [
            'actions' => [
                ['type' => 'create_task', 'params' => ['title' => 'Успешная задача']],
                ['type' => 'change_stage', 'params' => ['stageId' => 999999999]],
            ],
        ]);

        $I->haveHttpHeader('Idempotency-Key', 'manual-' . bin2hex(random_bytes(8)));
        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/run', ['entityId' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $jobId = (int) $I->grabDataFromResponseByJsonPath('$.data.jobId')[0];
        $this->runJob($I, $jobId);

        $I->sendGET('/crm/automation/logs?ruleId=' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $logs = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertSame('partial', $logs[0]['status']);
        $statuses = array_column($logs[0]['actionsResult'], 'status');
        $I->assertContains('success', $statuses);
        $I->assertContains('failed', $statuses);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function runOnceFiresOnlyOnce(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $dealId = $this->firstDealId($I);
        $ruleId = $this->createRule($I, $this->uniqueName('RunOnce'), [
            'runOnce' => true,
            'actions' => [
                ['type' => 'create_task', 'params' => ['title' => 'Один раз']],
            ],
        ]);

        foreach ([1, 2] as $attempt) {
            $I->haveHttpHeader('Idempotency-Key', 'run-once-' . $attempt . '-' . bin2hex(random_bytes(8)));
            $I->sendPOST('/crm/automation/rules/' . $ruleId . '/run', ['entityId' => $dealId]);
            $I->seeResponseCodeIs(HttpCode::ACCEPTED);
            $jobId = (int) $I->grabDataFromResponseByJsonPath('$.data.jobId')[0];
            $this->runJob($I, $jobId);
        }

        $I->sendGET('/crm/automation/logs?ruleId=' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $logs = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertCount(2, $logs);
        $statuses = array_column($logs, 'status');
        $I->assertContains('success', $statuses);
        $I->assertContains('skipped', $statuses);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function invalidConditionsAndSsrfReturn422(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/crm/automation/rules', $this->rulePayload($this->uniqueName('Bad condition'), [
            'conditions' => [
                ['field' => 'unknown', 'operator' => 'eq', 'value' => 1],
            ],
        ]));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseContainsJson(['error_data' => ['conditions.0.field' => 'Field "unknown" is not allowed for entity "deal".']]);

        $I->sendPOST('/crm/automation/rules', $this->rulePayload($this->uniqueName('SSRF'), [
            'actions' => [
                ['type' => 'http_request', 'params' => ['url' => 'http://example.com/hook']],
            ],
        ]));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $data = $I->grabDataFromResponseByJsonPath('$.error_data')[0];
        $I->assertArrayHasKey('actions.0.params.url', $data);
    }

    public function createTaskActionAcceptsActiveTaskTypeAndRejectsInactive(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $dealId = $this->firstDealId($I);
        $typeName = $this->uniqueName('Автотип');
        $I->sendPOST('/task-types', ['name' => $typeName, 'color' => '#2563EB']);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $typeId = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];

        $taskTitle = $this->uniqueName('Задача с типом');
        $ruleId = $this->createRule($I, $this->uniqueName('Typed task'), [
            'actions' => [
                [
                    'type' => 'create_task',
                    'params' => ['title' => $taskTitle, 'taskTypeId' => $typeId],
                ],
            ],
        ]);

        $I->haveHttpHeader('Idempotency-Key', 'typed-task-' . bin2hex(random_bytes(8)));
        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/run', ['entityId' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $jobId = (int) $I->grabDataFromResponseByJsonPath('$.data.jobId')[0];
        $this->runJob($I, $jobId);

        $I->sendGET('/tasks?q=' . rawurlencode($taskTitle));
        $I->seeResponseCodeIs(HttpCode::OK);
        $createdTasks = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertNotEmpty($createdTasks);
        $I->assertSame($typeId, $createdTasks[0]['taskTypeId'] ?? null);
        $I->assertSame($typeName, $createdTasks[0]['taskType']['name'] ?? null);
        $taskId = (int) $createdTasks[0]['id'];

        // Выключенный тип нельзя назначить новой задаче автоматизации.
        $I->sendPATCH('/task-types/' . $typeId, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->haveHttpHeader('Idempotency-Key', 'inactive-rule-' . bin2hex(random_bytes(8)));
        $failedRuleId = $this->createRule($I, $this->uniqueName('Inactive task type'), [
            'actions' => [
                [
                    'type' => 'create_task',
                    'params' => ['title' => $this->uniqueName('Неактивный тип'), 'taskTypeId' => $typeId],
                ],
            ],
        ]);

        $I->haveHttpHeader('Idempotency-Key', 'inactive-task-' . bin2hex(random_bytes(8)));
        $I->sendPOST('/crm/automation/rules/' . $failedRuleId . '/run', ['entityId' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::ACCEPTED);
        $failedJobId = (int) $I->grabDataFromResponseByJsonPath('$.data.jobId')[0];
        $this->runJobExpectingFailure($I, $failedJobId);

        $I->sendGET('/crm/automation/logs?ruleId=' . $failedRuleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $logs = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertNotEmpty($logs);
        $I->assertSame('failed', $logs[0]['status']);
        $I->assertSame('failed', $logs[0]['actionsResult'][0]['status'] ?? null);
        $I->assertStringContainsString(
            'active',
            (string) ($logs[0]['actionsResult'][0]['error'] ?? ''),
        );

        $I->sendDELETE('/crm/automation/rules/' . $failedRuleId);
        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->sendDELETE('/tasks/' . $taskId);
        $I->sendDELETE('/task-types/' . $typeId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function managerCanDryRunButNotCreateRules(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $dealId = $this->firstDealId($I);
        $ruleId = $this->createRule($I, $this->uniqueName('Manager dry-run'));

        $I->amBearerAuthenticated($this->loginAs($I, 'manager@finik.local', 'mng123'));
        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/test', ['entityId' => $dealId]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/crm/automation/rules', $this->rulePayload($this->uniqueName('Manager cannot')));
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function dealCreationPublishesAutomationEventAndRunsRule(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $ruleId = $this->createRule($I, $this->uniqueName('Event'), [
            'actions' => [
                ['type' => 'add_comment', 'params' => ['text' => 'Сделка создана автоматически']],
            ],
        ]);

        $I->sendGET('/deal-pipelines');
        $I->seeResponseCodeIs(HttpCode::OK);
        $pipelines = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertNotEmpty($pipelines);
        $pipelineId = (int) $pipelines[0]['id'];

        $I->sendPOST('/deals', [
            'title' => $this->uniqueName('Automation deal'),
            'pipelineId' => $pipelineId,
            'amount' => 123456,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);

        $jobId = $this->latestPendingJob($I);
        $this->runJob($I, $jobId);

        $I->sendGET('/crm/automation/logs?ruleId=' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $logs = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertNotEmpty($logs);
        $I->assertSame('success', $logs[0]['status']);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function schedulerIsIdempotentAndEnqueuesTargets(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $dealId = $this->firstDealId($I);
        $ruleId = $this->createRule($I, $this->uniqueName('Schedule'), [
            'event' => 'schedule.daily',
            'targetFilter' => [
                ['field' => 'id', 'operator' => 'eq', 'value' => $dealId],
            ],
            'actions' => [
                ['type' => 'create_task', 'params' => ['title' => 'Ежедневная проверка']],
            ],
        ]);

        $first = $this->runConsole('./yii crm-automation:schedule --date=2026-12-01 2>&1');
        $I->assertStringContainsString('enqueued=1', $first);

        $second = $this->runConsole('./yii crm-automation:schedule --date=2026-12-01 2>&1');
        $I->assertStringContainsString('enqueued=0', $second);

        $jobId = $this->latestPendingJob($I);
        $this->runJob($I, $jobId);

        $I->sendGET('/crm/automation/logs?ruleId=' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $logs = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertNotEmpty($logs);
        $I->assertSame('success', $logs[0]['status']);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    private function latestPendingJob(ApiTester $I): int
    {
        $I->sendGET('/jobs?type=crm:automation:run&status=pending&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertNotEmpty($items);

        return (int) $items[0]['id'];
    }

    private function runConsole(string $command): string
    {
        $output = [];
        $code = 0;
        exec($command, $output, $code);
        if ($code !== 0) {
            throw new \RuntimeException(implode("\n", $output));
        }

        return implode("\n", $output);
    }

    private function firstDealId(ApiTester $I): int
    {
        $I->sendGET('/deals?perPage=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertNotEmpty($items);

        return (int) $items[0]['id'];
    }

    private function runJob(ApiTester $I, int $jobId): void
    {
        $output = [];
        $code = 0;
        exec('./yii queue:run ' . $jobId . ' 2>&1', $output, $code);
        $I->assertSame(0, $code, implode("\n", $output));
    }

    /** Полностью провалившееся действие завершает job с ненулевым кодом. */
    private function runJobExpectingFailure(ApiTester $I, int $jobId): void
    {
        $output = [];
        $code = 0;
        exec('./yii queue:run ' . $jobId . ' 2>&1', $output, $code);
        $I->assertNotSame(0, $code, implode("\n", $output));
    }

    private function createRule(ApiTester $I, string $name, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/automation/rules', $this->rulePayload($name, $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);

        return (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function rulePayload(string $name, array $overrides = []): array
    {
        return array_merge([
            'name' => $name,
            'description' => 'Тест исполнения',
            'entity' => 'deal',
            'event' => 'deal.created',
            'conditions' => [],
            'actions' => [],
            'isActive' => true,
            'priority' => 100,
            'stopOnMatch' => false,
            'runOnce' => false,
        ], $overrides);
    }

    private function uniqueName(string $prefix): string
    {
        return $prefix . ' ' . bin2hex(random_bytes(4));
    }

    private function loginAs(ApiTester $I, string $email, string $password): string
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/auth/tokens', ['email' => $email, 'password' => $password]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return (string) $I->grabDataFromResponseByJsonPath('$.data.token')[0];
    }
}
