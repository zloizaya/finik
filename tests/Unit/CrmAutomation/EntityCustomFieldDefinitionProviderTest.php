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

use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Infrastructure\Service\EntityCustomFieldDefinitionProvider;
use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use Codeception\Test\Unit;

use function array_keys;

/**
 * Маппинг custom-полей сделок и контрагентов в каталог полей CRM-автоматизации.
 */
final class EntityCustomFieldDefinitionProviderTest extends Unit
{
    public function testTypesOptionsArchivedAndCounterpartyMapping(): void
    {
        $text = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'text_code', 'Текст', CustomFieldType::Text);
        $textarea = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'area_code', 'Описание', CustomFieldType::Textarea);
        $integer = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'int_code', 'Целое', CustomFieldType::Integer);
        $money = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'money_code', 'Бюджет', CustomFieldType::Money);
        $number = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'number_code', 'Число', CustomFieldType::Number);
        $boolean = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'bool_code', 'Флаг', CustomFieldType::Boolean);
        $date = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'date_code', 'Дата', CustomFieldType::Date);
        $datetime = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'datetime_code', 'Дата время', CustomFieldType::Datetime);
        $select = new CustomFieldDefinition(CustomFieldEntityType::Deal,
            'select_code',
            'Источник',
            CustomFieldType::Select,
            options: [['value' => 'web', 'label' => 'Сайт'], ['value' => 'call', 'label' => 'Звонок']],
            isRequired: true,
        );
        $multi = new CustomFieldDefinition(CustomFieldEntityType::Deal,
            'multi_code',
            'Каналы',
            CustomFieldType::Multiselect,
            options: [
                ['value' => 'email', 'label' => 'Email'],
                ['value' => 'phone', 'label' => 'Телефон'],
            ],
        );
        $reference = new CustomFieldDefinition(CustomFieldEntityType::Deal,
            'ref_code',
            'Менеджер',
            CustomFieldType::Reference,
            options: ['target' => 'user'],
        );
        $archived = new CustomFieldDefinition(CustomFieldEntityType::Deal, 'archived_code', 'Архив', CustomFieldType::Text);
        $archived->archive();

        $industry = new CustomFieldDefinition(CustomFieldEntityType::Counterparty,
            'industry',
            'Отрасль',
            CustomFieldType::Select,
            options: [
                ['value' => 'it', 'label' => 'IT'],
                ['value' => 'retail', 'label' => 'Розница'],
            ],
        );
        $keyClient = new CustomFieldDefinition(CustomFieldEntityType::Counterparty, 'key_client', 'Ключевой клиент', CustomFieldType::Boolean);
        $account = new CustomFieldDefinition(CustomFieldEntityType::Counterparty,
            'account_manager',
            'Менеджер',
            CustomFieldType::Reference,
            options: ['target' => 'user'],
        );
        $counterpartyArchived = new CustomFieldDefinition(
            CustomFieldEntityType::Counterparty,
            'legacy_industry',
            'Старая отрасль',
            CustomFieldType::Text,
        );
        $counterpartyArchived->archive();

        $dealFields = [$text, $textarea, $integer, $money, $number, $boolean, $date, $datetime, $select, $multi, $reference, $archived];
        $counterpartyFields = [$industry, $keyClient, $account, $counterpartyArchived];

        $service = $this->createMock(CustomFieldServiceInterface::class);
        $service->method('definitions')->willReturnCallback(
            static function (CustomFieldEntityType $entityType, bool $includeArchived = false) use (
                $dealFields,
                $counterpartyFields,
            ): array {
                $fields = $entityType === CustomFieldEntityType::Deal ? $dealFields : $counterpartyFields;

                return $includeArchived
                    ? $fields
                    : array_values(array_filter(
                        $fields,
                        static fn(CustomFieldDefinition $field): bool => !$field->isArchived(),
                    ));
            },
        );

        $provider = new EntityCustomFieldDefinitionProvider($service);
        $dealActive = $provider->activeDefinitions(CrmAutomationEntity::Deal);

        self::assertSame([
            'custom.text_code',
            'custom.area_code',
            'custom.int_code',
            'custom.money_code',
            'custom.number_code',
            'custom.bool_code',
            'custom.date_code',
            'custom.datetime_code',
            'custom.select_code',
            'custom.multi_code',
            'custom.ref_code',
        ], array_keys($dealActive));

        self::assertSame(EntityFieldCatalog::TYPE_STRING, $dealActive['custom.text_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_TEXT, $dealActive['custom.area_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_INTEGER, $dealActive['custom.int_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_MONEY, $dealActive['custom.money_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_NUMBER, $dealActive['custom.number_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_BOOLEAN, $dealActive['custom.bool_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_DATE, $dealActive['custom.date_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_DATETIME, $dealActive['custom.datetime_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_ENUM, $dealActive['custom.select_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_ARRAY, $dealActive['custom.multi_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_REFERENCE, $dealActive['custom.ref_code']->type);

        self::assertSame(['web', 'call'], $dealActive['custom.select_code']->enumValues);
        self::assertSame([
            ['value' => 'web', 'label' => 'Сайт'],
            ['value' => 'call', 'label' => 'Звонок'],
        ], $dealActive['custom.select_code']->options);
        self::assertFalse($dealActive['custom.select_code']->isNullable);
        self::assertSame(['email', 'phone'], $dealActive['custom.multi_code']->enumValues);
        self::assertSame('user', $dealActive['custom.ref_code']->referenceTarget);

        self::assertArrayNotHasKey('custom.archived_code', $dealActive);
        self::assertArrayHasKey('custom.archived_code', $provider->allDefinitions(CrmAutomationEntity::Deal));

        $counterpartyActive = $provider->activeDefinitions(CrmAutomationEntity::Counterparty);
        self::assertSame([
            'custom.industry',
            'custom.key_client',
            'custom.account_manager',
        ], array_keys($counterpartyActive));
        self::assertSame(EntityFieldCatalog::TYPE_ENUM, $counterpartyActive['custom.industry']->type);
        self::assertSame(['it', 'retail'], $counterpartyActive['custom.industry']->enumValues);
        self::assertSame(EntityFieldCatalog::TYPE_BOOLEAN, $counterpartyActive['custom.key_client']->type);
        self::assertSame('user', $counterpartyActive['custom.account_manager']->referenceTarget);
        self::assertArrayNotHasKey('custom.legacy_industry', $counterpartyActive);
        self::assertArrayHasKey(
            'custom.legacy_industry',
            $provider->allDefinitions(CrmAutomationEntity::Counterparty),
        );

        self::assertSame([], $provider->activeDefinitions(CrmAutomationEntity::Invoice));
        self::assertSame([], $provider->allDefinitions(CrmAutomationEntity::Contract));
    }

    public function testMultiselectOperatorsAndCounterpartyValueValidation(): void
    {
        $multi = new CustomFieldDefinition(CustomFieldEntityType::Deal,
            'channels',
            'Каналы',
            CustomFieldType::Multiselect,
            options: [
                ['value' => 'email', 'label' => 'Email'],
                ['value' => 'phone', 'label' => 'Телефон'],
            ],
        );

        $service = $this->createMock(CustomFieldServiceInterface::class);
        $service->method('definitions')->willReturn([$multi]);
        $service->method('validateForUpdate')->willReturnCallback(
            static function (CustomFieldEntityType $entityType, array $values): array {
                if (($values['industry'] ?? null) === 'invalid') {
                    throw CustomFieldValidationException::forField('industry', 'Value is not a valid option.');
                }

                return $values;
            },
        );

        $provider = new EntityCustomFieldDefinitionProvider($service);
        $definition = $provider->activeDefinitions(CrmAutomationEntity::Deal)['custom.channels'];

        self::assertContains('contains', $definition->operators);
        self::assertContains('not_contains', $definition->operators);
        self::assertContains('field_ref', $definition->operators);

        self::assertNull($provider->validateValue(CrmAutomationEntity::Counterparty, 'custom.industry', 'it'));
        self::assertSame(
            'Value is not a valid option.',
            $provider->validateValue(CrmAutomationEntity::Counterparty, 'custom.industry', 'invalid'),
        );
        self::assertSame(
            'Custom fields are supported only for deals and counterparties.',
            $provider->validateValue(CrmAutomationEntity::Contract, 'custom.industry', 'it'),
        );
    }
}
