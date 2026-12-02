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
use App\Tests\Support\DealApiTrait;
use Codeception\Util\HttpCode;
use PHPUnit\Framework\Assert;

use function array_merge;
use function bin2hex;
use function exec;
use function implode;
use function is_array;
use function json_decode;
use function random_bytes;
use function rawurlencode;

/**
 * PR2: пользовательские поля сделок в условиях, действиях и метаданных
 * CRM-автоматизации, включая цепочку `deal.field_changed`.
 */
final class DealCustomFieldAutomationCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $fieldIds = [];

    /** @var list<int> */
    private array $dealIds = [];

    /** @var list<int> */
    private array $ruleIds = [];

    public function _before(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function _after(ApiTester $I): void
    {
        $this->loginAs($I, 'admin@finik.local', 'secret123');
        $I->haveHttpHeader('Content-Type', 'application/json');

        foreach ($this->ruleIds as $ruleId) {
            $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        }
        foreach ($this->dealIds as $dealId) {
            $this->deleteDeal($I, $dealId);
        }
        foreach ($this->fieldIds as $fieldId) {
            $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        }

        $this->ruleIds = [];
        $this->dealIds = [];
        $this->fieldIds = [];
    }

    public function metadataConditionAndSetFieldChain(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $sourceCode = 'source_' . $suffix;
        $statusCode = 'status_' . $suffix;

        $this->createField($I, [
            'code' => $sourceCode,
            'name' => 'Источник ' . $suffix,
            'type' => 'select',
            'options' => [
                ['value' => 'web', 'label' => 'Сайт'],
                ['value' => 'call', 'label' => 'Звонок'],
            ],
        ]);
        $this->createField($I, [
            'code' => $statusCode,
            'name' => 'Статус квалификации ' . $suffix,
            'type' => 'text',
        ]);

        $meta = $this->meta($I);
        $sourceMeta = $meta['fields']['deal']['custom.' . $sourceCode] ?? null;
        Assert::assertIsArray($sourceMeta);
        Assert::assertSame('Источник ' . $suffix, $sourceMeta['label'] ?? null);
        Assert::assertSame('enum', $sourceMeta['type'] ?? null);
        Assert::assertSame(['web', 'call'], $sourceMeta['enumValues'] ?? null);
        Assert::assertSame([
            ['value' => 'web', 'label' => 'Сайт'],
            ['value' => 'call', 'label' => 'Звонок'],
        ], $sourceMeta['options'] ?? null);
        Assert::assertContains('changed_from', $sourceMeta['operators'] ?? []);
        Assert::assertContains('custom.' . $sourceCode, $meta['customFields']['deal'] ?? []);

        $setField = null;
        foreach ($meta['actions'] as $action) {
            if (($action['code'] ?? null) === 'set_field') {
                $setField = $action;
                break;
            }
        }
        Assert::assertIsArray($setField);
        $fieldEnum = $setField['paramsSchema']['properties']['field']['enum'] ?? [];
        Assert::assertContains('custom.' . $sourceCode, $fieldEnum);
        Assert::assertContains('custom.' . $statusCode, $fieldEnum);

        $ruleA = $this->createRule($I, 'Custom set ' . $suffix, [
            'event' => 'deal.created',
            'conditions' => [
                ['field' => 'custom.' . $sourceCode, 'operator' => 'eq', 'value' => 'web'],
            ],
            'actions' => [
                [
                    'type' => 'set_field',
                    'params' => ['field' => 'custom.' . $statusCode, 'value' => 'qualified'],
                ],
            ],
        ]);

        $taskTitle = 'Задача после custom ' . $suffix;
        $ruleB = $this->createRule($I, 'Custom chain ' . $suffix, [
            'event' => 'deal.field_changed',
            'conditions' => [
                ['field' => 'custom.' . $statusCode, 'operator' => 'changed_to', 'value' => 'qualified'],
            ],
            'actions' => [
                ['type' => 'create_task', 'params' => ['title' => $taskTitle]],
            ],
        ]);

        $baselineJobId = $this->latestPendingJobId($I);
        $dealId = $this->createDeal($I, [
            'customFields' => [$sourceCode => 'web'],
        ]);
        $this->dealIds[] = $dealId;

        $this->runAutomationJobsNewerThan($I, $baselineJobId);

        $I->sendGET('/deals/' . $dealId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $sourceCode => 'web',
                    $statusCode => 'qualified',
                ],
            ],
        ]);

        $logsA = $this->logs($I, $ruleA, $dealId);
        Assert::assertNotEmpty($logsA);
        Assert::assertSame('success', $logsA[0]['status'] ?? null);
        Assert::assertTrue($logsA[0]['matchedConditions'] ?? false);
        $action = $logsA[0]['actionsResult'][0] ?? [];
        Assert::assertSame('set_field', $action['type'] ?? null);
        Assert::assertSame('custom.' . $statusCode, $action['output']['field'] ?? null);
        Assert::assertSame('qualified', $action['output']['value'] ?? null);

        $logsB = $this->logs($I, $ruleB, $dealId);
        Assert::assertNotEmpty($logsB);
        Assert::assertSame('success', $logsB[0]['status'] ?? null);
        Assert::assertTrue($logsB[0]['matchedConditions'] ?? false);

        $I->sendGET('/tasks?q=' . rawurlencode($taskTitle));
        $I->seeResponseCodeIs(HttpCode::OK);
        $tasks = $I->grabDataFromResponseByJsonPath('$.data')[0];
        Assert::assertNotEmpty($tasks);
        foreach ($tasks as $task) {
            $I->sendDELETE('/tasks/' . (int) $task['id']);
        }
    }

    public function archivedFieldIsHiddenButOldRulesStayResolvable(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $code = 'archived_' . $suffix;
        $legacyCode = 'legacy_' . $suffix;

        $fieldId = $this->createField($I, [
            'code' => $code,
            'name' => 'Архивное ' . $suffix,
            'type' => 'text',
        ]);

        $dealId = $this->createDeal($I, ['customFields' => [$code => 'old']]);
        $this->dealIds[] = $dealId;

        $ruleId = $this->createRule($I, 'Old archived ' . $suffix, [
            'event' => 'deal.field_changed',
            'conditions' => [
                ['field' => 'custom.' . $code, 'operator' => 'eq', 'value' => 'old'],
            ],
            'actions' => [
                ['type' => 'add_comment', 'params' => ['text' => 'Архивное поле изменилось']],
            ],
        ]);

        // Используемое поле архивируется, значение сохраняется.
        $I->sendDELETE('/deal-custom-fields/' . $fieldId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['archived' => true, 'usageCount' => 1]]);

        $meta = $this->meta($I);
        Assert::assertArrayNotHasKey('custom.' . $code, $meta['fields']['deal'] ?? []);
        Assert::assertNotContains('custom.' . $code, $meta['customFields']['deal'] ?? []);

        // Старое правило остаётся валидным и редактируемым.
        $I->sendPATCH('/crm/automation/rules/' . $ruleId, ['description' => 'Обновлено после архива']);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Новая запись значения архивного поля запрещена.
        $I->sendPATCH('/deals/' . $dealId, ['customFields' => [$code => 'new']]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $code . '"]');

        // set_field на архивное поле отклоняется при сохранении правила.
        $I->sendPOST('/crm/automation/rules', $this->rulePayload('Archived write ' . $suffix, [
            'actions' => [
                ['type' => 'set_field', 'params' => ['field' => 'custom.' . $code, 'value' => 'new']],
            ],
        ]));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["actions.0.params.field"]');

        // Неизвестное custom.* остаётся допустимым для старых правил.
        $legacyRuleId = $this->createRule($I, 'Legacy condition ' . $suffix, [
            'event' => 'deal.field_changed',
            'conditions' => [
                ['field' => 'custom.' . $legacyCode, 'operator' => 'eq', 'value' => 'x'],
            ],
        ]);
        $I->assertGreaterThan(0, $legacyRuleId);

        // Неизвестное поле нельзя записывать.
        $I->sendPOST('/crm/automation/rules', $this->rulePayload('Unknown write ' . $suffix, [
            'actions' => [
                ['type' => 'set_field', 'params' => ['field' => 'custom.' . $legacyCode, 'value' => 'x']],
            ],
        ]));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["actions.0.params.field"]');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createField(ApiTester $I, array $payload): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/deal-custom-fields', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->fieldIds[] = $id;

        return $id;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createRule(ApiTester $I, string $name, array $overrides = []): int
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/automation/rules', $this->rulePayload($name, $overrides));
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) $I->grabDataFromResponseByJsonPath('$.data.id')[0];
        $this->ruleIds[] = $id;

        return $id;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function rulePayload(string $name, array $overrides = []): array
    {
        return array_merge([
            'name' => $name,
            'description' => 'Тест custom-полей',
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

    /**
     * @return array<string, mixed>
     */
    private function meta(ApiTester $I): array
    {
        $I->sendGET('/crm/automation/meta');
        $I->seeResponseCodeIs(HttpCode::OK);
        $decoded = json_decode($I->grabResponse(), true);

        return is_array($decoded) && is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function logs(ApiTester $I, int $ruleId, int $entityId): array
    {
        $I->sendGET('/crm/automation/logs?ruleId=' . $ruleId . '&entityId=' . $entityId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $logs = $I->grabDataFromResponseByJsonPath('$.data.items')[0];

        return is_array($logs) ? $logs : [];
    }

    private function latestPendingJobId(ApiTester $I): int
    {
        $I->sendGET('/jobs?type=crm:automation:run&status=pending&perPage=200');
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];

        return is_array($items) && $items !== [] ? (int) $items[0]['id'] : 0;
    }

    private function runAutomationJobsNewerThan(ApiTester $I, int $baselineJobId): void
    {
        // В очереди могут висеть job'ы демо-сида; запускаем только свои — те,
        // что появились после создания правила/сделки и цепочки field_changed.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $jobId = $this->latestPendingJobId($I);
            if ($jobId < 1 || $jobId <= $baselineJobId) {
                return;
            }

            $output = [];
            $code = 0;
            exec('./yii queue:run ' . $jobId . ' 2>&1', $output, $code);
            $I->assertSame(0, $code, implode("\n", $output));
        }
    }
}
