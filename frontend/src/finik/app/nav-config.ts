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

import type { FunctionComponent, SVGProps } from 'react';
import {
  ArrowDownFromLine,
  Box,
  Briefcase,
  Calculator,
  Calendar,
  ChartColumn,
  ChartLine,
  CircleCheck,
  ClockArrowRotateLeft,
  Comment,
  Cube,
  FileArrowDown,
  FileCheck,
  FileText,
  Flag,
  Folder,
  House,
  Layers,
  ListCheck,
  Person,
  Persons,
  Receipt,
  Route,
  ShoppingCart,
  Vault,
  Wallet,
} from '@gravity-ui/icons';
import type { SectionKey } from '../features/auth/model/auth-store';
import { isModuleEnabled, type ModuleKey, type ModuleMap } from '../entities/module';
import type { RouteName } from './router';

export type NavIcon = FunctionComponent<SVGProps<SVGSVGElement>>;

/** Collapsible group of navigation items (rendered as a group header with a chevron). */
export interface NavGroupDefinition {
  id: string;
  title: string;
  icon: NavIcon;
}

export interface NavDefinition {
  route: RouteName;
  section: SectionKey;
  title: string;
  icon: NavIcon;
  /** Group the item belongs to; `undefined` renders it at the top level. */
  groupId?: string;
}

/**
 * Sidebar groups. The order of the groups follows the order of their items in
 * `NAV_ITEMS` — Gravity UI builds the composite bar in item order, so an item
 * placed between two groups of another block would render between their headers.
 */
export const NAV_GROUPS: NavGroupDefinition[] = [
  { id: 'finance', title: 'Финансы', icon: Wallet },
  { id: 'planning', title: 'Планирование', icon: Calendar },
  { id: 'approvals', title: 'Согласования', icon: CircleCheck },
  { id: 'documents', title: 'Документы', icon: FileCheck },
  { id: 'warehouse', title: 'Склад', icon: Cube },
  { id: 'staff', title: 'Персонал', icon: Person },
  { id: 'analytics', title: 'Аналитика', icon: ChartLine },
  { id: 'communications', title: 'Коммуникации', icon: Comment },
  { id: 'work', title: 'CRM', icon: ListCheck },
  { id: 'company', title: 'Компания', icon: House },
];

