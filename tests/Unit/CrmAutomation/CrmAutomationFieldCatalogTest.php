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
use App\Module\CrmAutomation\Application\Action\JsonSchemaValidator;
use App\Module\CrmAutomation\Application\Condition\ConditionEngine;
use App\Module\CrmAutomation\Application\Condition\CrmAutomationFieldCatalog;
use App\Module\CrmAutomation\Application\Service\CrmAutomationActionTypeRegistry;
use App\Module\CrmAutomation\Domain\Condition\ConditionContext;
use App\Module\CrmAutomation\Domain\Condition\CustomFieldDefinitionProviderInterface;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Condition\FieldDefinition;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Infrastructure\Http\OutboundUrlValidator;
use Codeception\Test\Unit;

use function array_map;

/**
 * Динамические custom.* в метаданных, условиях и действиях автоматизации.
 */
final class CrmAutomationFieldCatalogTest extends Unit
{
    private CrmAutomationFieldCatalog $catalog;

    protected function _before(): void
    {
        $this->catalog = new CrmAutomationFieldCatalog(new FakeCustomFieldDefinitionProvider());
    }

    public function testMetaContainsActiveCustomFieldsButNotArchived(): void
    {
        $meta = $this->catalog->meta();
        $dealFields = $meta[CrmAutomationEntity::Deal->value];

        self::assertArrayHasKey('custom.source', $dealFields);
        self::assertArrayHasKey('custom.budget', $dealFields);
        self::assertArrayNotHasKey('custom.archived', $dealFields);
        self::assertArrayNotHasKey('custom.archive', $dealFields);
        self::assertNotNull($this->catalog->field(CrmAutomationEntity::Deal, 'custom.archived'));
        self::assertFalse($this->catalog->isActiveCustomField(CrmAutomationEntity::Deal, 'custom.archived'));

        self::assertSame('Источник', $dealFields['custom.source']['label']);
        self::assertSame(EntityFieldCatalog::TYPE_ENUM, $dealFields['custom.source']['type']);
        self::assertSame(['web', 'call'], $dealFields['custom.source']['enumValues']);
        self::assertSame([
            ['value' => 'web', 'label' => 'Сайт'],
            ['value' => 'call', 'label' => 'Звонок'],
        ], $dealFields['custom.source']['options']);
        self::assertContains('changed_from', $dealFields['custom.source']['operators']);
        self::assertContains('field_ref', $dealFields['custom.source']['operators']);

        self::assertSame(EntityFieldCatalog::TYPE_MONEY, $dealFields['custom.budget']['type']);
        self::assertSame(EntityFieldCatalog::TYPE_REFERENCE, $dealFields['custom.owner']['type']);
        self::assertSame('user', $dealFields['custom.owner']['referenceTarget']);
        self::assertSame(EntityFieldCatalog::TYPE_ARRAY, $dealFields['custom.channels']['type']);

        self::assertSame(
            ['custom.source', 'custom.budget', 'custom.channels', 'custom.owner'],
            $this->catalog->activeCustomFieldNames(CrmAutomationEntity::Deal),
        );
    }

    public function testArchivedAndUnknownCustomFieldsRemainValidForOldConditions(): void
    {
        $engine = new ConditionEngine($this->catalog);

        self::assertSame([], $engine->validate(CrmAutomationEntity::Deal, [
            ['field' => 'custom.source', 'operator' => 'eq', 'value' => 'web'],
            ['field' => 'custom.budget', 'operator' => 'between', 'value' => [100, 500]],
            ['field' => 'custom.channels', 'operator' => 'contains', 'value' => 'email'],
        ]));

        // Архивное и неизвестное поле — обратная совместимость старых правил.
        self::assertSame([], $engine->validate(CrmAutomationEntity::Deal, [
            ['field' => 'custom.archived', 'operator' => 'eq', 'value' => 'old'],
            ['field' => 'custom.legacy', 'operator' => 'eq', 'value' => 'x'],
        ]));

        $errors = $engine->validate(CrmAutomationEntity::Deal, [
            ['field' => 'custom.source', 'operator' => 'contains', 'value' => 'web'],
            ['field' => 'custom.source', 'operator' => 'eq', 'value' => 'unknown'],
            ['field' => 'custom.channels', 'operator' => 'contains', 'value' => 'fax'],
        ]);

        $paths = array_map(static fn($error): string => $error->path, $errors);
        self::assertContains('conditions.0.operator', $paths);
        self::assertContains('conditions.1.value', $paths);
        self::assertContains('conditions.2.value', $paths);
    }

    public function testChangedAndFieldRefOperatorsWorkForCustomFields(): void
    {
        $engine = new ConditionEngine($this->catalog);
        $context = new ConditionContext(
            CrmAutomationEntity::Deal,
            before: ['custom.source' => 'call', 'custom.budget' => 100],
            after: ['custom.source' => 'web', 'custom.budget' => 250, 'custom.channels' => ['email', 'phone']],
        );

        self::assertTrue($engine->evaluate([
            ['field' => 'custom.source', 'operator' => 'changed_from', 'value' => 'call'],
            ['field' => 'custom.source', 'operator' => 'changed_to', 'value' => 'web'],
            ['field' => 'custom.budget', 'operator' => 'changed_from', 'value' => 100],
            ['field' => 'custom.budget', 'operator' => 'field_ref', 'value' => 'custom.budget'],
            ['field' => 'custom.channels', 'operator' => 'contains', 'value' => 'phone'],
            ['field' => 'custom.channels', 'operator' => 'in', 'value' => ['phone', 'fax']],
        ], $context));
    }

