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
 * PR4: пользовательские поля контрагентов в условиях, действиях и метаданных
 * CRM-автоматизации, включая цепочку `counterparty.updated`.
 */
final class CounterpartyCustomFieldAutomationCest
{
    use DealApiTrait;

    /** @var list<int> */
    private array $fieldIds = [];

    /** @var list<int> */
    private array $counterpartyIds = [];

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
        foreach ($this->counterpartyIds as $counterpartyId) {
            $I->sendDELETE('/counterparties/' . $counterpartyId);
        }
        foreach ($this->fieldIds as $fieldId) {
            $I->sendDELETE('/counterparty-custom-fields/' . $fieldId);
        }

        $this->ruleIds = [];
        $this->counterpartyIds = [];
        $this->fieldIds = [];
    }

    public function metadataConditionAndSetFieldChain(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $industryCode = 'industry_' . $suffix;
        $statusCode = 'contract_status_' . $suffix;
        $managerCode = 'account_manager_' . $suffix;

        $this->createField($I, [
            'code' => $industryCode,
            'name' => 'Отрасль ' . $suffix,
            'type' => 'select',
            'options' => [
                ['value' => 'manufacturing', 'label' => 'Производство'],
                ['value' => 'retail', 'label' => 'Розница'],
            ],
        ]);
        $this->createField($I, [
            'code' => $statusCode,
            'name' => 'Статус договора ' . $suffix,
            'type' => 'select',
            'options' => [
                ['value' => 'negotiation', 'label' => 'Согласование'],
                ['value' => 'active', 'label' => 'Действует'],
            ],
        ]);
        $this->createField($I, [
            'code' => $managerCode,
            'name' => 'Менеджер ' . $suffix,
            'type' => 'reference',
            'options' => ['target' => 'user'],
        ]);

        $meta = $this->meta($I);
        $industryMeta = $meta['fields']['counterparty']['custom.' . $industryCode] ?? null;
        Assert::assertIsArray($industryMeta);
        Assert::assertSame('Отрасль ' . $suffix, $industryMeta['label'] ?? null);
        Assert::assertSame('enum', $industryMeta['type'] ?? null);
        Assert::assertSame(['manufacturing', 'retail'], $industryMeta['enumValues'] ?? null);
        Assert::assertSame([
            ['value' => 'manufacturing', 'label' => 'Производство'],
            ['value' => 'retail', 'label' => 'Розница'],
        ], $industryMeta['options'] ?? null);
        Assert::assertContains('changed_from', $industryMeta['operators'] ?? []);
        Assert::assertContains('field_ref', $industryMeta['operators'] ?? []);

        $managerMeta = $meta['fields']['counterparty']['custom.' . $managerCode] ?? null;
        Assert::assertIsArray($managerMeta);
        Assert::assertSame('reference', $managerMeta['type'] ?? null);
        Assert::assertSame('user', $managerMeta['referenceTarget'] ?? null);

        Assert::assertContains('custom.' . $industryCode, $meta['customFields']['counterparty'] ?? []);
        Assert::assertContains('custom.' . $statusCode, $meta['customFields']['counterparty'] ?? []);

        $setField = null;
        foreach ($meta['actions'] as $action) {
            if (($action['code'] ?? null) === 'set_field') {
                $setField = $action;
                break;
            }
        }
        Assert::assertIsArray($setField);
        $fieldEnum = $setField['paramsSchema']['properties']['field']['enum'] ?? [];
        Assert::assertContains('custom.' . $industryCode, $fieldEnum);
        Assert::assertContains('custom.' . $statusCode, $fieldEnum);

        $ruleA = $this->createRule($I, 'Counterparty custom set ' . $suffix, [
            'entity' => 'counterparty',
            'event' => 'counterparty.created',
            'conditions' => [
                ['field' => 'custom.' . $industryCode, 'operator' => 'eq', 'value' => 'manufacturing'],
            ],
            'actions' => [
                [
                    'type' => 'set_field',
                    'params' => ['field' => 'custom.' . $statusCode, 'value' => 'active'],
                ],
            ],
        ]);

        $taskTitle = 'Задача после counterparty custom ' . $suffix;
        $ruleB = $this->createRule($I, 'Counterparty custom chain ' . $suffix, [
            'entity' => 'counterparty',
            'event' => 'counterparty.updated',
            'conditions' => [
                [
                    'field' => 'custom.' . $statusCode,
                    'operator' => 'changed_to',
                    'value' => 'active',
                ],
            ],
            'actions' => [
                ['type' => 'create_task', 'params' => ['title' => $taskTitle]],
            ],
        ]);

        $baselineJobId = $this->latestPendingJobId($I);
        $counterpartyId = $this->createCounterparty($I, [
            'customFields' => [$industryCode => 'manufacturing'],
        ]);

        $this->runAutomationJobsNewerThan($I, $baselineJobId);

        $I->sendGET('/counterparties/' . $counterpartyId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'customFields' => [
                    $industryCode => 'manufacturing',
                    $statusCode => 'active',
                ],
            ],
        ]);

        $logsA = $this->logs($I, $ruleA, $counterpartyId);
        Assert::assertNotEmpty($logsA);
        Assert::assertSame('success', $logsA[0]['status'] ?? null);
        Assert::assertTrue($logsA[0]['matchedConditions'] ?? false);
        $action = $logsA[0]['actionsResult'][0] ?? [];
        Assert::assertSame('set_field', $action['type'] ?? null);
        Assert::assertSame('custom.' . $statusCode, $action['output']['field'] ?? null);
        Assert::assertSame('active', $action['output']['value'] ?? null);

        $logsB = $this->logs($I, $ruleB, $counterpartyId);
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

    public function archivedAndInactiveFieldsAreHiddenButOldRulesStayResolvable(ApiTester $I): void
    {
        $suffix = bin2hex(random_bytes(4));
        $archivedCode = 'archived_' . $suffix;
        $inactiveCode = 'inactive_' . $suffix;
        $legacyCode = 'legacy_' . $suffix;

        $archivedFieldId = $this->createField($I, [
            'code' => $archivedCode,
            'name' => 'Архивное ' . $suffix,
            'type' => 'text',
        ]);
        $inactiveFieldId = $this->createField($I, [
            'code' => $inactiveCode,
            'name' => 'Отключённое ' . $suffix,
            'type' => 'text',
        ]);

        $counterpartyId = $this->createCounterparty($I, [
            'customFields' => [
                $archivedCode => 'old',
                $inactiveCode => 'disabled',
            ],
        ]);

        $ruleId = $this->createRule($I, 'Old counterparty custom ' . $suffix, [
            'entity' => 'counterparty',
            'event' => 'counterparty.updated',
            'conditions' => [
                [
                    'field' => 'custom.' . $archivedCode,
                    'operator' => 'changed_to',
                    'value' => 'new',
                ],
                [
                    'field' => 'custom.' . $inactiveCode,
                    'operator' => 'eq',
                    'value' => 'disabled',
                ],
            ],
            'actions' => [
                ['type' => 'assign_responsible', 'params' => []],
            ],
        ]);

        // Используемое поле архивируется, значение сохраняется.
        $I->sendDELETE('/counterparty-custom-fields/' . $archivedFieldId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['archived' => true, 'usageCount' => 1]]);

        $I->sendPATCH('/counterparty-custom-fields/' . $inactiveFieldId, ['isActive' => false]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $meta = $this->meta($I);
        Assert::assertArrayNotHasKey('custom.' . $archivedCode, $meta['fields']['counterparty'] ?? []);
        Assert::assertArrayNotHasKey('custom.' . $inactiveCode, $meta['fields']['counterparty'] ?? []);
        Assert::assertNotContains('custom.' . $archivedCode, $meta['customFields']['counterparty'] ?? []);
        Assert::assertNotContains('custom.' . $inactiveCode, $meta['customFields']['counterparty'] ?? []);

        // Старое правило остаётся валидным и редактируемым.
        $I->sendPATCH('/crm/automation/rules/' . $ruleId, ['description' => 'Обновлено после архива']);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Новая запись значений архивного/отключённого поля запрещена.
        $I->sendPATCH('/counterparties/' . $counterpartyId, ['customFields' => [$archivedCode => 'new']]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $archivedCode . '"]');

        $I->sendPATCH('/counterparties/' . $counterpartyId, ['customFields' => [$inactiveCode => 'new']]);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["customFields.' . $inactiveCode . '"]');

        // set_field на архивное/отключённое поле отклоняется при сохранении правила.
        $I->sendPOST('/crm/automation/rules', $this->rulePayload('Archived write ' . $suffix, [
            'entity' => 'counterparty',
            'event' => 'counterparty.updated',
            'actions' => [
                [
                    'type' => 'set_field',
                    'params' => ['field' => 'custom.' . $archivedCode, 'value' => 'new'],
                ],
            ],
        ]));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["actions.0.params.field"]');

        $I->sendPOST('/crm/automation/rules', $this->rulePayload('Inactive write ' . $suffix, [
            'entity' => 'counterparty',
            'event' => 'counterparty.updated',
            'actions' => [
                [
                    'type' => 'set_field',
                    'params' => ['field' => 'custom.' . $inactiveCode, 'value' => 'new'],
                ],
            ],
        ]));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);
        $I->seeResponseJsonMatchesJsonPath('$.error_data["actions.0.params.field"]');

        // Неизвестное custom.* остаётся допустимым для старых правил.
        $legacyRuleId = $this->createRule($I, 'Legacy counterparty condition ' . $suffix, [
            'entity' => 'counterparty',
            'event' => 'counterparty.updated',
            'conditions' => [
                ['field' => 'custom.' . $legacyCode, 'operator' => 'eq', 'value' => 'x'],
            ],
        ]);
        $I->assertGreaterThan(0, $legacyRuleId);

        // Неизвестное поле нельзя записывать.
        $I->sendPOST('/crm/automation/rules', $this->rulePayload('Unknown counterparty write ' . $suffix, [
            'entity' => 'counterparty',
            'event' => 'counterparty.updated',
            'actions' => [
                [
                    'type' => 'set_field',
                    'params' => ['field' => 'custom.' . $legacyCode, 'value' => 'x'],
                ],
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
        $I->sendPOST('/counterparty-custom-fields', $payload);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->fieldIds[] = $id;

        return $id;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createCounterparty(ApiTester $I, array $overrides = []): int
    {
        $suffix = bin2hex(random_bytes(4));
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/counterparties', $overrides + [
            'name' => 'Контрагент automation ' . $suffix,
        ]);
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $id = (int) ($I->grabDataFromResponseByJsonPath('$.data.id')[0] ?? 0);
        $this->counterpartyIds[] = $id;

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
            'description' => 'Тест custom-полей контрагента',
            'entity' => 'counterparty',
            'event' => 'counterparty.updated',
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
        // что появились после создания правила/контрагента и цепочки updated.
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
