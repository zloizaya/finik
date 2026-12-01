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
use App\Module\CrmAutomation\Application\Template\CrmAutomationTemplateCatalog;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Infrastructure\Http\OutboundUrlValidator;
use Codeception\Test\Unit;

use function array_column;
use function array_unique;
use function count;

/**
 * Базовые шаблоны правил должны быть валидны теми же движками, что и
 * пользовательские правила: иначе «Использовать шаблон» даст 422.
 */
final class TemplateCatalogTest extends Unit
{
    public function testTemplatesUseKnownTriggersAndValidPayloads(): void
    {
        $templates = (new CrmAutomationTemplateCatalog())->all();

        self::assertGreaterThanOrEqual(5, count($templates));
        self::assertSame(
            count($templates),
            count(array_unique(array_column($templates, 'code'))),
            'Template codes must be unique.',
        );

        $conditions = new ConditionEngine();
        $actions = new ActionValidator(
            new CrmAutomationActionTypeRegistry(),
            $conditions,
            new OutboundUrlValidator(),
        );

        $requiredCodes = [
            'deal-created-task',
            'deal-large-amount-notification',
            'deal-won-invoice',
            'deal-lost-analysis-task',
            'deal-stalled-reminder',
        ];
        $codes = array_column($templates, 'code');
        foreach ($requiredCodes as $code) {
            self::assertContains($code, $codes);
        }

        foreach ($templates as $template) {
            $entity = CrmAutomationEntity::tryFrom($template['entity']);
            $event = CrmAutomationEvent::tryFrom($template['event']);

            self::assertNotNull($entity, $template['code'] . ': unknown entity.');
            self::assertNotNull($event, $template['code'] . ': unknown event.');
            self::assertSame(
                $entity->value,
                $event->entity()?->value,
                $template['code'] . ': event does not belong to entity.',
            );
            self::assertNotSame('', $template['title']);
            self::assertNotSame('', $template['description']);

            self::assertSame(
                [],
                $conditions->validate($entity, $template['conditions']),
                $template['code'] . ': invalid conditions.',
            );
            self::assertSame(
                [],
                $actions->validate($entity, $template['actions']),
                $template['code'] . ': invalid actions.',
            );
        }
    }
}
