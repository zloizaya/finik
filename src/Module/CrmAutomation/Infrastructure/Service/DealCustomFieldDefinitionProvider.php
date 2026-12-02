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
use App\Module\Deal\Domain\Entity\DealCustomField;
use App\Module\Deal\Domain\Enum\DealCustomFieldType;
use App\Module\Deal\Domain\Exception\DealCustomFieldValidationException;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;

use function array_values;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

/**
 * Адаптер пользовательских полей сделок к каталогу полей автоматизации.
 *
 * Здесь сосредоточены импорты Deal-домена; Application/домен CrmAutomation
 * получают только `FieldDefinition`.
 */
final readonly class DealCustomFieldDefinitionProvider implements CustomFieldDefinitionProviderInterface
{
    private const PREFIX = EntityFieldCatalog::CUSTOM_PREFIX;

    public function __construct(
        private DealCustomFieldServiceInterface $customFields,
    ) {}

    public function activeDefinitions(CrmAutomationEntity $entity): array
    {
        if ($entity !== CrmAutomationEntity::Deal) {
            return [];
        }

        $result = [];
        foreach ($this->customFields->definitions() as $field) {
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
        if ($entity !== CrmAutomationEntity::Deal) {
            return [];
        }

        $result = [];
        foreach ($this->customFields->definitions(true) as $field) {
            $definition = $this->toDefinition($field);
            $result[$definition->name] = $definition;
        }

        return $result;
    }

    public function validateValue(CrmAutomationEntity $entity, string $field, mixed $value): ?string
    {
        if ($entity !== CrmAutomationEntity::Deal || !str_starts_with($field, self::PREFIX)) {
            return 'Custom fields are supported only for deals.';
        }

        $code = substr($field, strlen(self::PREFIX));
        try {
            $this->customFields->validateForUpdate([$code => $value]);

            return null;
        } catch (DealCustomFieldValidationException $exception) {
            $errors = array_values($exception->getErrors());

            return $errors === [] ? $exception->getMessage() : $errors[0];
        }
    }

    private function toDefinition(DealCustomField $field): FieldDefinition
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

    private function mapType(DealCustomFieldType $type): string
    {
        return match ($type) {
            DealCustomFieldType::Text => EntityFieldCatalog::TYPE_STRING,
            DealCustomFieldType::Textarea => EntityFieldCatalog::TYPE_TEXT,
            DealCustomFieldType::Integer => EntityFieldCatalog::TYPE_INTEGER,
            DealCustomFieldType::Money => EntityFieldCatalog::TYPE_MONEY,
            DealCustomFieldType::Number => EntityFieldCatalog::TYPE_NUMBER,
            DealCustomFieldType::Boolean => EntityFieldCatalog::TYPE_BOOLEAN,
            DealCustomFieldType::Date => EntityFieldCatalog::TYPE_DATE,
            DealCustomFieldType::Datetime => EntityFieldCatalog::TYPE_DATETIME,
            DealCustomFieldType::Select => EntityFieldCatalog::TYPE_ENUM,
            DealCustomFieldType::Multiselect => EntityFieldCatalog::TYPE_ARRAY,
            DealCustomFieldType::Reference => EntityFieldCatalog::TYPE_REFERENCE,
        };
    }
}
