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
use function random_bytes;
use function str_contains;

/**
 * Скелет модуля crm-automation: справочник действий, CRUD правил, журнал,
 * черновик, шаблоны, RBAC и блокировка маршрутов выключенным модулем.
 */
final readonly class CrmAutomationCest
{
    public function actionTypesSyncIsIdempotentAndMetaIsAvailable(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPOST('/crm/automation/sync');
        $I->seeResponseCodeIs(HttpCode::OK);

        $first = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertSame(18, $first['total']);
        $I->assertSame(18, $first['created'] + $first['updated'] + $first['unchanged']);

        $I->sendPOST('/crm/automation/sync');
        $I->seeResponseCodeIs(HttpCode::OK);
        $second = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertSame(0, $second['created']);
        $I->assertSame(18, $second['unchanged']);

        $I->sendGET('/crm/automation/action-types');
        $I->seeResponseCodeIs(HttpCode::OK);
        $actionTypes = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertCount(18, $actionTypes);
        $I->assertContains('set_field', array_column($actionTypes, 'code'));
        $I->assertContains('call_webhook', array_column($actionTypes, 'code'));

        $I->sendGET('/crm/automation/meta');
        $I->seeResponseCodeIs(HttpCode::OK);
        $meta = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertContains('field_ref', $meta['operators']);
        $I->assertContains('changed_from', $meta['operators']);
        $I->assertContains('between', $meta['operators']);
        $I->assertCount(5, $meta['entities']);
        $I->assertCount(3, $meta['scheduleEvents']);
        $I->assertCount(18, $meta['actions']);
    }

    public function ruleCrudListActivationDuplicateAndReorder(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $name = $this->uniqueName('Правило CRUD');
        $ruleId = $this->createRule($I, $name);

        $I->sendGET('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $ruleId,
                'name' => $name,
                'entity' => 'deal',
                'event' => 'deal.created',
                'version' => 1,
                'isActive' => true,
                'priority' => 100,
                'conditions' => [],
                'actions' => [],
            ],
        ]);

        $I->sendGET('/crm/automation/rules?entity=deal&event=deal.created&search=' . rawurlencode($name));
        $I->seeResponseCodeIs(HttpCode::OK);
        $items = $I->grabDataFromResponseByJsonPath('$.data.items')[0];
        $I->assertContains($ruleId, array_column($items, 'id'));

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPATCH('/crm/automation/rules/' . $ruleId, [
            'priority' => 5,
            'stopOnMatch' => true,
            'conditions' => [
                ['field' => 'amount', 'operator' => 'gt', 'value' => 1_000_000],
            ],
            'actions' => [
                ['type' => 'create_task', 'params' => ['title' => 'Позвонить клиенту']],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson([
            'data' => [
                'id' => $ruleId,
                'priority' => 5,
                'stopOnMatch' => true,
                'version' => 2,
            ],
        ]);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/duplicate');
        $I->seeResponseCodeIs(HttpCode::CREATED);
        $copy = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $copyId = (int) $copy['id'];
        $I->assertFalse($copy['isActive']);
        $I->assertTrue(str_contains((string) $copy['name'], '(копия)'));

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/deactivate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $ruleId, 'isActive' => false]]);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/activate');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['id' => $ruleId, 'isActive' => true]]);

        $I->sendPOST('/crm/automation/rules/reorder', [
            ['id' => $ruleId, 'priority' => 10],
            ['id' => $copyId, 'priority' => 20],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['reordered' => 2]]);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/test', ['entityId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/run', ['entityId' => 999999999]);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/test', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/run', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->sendDELETE('/crm/automation/rules/' . $copyId);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function nameConflictAndInvalidTriggerAreRejected(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $name = $this->uniqueName('Конфликт');
        $ruleId = $this->createRule($I, $name);

        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPOST('/crm/automation/rules', $this->rulePayload(mb_strtoupper($name)));
        $I->seeResponseCodeIs(HttpCode::CONFLICT);

        $I->sendPOST('/crm/automation/rules', $this->rulePayload(
            $this->uniqueName('Неверная пара'),
            ['entity' => 'deal', 'event' => 'invoice.created'],
        ));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/crm/automation/rules', $this->rulePayload(
            $this->uniqueName('Неверная сущность'),
            ['entity' => 'unknown', 'event' => 'deal.created'],
        ));
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Мягкое удаление освобождает регистронезависимое имя.
        $recreatedId = $this->createRule($I, $name);
        $I->assertGreaterThan(0, $recreatedId);

        $I->sendDELETE('/crm/automation/rules/' . $recreatedId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function managerCanReadLogsAndDraftButCannotMutateRules(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $ruleId = $this->createRule($I, $this->uniqueName('RBAC'));

        $managerToken = $this->loginAs($I, 'manager@finik.local', 'mng123');
        $I->amBearerAuthenticated($managerToken);
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/crm/automation/rules');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/crm/automation/action-types');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendPOST('/crm/automation/sync');
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPOST('/crm/automation/rules', $this->rulePayload($this->uniqueName('Нельзя')));
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendPATCH('/crm/automation/rules/' . $ruleId, ['priority' => 1]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        // Dry-run и ручной запуск разрешены менеджеру; без entityId — 422.
        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/test', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->sendPOST('/crm/automation/rules/' . $ruleId . '/run', []);
        $I->seeResponseCodeIs(HttpCode::UNPROCESSABLE_ENTITY);

        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->sendDELETE('/crm/automation/rules/' . $ruleId);
        $I->seeResponseCodeIs(HttpCode::OK);
    }

    public function logsDraftAndTemplatesEndpointsAreAvailable(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendGET('/crm/automation/logs');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['status' => 'success']);

        $I->sendPUT('/crm/automation/draft', [
            'payload' => ['name' => 'Черновик правила', 'entity' => 'deal'],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['payload' => ['name' => 'Черновик правила']]]);

        $I->sendGET('/crm/automation/draft');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['payload' => ['name' => 'Черновик правила']]]);

        $I->sendDELETE('/crm/automation/draft');
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->sendGET('/crm/automation/draft');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeResponseContainsJson(['data' => ['payload' => []]]);

        $I->sendGET('/crm/automation/templates');
        $I->seeResponseCodeIs(HttpCode::OK);
        $templates = $I->grabDataFromResponseByJsonPath('$.data')[0];
        $I->assertCount(8, $templates);
        $codes = array_column($templates, 'code');
        foreach ([
            'deal-created-task',
            'deal-large-amount-notification',
            'deal-stage-comment',
            'deal-won-invoice',
            'deal-lost-analysis-task',
            'deal-stalled-reminder',
            'invoice-overdue-reminder',
            'contract-expiring-task',
        ] as $code) {
            $I->assertContains($code, $codes);
        }
    }

    public function disabledModuleBlocksAllAutomationRoutes(ApiTester $I): void
    {
        $I->amBearerAuthenticated($this->loginAs($I, 'admin@finik.local', 'secret123'));
        $I->haveHttpHeader('Content-Type', 'application/json');

        try {
            $I->sendPATCH('/modules/crm-automation', ['enabled' => false]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeResponseContainsJson(['key' => 'crm-automation', 'enabled' => false]);

            $I->sendGET('/crm/automation/rules');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);

            $I->sendGET('/crm/automation/action-types');
            $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
            $I->seeResponseContainsJson(['code' => 'module_disabled']);

            // Существующий CRM не должен пострадать: префикс другой.
            $I->sendGET('/crm/events');
            $I->seeResponseCodeIs(HttpCode::OK);
        } finally {
            $I->sendPATCH('/modules/crm-automation', ['enabled' => true]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        $I->sendGET('/crm/automation/rules');
        $I->seeResponseCodeIs(HttpCode::OK);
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
     *
     * @return array<string, mixed>
     */
    private function rulePayload(string $name, array $overrides = []): array
    {
        return array_merge([
            'name' => $name,
            'description' => 'Тестовое правило',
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
