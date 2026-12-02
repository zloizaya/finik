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

namespace App\Module\CrmAutomation\Infrastructure\Service;

use App\Module\CrmAutomation\Domain\Condition\CustomFieldDefinitionProviderInterface;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Condition\FieldDefinition;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;

use function array_values;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * Адаптер пользовательских полей сущностей к каталогу полей автоматизации.
 *
 * Поддерживаются сделки и контрагенты; контакт не является сущностью
 * автоматизации. Здесь сосредоточены импорты Shared/CustomField, а
 * Application/домен CrmAutomation получают только `FieldDefinition`.
 */
final readonly class EntityCustomFieldDefinitionProvider implements CustomFieldDefinitionProviderInterface
{
    private const PREFIX = EntityFieldCatalog::CUSTOM_PREFIX;

    public function __construct(
        private CustomFieldServiceInterface $customFields,
    ) {}

    public function activeDefinitions(CrmAutomationEntity $entity): array
    {
        $entityType = $this->entityType($entity);
        if ($entityType === null) {
            return [];
        }

        $result = [];
        foreach ($this->customFields->definitions($entityType) as $field) {
            if (!$field->isActive() || $field->isArchived()) {
                continue;
            }

            $definition = $this->toDefinition($field);
            $result[$definition->name] = $definition;
        }

        return $result;
    }

    public function allDefinitions(CrmAutomationEntity $entity): array
    {
        $entityType = $this->entityType($entity);
        if ($entityType === null) {
            return [];
        }

        $result = [];
        foreach ($this->customFields->definitions($entityType, true) as $field) {
            $definition = $this->toDefinition($field);
            $result[$definition->name] = $definition;
        }

        return $result;
    }

    public function validateValue(CrmAutomationEntity $entity, string $field, mixed $value): ?string
    {
        $entityType = $this->entityType($entity);
        if ($entityType === null) {
            return 'Custom fields are supported only for deals and counterparties.';
        }
        if (!str_starts_with($field, self::PREFIX)) {
            return 'Custom fields are supported only for deals and counterparties.';
        }

        $code = substr($field, strlen(self::PREFIX));
        try {
            $this->customFields->validateForUpdate($entityType, [$code => $value]);

            return null;
        } catch (CustomFieldValidationException $exception) {
            $errors = array_values($exception->getErrors());

            return $errors === [] ? $exception->getMessage() : $errors[0];
        }
    }

    private function entityType(CrmAutomationEntity $entity): ?CustomFieldEntityType
    {
        return match ($entity) {
            CrmAutomationEntity::Deal => CustomFieldEntityType::Deal,
            CrmAutomationEntity::Counterparty => CustomFieldEntityType::Counterparty,
            default => null,
        };
    }

    private function toDefinition(CustomFieldDefinition $field): FieldDefinition
    {
        $type = $this->mapType($field->getType());
        $options = $field->getType()->isSelect() ? $field->getSelectOptions() : null;
        $enumValues = $field->getType()->isSelect() ? $field->getSelectOptionValues() : null;
        $referenceTarget = $field->getReferenceTarget()?->value;

        return new FieldDefinition(
            name: self::PREFIX . $field->getCode(),
            label: trim($field->getName()),
            type: $type,
            operators: EntityFieldCatalog::operatorsForType($type),
            isNullable: !$field->isRequired(),
            enumValues: $enumValues,
            options: $options,
            referenceTarget: $referenceTarget,
        );
    }

    private function mapType(CustomFieldType $type): string
    {
        return match ($type) {
            CustomFieldType::Text => EntityFieldCatalog::TYPE_STRING,
            CustomFieldType::Textarea => EntityFieldCatalog::TYPE_TEXT,
            CustomFieldType::Integer => EntityFieldCatalog::TYPE_INTEGER,
            CustomFieldType::Money => EntityFieldCatalog::TYPE_MONEY,
            CustomFieldType::Number => EntityFieldCatalog::TYPE_NUMBER,
            CustomFieldType::Boolean => EntityFieldCatalog::TYPE_BOOLEAN,
            CustomFieldType::Date => EntityFieldCatalog::TYPE_DATE,
            CustomFieldType::Datetime => EntityFieldCatalog::TYPE_DATETIME,
            CustomFieldType::Select => EntityFieldCatalog::TYPE_ENUM,
            CustomFieldType::Multiselect => EntityFieldCatalog::TYPE_ARRAY,
            CustomFieldType::Reference => EntityFieldCatalog::TYPE_REFERENCE,
        };
    }
}
