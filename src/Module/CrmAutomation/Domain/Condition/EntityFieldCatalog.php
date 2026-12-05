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

namespace App\Module\CrmAutomation\Domain\Condition;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;

use function array_map;
use function array_merge;
use function in_array;
use function str_starts_with;
use function strlen;

/**
 * Whitelist полей условий по каждой сущности.
 *
 * Каталог — источник истины и для `GET /crm/automation/meta`, и для
 * серверной валидации условий. Поля с типом `money` хранятся в копейках:
 * API и конструктор работают с целыми числами, без float.
 *
 * Пользовательские поля (`custom.*`) разрешены без фиксированного списка:
 * их состав зависит от конкретной интеграции/сущности, но имя должно быть
 * непустым и не длиннее 64 символов. Динамические определения и метаданные
 * подмешивает Application-каталог `CrmAutomationFieldCatalog`.
 */
final class EntityFieldCatalog
{
    public const TYPE_STRING = 'string';
    public const TYPE_TEXT = 'text';
    public const TYPE_INTEGER = 'integer';
    public const TYPE_MONEY = 'money';
    public const TYPE_NUMBER = 'number';
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_DATE = 'date';
    public const TYPE_DATETIME = 'datetime';
    public const TYPE_ENUM = 'enum';
    public const TYPE_REFERENCE = 'reference';
    public const TYPE_ARRAY = 'array';

    public const CUSTOM_PREFIX = 'custom.';

    /**
     * @var list<string>
     */
    private const STRING_OPERATORS = [
        'eq', 'neq', 'in', 'not_in',
        'contains', 'not_contains', 'starts_with', 'ends_with',
        'is_null', 'is_not_null', 'changed_from', 'changed_to',
    ];

    /**
     * @var list<string>
     */
    private const NUMERIC_OPERATORS = [
        'eq', 'neq', 'gt', 'gte', 'lt', 'lte',
        'in', 'not_in', 'between',
        'is_null', 'is_not_null', 'changed_from', 'changed_to',
    ];

    /**
     * @var list<string>
     */
    private const BOOLEAN_OPERATORS = [
        'eq', 'neq', 'is_null', 'is_not_null', 'changed_from', 'changed_to',
    ];

    /**
     * @var list<string>
     */
    private const ENUM_OPERATORS = [
        'eq', 'neq', 'in', 'not_in',
        'is_null', 'is_not_null', 'changed_from', 'changed_to',
    ];

    /**
     * @var list<string>
     */
    private const ARRAY_OPERATORS = [
        'eq', 'neq', 'in', 'not_in', 'contains', 'not_contains',
        'is_null', 'is_not_null', 'changed_from', 'changed_to',
    ];

    /**
     * @var array<string, array<string, FieldDefinition>>|null
     */
    private static ?array $cache = null;

    /**
     * @return array<string, FieldDefinition>
     */
    public static function forEntity(CrmAutomationEntity $entity): array
    {
        return self::all()[$entity->value];
    }

    public static function field(CrmAutomationEntity $entity, string $name): ?FieldDefinition
    {
        return self::forEntity($entity)[$name] ?? null;
    }

    /**
     * Поле из whitelist либо пользовательское `custom.*`.
     */
    public static function isKnownField(CrmAutomationEntity $entity, string $name): bool
    {
        if (isset(self::forEntity($entity)[$name])) {
            return true;
        }

        return self::isCustomField($name);
    }

    public static function isCustomField(string $name): bool
    {
        if (!str_starts_with($name, self::CUSTOM_PREFIX)) {
            return false;
        }

        $suffix = substr($name, strlen(self::CUSTOM_PREFIX));

        return $suffix !== '' && strlen($suffix) <= 64;
    }

    /**
     * @return list<string>
     */
    public static function customFieldNames(array $snapshot): array
    {
        $names = [];
        foreach ($snapshot as $key => $value) {
            if (is_string($key) && str_starts_with($key, self::CUSTOM_PREFIX)) {
                $names[] = $key;
            }
        }

        return $names;
    }

