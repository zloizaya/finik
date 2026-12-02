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

namespace App\Module\CrmAutomation\Application\Condition;

use App\Module\CrmAutomation\Domain\Condition\CustomFieldDefinitionProviderInterface;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Condition\FieldDefinition;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;

use function array_keys;
use function array_map;
use function str_starts_with;

/**
 * Снимок каталога полей: статический whitelist + динамические `custom.*`.
 *
 * Статические определения остаются в `EntityFieldCatalog`; провайдер
 * добавляет пользовательские поля сущности. Метаданные для конструктора
 * содержат только активные неархивные поля, а валидация старых правил
 * резолвит и архивные определения.
 */
final readonly class CrmAutomationFieldCatalog
{
    public function __construct(
        private ?CustomFieldDefinitionProviderInterface $customFields = null,
    ) {}

    /**
     * @return array<string, FieldDefinition>
     */
    public function forEntity(CrmAutomationEntity $entity): array
    {
        return EntityFieldCatalog::forEntity($entity)
            + ($this->customFields?->activeDefinitions($entity) ?? []);
    }

    /**
     * Все определения, включая архивные — для валидации существующих правил.
     *
     * @return array<string, FieldDefinition>
     */
    public function allForEntity(CrmAutomationEntity $entity): array
    {
        return EntityFieldCatalog::forEntity($entity)
            + ($this->customFields?->allDefinitions($entity) ?? []);
    }

    public function field(CrmAutomationEntity $entity, string $name): ?FieldDefinition
    {
        $system = EntityFieldCatalog::forEntity($entity)[$name] ?? null;
        if ($system !== null || !EntityFieldCatalog::isCustomField($name)) {
            return $system;
        }

        return $this->customFields?->allDefinitions($entity)[$name] ?? null;
    }

    public function isKnownField(CrmAutomationEntity $entity, string $name): bool
    {
        if (isset(EntityFieldCatalog::forEntity($entity)[$name])) {
            return true;
        }

        // Обратная совместимость: старые правила могли ссылаться на поле,
        // определение которого уже удалено вместе со значениями.
        return EntityFieldCatalog::isCustomField($name);
    }

    public function isActiveCustomField(CrmAutomationEntity $entity, string $name): bool
    {
        return str_starts_with($name, EntityFieldCatalog::CUSTOM_PREFIX)
            && isset($this->forEntity($entity)[$name]);
    }

    /**
     * @return list<string>
     */
    public function activeCustomFieldNames(CrmAutomationEntity $entity): array
    {
        $names = [];
        foreach (array_keys($this->forEntity($entity)) as $name) {
            if (str_starts_with($name, EntityFieldCatalog::CUSTOM_PREFIX)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @return array<string, array<string, array{name: string, label: string, type: string, operators: list<string>, nullable: bool, enumValues: list<string>|null, options: list<array{value: string, label: string}>|null, referenceTarget: string|null}>>
     */
    public function meta(): array
    {
        $result = [];
        foreach (CrmAutomationEntity::cases() as $entity) {
            $result[$entity->value] = array_map(
                static fn(FieldDefinition $field): array => $field->toArray(),
                $this->forEntity($entity),
            );
        }

        return $result;
    }

    public function validateCustomValue(CrmAutomationEntity $entity, string $field, mixed $value): ?string
    {
        return $this->customFields?->validateValue($entity, $field, $value);
    }
}
