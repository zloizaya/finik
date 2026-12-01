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

namespace App\Module\CrmAutomation\Application\Template;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;

/**
 * Базовые шаблоны-заготовки правил автоматизации.
 *
 * Формат совпадает с `POST /crm/automation/rules`: те же `entity`, `event`,
 * `conditions` и `actions`, поэтому шаблон можно сразу материализовать в
 * правило без отдельного маппинга. Набор отражает типовые сценарии демо-данных
 * (`seed-deal-*`): первый контакт, крупная сделка, смена этапа, успешное
 * закрытие, проигрыш и контроль зависшей сделки.
 */
final class CrmAutomationTemplateCatalog
{
    /**
     * @return list<array{
     *     code: string,
     *     title: string,
     *     description: string,
     *     entity: string,
     *     event: string,
     *     conditions: array<array-key, mixed>,
     *     actions: list<array{type: string, params: array<string, mixed>}>
     * }>
     */
    public function all(): array
    {
        return [
            [
                'code' => 'deal-created-task',
                'title' => 'Задача при создании сделки',
                'description' => 'Создаёт задачу связаться с клиентом и квалифицировать новую сделку.',
                'entity' => CrmAutomationEntity::Deal->value,
                'event' => CrmAutomationEvent::DealCreated->value,
                'conditions' => [],
                'actions' => [
                    [
                        'type' => 'create_task',
                        'params' => [
                            'title' => 'Первый контакт: {entity.title}',
                            'description' => 'Связаться с клиентом по сделке «{entity.title}» на сумму {entity.amount}. '
                                . 'Уточнить потребность, сроки и ответственного.',
                            'priority' => 'high',
                        ],
                    ],
                ],
            ],
            [
                'code' => 'deal-large-amount-notification',
                'title' => 'Уведомление при крупной сделке',
                'description' => 'Уведомляет руководителя, если сумма сделки не меньше 1 000 000 ₽.',
                'entity' => CrmAutomationEntity::Deal->value,
                'event' => CrmAutomationEvent::DealCreated->value,
                'conditions' => [
                    ['field' => 'amount', 'operator' => 'gte', 'value' => 100_000_000],
                ],
                'actions' => [
                    [
                        'type' => 'send_notification',
                        'params' => [
                            'role' => 'manager',
                            'channel' => 'in_app',
                            'subject' => 'Крупная сделка: {entity.title}',
                            'body' => 'Создана крупная сделка «{entity.title}» на сумму {entity.amount}. '
                                . 'Ответственный: {user.fullName}.',
                        ],
                    ],
                ],
            ],
            [
                'code' => 'deal-stage-comment',
                'title' => 'Комментарий при смене этапа',
                'description' => 'Фиксирует в ленте сделки переход на новый этап воронки.',
                'entity' => CrmAutomationEntity::Deal->value,
                'event' => CrmAutomationEvent::DealStageChanged->value,
                'conditions' => [
                    ['field' => 'stageId', 'operator' => 'changed_to'],
                ],
                'actions' => [
                    [
                        'type' => 'add_comment',
                        'params' => [
                            'text' => 'Сделка перешла на новый этап. Проверьте условия, сроки и следующий шаг.',
                        ],
                    ],
                ],
            ],
            [
                'code' => 'deal-won-invoice',
                'title' => 'Счёт при успешной сделке',
                'description' => 'Выставляет счёт на полную сумму сделки после успешного закрытия.',
                'entity' => CrmAutomationEntity::Deal->value,
                'event' => CrmAutomationEvent::DealClosedWon->value,
                'conditions' => [
                    ['field' => 'amount', 'operator' => 'gt', 'value' => 0],
                ],
                'actions' => [
                    [
                        'type' => 'create_invoice',
                        'params' => [
                            'kind' => 'sale',
                            'dueDays' => 14,
                            'description' => 'Оплата по сделке «{entity.title}»',
                        ],
                    ],
                ],
            ],
            [
                'code' => 'deal-lost-analysis-task',
                'title' => 'Задача при проигрыше',
                'description' => 'Создаёт задачу разобрать причины проигрыша и зафиксировать выводы.',
                'entity' => CrmAutomationEntity::Deal->value,
                'event' => CrmAutomationEvent::DealClosedLost->value,
                'conditions' => [],
                'actions' => [
                    [
                        'type' => 'create_task',
                        'params' => [
                            'title' => 'Разобрать причины проигрыша: {entity.title}',
                            'description' => 'Сделка «{entity.title}» на сумму {entity.amount} закрыта как проигранная. '
                                . 'Зафиксируйте причину, конкурента и выводы для воронки.',
                            'priority' => 'high',
                        ],
                    ],
                ],
            ],
            [
                'code' => 'deal-stalled-reminder',
                'title' => 'Напоминание по зависшей сделке',
                'description' => 'Через три дня после создания сделки напоминает проверить, не зависла ли она.',
                'entity' => CrmAutomationEntity::Deal->value,
                'event' => CrmAutomationEvent::DealCreated->value,
                'conditions' => [],
                'actions' => [
                    ['type' => 'delay', 'params' => ['days' => 3]],
                    [
                        'type' => 'create_task',
                        'params' => [
                            'title' => 'Проверить статус сделки: {entity.title}',
                            'description' => 'Сделка «{entity.title}» создана три дня назад. Проверьте активность клиента '
                                . 'и при необходимости смените этап.',
                            'priority' => 'normal',
                        ],
                    ],
                ],
            ],
            [
                'code' => 'invoice-overdue-reminder',
                'title' => 'Просроченный счёт → напоминание',
                'description' => 'Создаёт задачу на напоминание клиенту о просроченном счёте.',
                'entity' => CrmAutomationEntity::Invoice->value,
                'event' => CrmAutomationEvent::InvoiceOverdue->value,
                'conditions' => [],
                'actions' => [
                    [
                        'type' => 'create_task',
                        'params' => [
                            'title' => 'Напомнить об оплате счёта {entity.number}',
                            'description' => 'Счёт {entity.number} на сумму {entity.amount} просрочен. '
                                . 'Свяжитесь с контрагентом и уточните дату оплаты.',
                            'priority' => 'high',
                        ],
                    ],
                ],
            ],
            [
                'code' => 'contract-expiring-task',
                'title' => 'Истекающий договор → задача',
                'description' => 'Напоминает продлить договор перед истечением срока.',
                'entity' => CrmAutomationEntity::Contract->value,
                'event' => CrmAutomationEvent::ContractExpiring->value,
                'conditions' => [],
                'actions' => [
                    [
                        'type' => 'create_task',
                        'params' => [
                            'title' => 'Продлить договор {entity.number}',
                            'description' => 'Договор {entity.number} истекает. Согласуйте продление с контрагентом.',
                            'priority' => 'normal',
                        ],
                    ],
                ],
            ],
        ];
    }
}
