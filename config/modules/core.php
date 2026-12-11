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

/**
 * Реестр модулей приложения.
 *
 * Ключ массива — стабильный ключ модуля. routePrefixes применяются к именам
 * маршрутов (первый сегмент имени), routeNames — для точных исключений.
 * Пустые routePrefixes означают, что у модуля нет собственных HTTP-маршрутов.
 */
return (static function (): array {
    $module = static function (
        string $key,
        string $title,
        string $description,
        string $group,
        bool $core,
        array $routePrefixes = [],
        array $options = [],
    ): array {
        return [
            'key' => $key,
            'title' => $title,
            'description' => $description,
            'group' => $group,
            'core' => $core,
            'backendModules' => $options['backendModules'] ?? [],
            'frontendFeatures' => $options['frontendFeatures'] ?? [],
            'routePrefixes' => $routePrefixes,
            'routeNames' => $options['routeNames'] ?? [],
            'sections' => $options['sections'] ?? [],
            'softDeps' => $options['softDeps'] ?? [],
            'hardDeps' => $options['hardDeps'] ?? [],
        ];
    };

    return [
        'auth' => $module('auth', 'Авторизация', 'Вход, токены и профиль пользователя.', 'Система', true, ['auth']),
        'rbac' => $module('rbac', 'Роли и права', 'Роли, разрешения и назначения.', 'Система', true, ['rbac']),
        'settings' => $module('settings', 'Настройки', 'Параметры приложения и безопасность.', 'Система', true, ['setting']),
        'module' => $module('module', 'Модули', 'Управление составом включённых модулей.', 'Система', true, ['module']),
        'audit' => $module('audit', 'Аудит', 'Журнал действий пользователей.', 'Система', true, ['audit']),
        'notification' => $module('notification', 'Уведомления', 'Уведомления и правила их отправки.', 'Система', true, ['notification', 'notification-rule']),
        'job' => $module('job', 'Фоновые задания', 'Очередь и состояние фоновых задач.', 'Система', true, ['job']),
        'health' => $module('health', 'Проверка состояния', 'Служебные health-check маршруты.', 'Система', true, ['health']),
        'idempotency' => $module('idempotency', 'Идемпотентность', 'Защита повторных операций.', 'Система', true),
        'pdf' => $module('pdf', 'PDF', 'Формирование PDF-документов.', 'Система', true),
        'attachment' => $module('attachment', 'Вложения', 'Файлы, прикреплённые к сущностям.', 'Система', true, ['attachment']),
        'document-template' => $module('document-template', 'Шаблоны документов', 'Шаблоны для формирования документов.', 'Документы', true, ['document-template']),
        'legal-entity' => $module('legal-entity', 'Юридические лица', 'Собственные юридические лица и счета.', 'Система', true, ['legal-entity']),
        'currency' => $module('currency', 'Валюты', 'Валюты и курсы.', 'Финансы', true, ['currency']),
        'wallet' => $module('wallet', 'Счета', 'Денежные счета компании.', 'Финансы', true, ['wallet']),
        'transaction' => $module('transaction', 'Транзакции', 'Доходы, расходы и переводы.', 'Финансы', true, ['transaction']),
        'user' => $module('user', 'Пользователи', 'Учётные записи пользователей.', 'Система', true, ['user']),

        'counterparty' => $module('counterparty', 'Контрагенты', 'Контрагенты и их реквизиты.', 'Справочники', false, ['counterparty', 'counterparty-custom-field'], [
            'backendModules' => ['Counterparty'],
            'frontendFeatures' => ['counterparties'],
            'sections' => ['nav', 'settings', 'forms'],
        ]),
        'contact' => $module('contact', 'Контакты', 'Контактные лица контрагентов и самостоятельные контакты.', 'Справочники', false, ['contact', 'contact-comment', 'contact-custom-field'], [
            'backendModules' => ['Contact'],
            'frontendFeatures' => ['contacts'],
            'sections' => ['nav', 'pages', 'forms'],
            'softDeps' => ['counterparty'],
        ]),
        'deal' => $module('deal', 'Сделки', 'Сделки, воронки и этапы продаж.', 'Продажи', false, ['deal', 'deal-comment', 'deal-custom-field', 'deal-document', 'deal-pipeline', 'deal-stage', 'deal-tag', 'deal-type'], [
            'backendModules' => ['Deal'],
            'frontendFeatures' => ['deals'],
            'sections' => ['nav', 'pages', 'reports'],
            'softDeps' => ['counterparty'],
        ]),
        'contract' => $module('contract', 'Договоры', 'Договоры с контрагентами.', 'Документы', false, ['contract'], [
            'backendModules' => ['Contract'],
            'frontendFeatures' => ['contracts'],
            'softDeps' => ['counterparty', 'contact'],
        ]),
        'crm' => $module('crm', 'CRM', 'События и коммуникации с клиентами.', 'Продажи', false, ['crm'], [
            'backendModules' => ['Crm'],
            'frontendFeatures' => ['crm'],
            'softDeps' => ['counterparty'],
        ]),

        'salebot' => $module('salebot', 'Salebot', 'Двусторонняя интеграция с чат-ботом Salebot.', 'Продажи', false, ['salebot'], [
            'backendModules' => ['Salebot'],
            'frontendFeatures' => ['salebot'],
            'sections' => ['nav', 'pages', 'settings'],
            'softDeps' => ['counterparty', 'contact', 'deal', 'crm-automation'],
        ]),
        'imbox' => $module('imbox', 'Imbox', 'Единая лента диалогов из внешних каналов.', 'Коммуникации', false, ['imbox'], [
            'backendModules' => ['Imbox'],
            'frontendFeatures' => ['imbox'],
            'sections' => ['nav', 'pages'],
            'softDeps' => ['counterparty', 'contact', 'deal', 'crm-automation'],
        ]),
        'uis' => $module('uis', 'UIS', 'Виртуальная АТС: журнал звонков и click-to-call.', 'Продажи', false, ['uis'], [
            'backendModules' => ['Uis'],
            'frontendFeatures' => ['uis'],
            'sections' => ['nav', 'pages', 'settings'],
            'softDeps' => ['counterparty', 'contact', 'deal', 'crm-automation'],
        ]),
        'bizon365' => $module('bizon365', 'Bizon365', 'Синхронизация вебинаров, зрителей и заказов Bizon365.', 'Продажи', false, ['bizon365'], [
            'backendModules' => ['Bizon365'],
            'frontendFeatures' => ['bizon365'],
            'sections' => ['nav', 'pages', 'settings'],
            'softDeps' => ['counterparty', 'contact', 'deal', 'crm-automation'],
        ]),
        'crm-automation' => $module('crm-automation', 'Автоматизация CRM', 'Триггеры, условия и действия для сделок и счетов.', 'Продажи', false, ['crm-automation'], [
            'backendModules' => ['CrmAutomation'],
            'frontendFeatures' => ['crm-automation'],
            'sections' => ['nav', 'pages', 'forms'],
            'softDeps' => [
                'crm',
                'deal',
                'invoice',
                'contract',
                'counterparty',
                'payment-schedule',
                'notification',
                'task',
                'document-template',
                'document',
                'attachment',
                'payment-request',
            ],
        ]),
        'project' => $module('project', 'Проекты', 'Проекты и участники.', 'Продажи', false, ['project'], [
            'backendModules' => ['Project'],
            'frontendFeatures' => ['projects'],
            'softDeps' => ['counterparty'],
        ]),
        'task' => $module('task', 'Задачи', 'Задачи и сроки.', 'Продажи', false, ['task', 'task-type'], [
            'backendModules' => ['Task'],
            'frontendFeatures' => ['tasks'],
            'softDeps' => ['project'],
        ]),
        'document' => $module('document', 'Документы', 'Документы и требования к ним.', 'Документы', false, ['document'], [
            'backendModules' => ['Document'],
            'frontendFeatures' => ['documents'],
            'softDeps' => ['counterparty'],
        ]),
        'invoice' => $module('invoice', 'Счета на оплату', 'Выставление и оплата счетов.', 'Финансы', false, ['invoice'], [
            'backendModules' => ['Invoice'],
            'frontendFeatures' => ['invoices'],
            'softDeps' => ['counterparty', 'contact'],
        ]),
        'payment-request' => $module('payment-request', 'Заявки на оплату', 'Заявки и согласование платежей.', 'Финансы', false, ['payment-request'], [
            'backendModules' => ['PaymentRequest'],
            'frontendFeatures' => ['payment-requests'],
            'softDeps' => ['counterparty', 'wallet'],
        ]),
        'payment-schedule' => $module('payment-schedule', 'Платёжный календарь', 'Запланированные платежи.', 'Финансы', false, ['scheduled-payment', 'payment-calendar'], [
            'backendModules' => ['ScheduledPayment'],
            'frontendFeatures' => ['payment-calendar'],
            'softDeps' => ['wallet'],
        ]),
        'payment-execution' => $module('payment-execution', 'Исполнение платежей', 'Отправка платежей в банк и экспорт.', 'Финансы', false, ['payment-submission', 'payment-export'], [
            'backendModules' => ['PaymentExecution'],
            'frontendFeatures' => ['payment-execution'],
            'softDeps' => ['wallet', 'bank'],
            'hardDeps' => ['payment-request'],
        ]),
        'approval' => $module('approval', 'Согласования', 'Маршруты и заявки на согласование.', 'Финансы', false, ['approval', 'approval-route', 'external-approval'], [
            'backendModules' => ['Approval'],
            'frontendFeatures' => ['approvals'],
        ]),
        'bank' => $module('bank', 'Банк', 'Банковские подключения и выписки.', 'Финансы', false, ['bank'], [
            'backendModules' => ['Bank'],
            'frontendFeatures' => ['bank'],
            'softDeps' => ['wallet', 'counterparty'],
        ]),
        'recurring' => $module('recurring', 'Регулярные операции', 'Шаблоны повторяющихся операций.', 'Финансы', false, ['recurring-rule'], [
            'backendModules' => ['Recurring'],
            'frontendFeatures' => ['recurring'],
            'softDeps' => ['transaction'],
        ]),
        'accounting' => $module('accounting', 'Бухгалтерия', 'План счетов, проводки и периоды.', 'Финансы', false, ['accounting-account', 'accounting-entry', 'accounting-period', 'accounting-rule', 'accounting-trial-balance', 'deal-accounting'], [
            'backendModules' => ['Accounting'],
            'frontendFeatures' => ['accounting'],
        ]),
        'tax' => $module('tax', 'Налоги', 'Налоговые обязательства и календарь.', 'Финансы', false, ['tax', 'calendar-rule'], [
            'backendModules' => ['Tax'],
            'frontendFeatures' => ['taxes'],
        ]),
        'vat' => $module('vat', 'НДС', 'Счета-фактуры и книги покупок/продаж.', 'Финансы', false, ['vat', 'vat-invoice'], [
            'backendModules' => ['Vat'],
            'frontendFeatures' => ['vat'],
            'softDeps' => ['invoice', 'counterparty', 'contact'],
            'hardDeps' => ['invoice'],
        ]),
        'fixed-asset' => $module('fixed-asset', 'Основные средства', 'Учёт и амортизация основных средств.', 'Финансы', false, ['fixed-asset'], [
            'backendModules' => ['FixedAsset'],
            'frontendFeatures' => ['fixed-assets'],
        ]),
        'payroll' => $module('payroll', 'Зарплата', 'Сотрудники и выплаты.', 'Персонал', false, ['payroll', 'employee', 'employee-user'], [
            'backendModules' => ['Payroll'],
            'frontendFeatures' => ['payroll'],
            'softDeps' => ['wallet'],
        ]),
        'absence' => $module('absence', 'Отсутствия', 'Отпуска, больничные и календарь отсутствий сотрудников.', 'Персонал', false, ['absence', 'absence-type'], [
            'backendModules' => ['Absence'],
            'frontendFeatures' => ['absences'],
            'sections' => ['nav', 'pages', 'settings'],
            'softDeps' => ['payroll'],
        ]),
        'inventory' => $module('inventory', 'Склад', 'Товары, склады, остатки и закупки.', 'Склад', false, ['stock', 'warehouse', 'product', 'purchase-request', 'purchase-batch'], [
            'backendModules' => ['Inventory'],
            'frontendFeatures' => ['inventory'],
        ]),
        'budget' => $module('budget', 'Бюджеты', 'Бюджеты и планы.', 'Финансы', false, ['budget'], [
            'backendModules' => ['Budget'],
            'frontendFeatures' => ['budgets'],
        ]),
        'fund' => $module('fund', 'Фонды', 'Целевые фонды и распределение.', 'Финансы', false, ['fund'], [
            'backendModules' => ['Fund'],
            'frontendFeatures' => ['funds'],
        ]),
        'category' => $module('category', 'Категории', 'Категории доходов и расходов.', 'Справочники', false, ['category'], [
            'backendModules' => ['Category'],
            'frontendFeatures' => ['categories'],
        ]),
        'article' => $module('article', 'Статьи', 'Статьи учёта.', 'Справочники', false, ['article'], [
            'backendModules' => ['Article'],
            'frontendFeatures' => ['articles'],
        ]),
        'transaction-template' => $module('transaction-template', 'Шаблоны операций', 'Быстрое создание типовых операций.', 'Финансы', false, ['transaction-template'], [
            'backendModules' => ['TransactionTemplate'],
            'frontendFeatures' => ['transaction-templates'],
            'softDeps' => ['transaction'],
        ]),
        'department' => $module('department', 'Отделы', 'Организационная структура.', 'Персонал', false, ['department'], [
            'backendModules' => ['Department'],
            'frontendFeatures' => ['departments'],
        ]),
        'report' => $module('report', 'Отчёты', 'Управленческие отчёты и аналитика.', 'Аналитика', false, ['report'], [
            'backendModules' => ['Report'],
            'frontendFeatures' => ['reports'],
        ]),
        'import' => $module('import', 'Импорт', 'Импорт данных из файлов.', 'Интеграции', false, ['import'], [
            'backendModules' => ['Import'],
            'frontendFeatures' => ['import'],
        ]),
        'export' => $module('export', 'Экспорт', 'Экспорт данных.', 'Интеграции', false, ['export'], [
            'backendModules' => ['Export'],
            'frontendFeatures' => ['export'],
        ]),
        'bot' => $module('bot', 'Мессенджеры', 'Telegram-бот и уведомления.', 'Интеграции', false, ['bot'], [
            'backendModules' => ['Bot'],
            'frontendFeatures' => ['bot'],
            'softDeps' => ['notification'],
        ]),
        'dadata' => $module('dadata', 'DaData', 'Подсказки реквизитов контрагентов.', 'Интеграции', false, ['dadata'], [
            'backendModules' => ['DaData'],
            'frontendFeatures' => ['dadata'],
            'softDeps' => ['counterparty'],
        ]),
        'onec' => $module('onec', '1С', 'Обмен данными с 1С.', 'Интеграции', false, ['onec'], [
            'backendModules' => ['Onec'],
            'frontendFeatures' => ['onec'],
            'softDeps' => ['counterparty', 'invoice'],
        ]),
        'categorization' => $module('categorization', 'Автокатегоризация', 'Правила автоматического определения категорий.', 'Финансы', false, ['categorization', 'categorization-rule'], [
            'backendModules' => ['Categorization'],
            'frontendFeatures' => ['categorization'],
            'softDeps' => ['transaction', 'category'],
        ]),
        'assistant' => $module('assistant', 'Ассистент', 'Подсказки и ответы по данным.', 'Аналитика', false, ['assistant'], [
            'backendModules' => ['Assistant'],
            'frontendFeatures' => ['assistant'],
            'softDeps' => ['report'],
        ]),
        'owner-dashboard' => $module('owner-dashboard', 'Дашборд владельца', 'Ключевые показатели для собственника.', 'Аналитика', false, [], [
            'backendModules' => ['Dashboard'],
            'frontendFeatures' => ['dashboard'],
            'sections' => ['nav', 'dashboard'],
            'softDeps' => ['report'],
        ]),
        'customer-analytics' => $module('customer-analytics', 'Аналитика клиентов', 'Доходность и активность клиентов.', 'Аналитика', false, [], [
            'backendModules' => ['CustomerAnalytics'],
            'frontendFeatures' => ['customer-analytics'],
            'softDeps' => ['report', 'counterparty'],
        ]),
    ];
})();