    public function testActionValidatorAcceptsActiveCustomFieldsAndRejectsArchivedOrInvalidValues(): void
    {
        $validator = new ActionValidator(
            new CrmAutomationActionTypeRegistry(),
            new ConditionEngine($this->catalog),
            new OutboundUrlValidator(),
            new JsonSchemaValidator(),
            $this->catalog,
        );

        self::assertSame([], $validator->validate(CrmAutomationEntity::Deal, [
            ['type' => 'set_field', 'params' => ['field' => 'custom.source', 'value' => 'web']],
            ['type' => 'set_field', 'params' => ['field' => 'custom.budget', 'value' => 150]],
            ['type' => 'set_field', 'params' => ['field' => 'custom.owner', 'value' => 7]],
        ]));

        $errors = $validator->validate(CrmAutomationEntity::Deal, [
            ['type' => 'set_field', 'params' => ['field' => 'custom.archived', 'value' => 'x']],
            ['type' => 'set_field', 'params' => ['field' => 'custom.unknown', 'value' => 'x']],
            ['type' => 'set_field', 'params' => ['field' => 'custom.source', 'value' => 'fax']],
            ['type' => 'set_field', 'params' => ['field' => 'custom.owner', 'value' => 0]],
        ]);

        $paths = array_map(static fn($error): string => $error->path, $errors);
        self::assertContains('actions.0.params.field', $paths);
        self::assertContains('actions.1.params.field', $paths);
        self::assertContains('actions.2.params.value', $paths);
        self::assertContains('actions.3.params.value', $paths);
    }
}

/**
 * Минимальный провайдер для unit-тестов каталога.
 */
final class FakeCustomFieldDefinitionProvider implements CustomFieldDefinitionProviderInterface
{
    public function activeDefinitions(CrmAutomationEntity $entity): array
    {
        if ($entity !== CrmAutomationEntity::Deal) {
            return [];
        }

        return [
            'custom.source' => $this->source(),
            'custom.budget' => $this->budget(),
            'custom.channels' => $this->channels(),
            'custom.owner' => $this->owner(),
        ];
    }

    public function allDefinitions(CrmAutomationEntity $entity): array
    {
        return $this->activeDefinitions($entity) + [
            'custom.archived' => new FieldDefinition(
                name: 'custom.archived',
                label: 'Архив',
                type: EntityFieldCatalog::TYPE_STRING,
                operators: EntityFieldCatalog::operatorsForType(EntityFieldCatalog::TYPE_STRING),
            ),
            'custom.archive' => new FieldDefinition(
                name: 'custom.archive',
                label: 'Архив 2',
                type: EntityFieldCatalog::TYPE_STRING,
                operators: EntityFieldCatalog::operatorsForType(EntityFieldCatalog::TYPE_STRING),
            ),
        ];
    }

    public function validateValue(CrmAutomationEntity $entity, string $field, mixed $value): ?string
    {
        if ($entity !== CrmAutomationEntity::Deal) {
            return 'Unsupported entity.';
        }
        if ($field === 'custom.archived' || $field === 'custom.archive' || $field === 'custom.unknown') {
            return 'Field is inactive or archived.';
        }
        if ($field === 'custom.source' && !in_array($value, ['web', 'call'], true)) {
            return 'Value must be one of: web, call.';
        }
        if ($field === 'custom.owner' && (!is_int($value) || $value < 1)) {
            return 'Reference must be a positive integer.';
        }

        return null;
    }

    private function source(): FieldDefinition
    {
        return new FieldDefinition(
            name: 'custom.source',
            label: 'Источник',
            type: EntityFieldCatalog::TYPE_ENUM,
            operators: EntityFieldCatalog::operatorsForType(EntityFieldCatalog::TYPE_ENUM),
            isNullable: false,
            enumValues: ['web', 'call'],
            options: [['value' => 'web', 'label' => 'Сайт'], ['value' => 'call', 'label' => 'Звонок']],
        );
    }

    private function budget(): FieldDefinition
    {
        return new FieldDefinition(
            name: 'custom.budget',
            label: 'Бюджет',
            type: EntityFieldCatalog::TYPE_MONEY,
            operators: EntityFieldCatalog::operatorsForType(EntityFieldCatalog::TYPE_MONEY),
        );
    }

    private function channels(): FieldDefinition
    {
        return new FieldDefinition(
            name: 'custom.channels',
            label: 'Каналы',
            type: EntityFieldCatalog::TYPE_ARRAY,
            operators: EntityFieldCatalog::operatorsForType(EntityFieldCatalog::TYPE_ARRAY),
            enumValues: ['email', 'phone'],
        );
    }

    private function owner(): FieldDefinition
    {
        return new FieldDefinition(
            name: 'custom.owner',
            label: 'Владелец',
            type: EntityFieldCatalog::TYPE_REFERENCE,
            operators: EntityFieldCatalog::operatorsForType(EntityFieldCatalog::TYPE_REFERENCE),
            referenceTarget: 'user',
        );
    }
}
