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

namespace App\Module\Rbac\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
use App\Module\Project\Domain\Service\ProjectAccessServiceInterface;
use App\Module\Rbac\Domain\Entity\RoleObjectScope;
use App\Module\Rbac\Domain\Exception\AssignmentNotFoundException;
use App\Module\Rbac\Domain\Exception\RoleAlreadyExistsException;
use App\Module\Rbac\Domain\Exception\RoleCannotBeDeletedException;
use App\Module\Rbac\Domain\Exception\RoleHasAssignmentsException;
use App\Module\Rbac\Domain\Exception\RoleNotFoundException;
use App\Module\Rbac\Domain\Repository\RoleObjectScopeRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Yiisoft\Rbac\ItemsStorageInterface;
use Yiisoft\Rbac\ManagerInterface;
use Yiisoft\Rbac\Permission;
use Yiisoft\Rbac\Role;
use Yiisoft\Router\Route;
use Yiisoft\Router\RouteCollectionInterface;

use function array_diff_key;
use function array_keys;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function ksort;
use function str_starts_with;

final class RbacService implements RbacServiceInterface
{
    private const ENTITY_TYPE = 'rbac_role';
    /**
     * Роли по умолчанию: имя => настройки.
     * `route_prefixes` — префиксы маршрутов (пустой массив — все маршруты),
     * `routes` — дополнительные точные имена маршрутов (права) для роли.
     */
    private const DEFAULT_ROLES = [
        'admin' => [
            'description' => 'Full access to all resources.',
            'route_prefixes' => [],
        ],
        'accountant' => [
            'description' => 'Access to 1C export and reports.',
            'route_prefixes' => ['export', 'report', 'vat-invoice', 'fixed-asset', 'payroll', 'tax', 'task', 'assistant'],
            'routes' => [
                // Кадровый учёт: бухгалтерия читает сотрудников, документы и
                // справочник видов документов, но не изменяет их.
                'employee/index',
                'employee/view',
                'employee/calendar/index',
                'employee/document/index',
                'employee/document/expiring',
                'employee-document-kind/index',
                'employee/contract/index',
                'employee/contract/view',
                'employee/contract-amendment/index',
                'employee/history/index',
                'hr/order/index',
                'hr/order/view',
                'hr/order/pdf',
                'employee/education/index',
                'employee/certification/index',
                'employee/military/view',
                'employee/consent/index',
                'employee/contact/index',
                'staff-position/index',
                'staff-position/view',
                'staff-unit/index',
                'staff-unit/view',
                'staffing/coverage',
                // Политики и производственный календарь ФОТ: бухгалтерия
                // читает, но мутации (create/update) остаются только admin.
                'payroll-policy/index',
                'payroll-policy/view',
                'payroll-policy/current',
                'payroll-calendar/view',
                // Ретро-разбор НДС — компетенция бухгалтерии (модуль vat,
                // префикс `vat` отдельно от vat-invoice не даёт прав).
                'vat/retro-analyze',
                'document-numbering/index',
                'vat/retro-apply',
                'tax-profile/index',
                'tax-profile/view',
                'counterparty/index',
                'counterparty/view',
                'counterparty/requisite-index',
                'counterparty/requisite-list',
                'counterparty/enrich',
                'counterparty/reconciliation-statement',
                'document/index',
                'document/view',
                'document/completeness',
                'document/completeness-bulk',
                'document/controls/incomplete',
                'document/controls/duplicates',
                'document/controls/stale-drafts',
                'document/pdf',
                'document/export',
                'counterparty/transactions',
                'counterparty/contracts',
                'counterparty/invoices',
                'counterparty/crm-events',
                'salebot/client/index',
                'salebot/client/messages',
                'salebot/counterparty/view',
                'imbox/conversation/index',
                'imbox/conversation/view',
                'imbox/conversation/poll',
                'imbox/conversation/recent',
                'imbox/conversation/status',
                'imbox/conversation/responsible',
                'imbox/conversation/bulk-status',
                'imbox/conversation/favorite',
                'imbox/conversation/read',
                'imbox/conversation/link',
                'imbox/conversation/unlink',
                'imbox/message/index',
                'imbox/participant/index',
                'uis/call-log/index',
                'uis/me',
                'bank/providers/index',
                'contract/index',
                'contract/view',
                'contract/invoices',
                'invoice/index',
                'invoice/export',
                'invoice/view',
                'invoice-item/index',
                'invoice/payments-list',
                'invoice/outstanding',
                'invoice/pdf',
                'invoice/act-pdf',
                'audit/history',
                'audit/view',
                'contract/pdf',
                'attachment/index',
                'attachment/view',
                // Шаблоны бухгалтер выбирает при печати, но не заводит и не удаляет —
                // как и вложения: загрузкой занимается менеджер, решение по шаблону
                // (активировать/заменить) — тоже.
                'document-template/index',
                'document-template/placeholders',
                'document-template/view',
                'document-template/download',
                // Решение по заявке на согласование — компетенция бухгалтерии:
                // бухгалтер подписывает, автор заявки — нет.
                'approval/approve',
                'approval/reject',
                // Проекты: бухгалтер смотрит проекты и план-факт,
                // но не управляет командой/данными.
                'project/index',
                'project/names',
                'project/view',
                'project/plan-vs-fact',
                // Заявки на оплату: бухгалтер решает по заявкам и
                // оплачивает/планирует согласованные, но не создаёт и не управляет
                // маршрутами.
                'payment-request/index',
                'payment-request/view',
                'payment-request/traffic-light',
                'payment-request/traffic-light-preview',
                'payment-request/approve',
                'payment-request/reject',
                'payment-request/pay',
                // Передача согласованной заявки «на исполнение» в банк —
                // компетенция бухгалтерии (как подписание/оплата).
                'payment-request/bank-submit',
                'payment-request/bank-unsubmit',
                'payment-request/bank-status',
                'payment-submission/index',
                'payment-export/view',
                // Закупки: бухгалтерия читает заявки и партии, согласует
                // и отклоняет заявки, но не создаёт их и не собирает партии.
                'purchase-request/index',
                'purchase-request/view',
                'purchase-request/approval-queue',
                'purchase-request/approve',
                'purchase-request/reject',
                'purchase-batch/index',
                'purchase-batch/view',
                // Группа компаний: бухгалтер смотрит юрлица и
                // консолидированную отчётность, но не управляет справочником.
                'legal-entity/index',
                'legal-entity/names',
                'legal-entity/view',
                'department/index',
                'department/view',
                'department/tree',
                'fund/index',
                'fund/view',
                'fund/balances',
                'fund/free-cash',
                'fund/allocations-list',
                'legal-entity/consolidated-report',
                'legal-entity/consolidated',
                // CRM-сделки: бухгалтер читает карточки/канбан/ленту,
                // экспортирует и смотрит проводки, но не меняет сделки.
                'deal/index',
                'deal/view',
                'deal/kanban',
                'deal/feed',
                'deal/history',
                'deal/export',
                // Контакты: бухгалтерия читает карточки и ленту,
                // но не создаёт и не редактирует их (CRM — зона менеджера).
                'contact/index',
                'contact/view',
                'contact/feed',
                'contact-comment/index',
                'counterparty/contacts',
                'deal-accounting/index',
                'deal/payments',
                'deal-document/docx',
                'deal-pipeline/index',
                'deal-type/index',
                'deal-tag/index',
                'deal-custom-field/index',
                'contact-custom-field/index',
                'counterparty-custom-field/index',
                'task-type/index',
                'task-workspace/index',
                'task-stage/index',
                // Отсутствия: бухгалтерия видит календарь и справочник типов,
                // но не создаёт/не редактирует отсутствия и типы.
                'absence/index',
                'absence/calendar',
                'absence/employees',
                'absence-type/index',
                'currency/index',
                'currency/codes',
                // Курсы валют остаются доступны бухгалтерии; CRUD самого
                // справочника валют — только admin.
                'currency/rates',
                'currency/rates/view',
                'currency/rates/create',
                'currency/rates/update',
                'currency/rates/delete',
                'currency/rates/import',
                // Управленческий регистр двойной записи.
                'accounting-account/index',
                'accounting-entry/index',
                'accounting-entry/create',
                'accounting-entry/view',
                'accounting-entry/post',
                'accounting-entry/reverse',
                'accounting-trial-balance/index',
                'accounting-period/index',
                'accounting-rule/index',
                'onec/export',
                'onec/export-deals',
                'onec/export-accounting',
                'onec/enterprise-data',
                'onec/client-bank',
                'onec/push',
                // Новый товарный учёт: бухгалтерия читает остатки, движения и обороты.
                'inventory/stock',
                'inventory/stock-view',
                'inventory/movements',
                'inventory/movement-view',
                'inventory/turnover',
                'stock/receipt-index',
                'stock/receipt-view',
                'stock/receipt-export',
            ],
        ],
        'manager' => [
            'description' => 'Access to wallets, transactions, budgets and categories.',
            'route_prefixes' => ['wallet', 'transaction', 'budget', 'category', 'department', 'fund', 'contract', 'invoice', 'invoice-item', 'scheduled-payment', 'recurring-rule', 'categorization-rule', 'categorization', 'attachment', 'document', 'task', 'absence', 'employee', 'document-template', 'fixed-asset', 'product', 'warehouse', 'stock', 'inventory', 'purchase-request', 'purchase-batch', 'project', 'payment-request', 'payment-submission', 'payment-export', 'approval-route', 'assistant', 'import', 'deal', 'contact', 'contact-comment', 'hr', 'staff-position', 'staff-unit', 'staffing'],
            'routes' => [
                // Кадровый справочник видов документов: чтение открыто,
                // изменение остаётся только у администратора.
                'employee-document-kind/index',
                'bank/providers/index',
                'counterparty/index',
                'counterparty/view',
                'counterparty/requisite-index',
                'counterparty/requisite-list',
                'counterparty/contracts',
                'counterparty/invoices',
                'counterparty/crm-events',
                'audit/history',
                'audit/view',
                // Salebot: менеджер видит клиентов, историю и отправляет
                // сообщения; настройки и маппинг этапов остаются у admin.
                'salebot/client/index',
                'salebot/client/messages',
                'salebot/client/send',
                'salebot/counterparty/view',
                'salebot/sync/clients',
                'salebot/stage-mapping/index',
                // Bizon365: отчёты и синхронизация — рабочие инструменты
                // менеджера; настройки интеграции остаются у admin.
                'bizon365/webinar/index',
                'bizon365/webinar/viewers',
                'bizon365/order/index',
                'bizon365/counterparty/view',
                'bizon365/sync/webinars',
                'bizon365/sync/viewers',
                'bizon365/sync/orders',
                'bizon365/sync/match',
                'bizon365/sync/status',
                // Imbox: локальные действия с диалогами; синхронизация — admin.
                'imbox/conversation/index',
                'imbox/conversation/view',
                'imbox/conversation/poll',
                'imbox/conversation/recent',
                'imbox/conversation/status',
                'imbox/conversation/responsible',
                'imbox/conversation/bulk-status',
                'imbox/conversation/favorite',
                'imbox/conversation/read',
                'imbox/conversation/link',
                'imbox/conversation/unlink',
                'imbox/message/index',
                'imbox/participant/index',
                // UIS: журнал звонков и исходящие звонки с внутреннего номера.
                'uis/call-log/index',
                'uis/me',
                'uis/callback',
                // Контакты контрагента — часть карточки контрагента,
                // доступной менеджеру; CRM-контакты он ведёт сам.
                'counterparty/contacts',
                'contract/invoices',
                'payment-calendar/index',
                // Отчёт о прибылях и убытках (включая EBITDA) — рабочий
                // инструмент менеджера, бухгалтер получает по префиксу report.
                'document-numbering/index',
                'report/income-statement',
                // Прогноз кассовых разрывов — рабочий инструмент менеджера
                // (как платёжный календарь), бухгалтер получает по префиксу report.
                'report/cash-flow-forecast',
                // Детектор аномалий расходов — та же логика: рабочий инструмент
                // менеджера, бухгалтер получает по префиксу report.
                'report/anomalies',
                // Отчёты по клиентам (рентабельность/когорты) — рабочий
                // инструмент менеджера, бухгалтер получает по префиксу report.
                'report/customer-profitability',
                'report/customer-cohorts',
                // ОСВ и карточка счёта — отчётные инструменты менеджера,
                // бухгалтер получает их по префиксу report.
                'report/trial-balance',
                'report/account-card',
                // Заявку автор создаёт и правила настраивает сам, но решать по
                // ней не может — это прерогатива admin/accountant.
                'approval/index',
                'approval/create',
                'approval/rules',
                'approval/rule-create',
                'approval/rule-delete',
                // Проекты: доступ к объекту ограничивается членством
                // в команде через ProjectAccessServiceInterface::memberProjectIds().
                'project/index',
                // Задачи проекта: менеджер видит все задачи проекта,
                // а не только назначенные на него.
                'task/view-all',
                // Группа компаний: менеджер видит юрлица,
                // но не создаёт и не редактирует их.
                'legal-entity/index',
                'legal-entity/names',
                'legal-entity/view',
                // CRM-сделки: префикс `deal` даёт CRUD сделок; чтение
                // справочников и создание комментариев/документов — точными
                // правами, настройки CRM остаются только у admin.
                'deal-pipeline/index',
                'deal-type/index',
                'deal-tag/index',
                'deal-custom-field/index',
                'contact-custom-field/index',
                'counterparty-custom-field/index',
                'deal-comment/create',
                'deal-document/create',
                'deal-document/docx',
                'deal-accounting/index',
                'task-type/index',
                'task-workspace/index',
                'task-stage/index',
                // Производственный календарь: менеджеру доступны только
                // календарные маршруты (без остального ФОТ).
                'payroll-calendar/view',
                'payroll-calendar/update',
                'payroll-calendar/bulk',
                'payroll-calendar/reset',
                'payroll-calendar/sync',
                // Менеджер ведёт отсутствия любых сотрудников (префикс
                // `absence` выше), но справочник типов только читает.
                'absence-type/index',
                'currency/index',
                'currency/codes',
                'onec/export-deals',
                // Автоматизация CRM: менеджер смотрит правила, журнал и
                // справочник действий, запускает dry-run/ручной запуск и
                // ведёт свой черновик. Мутации правил — только admin.
                'crm-automation/rule-index',
                'crm-automation/rule-view',
                'crm-automation/rule-test',
                'crm-automation/rule-run',
                'crm-automation/action-type-index',
                'crm-automation/meta',
                'crm-automation/template-index',
                'crm-automation/log-index',
                'crm-automation/log-view',
                'crm-automation/draft-view',
                'crm-automation/draft-save',
                'crm-automation/draft-delete',
            ],
        ],
        'buyer' => [
            'description' => 'Access to purchase requests and procurement batches.',
            'route_prefixes' => [],
            'routes' => [
                // Закупщик читает потребности, но не согласует и не отменяет их.
                'purchase-request/index',
                'purchase-request/view',
                // Партии: сборка, печать и отправка поставщику.
                'purchase-batch/index',
                'purchase-batch/view',
                'purchase-batch/create',
                'purchase-batch/pdf',
                'purchase-batch/email',
                'purchase-batch/mark-sent',
                // Поиск поставщика в форме партии.
                'counterparty/index',
                'counterparty/view',
                'counterparty/requisite-index',
                'counterparty/requisite-list',
            ],
        ],
    ];

