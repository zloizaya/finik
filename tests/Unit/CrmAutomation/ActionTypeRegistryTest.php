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

use App\Module\CrmAutomation\Application\Service\CrmAutomationActionTypeRegistry;
use Codeception\Test\Unit;

/**
 * Реестр действий должен содержать полный список из ТЗ уже в PR1.
 */
final class ActionTypeRegistryTest extends Unit
{
    public function testRegistryContainsEveryActionFromTheSpecification(): void
    {
        $registry = new CrmAutomationActionTypeRegistry();

        self::assertSame([
            'set_field',
            'change_stage',
            'assign_responsible',
            'create_task',
            'add_comment',
            'send_notification',
            'send_email',
            'create_invoice',
            'create_payment_request',
            'create_scheduled_payment',
            'create_document',
            'http_request',
            'delay',
            'branch',
            'run_rule',
            'update_counterparty',
            'attach_file',
            'call_webhook',
        ], $registry->codes());

        self::assertCount(18, $registry->all());
    }

    public function testEveryDefinitionHasLabelAndPlaceholderSchema(): void
    {
        $registry = new CrmAutomationActionTypeRegistry();

        foreach ($registry->all() as $definition) {
            self::assertNotSame('', $definition->label, $definition->code);
            self::assertSame('object', $definition->paramsSchema['type'] ?? null, $definition->code);
            self::assertTrue($definition->isEnabled, $definition->code);
        }
    }

    public function testGetReturnsDefinitionOrNull(): void
    {
        $registry = new CrmAutomationActionTypeRegistry();

        self::assertNotNull($registry->get('http_request'));
        self::assertSame('HTTP-запрос', $registry->get('http_request')?->label);
        self::assertNull($registry->get('unknown_action'));
    }
}
