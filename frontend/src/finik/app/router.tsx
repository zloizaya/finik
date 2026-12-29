'use client';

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

import { useCallback, useEffect, useState } from 'react';

/**
 * Tiny hash-based router. The sandbox serves a single Next.js route (`/`),
 * so SPA navigation happens through `location.hash` (e.g. `#/wallets`).
 */

export type RouteName =
  | 'dashboard'
  | 'wallets'
  | 'wallet'
  | 'categories'
  | 'departments'
  | 'transactions'
  | 'transaction'
  | 'transaction-templates'
  | 'budgets'
  | 'funds'
  | 'projects'
  | 'project'
  | 'recurring'
  | 'notifications'
  | 'notification-rules'
  | 'payment-calendar'
  | 'reports'
  | 'owner-dashboard'
  | 'receivables'
  | 'payables'
  | 'imports'
  | 'export'
  | 'settings'
  | 'audit'
  | 'rbac'
  | 'users'
  | 'counterparties'
  | 'counterparty'
  | 'documents'
  | 'document'
  | 'tax'
  | 'tasks'
  | 'task'
  | 'contracts'
  | 'contract'
  | 'invoices'
  | 'invoice'
  | 'deals'
  | 'deal'
  | 'contacts'
  | 'contact'
  | 'crm-automation'
  | 'crm-automation-new'
  | 'crm-automation-rule'
  | 'salebot-clients'
  | 'bizon365-webinars'
  | 'imbox'
  | 'accounting'
  | 'fixed-assets'
  | 'fixed-asset'
  | 'employees'
  | 'employee-calendar'
  | 'staffing'
  | 'employee'
  | 'absences'
  | 'payroll'
  | 'payroll-employee-history'
  | 'payroll-employee-debt'
  | 'sick-leave-new'
  | 'sick-leave-edit'
  | 'products'
  | 'product'
  | 'warehouses'
  | 'stock'
  | 'stock-receipts'
  | 'stock-receipt-new'
  | 'stock-receipt'
  | 'purchase-requests'
  | 'purchase-request'
  | 'purchase-request-new'
  | 'purchase-request-edit'
  | 'procurement'
  | 'procurement-batch'
  | 'payment-requests'
  | 'approval-routes'
  | 'legal-entities'
  | 'profile'
  | 'forbidden'
  | 'not-found'
  | 'login';

const PATH_TO_ROUTE: Record<string, RouteName> = {
  '': 'dashboard',
  dashboard: 'dashboard',
  wallets: 'wallets',
  categories: 'categories',
  departments: 'departments',
  transactions: 'transactions',
  'transaction-templates': 'transaction-templates',
  budgets: 'budgets',
  funds: 'funds',
  projects: 'projects',
  recurring: 'recurring',
  notifications: 'notifications',
  'notification-rules': 'notification-rules',
  'payment-calendar': 'payment-calendar',
  reports: 'reports',
  'owner-dashboard': 'owner-dashboard',
  'reports/receivables': 'receivables',
  'reports/payables': 'payables',
  receivables: 'receivables',
  payables: 'payables',
  imports: 'imports',
  export: 'export',
  settings: 'settings',
  audit: 'audit',
  // legacy path from the time Аудит was a settings tab — keep it working
  'settings/audit': 'audit',
  rbac: 'rbac',
  users: 'users',
  counterparties: 'counterparties',
  documents: 'documents',
  tax: 'tax',
  'tax/profiles': 'tax',
  tasks: 'tasks',
  contracts: 'contracts',
  invoices: 'invoices',
  deals: 'deals',
  contacts: 'contacts',
  'crm/automation': 'crm-automation',
  'crm-automation': 'crm-automation',
  'salebot/clients': 'salebot-clients',
  'salebot-clients': 'salebot-clients',
  'bizon365/webinars': 'bizon365-webinars',
  'bizon365-webinars': 'bizon365-webinars',
  imbox: 'imbox',
  accounting: 'accounting',
  'fixed-assets': 'fixed-assets',
  employees: 'employees',
  'employees/calendar': 'employee-calendar',
  staffing: 'staffing',
  absences: 'absences',
  payroll: 'payroll',
  products: 'products',
  warehouses: 'warehouses',
  stock: 'stock',
  'stock/receipts': 'stock-receipts',
  'stock/receipts/new': 'stock-receipt-new',
  // legacy links produced by navigate('stock-receipts') before ROUTE_PATH mapping
  'stock-receipts': 'stock-receipts',
  'stock-receipts/new': 'stock-receipt-new',
  'purchase-requests': 'purchase-requests',
  'purchase-requests/new': 'purchase-request-new',
  procurement: 'procurement',
  'payment-requests': 'payment-requests',
  'approval-routes': 'approval-routes',
  'legal-entities': 'legal-entities',
  profile: 'profile',
  forbidden: 'forbidden',
  'not-found': 'not-found',
  login: 'login',
};