    /** Роль, которая всегда имеет полный доступ (объектные ограничения не применяются). */
    private const ALWAYS_FULL_ACCESS_ROLE = 'admin';

    /**
     * Служебные права, у которых нет отдельного маршрута.
     *
     * `task/view-all` — читать все задачи проекта, а не только свои
     * (admin/manager получают его при синхронизации; кастомным ролям
     * доступно в форме редактирования прав).
     *
     * @var list<string>
     */
    private const EXTRA_PERMISSIONS = ['task/view-all'];

    public function __construct(
        private readonly ManagerInterface $manager,
        private readonly RouteCollectionInterface $routeCollection,
        private readonly ItemsStorageInterface $itemsStorage,
        private readonly RoleObjectScopeRepositoryInterface $scopeRepository,
        private readonly ProjectAccessServiceInterface $projectAccessService,
        private readonly LegalEntityAccessServiceInterface $legalEntityAccessService,
        private readonly AuditServiceInterface $auditService,
    ) {}

    public function sync(): int
    {
        $changed = 0;

        foreach ($this->routeCollection->getRoutes() as $route) {
            /** @var string $name */
            $name = $route->getData('name');
            if ($name === '') {
                continue;
            }
            if ($this->manager->getPermission($name) === null) {
                $this->manager->addPermission(new Permission($name));
                ++$changed;
            }
        }

        foreach (self::EXTRA_PERMISSIONS as $name) {
            if ($this->manager->getPermission($name) === null) {
                $this->manager->addPermission(new Permission($name));
                ++$changed;
            }
        }

        foreach (self::DEFAULT_ROLES as $roleName => $config) {
            $role = $this->manager->getRole($roleName);
            if ($role === null) {
                $role = (new Role($roleName))->withDescription($config['description']);
                $this->manager->addRole($role);
                ++$changed;
            } elseif ($role->getDescription() !== $config['description']) {
                $this->manager->updateRole($roleName, $role->withDescription($config['description']));
                ++$changed;
            }

            $roleChanged = $this->syncRolePermissions($roleName, $config);
            $changed += $roleChanged;
        }

        return $changed;
    }