    /**
     * @return array<string, array<string, array{name: string, label: string, type: string, operators: list<string>, nullable: bool, enumValues: list<string>|null, options: list<array{value: string, label: string}>|null, referenceTarget: string|null}>>
     */
    public static function meta(): array
    {
        $result = [];
        foreach (CrmAutomationEntity::cases() as $entity) {
            $result[$entity->value] = array_map(
                static fn(FieldDefinition $field): array => $field->toArray(),
                self::forEntity($entity),
            );
        }

        return $result;
    }

    /**
     * @return array<string, array<string, FieldDefinition>>
     */
    private static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        self::$cache = [
            CrmAutomationEntity::Deal->value => self::dealFields(),
            CrmAutomationEntity::Invoice->value => self::invoiceFields(),
            CrmAutomationEntity::Contract->value => self::contractFields(),
            CrmAutomationEntity::Counterparty->value => self::counterpartyFields(),
            CrmAutomationEntity::ScheduledPayment->value => self::scheduledPaymentFields(),
        ];

        return self::$cache;
    }

    /**
     * Базовые операторы типа поля. `field_ref` добавляется всем типам.
     *
     * @return list<string>
     */
    public static function operatorsForType(string $type): array
    {
        $operators = match ($type) {
            self::TYPE_INTEGER, self::TYPE_MONEY, self::TYPE_NUMBER,
            self::TYPE_DATE, self::TYPE_DATETIME => self::NUMERIC_OPERATORS,
            self::TYPE_BOOLEAN => self::BOOLEAN_OPERATORS,
            self::TYPE_ENUM, self::TYPE_REFERENCE => self::ENUM_OPERATORS,
            self::TYPE_ARRAY => self::ARRAY_OPERATORS,
            default => self::STRING_OPERATORS,
        };

        return array_merge($operators, ['field_ref']);
    }

    /**
     * @param list<string> $operators
     * @param list<string>|null $enumValues
     */
    private static function definition(
        string $name,
        string $label,
        string $type,
        array $operators,
        bool $isNullable = true,
        ?array $enumValues = null,
    ): FieldDefinition {
        return new FieldDefinition(
            name: $name,
            label: $label,
            type: $type,
            operators: array_merge($operators, ['field_ref']),
            isNullable: $isNullable,
            enumValues: $enumValues,
        );
    }

    /**
     * @return array<string, FieldDefinition>
     */
    private static function dealFields(): array
    {
        $fields = [
            self::definition('id', 'ID', self::TYPE_INTEGER, self::NUMERIC_OPERATORS, false),
            self::definition('title', 'Название', self::TYPE_STRING, self::STRING_OPERATORS, false),
            self::definition('description', 'Описание', self::TYPE_TEXT, self::STRING_OPERATORS),
            self::definition('amount', 'Сумма (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('bizon365.related_orders_total', 'Bizon365: сумма заказов (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('uis.last_call_at', 'UIS: последний звонок', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
            self::definition('uis.last_call_duration', 'UIS: длительность последнего звонка', self::TYPE_INTEGER, self::NUMERIC_OPERATORS),
            self::definition('currency', 'Валюта', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['RUB', 'USD', 'EUR', 'CNY']),
            self::definition('pipelineId', 'Воронка', self::TYPE_REFERENCE, self::ENUM_OPERATORS, false),
            self::definition('stageId', 'Этап', self::TYPE_REFERENCE, self::ENUM_OPERATORS, false),
            self::definition('status', 'Статус', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['open', 'won', 'lost']),
            self::definition('closedAt', 'Дата закрытия', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
            self::definition('typeId', 'Тип сделки', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('counterpartyId', 'Контрагент', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('responsibleId', 'Ответственный', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('projectId', 'Проект', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('contractId', 'Договор', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('contactId', 'Контакт', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('legalEntityId', 'Юрлицо', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('externalId', 'Внешний ID', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('automationPaused', 'Автоматизация на паузе', self::TYPE_BOOLEAN, self::BOOLEAN_OPERATORS, false),
            self::definition('dueDate', 'Срок', self::TYPE_DATE, self::NUMERIC_OPERATORS),
            self::definition('createdAt', 'Создана', self::TYPE_DATETIME, self::NUMERIC_OPERATORS, false),
            self::definition('updatedAt', 'Обновлена', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
        ];

        return self::keyed($fields);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    private static function invoiceFields(): array
    {
        $fields = [
            self::definition('id', 'ID', self::TYPE_INTEGER, self::NUMERIC_OPERATORS, false),
            self::definition('number', 'Номер', self::TYPE_STRING, self::STRING_OPERATORS, false),
            self::definition('issuedAt', 'Дата выставления', self::TYPE_DATE, self::NUMERIC_OPERATORS, false),
            self::definition('dueAt', 'Срок оплаты', self::TYPE_DATE, self::NUMERIC_OPERATORS),
            self::definition('amount', 'Сумма (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('paidAmount', 'Оплачено (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('outstanding', 'Остаток (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('currency', 'Валюта', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['RUB', 'USD', 'EUR', 'CNY']),
            self::definition('status', 'Статус', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['draft', 'sent', 'partially_paid', 'paid', 'overdue', 'cancelled']),
            self::definition('kind', 'Тип', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['receivable', 'payable']),
            self::definition('counterpartyId', 'Контрагент', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('contactId', 'Контакт', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('contractId', 'Договор', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('projectId', 'Проект', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('legalEntityId', 'Юрлицо', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('dealId', 'Сделка', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('departmentId', 'Подразделение', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('description', 'Описание', self::TYPE_TEXT, self::STRING_OPERATORS),
            self::definition('overdue', 'Просрочен', self::TYPE_BOOLEAN, self::BOOLEAN_OPERATORS, false),
            self::definition('createdAt', 'Создан', self::TYPE_DATETIME, self::NUMERIC_OPERATORS, false),
            self::definition('updatedAt', 'Обновлён', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
        ];

        return self::keyed($fields);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    private static function contractFields(): array
    {
        $fields = [
            self::definition('id', 'ID', self::TYPE_INTEGER, self::NUMERIC_OPERATORS, false),
            self::definition('number', 'Номер', self::TYPE_STRING, self::STRING_OPERATORS, false),
            self::definition('counterpartyId', 'Контрагент', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('contactId', 'Контакт', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('signedAt', 'Дата подписания', self::TYPE_DATE, self::NUMERIC_OPERATORS, false),
            self::definition('validFrom', 'Действует с', self::TYPE_DATE, self::NUMERIC_OPERATORS, false),
            self::definition('validTo', 'Действует до', self::TYPE_DATE, self::NUMERIC_OPERATORS),
            self::definition('amount', 'Сумма (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS),
            self::definition('currency', 'Валюта', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['RUB', 'USD', 'EUR', 'CNY']),
            self::definition('subject', 'Предмет', self::TYPE_TEXT, self::STRING_OPERATORS, false),
            self::definition('status', 'Статус', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['draft', 'active', 'expired', 'terminated']),
            self::definition('description', 'Описание', self::TYPE_TEXT, self::STRING_OPERATORS),
            self::definition('projectId', 'Проект', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('legalEntityId', 'Юрлицо', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('departmentId', 'Подразделение', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('expiring', 'Истекает', self::TYPE_BOOLEAN, self::BOOLEAN_OPERATORS, false),
            self::definition('daysLeft', 'Дней до истечения', self::TYPE_INTEGER, self::NUMERIC_OPERATORS),
            self::definition('createdAt', 'Создан', self::TYPE_DATETIME, self::NUMERIC_OPERATORS, false),
            self::definition('updatedAt', 'Обновлён', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
        ];

        return self::keyed($fields);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    private static function counterpartyFields(): array
    {
        $fields = [
            self::definition('id', 'ID', self::TYPE_INTEGER, self::NUMERIC_OPERATORS, false),
            self::definition('name', 'Название', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('inn', 'ИНН', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('kpp', 'КПП', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('ogrn', 'ОГРН', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('accountNumber', 'Расчётный счёт', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('bankName', 'Банк', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('bik', 'БИК', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('correspondentAccount', 'Корр. счёт', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('okved', 'ОКВЭД', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('legalAddress', 'Юридический адрес', self::TYPE_TEXT, self::STRING_OPERATORS),
            self::definition('actualAddress', 'Фактический адрес', self::TYPE_TEXT, self::STRING_OPERATORS),
            self::definition('directorName', 'Руководитель', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('status', 'Статус', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['active', 'liquidating', 'liquidated', 'bankrupt']),
            self::definition('isCustomer', 'Покупатель', self::TYPE_BOOLEAN, self::BOOLEAN_OPERATORS, false),
            self::definition('isSupplier', 'Поставщик', self::TYPE_BOOLEAN, self::BOOLEAN_OPERATORS, false),
            self::definition('creditLimit', 'Кредитный лимит (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS),
            self::definition('paymentTermDays', 'Срок оплаты (дни)', self::TYPE_INTEGER, self::NUMERIC_OPERATORS),
            self::definition('notes', 'Заметки', self::TYPE_TEXT, self::STRING_OPERATORS),
            self::definition('email', 'E-mail', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('phone', 'Телефон', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('legalEntityId', 'Юрлицо', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('responsibleUserId', 'Ответственный', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('salebot.last_message_at', 'Salebot: последнее сообщение', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
            self::definition('salebot.messages_count', 'Salebot: сообщений', self::TYPE_INTEGER, self::NUMERIC_OPERATORS, false),
            self::definition('salebot.current_funnel_stage', 'Salebot: этап воронки', self::TYPE_STRING, self::STRING_OPERATORS),
            self::definition('bizon365.last_webinar_at', 'Bizon365: последний вебинар', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
            self::definition('bizon365.webinars_attended_count', 'Bizon365: посещений вебинаров', self::TYPE_INTEGER, self::NUMERIC_OPERATORS, false),
            self::definition('uis.last_call_at', 'UIS: последний звонок', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
            self::definition('uis.last_call_duration', 'UIS: длительность последнего звонка', self::TYPE_INTEGER, self::NUMERIC_OPERATORS),
            self::definition('createdAt', 'Создан', self::TYPE_DATETIME, self::NUMERIC_OPERATORS, false),
            self::definition('updatedAt', 'Обновлён', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
        ];

        return self::keyed($fields);
    }

    /**
     * @return array<string, FieldDefinition>
     */
    private static function scheduledPaymentFields(): array
    {
        $fields = [
            self::definition('id', 'ID', self::TYPE_INTEGER, self::NUMERIC_OPERATORS, false),
            self::definition('dueDate', 'Дата платежа', self::TYPE_DATE, self::NUMERIC_OPERATORS, false),
            self::definition('amount', 'Сумма (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('paidAmount', 'Оплачено (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('outstanding', 'Остаток (копейки)', self::TYPE_MONEY, self::NUMERIC_OPERATORS, false),
            self::definition('currency', 'Валюта', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['RUB', 'USD', 'EUR', 'CNY']),
            self::definition('direction', 'Направление', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['in', 'out']),
            self::definition('counterpartyId', 'Контрагент', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('contractId', 'Договор', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('invoiceId', 'Счёт', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('walletId', 'Кошелёк', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('categoryId', 'Категория', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('description', 'Описание', self::TYPE_TEXT, self::STRING_OPERATORS),
            self::definition('status', 'Статус', self::TYPE_ENUM, self::ENUM_OPERATORS, false, ['planned', 'partially_paid', 'paid', 'overdue', 'cancelled']),
            self::definition('projectId', 'Проект', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('departmentId', 'Подразделение', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('recurringRuleId', 'Правило повтора', self::TYPE_REFERENCE, self::ENUM_OPERATORS),
            self::definition('createdAt', 'Создан', self::TYPE_DATETIME, self::NUMERIC_OPERATORS, false),
            self::definition('updatedAt', 'Обновлён', self::TYPE_DATETIME, self::NUMERIC_OPERATORS),
        ];

        return self::keyed($fields);
    }

    /**
     * @param list<FieldDefinition> $fields
     * @return array<string, FieldDefinition>
     */
    private static function keyed(array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            $result[$field->name] = $field;
        }

        return $result;
    }
}