/** Items of one group must stay contiguous and follow their group header. */
export const NAV_ITEMS: NavDefinition[] = [
  { route: 'dashboard', section: 'dashboard', title: 'Дашборд', icon: ChartColumn },
  {
    route: 'imbox',
    section: 'imbox',
    title: 'Диалоги',
    icon: Comment,
    groupId: 'communications',
  },
  { route: 'tasks', section: 'tasks', title: 'Задачи', icon: ListCheck, groupId: 'work' },
  { route: 'deals', section: 'deals', title: 'Сделки', icon: Briefcase, groupId: 'work' },
  {
    route: 'crm-automation',
    section: 'crm-automation',
    title: 'Автоматизация',
    icon: Layers,
    groupId: 'work',
  },
  { route: 'contacts', section: 'contacts', title: 'Контакты', icon: Person, groupId: 'work' },
  { route: 'projects', section: 'projects', title: 'Проекты', icon: Flag, groupId: 'work' },
  {
    route: 'counterparties',
    section: 'counterparties',
    title: 'Контрагенты',
    icon: Persons,
    groupId: 'work',
  },
  {
    route: 'salebot-clients',
    section: 'salebot',
    title: 'Клиенты Salebot',
    icon: Comment,
    groupId: 'work',
  },
  {
    route: 'bizon365-webinars',
    section: 'bizon365',
    title: 'Вебинары Bizon365',
    icon: ChartColumn,
    groupId: 'work',
  },

  { route: 'wallets', section: 'wallets', title: 'Кошельки', icon: Wallet, groupId: 'finance' },
  { route: 'categories', section: 'categories', title: 'Категории', icon: Folder, groupId: 'finance' },
  {
    route: 'transactions',
    section: 'transactions',
    title: 'Транзакции',
    icon: Receipt,
    groupId: 'finance',
  },
  {
    route: 'transaction-templates',
    section: 'transaction-templates',
    title: 'Шаблоны операций',
    icon: FileText,
    groupId: 'finance',
  },
  { route: 'budgets', section: 'budgets', title: 'Бюджеты', icon: Calculator, groupId: 'finance' },
  { route: 'funds', section: 'funds', title: 'Фонды', icon: Vault, groupId: 'finance' },
  { route: 'tax', section: 'tax', title: 'Налоги', icon: Calculator, groupId: 'finance' },
  { route: 'accounting', section: 'accounting', title: 'Бухгалтерия', icon: Calculator, groupId: 'finance' },

  {
    route: 'recurring',
    section: 'recurring',
    title: 'Повторяющиеся операции',
    icon: ClockArrowRotateLeft,
    groupId: 'planning',
  },
  {
    route: 'payment-calendar',
    section: 'payment-calendar',
    title: 'Платёжный календарь',
    icon: Calendar,
    groupId: 'planning',
  },

  {
    route: 'payment-requests',
    section: 'payment-requests',
    title: 'Заявки на оплату',
    icon: ListCheck,
    groupId: 'approvals',
  },
  {
    route: 'approval-routes',
    section: 'approval-routes',
    title: 'Маршруты согласования',
    icon: Route,
    groupId: 'approvals',
  },

  { route: 'documents', section: 'documents', title: 'Документы', icon: FileCheck, groupId: 'documents' },
  {
    route: 'contracts',
    section: 'contracts',
    title: 'Договоры',
    icon: FileCheck,
    groupId: 'documents',
  },
  { route: 'invoices', section: 'invoices', title: 'Счета', icon: FileText, groupId: 'documents' },

  { route: 'products', section: 'products', title: 'Товары', icon: Box, groupId: 'warehouse' },
  { route: 'warehouses', section: 'warehouses', title: 'Склады', icon: Cube, groupId: 'warehouse' },
  {
    route: 'stock',
    section: 'stock',
    title: 'Складские остатки',
    icon: Layers,
    groupId: 'warehouse',
  },
  {
    route: 'stock-receipts',
    section: 'stock-receipts',
    title: 'Приёмки товаров',
    icon: Receipt,
    groupId: 'warehouse',
  },
  {
    route: 'purchase-requests',
    section: 'purchase-requests',
    title: 'Заявки на закупку',
    icon: ListCheck,
    groupId: 'warehouse',
  },
  {
    route: 'procurement',
    section: 'procurement',
    title: 'Закупки',
    icon: ShoppingCart,
    groupId: 'warehouse',
  },
  {
    route: 'fixed-assets',
    section: 'fixed-assets',
    title: 'Основные средства',
    icon: Cube,
    groupId: 'warehouse',
  },

  {
    route: 'employees',
    section: 'employees',
    title: 'Сотрудники',
    icon: Person,
    groupId: 'staff',
  },
  {
    route: 'employee-calendar',
    section: 'employee-calendar',
    title: 'Календарь кадров',
    icon: Calendar,
    groupId: 'staff',
  },
  {
    route: 'staffing',
    section: 'staffing',
    title: 'Штатное расписание',
    icon: Briefcase,
    groupId: 'staff',
  },
  {
    route: 'absences',
    section: 'absences',
    title: 'Отсутствия',
    icon: Calendar,
    groupId: 'staff',
  },
  { route: 'payroll', section: 'payroll', title: 'Зарплата', icon: Briefcase, groupId: 'staff' },

  {
    route: 'legal-entities',
    section: 'legal-entities',
    title: 'Юрлица',
    icon: House,
    groupId: 'company',
  },

  {
    route: 'departments',
    section: 'departments',
    title: 'Подразделения',
    icon: House,
    groupId: 'company',
  },

  {
    route: 'owner-dashboard',
    section: 'owner-dashboard',
    title: 'Сколько вывести',
    icon: Vault,
    groupId: 'analytics',
  },
  { route: 'reports', section: 'reports', title: 'Отчёты', icon: ChartLine, groupId: 'analytics' },
  {
    route: 'imports',
    section: 'imports',
    title: 'Импорт',
    icon: ArrowDownFromLine,
    groupId: 'analytics',
  },
  {
    route: 'export',
    section: 'export',
    title: 'Экспорт',
    icon: FileArrowDown,
    groupId: 'analytics',
  },
];

/** localStorage key of the manually collapsed group ids. */
export const COLLAPSED_NAV_GROUPS_STORAGE_KEY = 'finik.nav.collapsedGroups';