    public function getRoles(): array
    {
        $roles = [];
        $seen = [];

        foreach (self::DEFAULT_ROLES as $roleName => $config) {
            $role = $this->manager->getRole($roleName);
            if ($role !== null) {
                $seen[$roleName] = true;
                $roles[] = $this->formatRole($role);
            }
        }

        /** @var array<string, array{name: string, description: string, permissions: list<string>, walletIds: list<int>, budgetIds: list<int>, userCount: int, system: bool}> $custom */
        $custom = [];
        // `$seen` — карта «имя роли => true», поэтому сравниваем ключи, а не
        // значения: иначе каждый системный roleName остаётся в diff и
        // возвращается вторым (как кастомный) — дубли на /rbac.
        $customRoleNames = array_keys(array_diff_key($this->itemsStorage->getRoles(), $seen));
        foreach ($customRoleNames as $name) {
            $role = $this->manager->getRole($name);
            if ($role !== null) {
                $custom[$name] = $this->formatRole($role);
            }
        }
        ksort($custom);

        return array_merge($roles, array_values($custom));
    }

    public function getRole(string $name): array|null
    {
        $role = $this->manager->getRole($name);
        if ($role === null) {
            return null;
        }

        return $this->formatRole($role);
    }

    public function createRole(
        string $name,
        string $description,
        array $permissions,
        array $walletIds = [],
        array $budgetIds = [],
    ): array {
        if ($this->manager->getRole($name) !== null) {
            throw RoleAlreadyExistsException::forName($name);
        }

        $this->manager->addRole((new Role($name))->withDescription($description));
        $this->setPermissions($name, $permissions);
        $this->setObjectScopes($name, $walletIds, $budgetIds);

        /** @var array{name: string, description: string, permissions: list<string>, walletIds: list<int>, budgetIds: list<int>, userCount: int, system: bool} $role */
        $role = $this->getRole($name);

        $this->auditService->log(self::ENTITY_TYPE, $name, AuditAction::Create);

        return $role;
    }