/** Parses the numeric id of a task (`#/tasks/123`). */
function taskIdFromPath(path: string): number | null {
  const match = /^tasks\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a wallet detail page (`#/wallets/123`). */
function walletIdFromPath(path: string): number | null {
  const match = /^wallets\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a document detail page (`#/documents/123`). */
/** Parses the numeric id of a transaction detail page (`#/transactions/123`). */
function transactionIdFromPath(path: string): number | null {
  const match = /^transactions\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

function documentIdFromPath(path: string): number | null {
  const match = /^documents\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

function contactIdFromPath(path: string): number | null {
  const match = /^contacts\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a detail page (`#/counterparties/123`). */
function counterpartyIdFromPath(path: string): number | null {
  const match = /^counterparties\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a contract detail page (`#/contracts/123`). */
function contractIdFromPath(path: string): number | null {
  const match = /^contracts\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of an invoice detail page (`#/invoices/123`). */
function invoiceIdFromPath(path: string): number | null {
  const match = /^invoices\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a deal detail page (`#/deals/123`). */
export function dealIdFromPath(path: string): number | null {
  const match = /^deals\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Path part of the hash without the query string and trailing slashes. */
export function hashPath(hash: string): string {
  const withoutHash = hash.replace(/^#\/?/, '');
  const [path] = withoutHash.split('?');
  return (path ?? '').replace(/\/+$/, '');
}

/** Query parameters of the hash (`#/deals?view=table&pipeline=2`). */
export function hashSearchParams(hash: string): URLSearchParams {
  const withoutHash = hash.replace(/^#\/?/, '');
  const queryIndex = withoutHash.indexOf('?');
  return new URLSearchParams(queryIndex === -1 ? '' : withoutHash.slice(queryIndex + 1));
}

/** Parses the numeric id of a project detail page (`#/projects/123`). */
function projectIdFromPath(path: string): number | null {
  const match = /^projects\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a fixed asset detail page (`#/fixed-assets/123`). */
function fixedAssetIdFromPath(path: string): number | null {
  const match = /^fixed-assets\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a product detail page (`#/products/123`). */
export function productIdFromPath(path: string): number | null {
  const match = /^products\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric employee id of a payroll history page (`#/payroll/employees/123`). */
export function payrollEmployeeHistoryIdFromPath(path: string): number | null {
  const match = /^payroll\/employees\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses numeric employee id of payroll debt detail page (`#/payroll/debts/123`). */
export function payrollEmployeeDebtIdFromPath(path: string): number | null {
  const match = /^payroll\/debts\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of an employee card (`#/employees/123`). */
export function employeeIdFromPath(path: string): number | null {
  const match = /^employees\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a purchase request (`#/purchase-requests/123`). */
export function purchaseRequestIdFromPath(path: string): number | null {
  const match = /^purchase-requests\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a purchase request edit page (`#/purchase-requests/123/edit`). */
export function purchaseRequestEditIdFromPath(path: string): number | null {
  const match = /^purchase-requests\/(\d+)\/edit$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of a sick leave edit page (`#/payroll/sick-leaves/123/edit`). */
export function sickLeaveEditIdFromPath(path: string): number | null {
  const match = /^payroll\/sick-leaves\/(\d+)\/edit$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** True when the hash points to the new sick leave page (`#/payroll/sick-leaves/new`). */
export function isSickLeaveNewPath(path: string): boolean {
  return path === 'payroll/sick-leaves/new';
}

/** Parses the numeric id of a purchase batch (`#/procurement/batches/123`). */
export function procurementBatchIdFromPath(path: string): number | null {
  const match = /^procurement\/batches\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** Parses the numeric id of an automation rule (`#/crm/automation/rules/123`). */
export function automationRuleIdFromPath(path: string): number | null {
  const match = /^crm\/automation\/rules\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

export function isAutomationRuleNewPath(path: string): boolean {
  return path === 'crm/automation/rules/new';
}

/** Parses stock receipt id (`#/stock/receipts/123`). */
export function stockReceiptIdFromPath(path: string): number | null {
  const match = /^(?:stock\/receipts|stock-receipts)\/(\d+)$/.exec(path);
  if (!match) return null;
  const id = Number(match[1]);
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** True for the new stock receipt route (`#/stock/receipts/new`). */
export function isStockReceiptNewPath(path: string): boolean {
  return path === 'stock/receipts/new' || path === 'stock-receipts/new';
}

/** Current stock receipt id. */
export function currentStockReceiptId(): number | null {
  if (typeof window === 'undefined') return null;
  return stockReceiptIdFromPath(hashPath(window.location.hash));
}

/** Navigates to a stock receipt card. */
export function navigateToStockReceipt(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/stock/receipts/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

function parseHash(hash: string): RouteName {
  const raw = hashPath(hash);
  if (stockReceiptIdFromPath(raw) !== null) return 'stock-receipt';
  if (automationRuleIdFromPath(raw) !== null) return 'crm-automation-rule';
  if (isAutomationRuleNewPath(raw)) return 'crm-automation-new';
  if (taskIdFromPath(raw) !== null) return 'task';
  if (walletIdFromPath(raw) !== null) return 'wallet';
  if (transactionIdFromPath(raw) !== null) return 'transaction';
  if (documentIdFromPath(raw) !== null) return 'document';
  if (counterpartyIdFromPath(raw) !== null) return 'counterparty';
  if (contactIdFromPath(raw) !== null) return 'contact';
  if (contractIdFromPath(raw) !== null) return 'contract';
  if (invoiceIdFromPath(raw) !== null) return 'invoice';
  if (dealIdFromPath(raw) !== null) return 'deal';
  if (projectIdFromPath(raw) !== null) return 'project';
  if (fixedAssetIdFromPath(raw) !== null) return 'fixed-asset';
  if (purchaseRequestEditIdFromPath(raw) !== null) return 'purchase-request-edit';
  if (purchaseRequestIdFromPath(raw) !== null) return 'purchase-request';
  if (procurementBatchIdFromPath(raw) !== null) return 'procurement-batch';
  if (sickLeaveEditIdFromPath(raw) !== null) return 'sick-leave-edit';
  if (isSickLeaveNewPath(raw)) return 'sick-leave-new';
  if (payrollEmployeeDebtIdFromPath(raw) !== null) return 'payroll-employee-debt';
  if (payrollEmployeeHistoryIdFromPath(raw) !== null) return 'payroll-employee-history';
  if (productIdFromPath(raw) !== null) return 'product';
  if (employeeIdFromPath(raw) !== null) return 'employee';
  return PATH_TO_ROUTE[raw] ?? 'not-found';
}

export function useHashRoute(): RouteName {
  const [route, setRoute] = useState<RouteName>(() =>
    typeof window === 'undefined' ? 'dashboard' : parseHash(window.location.hash),
  );

  useEffect(() => {
    const onHashChange = () => setRoute(parseHash(window.location.hash));
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  return route;
}

const ROUTE_PATH: Partial<Record<RouteName, string>> = {
  'crm-automation': 'crm/automation',
  'crm-automation-new': 'crm/automation/rules/new',
  'employee-calendar': 'employees/calendar',
  'stock-receipts': 'stock/receipts',
  'stock-receipt-new': 'stock/receipts/new',
};

function routePath(route: RouteName): string {
  return ROUTE_PATH[route] ?? route;
}

export function navigate(route: RouteName): void {
  if (typeof window === 'undefined') return;
  const nextHash = route === 'dashboard' ? '#/' : `#/${routePath(route)}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Replaces current history entry without adding a new one. */
export function replaceRoute(route: RouteName): void {
  if (typeof window === 'undefined') return;
  const nextHash = route === 'dashboard' ? '#/' : `#/${routePath(route)}`;
  window.history.replaceState(null, '', nextHash);
  window.dispatchEvent(new HashChangeEvent('hashchange'));
}

/** Navigates to the CRM automation list (`#/crm/automation`). */
export function navigateToCrmAutomation(): void {
  if (typeof window === 'undefined') return;
  const nextHash = '#/crm/automation';
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the new automation rule builder, optionally with a template code. */
export function navigateToNewAutomationRule(templateCode?: string): void {
  if (typeof window === 'undefined') return;
  const query = templateCode ? `?template=${encodeURIComponent(templateCode)}` : '';
  const nextHash = `#/crm/automation/rules/new${query}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the automation rule builder (`#/crm/automation/rules/{id}`). */
export function navigateToAutomationRule(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/crm/automation/rules/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Reads the id of the currently open automation rule. */
export function currentAutomationRuleId(): number | null {
  if (typeof window === 'undefined') return null;
  return automationRuleIdFromPath(hashPath(window.location.hash));
}

/** True when the current hash is the new automation rule route. */
export function currentAutomationRuleIsNew(): boolean {
  if (typeof window === 'undefined') return false;
  return isAutomationRuleNewPath(hashPath(window.location.hash));
}

/** Builds the tasks list hash with the active workspace (`mine` or workspace id). */
export function tasksHash(options: { workspace?: 'mine' | number | null } = {}): string {
  const workspace = options.workspace;
  if (workspace === null || workspace === undefined || workspace === 'mine') {
    return workspace === 'mine' ? '#/tasks?workspace=mine' : '#/tasks';
  }
  return `#/tasks?workspace=${workspace}`;
}

/** Navigates to the tasks list, preserving the active workspace in the URL. */
export function navigateToTasks(options: { workspace?: 'mine' | number | null } = {}): void {
  if (typeof window === 'undefined') return;
  const nextHash = tasksHash(options);
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a task (`#/tasks/{id}`). */
export function navigateToTask(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/tasks/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a wallet (`#/wallets/{id}`). */
export function navigateToWallet(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/wallets/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a document (`#/documents/{id}`). */
/** Navigates to the detail page of a transaction (`#/transactions/{id}`). */
export function navigateToTransaction(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/transactions/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

export function navigateToDocument(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/documents/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

export function navigateToContact(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/contacts/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a counterparty (`#/counterparties/{id}`). */
export function navigateToCounterparty(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/counterparties/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a contract (`#/contracts/{id}`). */
export function navigateToContract(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/contracts/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of an invoice (`#/invoices/{id}`). */
export function navigateToInvoice(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/invoices/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Builds the deals list hash with optional view/pipeline/filter query string. */
export function dealsHash(
  options: {
    view?: 'kanban' | 'table';
    pipelineId?: number | null;
    contactId?: number | null;
    fresh?: boolean;
    mine?: boolean;
  } = {},
): string {
  const params = new URLSearchParams();
  if (options.view) params.set('view', options.view);
  if (options.pipelineId) params.set('pipeline', String(options.pipelineId));
  if (options.contactId) params.set('contactId', String(options.contactId));
  if (options.fresh) params.set('fresh', '1');
  if (options.mine) params.set('mine', '1');
  const query = params.toString();
  return query ? `#/deals?${query}` : '#/deals';
}

/** Navigates to the deal list, optionally preserving view, pipeline and filters in the URL. */
export function navigateToDeals(
  options: {
    view?: 'kanban' | 'table';
    pipelineId?: number | null;
    contactId?: number | null;
    fresh?: boolean;
    mine?: boolean;
  } = {},
): void {
  if (typeof window === 'undefined') return;
  const nextHash = dealsHash(options);
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a deal (`#/deals/{id}`). */
export function navigateToDeal(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/deals/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Opens the exact Imbox conversation (`#/imbox?conversation={id}`). */
export function navigateToImboxConversation(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/imbox?conversation=${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the accounting page. */
export function navigateToAccounting(): void {
  if (typeof window === 'undefined') return;
  const nextHash = '#/accounting';
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a project (`#/projects/{id}`). */
export function navigateToProject(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/projects/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the detail page of a fixed asset (`#/fixed-assets/{id}`). */
export function navigateToFixedAsset(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/fixed-assets/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the product detail page (`#/products/{id}`). */
export function navigateToProduct(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/products/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the employee card (`#/employees/{id}`). */
export function navigateToEmployee(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/employees/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to employee payroll history (`#/payroll/employees/{id}`). */
export function navigateToPayrollEmployeeHistory(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/payroll/employees/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to employee payroll debt detail (`#/payroll/debts/{id}`). */
export function navigateToPayrollEmployeeDebt(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/payroll/debts/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to a purchase request detail page (`#/purchase-requests/{id}`). */
export function navigateToPurchaseRequest(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/purchase-requests/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the create purchase request page (`#/purchase-requests/new`). */
export function navigateToNewPurchaseRequest(): void {
  if (typeof window === 'undefined') return;
  const nextHash = '#/purchase-requests/new';
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the purchase request edit page (`#/purchase-requests/{id}/edit`). */
export function navigateToEditPurchaseRequest(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/purchase-requests/${id}/edit`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the sick leaves list (`#/payroll?tab=sick-leaves`). */
export function navigateToSickLeaves(): void {
  if (typeof window === 'undefined') return;
  const nextHash = '#/payroll?tab=sick-leaves';
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the new sick leave page (`#/payroll/sick-leaves/new`). */
export function navigateToNewSickLeave(employeeId?: number | null): void {
  if (typeof window === 'undefined') return;
  const query =
    employeeId !== undefined && employeeId !== null && Number.isInteger(employeeId) && employeeId > 0
      ? `?employeeId=${employeeId}`
      : '';
  const nextHash = `#/payroll/sick-leaves/new${query}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the sick leave edit page (`#/payroll/sick-leaves/{id}/edit`). */
export function navigateToEditSickLeave(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/payroll/sick-leaves/${id}/edit`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Reads the id of the sick leave edit page from the hash. */
export function currentSickLeaveEditId(): number | null {
  if (typeof window === 'undefined') return null;
  return sickLeaveEditIdFromPath(hashPath(window.location.hash));
}

/** Navigates to a purchase batch detail page (`#/procurement/batches/{id}`). */
export function navigateToProcurementBatch(id: number): void {
  if (typeof window === 'undefined') return;
  const nextHash = `#/procurement/batches/${id}`;
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/** Navigates to the receivables (`#/reports/receivables`) or payables report. */
export function navigateToArAp(kind: 'receivable' | 'payable'): void {
  if (typeof window === 'undefined') return;
  const nextHash = kind === 'receivable' ? '#/reports/receivables' : '#/reports/payables';
  if (window.location.hash === nextHash) return;
  window.location.hash = nextHash;
}

/**
 * Reads the id of the currently open counterparty detail page
 * (`#/counterparties/{id}`) from the address bar.
 */
export function currentTaskId(): number | null {
  if (typeof window === 'undefined') return null;
  return taskIdFromPath(hashPath(window.location.hash));
}

export function currentWalletId(): number | null {
  if (typeof window === 'undefined') return null;
  return walletIdFromPath(hashPath(window.location.hash));
}

export function currentTransactionId(): number | null {
  if (typeof window === 'undefined') return null;
  return transactionIdFromPath(hashPath(window.location.hash));
}

export function currentContactId(): number | null {
  if (typeof window === 'undefined') return null;
  return contactIdFromPath(hashPath(window.location.hash));
}

export function currentDocumentId(): number | null {
  if (typeof window === 'undefined') return null;
  return documentIdFromPath(hashPath(window.location.hash));
}

export function currentCounterpartyId(): number | null {
  if (typeof window === 'undefined') return null;
  return counterpartyIdFromPath(hashPath(window.location.hash));
}

/**
 * Reads the id of the currently open contract detail page
 * (`#/contracts/{id}`) from the address bar.
 */
export function currentContractId(): number | null {
  if (typeof window === 'undefined') return null;
  return contractIdFromPath(hashPath(window.location.hash));
}

/**
 * Reads the id of the currently open invoice detail page
 * (`#/invoices/{id}`) from the address bar.
 */
export function currentInvoiceId(): number | null {
  if (typeof window === 'undefined') return null;
  return invoiceIdFromPath(hashPath(window.location.hash));
}

/** Reads the id of the currently open deal detail page (`#/deals/{id}`). */
export function currentDealId(): number | null {
  if (typeof window === 'undefined') return null;
  return dealIdFromPath(hashPath(window.location.hash));
}

/**
 * Reads the id of the currently open project detail page
 * (`#/projects/{id}`) from the address bar.
 */
export function currentProjectId(): number | null {
  if (typeof window === 'undefined') return null;
  return projectIdFromPath(hashPath(window.location.hash));
}

/** Reads the id of the currently open fixed asset detail page (`#/fixed-assets/{id}`). */
export function currentFixedAssetId(): number | null {
  if (typeof window === 'undefined') return null;
  return fixedAssetIdFromPath(hashPath(window.location.hash));
}

/** Reads the id of the currently open product detail page (`#/products/{id}`). */
export function currentProductId(): number | null {
  if (typeof window === 'undefined') return null;
  return productIdFromPath(hashPath(window.location.hash));
}

/** Reads the employee id of the current payroll history page (`#/payroll/employees/{id}`). */
export function currentPayrollEmployeeHistoryId(): number | null {
  if (typeof window === 'undefined') return null;
  return payrollEmployeeHistoryIdFromPath(hashPath(window.location.hash));
}

/** Reads employee id of current payroll debt detail page (`#/payroll/debts/{id}`). */
export function currentPayrollEmployeeDebtId(): number | null {
  if (typeof window === 'undefined') return null;
  return payrollEmployeeDebtIdFromPath(hashPath(window.location.hash));
}

/** Reads the id of the currently open employee card (`#/employees/{id}`). */
export function currentEmployeeId(): number | null {
  if (typeof window === 'undefined') return null;
  return employeeIdFromPath(hashPath(window.location.hash));
}

/** Reads the id of the currently open purchase request (`#/purchase-requests/{id}`). */
export function currentPurchaseRequestId(): number | null {
  if (typeof window === 'undefined') return null;
  return purchaseRequestIdFromPath(hashPath(window.location.hash));
}

/** Reads the id of the currently open purchase request edit page. */
export function currentPurchaseRequestEditId(): number | null {
  if (typeof window === 'undefined') return null;
  return purchaseRequestEditIdFromPath(hashPath(window.location.hash));
}

/** Reads the id of the currently open purchase batch (`#/procurement/batches/{id}`). */
export function currentProcurementBatchId(): number | null {
  if (typeof window === 'undefined') return null;
  return procurementBatchIdFromPath(hashPath(window.location.hash));
}

export function useNavigateTo(): (route: RouteName) => void {
  return useCallback((route: RouteName) => navigate(route), []);
}