/** True when the item must be highlighted for the given route. */
export function isNavItemCurrent(item: NavDefinition, route: RouteName): boolean {
  if (item.route === route) return true;
  if (item.route === 'counterparties') return route === 'counterparty';
  if (item.route === 'documents') return route === 'document';
  if (item.route === 'tasks') return route === 'task';
  if (item.route === 'contracts') return route === 'contract';
  if (item.route === 'invoices') return route === 'invoice';
  if (item.route === 'deals') return route === 'deal';
  if (item.route === 'crm-automation') {
    return route === 'crm-automation' || route === 'crm-automation-new' || route === 'crm-automation-rule';
  }
  if (item.route === 'projects') return route === 'project';
  if (item.route === 'fixed-assets') return route === 'fixed-asset';
  if (item.route === 'purchase-requests') {
    return (
      route === 'purchase-request'
      || route === 'purchase-request-new'
      || route === 'purchase-request-edit'
    );
  }
  if (item.route === 'procurement') return route === 'procurement-batch';
  if (item.route === 'stock-receipts') {
    return route === 'stock-receipts' || route === 'stock-receipt-new' || route === 'stock-receipt';
  }
  if (item.route === 'payroll') {
    return route === 'payroll' || route === 'sick-leave-new' || route === 'sick-leave-edit' || route === 'payroll-employee-history';
  }
  if (item.route === 'employees') return route === 'employee';
  if (item.route === 'reports') return route === 'receivables' || route === 'payables';
  return false;
}

/** Group of the currently open route (`undefined` for top-level routes). */
export function navGroupForRoute(route: RouteName): string | undefined {
  return NAV_ITEMS.find((item) => isNavItemCurrent(item, route))?.groupId;
}

const SECTION_MODULE: Partial<Record<SectionKey, ModuleKey>> = {
  wallets: 'wallet',
  categories: 'category',
  departments: 'department',
  transactions: 'transaction',
  'transaction-templates': 'transaction-template',
  budgets: 'budget',
  funds: 'fund',
  projects: 'project',
  recurring: 'recurring',
  notifications: 'notification',
  'notification-rules': 'notification',
  'payment-calendar': 'payment-schedule',
  reports: 'report',
  'owner-dashboard': 'owner-dashboard',
  imports: 'import',
  export: 'export',
  audit: 'audit',
  rbac: 'rbac',
  users: 'user',
  counterparties: 'counterparty',
  documents: 'document',
  tax: 'tax',
  tasks: 'task',
  contracts: 'contract',
  invoices: 'invoice',
  deals: 'deal',
  'crm-automation': 'crm-automation',
  contacts: 'contact',
  accounting: 'accounting',
  'fixed-assets': 'fixed-asset',
  employees: 'employee',
  'employee-calendar': 'employee',
  staffing: 'employee',
  payroll: 'payroll',
  absences: 'absence',
  products: 'inventory',
  warehouses: 'inventory',
  stock: 'inventory',
  'purchase-requests': 'inventory',
  procurement: 'inventory',
  'payment-requests': 'payment-request',
  'approval-routes': 'approval',
  imbox: 'imbox',
};

/** Sections the current user may open; `dashboard` needs no grant. */
export function visibleNavItems(
  grants: Record<SectionKey, boolean | undefined>,
  modules: ModuleMap = {},
): NavDefinition[] {
  return NAV_ITEMS.filter((item) => {
    if (item.section !== 'dashboard' && grants[item.section] !== true) return false;
    const moduleKey = SECTION_MODULE[item.section];
    return moduleKey === undefined || isModuleEnabled(modules, moduleKey);
  });
}

/** Groups that keep at least one item visible for the current user. */
export function visibleNavGroups(items: NavDefinition[]): NavGroupDefinition[] {
  const used = new Set(items.map((item) => item.groupId).filter((id): id is string => Boolean(id)));
  return NAV_GROUPS.filter((group) => used.has(group.id));
}

/** Reads the collapsed group ids; empty map when storage is unavailable. */
export function readCollapsedNavGroups(): Record<string, boolean> {
  if (typeof window === 'undefined') return {};
  try {
    const raw = window.localStorage.getItem(COLLAPSED_NAV_GROUPS_STORAGE_KEY);
    if (!raw) return {};
    const parsed: unknown = JSON.parse(raw);
    if (typeof parsed !== 'object' || parsed === null || Array.isArray(parsed)) return {};
    const result: Record<string, boolean> = {};
    for (const [id, collapsed] of Object.entries(parsed)) {
      if (typeof collapsed === 'boolean') result[id] = collapsed;
    }
    return result;
  } catch {
    return {};
  }
}

/** Persists the collapsed group ids (best effort — private mode may forbid it). */
export function writeCollapsedNavGroups(value: Record<string, boolean>): void {
  if (typeof window === 'undefined') return;
  try {
    window.localStorage.setItem(COLLAPSED_NAV_GROUPS_STORAGE_KEY, JSON.stringify(value));
  } catch {
    // storage unavailable (private mode) — the choice just won't survive reload
  }
}
