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

namespace App\Tests\Unit\CrmAutomation;

use App\Module\CrmAutomation\Application\Action\ActionValidator;
use App\Module\CrmAutomation\Application\Condition\ConditionEngine;
use App\Module\CrmAutomation\Application\Service\CrmAutomationActionTypeRegistry;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Infrastructure\Http\OutboundUrlValidator;
use Codeception\Test\Unit;

use function array_map;

/**
 * Валидация действий: JSON Schema, whitelist полей, branch, SSRF-синтаксис.
 */
final class ActionValidatorTest extends Unit
{
    private ActionValidator $validator;

    protected function _before(): void
    {
        $this->validator = new ActionValidator(
            new CrmAutomationActionTypeRegistry(),
            new ConditionEngine(),
            new OutboundUrlValidator(),
        );
    }

    public function testUnknownActionAndRequiredParamsProducePaths(): void
    {
        $errors = $this->validator->validate(CrmAutomationEntity::Deal, [
            ['type' => 'unknown'],
            ['type' => 'create_task', 'params' => []],
            ['type' => 'create_invoice', 'params' => ['amountMode' => 'percent']],
        ]);

        $paths = array_map(static fn($error): string => $error->path, $errors);
        self::assertContains('actions.0.type', $paths);
        self::assertContains('actions.1.params.title', $paths);
        self::assertContains('actions.2.params.percent', $paths);
    }

    public function testSetFieldUsesEntityWhitelistAndReadonlyGuard(): void
    {
        $errors = $this->validator->validate(CrmAutomationEntity::Deal, [
            ['type' => 'set_field', 'params' => ['field' => 'unknown', 'value' => 1]],
            ['type' => 'set_field', 'params' => ['field' => 'id', 'value' => 1]],
            ['type' => 'set_field', 'params' => ['field' => 'amount', 'value' => 'not-a-number']],
        ]);

        $paths = array_map(static fn($error): string => $error->path, $errors);
        self::assertContains('actions.0.params.field', $paths);
        self::assertContains('actions.1.params.field', $paths);
        self::assertContains('actions.2.params.value', $paths);
    }

    public function testBranchNestedValidationAndDepth(): void
    {
        $errors = $this->validator->validate(CrmAutomationEntity::Deal, [[
            'type' => 'branch',
            'params' => [
                'if' => [['field' => 'amount', 'operator' => 'gt', 'value' => 0]],
                'then' => [[
                    'type' => 'set_field',
                    'params' => ['field' => 'nope', 'value' => 1],
                ]],
            ],
        ]]);

        self::assertNotEmpty($errors);
        self::assertStringContainsString('then.0.params.field', $errors[0]->path);
    }

    public function testDelayRequiresPositiveDuration(): void
    {
        self::assertNotEmpty($this->validator->validate(CrmAutomationEntity::Deal, [[
            'type' => 'delay',
            'params' => ['minutes' => 0],
        ]]));

        self::assertSame([], $this->validator->validate(CrmAutomationEntity::Deal, [[
            'type' => 'delay',
            'params' => ['minutes' => 5],
        ]]));
    }

    public function testHttpActionRejectsNonHttpsAndPrivateAddresses(): void
    {
        foreach ([
            'http://example.com/hook',
            'https://127.0.0.1/hook',
            'https://169.254.169.254/latest/meta-data',
            'https://localhost/hook',
        ] as $url) {
            $errors = $this->validator->validateParams(
                'http_request',
                ['url' => $url],
                'actions.0.params',
                CrmAutomationEntity::Deal,
            );

            self::assertNotSame([], $errors, $url);
            self::assertSame('actions.0.params.url', $errors[0]->path);
        }

        self::assertSame([], $this->validator->validateParams(
            'http_request',
            ['url' => 'https://example.com/hook'],
            'actions.0.params',
            CrmAutomationEntity::Deal,
        ));
    }

    public function testCallWebhookRequiresUrlOrPreset(): void
    {
        self::assertNotEmpty($this->validator->validateParams(
            'call_webhook',
            [],
            'actions.0.params',
            CrmAutomationEntity::Deal,
        ));

        self::assertSame([], $this->validator->validateParams(
            'call_webhook',
            ['preset' => 'crm'],
            'actions.0.params',
            CrmAutomationEntity::Deal,
        ));
    }

    public function testCreateTaskAcceptsOptionalActiveTaskTypeId(): void
    {
        self::assertSame([], $this->validator->validateParams(
            'create_task',
            ['title' => 'Позвонить', 'taskTypeId' => 3],
            'actions.0.params',
            CrmAutomationEntity::Deal,
        ));

        $errors = $this->validator->validateParams(
            'create_task',
            ['title' => 'Позвонить', 'taskTypeId' => 0],
            'actions.0.params',
            CrmAutomationEntity::Deal,
        );
        self::assertNotSame([], $errors);
        self::assertSame('actions.0.params.taskTypeId', $errors[0]->path);
    }

    public function testEveryActionSchemaIsAnObjectWithPropertiesOrAdditionalProperties(): void
    {
        $registry = new CrmAutomationActionTypeRegistry();

        foreach ($registry->all() as $definition) {
            self::assertSame('object', $definition->paramsSchema['type'] ?? null, $definition->code);
            self::assertArrayHasKey('properties', $definition->paramsSchema, $definition->code);
        }
    }
}
