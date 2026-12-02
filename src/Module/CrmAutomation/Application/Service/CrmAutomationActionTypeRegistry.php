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

namespace App\Module\CrmAutomation\Application\Service;

use App\Module\CrmAutomation\Domain\Service\ActionTypeRegistryInterface;
use App\Module\CrmAutomation\Domain\ValueObject\ActionTypeDefinition;

use function array_keys;

/**
 * Встроенный реестр действий автоматизации.
 *
 * Источник истины — код. `paramsSchema` — финальная JSON Schema параметров
 * действия; фронтенд строит формы по ней без релиза. `call_webhook` —
 * обратно совместимый алиас `http_request` с предустановками из настроек.
 */
final class CrmAutomationActionTypeRegistry implements ActionTypeRegistryInterface
{
    /**
     * @var array<string, array{label: string, schema: array<array-key, mixed>}>
     */
    private const ACTIONS = [
        'set_field' => [
            'label' => 'Установить поле',
            'schema' => [
                'type' => 'object',
                'required' => ['field', 'value'],
                'properties' => [
                    'field' => [
                        'type' => 'string',
                        'description' => 'Системное поле из whitelist (amount, status) или custom.<code> для сделки/контрагента.',
                    ],
                    'value' => [
                        'description' => 'Новое значение. Для сумм — целые копейки.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'change_stage' => [
            'label' => 'Сменить этап сделки',
            'schema' => [
                'type' => 'object',
                'required' => ['stageId'],
                'properties' => [
                    'stageId' => ['type' => 'integer', 'minimum' => 1],
                    'pipelineId' => ['type' => 'integer', 'minimum' => 1],
                ],
                'additionalProperties' => false,
            ],
        ],
        'assign_responsible' => [
            'label' => 'Назначить ответственного',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'userId' => [
                        'type' => ['integer', 'null'],
                        'minimum' => 1,
                        'description' => 'null — текущий пользователь/автор правила.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'create_task' => [
            'label' => 'Создать задачу',
            'schema' => [
                'type' => 'object',
                'required' => ['title'],
                'properties' => [
                    'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'description' => ['type' => 'string'],
                    'dueAt' => ['type' => 'string', 'description' => 'Дата/время в формате ISO 8601.'],
                    'assigneeId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent']],
                    'taskTypeId' => [
                        'type' => ['integer', 'null'],
                        'minimum' => 1,
                        'description' => 'ID активного типа из справочника GET /task-types.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'add_comment' => [
            'label' => 'Добавить комментарий',
            'schema' => [
                'type' => 'object',
                'required' => ['text'],
                'properties' => [
                    'text' => [
                        'type' => 'string',
                        'minLength' => 1,
                        'maxLength' => 10000,
                        'description' => 'Плейсхолдеры: {entity.number}, {entity.amount}, {counterparty.name}, {user.fullName}.',
                    ],
                ],
                'additionalProperties' => false,
            ],
        ],
        'send_notification' => [
            'label' => 'Отправить уведомление',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'recipientUserId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'role' => ['type' => 'string', 'maxLength' => 64],
                    'channel' => ['type' => 'string', 'enum' => ['in_app', 'email', 'telegram', 'webhook']],
                    'templateKey' => ['type' => 'string', 'maxLength' => 64],
                    'subject' => ['type' => 'string', 'maxLength' => 255],
                    'body' => ['type' => 'string', 'maxLength' => 10000],
                    'template' => ['type' => 'string', 'maxLength' => 10000],
                ],
                'additionalProperties' => false,
            ],
        ],
        'send_email' => [
            'label' => 'Отправить письмо',
            'schema' => [
                'type' => 'object',
                'required' => ['to', 'subject'],
                'properties' => [
                    'to' => ['type' => 'string', 'minLength' => 3, 'description' => 'Адрес или плейсхолдер.'],
                    'subject' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'body' => ['type' => 'string', 'maxLength' => 100000],
                    'bodyTemplate' => ['type' => 'string', 'maxLength' => 100000],
                    'attachInvoicePdf' => ['type' => 'boolean'],
                ],
                'additionalProperties' => false,
            ],
        ],
        'create_invoice' => [
            'label' => 'Создать счёт',
            'schema' => [
                'type' => 'object',
                'required' => ['kind'],
                'properties' => [
                    'kind' => ['type' => 'string', 'enum' => ['receivable', 'payable', 'sale']],
                    'amountMode' => ['type' => 'string', 'enum' => ['fixed', 'percent']],
                    'amount' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Фиксированная сумма в копейках.'],
                    'percent' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
                    'dueDays' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                    'currency' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3],
                    'counterpartyId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'description' => ['type' => 'string', 'maxLength' => 1000],
                ],
                'additionalProperties' => false,
            ],
        ],
        'create_payment_request' => [
            'label' => 'Создать заявку на оплату',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'amount' => ['type' => 'integer', 'minimum' => 1],
                    'currency' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3],
                    'dueDate' => ['type' => 'string'],
                    'projectId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'budgetId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'counterpartyId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'walletId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'categoryId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'description' => ['type' => 'string', 'maxLength' => 2000],
                ],
                'additionalProperties' => false,
            ],
        ],
        'create_scheduled_payment' => [
            'label' => 'Создать плановый платёж',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'dueDate' => ['type' => 'string'],
                    'amount' => ['type' => 'integer', 'minimum' => 1],
                    'direction' => ['type' => 'string', 'enum' => ['in', 'out']],
                    'currency' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3],
                    'counterpartyId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'contractId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'invoiceId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'walletId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'categoryId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'description' => ['type' => 'string', 'maxLength' => 255],
                    'projectId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                ],
                'additionalProperties' => false,
            ],
        ],
        'create_document' => [
            'label' => 'Сформировать документ',
            'schema' => [
                'type' => 'object',
                'required' => ['kind'],
                'properties' => [
                    'kind' => ['type' => 'string', 'enum' => ['upd', 'torg12', 'ttn', 'act', 'invoice', 'contract', 'other']],
                    'title' => ['type' => 'string', 'maxLength' => 255],
                    'description' => ['type' => 'string', 'maxLength' => 5000],
                    'issuedAt' => ['type' => 'string'],
                    'amount' => ['type' => ['integer', 'null']],
                    'currency' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 3],
                    'templateId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'sourceEntityType' => ['type' => 'string', 'maxLength' => 32],
                    'sourceEntityId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                ],
                'additionalProperties' => false,
            ],
        ],
        'http_request' => [
            'label' => 'HTTP-запрос',
            'schema' => [
                'type' => 'object',
                'required' => ['url'],
                'properties' => [
                    'url' => ['type' => 'string', 'minLength' => 8, 'description' => 'Только https; приватные адреса запрещены.'],
                    'method' => ['type' => 'string', 'enum' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD']],
                    'headers' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                    'bodyTemplate' => ['type' => 'string', 'maxLength' => 100000],
                    'body' => ['type' => ['object', 'array', 'string', 'null']],
                ],
                'additionalProperties' => false,
            ],
        ],
        'delay' => [
            'label' => 'Отложить выполнение',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'minutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 525600],
                    'hours' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 8760],
                    'days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 365],
                ],
                'additionalProperties' => false,
            ],
        ],
        'branch' => [
            'label' => 'Условное ветвление',
            'schema' => [
                'type' => 'object',
                'required' => ['if'],
                'properties' => [
                    'if' => ['type' => ['array', 'object'], 'description' => 'Вложенные условия (AND/OR, до 5 уровней).'],
                    'then' => ['type' => 'array', 'description' => 'Действия при истинном условии.'],
                    'else' => ['type' => 'array', 'description' => 'Действия при ложном условии.'],
                ],
                'additionalProperties' => false,
            ],
        ],
        'run_rule' => [
            'label' => 'Запустить другое правило',
            'schema' => [
                'type' => 'object',
                'required' => ['ruleId'],
                'properties' => [
                    'ruleId' => ['type' => 'integer', 'minimum' => 1],
                ],
                'additionalProperties' => false,
            ],
        ],
        'update_counterparty' => [
            'label' => 'Обновить контрагента',
            'schema' => [
                'type' => 'object',
                'required' => ['fields'],
                'properties' => [
                    'counterpartyId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'fields' => ['type' => 'object', 'description' => 'Поля контрагента из whitelist.'],
                ],
                'additionalProperties' => false,
            ],
        ],
        'attach_file' => [
            'label' => 'Прикрепить файл',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'description' => 'HTTPS-ссылка или результат предыдущего действия.'],
                    'attachmentId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                    'fileName' => ['type' => 'string', 'maxLength' => 255],
                ],
                'additionalProperties' => false,
            ],
        ],
        'call_webhook' => [
            'label' => 'Вызвать webhook',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'preset' => ['type' => 'string', 'maxLength' => 64, 'description' => 'Предустановка из настроек.'],
                    'url' => ['type' => 'string', 'minLength' => 8],
                    'method' => ['type' => 'string', 'enum' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD']],
                    'headers' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                    'bodyTemplate' => ['type' => 'string', 'maxLength' => 100000],
                ],
                'additionalProperties' => false,
            ],
        ],
    ];

    /**
     * @return list<ActionTypeDefinition>
     */
    public function all(): array
    {
        $definitions = [];

        foreach (self::ACTIONS as $code => $definition) {
            $definitions[] = new ActionTypeDefinition($code, $definition['label'], $definition['schema']);
        }

        return $definitions;
    }

    public function get(string $code): ?ActionTypeDefinition
    {
        $definition = self::ACTIONS[$code] ?? null;

        return $definition === null
            ? null
            : new ActionTypeDefinition($code, $definition['label'], $definition['schema']);
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys(self::ACTIONS);
    }
}
