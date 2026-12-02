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
use App\Module\CrmAutomation\Infrastructure\Service\DealCustomFieldDefinitionProvider;
use App\Module\Deal\Domain\Entity\DealCustomField;
use App\Module\Deal\Domain\Enum\DealCustomFieldType;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use Codeception\Test\Unit;

use function array_keys;

/**
 * Маппинг Deal custom fields в каталог полей CRM-автоматизации.
 */
final class DealCustomFieldDefinitionProviderTest extends Unit
{
    public function testTypesOptionsAndArchivedBehavior(): void
    {
        $text = new DealCustomField('text_code', 'Текст', DealCustomFieldType::Text);
        $textarea = new DealCustomField('area_code', 'Описание', DealCustomFieldType::Textarea);
        $integer = new DealCustomField('int_code', 'Целое', DealCustomFieldType::Integer);
        $money = new DealCustomField('money_code', 'Бюджет', DealCustomFieldType::Money);
        $number = new DealCustomField('number_code', 'Число', DealCustomFieldType::Number);
        $boolean = new DealCustomField('bool_code', 'Флаг', DealCustomFieldType::Boolean);
        $date = new DealCustomField('date_code', 'Дата', DealCustomFieldType::Date);
        $datetime = new DealCustomField('datetime_code', 'Дата время', DealCustomFieldType::Datetime);
        $select = new DealCustomField(
            'select_code',
            'Источник',
            DealCustomFieldType::Select,
            options: [['value' => 'web', 'label' => 'Сайт'], ['value' => 'call', 'label' => 'Звонок']],
            isRequired: true,
        );
        $multi = new DealCustomField(
            'multi_code',
            'Каналы',
            DealCustomFieldType::Multiselect,
            options: [
                ['value' => 'email', 'label' => 'Email'],
                ['value' => 'phone', 'label' => 'Телефон'],
            ],
        );
        $reference = new DealCustomField(
            'ref_code',
            'Менеджер',
            DealCustomFieldType::Reference,
            options: ['target' => 'user'],
        );
        $archived = new DealCustomField('archived_code', 'Архив', DealCustomFieldType::Text);
        $archived->archive();

        $service = $this->createMock(DealCustomFieldServiceInterface::class);
        $service->method('definitions')->willReturn([
            $text, $textarea, $integer, $money, $number, $boolean,
            $date, $datetime, $select, $multi, $reference, $archived,
        ]);

        $provider = new DealCustomFieldDefinitionProvider($service);
        $active = $provider->activeDefinitions(CrmAutomationEntity::Deal);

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
        ], array_keys($active));

        self::assertSame(EntityFieldCatalog::TYPE_STRING, $active['custom.text_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_TEXT, $active['custom.area_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_INTEGER, $active['custom.int_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_MONEY, $active['custom.money_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_NUMBER, $active['custom.number_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_BOOLEAN, $active['custom.bool_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_DATE, $active['custom.date_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_DATETIME, $active['custom.datetime_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_ENUM, $active['custom.select_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_ARRAY, $active['custom.multi_code']->type);
        self::assertSame(EntityFieldCatalog::TYPE_REFERENCE, $active['custom.ref_code']->type);

        self::assertSame(['web', 'call'], $active['custom.select_code']->enumValues);
        self::assertSame([
            ['value' => 'web', 'label' => 'Сайт'],
            ['value' => 'call', 'label' => 'Звонок'],
        ], $active['custom.select_code']->options);
        self::assertFalse($active['custom.select_code']->isNullable);
        self::assertSame(['email', 'phone'], $active['custom.multi_code']->enumValues);
        self::assertSame('user', $active['custom.ref_code']->referenceTarget);

        self::assertArrayNotHasKey('custom.archived_code', $active);
        self::assertArrayHasKey('custom.archived_code', $provider->allDefinitions(CrmAutomationEntity::Deal));
        self::assertSame([], $provider->activeDefinitions(CrmAutomationEntity::Invoice));
    }

    public function testMultiselectOperatorsAndFieldRef(): void
    {
        $multi = new DealCustomField(
            'channels',
            'Каналы',
            DealCustomFieldType::Multiselect,
            options: [
                ['value' => 'email', 'label' => 'Email'],
                ['value' => 'phone', 'label' => 'Телефон'],
            ],
        );

        $service = $this->createMock(DealCustomFieldServiceInterface::class);
        $service->method('definitions')->willReturn([$multi]);

        $provider = new DealCustomFieldDefinitionProvider($service);
        $definition = $provider->activeDefinitions(CrmAutomationEntity::Deal)['custom.channels'];

        self::assertContains('contains', $definition->operators);
        self::assertContains('not_contains', $definition->operators);
        self::assertContains('field_ref', $definition->operators);
    }
}