    public function updateRole(
        string $name,
        string|null $description,
        array|null $permissions,
        array|null $walletIds = null,
        array|null $budgetIds = null,
    ): array {
        $role = $this->manager->getRole($name);
        if ($role === null) {
            throw RoleNotFoundException::forName($name);
        }

        $before = $this->roleSnapshot($name);

        if ($description !== null) {
            $role = $role->withDescription($description);
            $this->manager->updateRole($name, $role);
        }
        if ($permissions !== null) {
            $this->setPermissions($name, $permissions);
        }
        if ($walletIds !== null || $budgetIds !== null) {
            $this->setObjectScopes(
                $name,
                $walletIds ?? $this->scopeRepository->findResourceIds($name, RoleObjectScope::RESOURCE_TYPE_WALLET),
                $budgetIds ?? $this->scopeRepository->findResourceIds($name, RoleObjectScope::RESOURCE_TYPE_BUDGET),
            );
        }

        /** @var array{name: string, description: string, permissions: list<string>, walletIds: list<int>, budgetIds: list<int>, userCount: int, system: bool} $updated */
        $updated = $this->getRole($name);

        $changes = $this->auditService->diff($before, $this->roleSnapshot($name));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, $name, AuditAction::Update, null, $changes);
        }

        return $updated;
    }

    public function deleteRole(string $name): void
    {
        if (isset(self::DEFAULT_ROLES[$name])) {
            throw RoleCannotBeDeletedException::forName($name);
        }
        if ($this->manager->getRole($name) === null) {
            throw RoleNotFoundException::forName($name);
        }

        $userCount = count($this->manager->getUserIdsByRoleName($name));
        if ($userCount > 0) {
            throw RoleHasAssignmentsException::forName($name, $userCount);
        }

        $this->manager->removeRole($name);
        $this->scopeRepository->deleteByRole($name);

        $this->auditService->log(self::ENTITY_TYPE, $name, AuditAction::Delete);
    }

    public function getPermissionNames(): array
    {
        $names = [];
        foreach ($this->routeCollection->getRoutes() as $route) {
            /** @var string $name */
            $name = $route->getData('name');
            $names[] = $name;
        }
        foreach (self::EXTRA_PERMISSIONS as $name) {
            $names[] = $name;
        }
        sort($names);

        return array_values(array_unique($names));
    }

    public function getPermissionsByUser(string $userId): array
    {
        $permissions = $this->manager->getPermissionsByUserId($userId);
        $names = array_map(
            static fn(Permission $permission): string => $permission->getName(),
            $permissions,
        );

        // Служебные права не привязаны к маршрутам и могут ещё не попасть
        // в назначения роли до `admin:sync`; для admin/manager отдаём их сразу,
        // чтобы UI не зависел от порядка деплоя.
        $roles = $this->getRolesByUser($userId);
        if (in_array(self::ALWAYS_FULL_ACCESS_ROLE, $roles, true) || in_array('manager', $roles, true)) {
            $names = array_merge($names, self::EXTRA_PERMISSIONS);
        }
        sort($names);

        return array_values(array_unique($names));
    }

    public function assignRole(string $roleName, string $userId): void
    {
        if ($this->manager->getRole($roleName) === null) {
            throw RoleNotFoundException::forName($roleName);
        }

        foreach ($this->manager->getRolesByUserId($userId) as $existingRole) {
            if ($existingRole->getName() === $roleName) {
                continue;
            }
            $this->manager->revoke($existingRole->getName(), $userId);
        }

        $this->manager->assign($roleName, $userId);

        $this->auditService->log(
            self::ENTITY_TYPE,
            $roleName,
            AuditAction::Update,
            null,
            ['user' => ['old' => '', 'new' => $userId]],
        );
    }

    public function revokeRole(string $roleName, string $userId): void
    {
        if ($this->manager->getRole($roleName) === null) {
            throw RoleNotFoundException::forName($roleName);
        }
        $assigned = $this->manager->getItemsByUserId($userId);
        if (!isset($assigned[$roleName])) {
            throw AssignmentNotFoundException::forRole($roleName, $userId);
        }
        $this->manager->revoke($roleName, $userId);

        $this->auditService->log(
            self::ENTITY_TYPE,
            $roleName,
            AuditAction::Update,
            null,
            ['user' => ['old' => $userId, 'new' => '']],
        );
    }

    public function getRolesByUser(string $userId): array
    {
        $roles = $this->manager->getRolesByUserId($userId);
        $names = array_map(
            static fn(Role $role): string => $role->getName(),
            $roles,
        );

        return array_values($names);
    }

    public function userHasPermission(string $userId, string $permissionName): bool
    {
        // Администратор всегда имеет полный доступ, даже если новое разрешение
        // ещё не успело попасть в назначения роли после добавления route.
        if (in_array(self::ALWAYS_FULL_ACCESS_ROLE, $this->getRolesByUser($userId), true)) {
            return true;
        }

        return $this->manager->userHasPermission($userId, $permissionName);
    }

    public function userHasAnyRole(string $userId, array $roles): bool
    {
        if ($roles === []) {
            return true;
        }
        $userRoles = $this->getRolesByUser($userId);
        foreach ($roles as $role) {
            if (in_array($role, $userRoles, true)) {
                return true;
            }
        }
        return false;
    }

    public function getAllowedResourceIds(string $userId, string $resourceType): array|null
    {
        $roles = $this->getRolesByUser($userId);

        if (in_array(self::ALWAYS_FULL_ACCESS_ROLE, $roles, true)) {
            return null;
        }

        // Группа компаний: область доступа к юрлицам хранится
        // построчно в user_legal_entity_access (per-user), а не в
        // rbac_role_object_scope, поэтому generic-ветка со скоупами ролей
        // неприменима: строки есть — только эти id, строк нет — полный доступ.
        if ($resourceType === LegalEntityAccessServiceInterface::RESOURCE_TYPE) {
            return $this->legalEntityAccessService->accessibleIds($userId);
        }

        $allowed = [];
        foreach ($roles as $roleName) {
            if (!$this->roleGrantsResourceType($roleName, $resourceType)) {
                continue;
            }

            // Проекты: участник команды видит только свои проекты.
            // Объектных скоупов в таблице rbac_role_object_scope нет — доступ
            // определяется членством, поэтому generic-ветка (scope-списки)
            // для роли manager неприменима.
            if (
                $resourceType === ProjectAccessServiceInterface::RESOURCE_TYPE
                && $roleName === 'manager'
            ) {
                $allowed = array_merge($allowed, $this->projectAccessService->memberProjectIds($userId));
                continue;
            }

            $ids = $this->scopeRepository->findResourceIds($roleName, $resourceType);
            if ($ids === []) {
                return null;
            }
            $allowed = array_merge($allowed, $ids);
        }

        return array_values(array_unique($allowed));
    }

    /**
     * Есть ли у роли право, открывающее доступ к объектам заданного типа.
     */
    private function roleGrantsResourceType(string $roleName, string $resourceType): bool
    {
        $prefix = $resourceType . '/';
        foreach ($this->getPermissionsByRole($roleName) as $permission) {
            if (str_starts_with($permission, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<int> $walletIds
     * @param list<int> $budgetIds
     */
    private function setObjectScopes(string $roleName, array $walletIds, array $budgetIds): void
    {
        $this->scopeRepository->replaceForRole($roleName, RoleObjectScope::RESOURCE_TYPE_WALLET, $walletIds);
        $this->scopeRepository->replaceForRole($roleName, RoleObjectScope::RESOURCE_TYPE_BUDGET, $budgetIds);
    }

    /**
     * Синхронизирует права роли с маршрутами по настройкам роли.
     *
     * Пустые `route_prefixes` без явных `routes` — полный доступ (admin).
     * Если явные маршруты заданы, роль получает только их: так, `buyer`
     * не наследует все права из-за пустого списка префиксов.
     *
     * @param array{description: string, route_prefixes: list<string>, routes?: list<string>} $config
     */
    private function syncRolePermissions(string $roleName, array $config): int
    {
        $changed = 0;
        $routePrefixes = $config['route_prefixes'];
        $exactRoutes = $config['routes'] ?? [];
        $allRoutes = $routePrefixes === [] && $exactRoutes === [];

        /** @var array<string, true> $desired */
        $desired = [];
        foreach ($this->routeCollection->getRoutes() as $route) {
            /** @var string $permissionName */
            $permissionName = $route->getData('name');
            $granted = $allRoutes
                || $this->matchesPrefix($permissionName, $routePrefixes)
                || in_array($permissionName, $exactRoutes, true);
            if ($granted) {
                $desired[$permissionName] = true;
            }
        }

        foreach (self::EXTRA_PERMISSIONS as $permissionName) {
            if ($allRoutes || in_array($permissionName, $exactRoutes, true)) {
                $desired[$permissionName] = true;
            }
        }

        foreach ($this->getPermissionsByRole($roleName) as $permissionName) {
            if (!isset($desired[$permissionName])) {
                $this->manager->removeChild($roleName, $permissionName);
                ++$changed;
            }
        }

        foreach (array_keys($desired) as $permissionName) {
            if (!$this->manager->hasChild($roleName, $permissionName)) {
                $this->manager->addChild($roleName, $permissionName);
                ++$changed;
            }
        }

        return $changed;
    }

    /**
     * @param list<string> $prefixes
     */
    private function matchesPrefix(string $name, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($name, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function getPermissionsByRole(string $roleName): array
    {
        $permissions = $this->manager->getPermissionsByRoleName($roleName);
        $names = array_map(
            static fn(Permission $permission): string => $permission->getName(),
            $permissions,
        );
        sort($names);

        return $names;
    }

    /**
     * @param list<mixed> $permissions
     */
    private function setPermissions(string $roleName, array $permissions): void
    {
        $this->manager->removeChildren($roleName);
        foreach ($permissions as $permissionName) {
            $permissionName = (string) $permissionName;
            if ($this->manager->getPermission($permissionName) === null) {
                // Новый route мог появиться после последнего `admin:sync`.
                // Создаём permission при сохранении роли, иначе checkbox
                // «сохранится» только в UI, а child не добавится.
                $this->manager->addPermission(new Permission($permissionName));
            }
            $this->manager->addChild($roleName, $permissionName);
        }
    }

    /**
     * @return array{name: string, description: string, permissions: list<string>, walletIds: list<int>, budgetIds: list<int>, userCount: int, system: bool}
     */
    private function formatRole(Role $role): array
    {
        $name = $role->getName();

        return [
            'name' => $name,
            'description' => $role->getDescription(),
            'permissions' => $this->getPermissionsByRole($name),
            'walletIds' => $this->scopeRepository->findResourceIds($name, RoleObjectScope::RESOURCE_TYPE_WALLET),
            'budgetIds' => $this->scopeRepository->findResourceIds($name, RoleObjectScope::RESOURCE_TYPE_BUDGET),
            'userCount' => count($this->manager->getUserIdsByRoleName($name)),
            'system' => isset(self::DEFAULT_ROLES[$name]),
        ];
    }

    /**
     * @return array{description: string, permissions: list<string>, walletIds: list<int>, budgetIds: list<int>}
     */
    private function roleSnapshot(string $name): array
    {
        $role = $this->manager->getRole($name);
        if ($role === null) {
            return ['description' => '', 'permissions' => [], 'walletIds' => [], 'budgetIds' => []];
        }

        return [
            'description' => $role->getDescription(),
            'permissions' => $this->getPermissionsByRole($name),
            'walletIds' => $this->scopeRepository->findResourceIds($name, RoleObjectScope::RESOURCE_TYPE_WALLET),
            'budgetIds' => $this->scopeRepository->findResourceIds($name, RoleObjectScope::RESOURCE_TYPE_BUDGET),
        ];
    }
}
