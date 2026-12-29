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

// Должен выполняться до импорта страниц: Zod v4 не должен зондировать eval.
import '../shared/lib/zod-jitless';

import { ModuleSlot } from './module-slot';
import { useEffect, useState, type ReactNode } from 'react';
import dynamic from 'next/dynamic';
import { Loader } from '@gravity-ui/uikit';
import { UNAUTHORIZED_EVENT, FORBIDDEN_EVENT, ApiError } from '../shared/api/http-client';
import { probeAllSections } from '../shared/lib/rbac';
import { ErrorState, SectionLoader } from '../shared/ui';
import { useAuthStore, type SectionKey } from '../features/auth/model/auth-store';
import { isModuleEnabled, type ModuleKey } from '../entities/module';
import { authApi } from '../features/auth/api/auth-api';
import { restoreSessionWithRetry } from '../features/auth/model/session-restore';
import { visibleNavItems } from './nav-config';
import { navigate, replaceRoute, useHashRoute, type RouteName } from './router';
import { AppShell } from './app-shell';
import { LoginPage } from '../pages/login/login-page';
import { ForbiddenPage } from '../pages/errors/forbidden-page';
import { NotFoundPage } from '../pages/errors/not-found-page';
import { PdfTemplateDialog } from '../features/pdf/ui/pdf-template-dialog';
import styles from './app-root.module.css';

const TransactionTemplatesPage = dynamic(
  () =>
    import('../pages/transaction-templates/transaction-templates-page').then(
      (module) => module.TransactionTemplatesPage,
    ),
  { ssr: false, loading: () => <SectionLoader label="Загрузка шаблонов" /> },
);

const PaymentCalendarPage = dynamic(
  () =>
    import('../pages/payment-calendar/payment-calendar-page').then(
      (module) => module.PaymentCalendarPage,
    ),
  { ssr: false, loading: () => <SectionLoader label="Загрузка календаря" /> },
);

const ReportsPage = dynamic(
  () => import('../pages/reports/reports-page').then((module) => module.ReportsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка отчётов" /> },
);

const OwnerDashboardPage = dynamic(
  () =>
    import('../pages/owner-dashboard/owner-dashboard-page').then(
      (module) => module.OwnerDashboardPage,
    ),
  { ssr: false, loading: () => <SectionLoader label="Загрузка дашборда" /> },
);

const DashboardPage = dynamic(
  () => import('../pages/dashboard/dashboard-page').then((module) => module.DashboardPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const WalletsPage = dynamic(
  () => import('../pages/wallets/wallets-page').then((module) => module.WalletsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const WalletDetailPage = dynamic(
  () => import('../pages/wallets/wallet-detail-page').then((module) => module.WalletDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const CategoriesPage = dynamic(
  () => import('../pages/categories/categories-page').then((module) => module.CategoriesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const DepartmentsPage = dynamic(
  () => import('../pages/departments/departments-page').then((module) => module.DepartmentsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const TransactionsPage = dynamic(
  () => import('../pages/transactions/transactions-page').then((module) => module.TransactionsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const TransactionDetailPage = dynamic(
  () => import('../pages/transactions/transaction-detail-page').then((module) => module.TransactionDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const BudgetsPage = dynamic(
  () => import('../pages/budgets/budgets-page').then((module) => module.BudgetsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const FundsPage = dynamic(
  () => import('../pages/funds/funds-page').then((module) => module.FundsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const RecurringPage = dynamic(
  () => import('../pages/recurring/recurring-page').then((module) => module.RecurringPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const NotificationsPage = dynamic(
  () => import('../pages/notifications/notifications-page').then((module) => module.NotificationsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const NotificationRulesPage = dynamic(
  () => import('../pages/notifications/notification-rules-page').then((module) => module.NotificationRulesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ExportPage = dynamic(
  () => import('../pages/export/export-page').then((module) => module.ExportPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ImportsPage = dynamic(
  () => import('../pages/imports/imports-page').then((module) => module.ImportsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const SettingsPage = dynamic(
  () => import('../pages/settings/settings-page').then((module) => module.SettingsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const AuditPage = dynamic(
  () => import('../pages/audit/audit-page').then((module) => module.AuditPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const RbacPage = dynamic(
  () => import('../pages/rbac/rbac-page').then((module) => module.RbacPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const UsersPage = dynamic(
  () => import('../pages/users/users-page').then((module) => module.UsersPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ProfilePage = dynamic(
  () => import('../pages/profile/profile-page').then((module) => module.ProfilePage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const CounterpartiesPage = dynamic(
  () => import('../pages/counterparties/counterparties-page').then((module) => module.CounterpartiesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const DocumentsPage = dynamic(
  () => import('../pages/documents/documents-page').then((module) => module.DocumentsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const TaxPage = dynamic(
  () => import('../pages/tax/tax-page').then((module) => module.TaxPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const TasksPage = dynamic(
  () => import('../pages/tasks/tasks-page').then((module) => module.TasksPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const TaskDetailPage = dynamic(
  () => import('../pages/tasks/task-detail-page').then((module) => module.TaskDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const DocumentDetailPage = dynamic(
  () => import('../pages/documents/document-detail-page').then((module) => module.DocumentDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ContactsPage = dynamic(
  () => import('../pages/contacts/contacts-page').then((module) => module.ContactsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ContactDetailPage = dynamic(
  () => import('../pages/contacts/contact-detail-page').then((module) => module.ContactDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const CounterpartyDetailPage = dynamic(
  () => import('../pages/counterparties/counterparty-detail-page').then((module) => module.CounterpartyDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ContractsPage = dynamic(
  () => import('../pages/contracts/contracts-page').then((module) => module.ContractsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ContractDetailPage = dynamic(
  () => import('../pages/contracts/contract-detail-page').then((module) => module.ContractDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const InvoicesPage = dynamic(
  () => import('../pages/invoices/invoices-page').then((module) => module.InvoicesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const InvoiceDetailPage = dynamic(
  () => import('../pages/invoices/invoice-detail-page').then((module) => module.InvoiceDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const DealsPage = dynamic(
  () => import('../pages/deals/deals-page').then((module) => module.DealsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const DealDetailPage = dynamic(
  () => import('../pages/deals/deal-detail-page').then((module) => module.DealDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const AccountingPage = dynamic(
  () => import('../pages/accounting/accounting-page').then((module) => module.AccountingPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ProjectsPage = dynamic(
  () => import('../pages/projects/projects-page').then((module) => module.ProjectsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ProjectDetailPage = dynamic(
  () => import('../pages/projects/project-detail-page').then((module) => module.ProjectDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const FixedAssetDetailPage = dynamic(
  () => import('../pages/fixed-assets/fixed-asset-detail-page').then((module) => module.FixedAssetDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const FixedAssetsPage = dynamic(
  () => import('../pages/fixed-assets/fixed-assets-page').then((module) => module.FixedAssetsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ProductsPage = dynamic(
  () => import('../pages/inventory/products-page').then((module) => module.ProductsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ProductDetailPage = dynamic(
  () => import('../pages/inventory/product-detail-page').then((module) => module.ProductDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const WarehousesPage = dynamic(
  () => import('../pages/inventory/warehouses-page').then((module) => module.WarehousesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const StockPage = dynamic(
  () => import('../pages/inventory/stock-page').then((module) => module.StockPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const StockReceiptsPage = dynamic(
  () => import('../pages/inventory/stock-receipts-page').then((module) => module.StockReceiptsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const StockReceiptFormPage = dynamic(
  () => import('../pages/inventory/stock-receipt-form-page').then((module) => module.StockReceiptFormPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PurchaseRequestsPage = dynamic(
  () => import('../pages/purchase-requests/purchase-requests-page').then((module) => module.PurchaseRequestsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PurchaseRequestDetailPage = dynamic(
  () => import('../pages/purchase-requests/purchase-request-detail-page').then((module) => module.PurchaseRequestDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PurchaseRequestCreatePage = dynamic(
  () => import('../pages/purchase-requests/purchase-request-form-page').then((module) => module.PurchaseRequestCreatePage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PurchaseRequestEditPage = dynamic(
  () => import('../pages/purchase-requests/purchase-request-form-page').then((module) => module.PurchaseRequestEditPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ProcurementPage = dynamic(
  () => import('../pages/procurement/procurement-page').then((module) => module.ProcurementPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PurchaseBatchDetailPage = dynamic(
  () => import('../pages/procurement/purchase-batch-detail-page').then((module) => module.PurchaseBatchDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const EmployeesPage = dynamic(
  () => import('../pages/payroll/employees-page').then((module) => module.EmployeesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const EmployeeDetailPage = dynamic(
  () => import('../pages/payroll/employee-detail-page').then((module) => module.EmployeeDetailPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const EmployeeCalendarPage = dynamic(
  () => import('../pages/employee-calendar/employee-calendar-page').then((module) => module.EmployeeCalendarPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PayrollPage = dynamic(
  () => import('../pages/payroll/payroll-page').then((module) => module.PayrollPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PayrollEmployeeHistoryPage = dynamic(
  () => import('../pages/payroll/payroll-employee-history-page').then((module) => module.PayrollEmployeeHistoryPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PayrollEmployeeDebtPage = dynamic(
  () => import('../pages/payroll/payroll-employee-debt-page').then((module) => module.PayrollEmployeeDebtPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const SickLeaveCreatePage = dynamic(
  () => import('../pages/payroll/sick-leave-form-page').then((module) => module.SickLeaveCreatePage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const SickLeaveEditPage = dynamic(
  () => import('../pages/payroll/sick-leave-form-page').then((module) => module.SickLeaveEditPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const StaffingPage = dynamic(
  () => import('../pages/payroll/staffing-page').then((module) => module.StaffingPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const AbsencesPage = dynamic(
  () => import('../pages/absences/absences-page').then((module) => module.AbsencesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const PaymentRequestsPage = dynamic(
  () => import('../pages/payment-requests/payment-requests-page').then((module) => module.PaymentRequestsPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const ApprovalRoutesPage = dynamic(
  () => import('../pages/approval-routes/approval-routes-page').then((module) => module.ApprovalRoutesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);
const LegalEntitiesPage = dynamic(
  () => import('../pages/legal-entities/legal-entities-page').then((module) => module.LegalEntitiesPage),
  { ssr: false, loading: () => <SectionLoader label="Загрузка страницы" /> },
);

const ROUTE_MODULE: Partial<Record<RouteName, ModuleKey>> = {
  wallets: 'wallet',
  wallet: 'wallet',
  categories: 'category',
  departments: 'department',
  transactions: 'transaction',
  transaction: 'transaction',
  'transaction-templates': 'transaction-template',
  budgets: 'budget',
  funds: 'fund',
  projects: 'project',
  project: 'project',
  recurring: 'recurring',
  notifications: 'notification',
  'notification-rules': 'notification',
  'payment-calendar': 'payment-schedule',
  reports: 'report',
  receivables: 'report',
  payables: 'report',
  'owner-dashboard': 'owner-dashboard',
  imports: 'import',
  export: 'export',
  audit: 'audit',
  rbac: 'rbac',
  users: 'user',
  counterparties: 'counterparty',
  counterparty: 'counterparty',
  documents: 'document',
  document: 'document',
  tax: 'tax',
  tasks: 'task',
  task: 'task',
  contracts: 'contract',
  contract: 'contract',
  invoices: 'invoice',
  invoice: 'invoice',
  deals: 'deal',
  deal: 'deal',
  'crm-automation': 'crm-automation',
  'crm-automation-new': 'crm-automation',
  'crm-automation-rule': 'crm-automation',
  'salebot-clients': 'salebot',
  'bizon365-webinars': 'bizon365',
  imbox: 'imbox',
  contacts: 'contact',
  contact: 'contact',
  accounting: 'accounting',
  'fixed-assets': 'fixed-asset',
  'fixed-asset': 'fixed-asset',
  employees: 'employee',
  'employee-calendar': 'employee',
  employee: 'employee',
  staffing: 'employee',
  payroll: 'payroll',
  'sick-leave-new': 'payroll',
  'sick-leave-edit': 'payroll',
  'payroll-employee-history': 'payroll',
  'payroll-employee-debt': 'payroll',
  absences: 'absence',
  products: 'inventory',
  product: 'inventory',
  warehouses: 'inventory',
  stock: 'inventory',
  'stock-receipts': 'inventory',
  'stock-receipt-new': 'inventory',
  'stock-receipt': 'inventory',
  'purchase-requests': 'inventory',
  'purchase-request': 'inventory',
  'purchase-request-new': 'inventory',
  'purchase-request-edit': 'inventory',
  procurement: 'inventory',
  'procurement-batch': 'inventory',
  'payment-requests': 'payment-request',
  'approval-routes': 'approval',
};

const ROUTE_SECTION: Record<
  Exclude<RouteName, 'forbidden' | 'not-found' | 'login' | 'profile'>,
  SectionKey
> = {
  dashboard: 'dashboard',
  wallets: 'wallets',
  wallet: 'wallets',
  categories: 'categories',
  departments: 'departments',
  transactions: 'transactions',
  transaction: 'transactions',
  'transaction-templates': 'transaction-templates',
  budgets: 'budgets',
  funds: 'funds',
  recurring: 'recurring',
  notifications: 'notifications',
  'notification-rules': 'notification-rules',
  'payment-calendar': 'payment-calendar',
  reports: 'reports',
  'owner-dashboard': 'owner-dashboard',
  receivables: 'reports',
  payables: 'reports',
  imports: 'imports',
  export: 'export',
  settings: 'settings',
  audit: 'audit',
  rbac: 'rbac',
  users: 'users',
  tasks: 'tasks',
  task: 'tasks',
  tax: 'tax',
  documents: 'documents',
  document: 'documents',
  counterparties: 'counterparties',
  counterparty: 'counterparties',
  contracts: 'contracts',
  contract: 'contracts',
  invoices: 'invoices',
  invoice: 'invoices',
  deals: 'deals',
  deal: 'deals',
  'crm-automation': 'crm-automation',
  'crm-automation-new': 'crm-automation',
  'crm-automation-rule': 'crm-automation',
  'salebot-clients': 'salebot',
  'bizon365-webinars': 'bizon365',
  imbox: 'imbox',
  contacts: 'contacts',
  contact: 'contacts',
  accounting: 'accounting',
  projects: 'projects',
  project: 'projects',
  'fixed-assets': 'fixed-assets',
  'fixed-asset': 'fixed-assets',
  employees: 'employees',
  'employee-calendar': 'employee-calendar',
  employee: 'employees',
  staffing: 'staffing',
  payroll: 'payroll',
  'sick-leave-new': 'payroll',
  'sick-leave-edit': 'payroll',
  'payroll-employee-history': 'payroll',
  'payroll-employee-debt': 'payroll',
  absences: 'absences',
  products: 'products',
  product: 'products',
  warehouses: 'warehouses',
  stock: 'stock',
  'stock-receipts': 'stock-receipts',
  'stock-receipt-new': 'stock-receipts',
  'stock-receipt': 'stock-receipts',
  'purchase-requests': 'purchase-requests',
  'purchase-request': 'purchase-requests',
  'purchase-request-new': 'purchase-requests',
  'purchase-request-edit': 'purchase-requests',
  procurement: 'procurement',
  'procurement-batch': 'procurement',
  'payment-requests': 'payment-requests',
  'approval-routes': 'approval-routes',
  'legal-entities': 'legal-entities',
};

const ROUTE_PAGE: Record<
  Exclude<RouteName, 'forbidden' | 'not-found' | 'login' | 'profile'>,
  () => ReactNode
> = {
  dashboard: () => <DashboardPage />,
  wallets: () => <WalletsPage />,
  wallet: () => <WalletDetailPage />,
  categories: () => <CategoriesPage />,
  departments: () => <DepartmentsPage />,
  transactions: () => <TransactionsPage />,
  transaction: () => <TransactionDetailPage />,
  'transaction-templates': () => <TransactionTemplatesPage />,
  budgets: () => <BudgetsPage />,
  funds: () => <FundsPage />,
  recurring: () => <RecurringPage />,
  notifications: () => <NotificationsPage />,
  'notification-rules': () => <NotificationRulesPage />,
  'payment-calendar': () => <PaymentCalendarPage />,
  reports: () => <ReportsPage key="reports" />,
  'owner-dashboard': () => <OwnerDashboardPage />,
  receivables: () => <ReportsPage key="receivables" initialTab="receivables" />,
  payables: () => <ReportsPage key="payables" initialTab="payables" />,
  imports: () => <ImportsPage />,
  export: () => <ExportPage />,
  settings: () => <SettingsPage key="settings" />,
  audit: () => <AuditPage />,
  rbac: () => <RbacPage />,
  users: () => <UsersPage />,
  tasks: () => <TasksPage />,
  task: () => <TaskDetailPage />,
  tax: () => <TaxPage />,
  documents: () => <DocumentsPage />,
  document: () => <DocumentDetailPage />,
  counterparties: () => <CounterpartiesPage />,
  counterparty: () => <CounterpartyDetailPage />,
  contracts: () => <ContractsPage />,
  contract: () => <ContractDetailPage />,
  invoices: () => <InvoicesPage />,
  invoice: () => <InvoiceDetailPage />,
  deals: () => <DealsPage />,
  deal: () => <DealDetailPage />,
  'crm-automation': () => <ModuleSlot module="crm-automation" exportName="CrmAutomationPage" />,
  'crm-automation-new': () => (
    <ModuleSlot
      key="crm-automation-new"
      module="crm-automation"
      exportName="CrmAutomationRuleEditorPage"
    />
  ),
  'crm-automation-rule': () => (
    <ModuleSlot
      key="crm-automation-rule"
      module="crm-automation"
      exportName="CrmAutomationRuleEditorPage"
    />
  ),
  'salebot-clients': () => <ModuleSlot module="salebot" exportName="SalebotClientsPage" />,
  'bizon365-webinars': () => <ModuleSlot module="bizon365" exportName="Bizon365WebinarsPage" />,
  imbox: () => <ModuleSlot module="imbox" exportName="ImboxPage" />,
  contacts: () => <ContactsPage />,
  contact: () => <ContactDetailPage />,
  accounting: () => <AccountingPage />,
  projects: () => <ProjectsPage />,
  project: () => <ProjectDetailPage />,
  'fixed-assets': () => <FixedAssetsPage />,
  'fixed-asset': () => <FixedAssetDetailPage />,
  employees: () => <EmployeesPage />,
  'employee-calendar': () => <EmployeeCalendarPage />,
  employee: () => <EmployeeDetailPage />,
  staffing: () => <StaffingPage />,
  payroll: () => <PayrollPage />,
  'sick-leave-new': () => <SickLeaveCreatePage />,
  'sick-leave-edit': () => <SickLeaveEditPage />,
  'payroll-employee-history': () => <PayrollEmployeeHistoryPage />,
  'payroll-employee-debt': () => <PayrollEmployeeDebtPage />,
  absences: () => <AbsencesPage />,
  products: () => <ProductsPage />,
  product: () => <ProductDetailPage />,
  warehouses: () => <WarehousesPage />,
  stock: () => <StockPage />,
  'stock-receipts': () => <StockReceiptsPage />,
  'stock-receipt-new': () => <StockReceiptFormPage key="stock-receipt-new" />,
  'stock-receipt': () => <StockReceiptFormPage key="stock-receipt-edit" />,
  'purchase-requests': () => <PurchaseRequestsPage />,
  'purchase-request': () => <PurchaseRequestDetailPage />,
  'purchase-request-new': () => <PurchaseRequestCreatePage />,
  'purchase-request-edit': () => <PurchaseRequestEditPage />,
  procurement: () => <ProcurementPage />,
  'procurement-batch': () => <PurchaseBatchDetailPage />,
  'payment-requests': () => <PaymentRequestsPage key="payment-requests" />,
  'approval-routes': () => <ApprovalRoutesPage key="approval-routes" />,
  'legal-entities': () => <LegalEntitiesPage key="legal-entities" />,
};

/** Route guard: hides sections without a grant, redirects direct visits to 403. */
function ModuleRoute({
  module,
  section,
  children,
}: {
  module?: ModuleKey;
  section: SectionKey;
  children: ReactNode;
}) {
  const modules = useAuthStore((s) => s.modules);
  const grants = useAuthStore((s) => s.grants);
  const disabled = Boolean(module && !isModuleEnabled(modules, module));
  const fallbackRoute = visibleNavItems(grants, modules)[0]?.route ?? 'dashboard';

  useEffect(() => {
    if (disabled) replaceRoute(fallbackRoute);
  }, [disabled, fallbackRoute]);

  if (disabled) {
    return <SectionLoader label="Модуль отключён. Перенаправление…" />;
  }
  return <RequirePermission section={section}>{children}</RequirePermission>;
}

function RequirePermission({ section, children }: { section: SectionKey; children: ReactNode }) {
  const grant = useAuthStore((s) => s.grants[section]);

  useEffect(() => {
    if (grant === false) navigate('forbidden');
  }, [grant]);

  if (grant === undefined) return <SectionLoader label="Проверка доступа…" />;
  if (grant === false) return null;
  return <>{children}</>;
}

export function FinikApp() {
  // the SPA is fully client-side: skip SSR render to avoid hydration mismatch
  const [mounted, setMounted] = useState(false);
  // eslint-disable-next-line react-hooks/set-state-in-effect -- намеренный skip SSR-рендера для чисто клиентского SPA (без него hydration-mismatch)
  useEffect(() => setMounted(true), []);

  const sessionActive = useAuthStore((s) => s.sessionActive);
  const checking = useAuthStore((s) => s.checking);
  const sessionError = useAuthStore((s) => s.sessionError);
  const [restoreAttempt, setRestoreAttempt] = useState(0);
  const route = useHashRoute();

  // global 401/403 handling
  useEffect(() => {
    const onUnauthorized = () => {
      useAuthStore.getState().clear();
      navigate('login');
    };
    const onForbidden = () => {
      if (useAuthStore.getState().sessionActive) navigate('forbidden');
    };
    window.addEventListener(UNAUTHORIZED_EVENT, onUnauthorized);
    window.addEventListener(FORBIDDEN_EVENT, onForbidden);
    return () => {
      window.removeEventListener(UNAUTHORIZED_EVENT, onUnauthorized);
      window.removeEventListener(FORBIDDEN_EVENT, onForbidden);
    };
  }, []);

  // session restore: the auth cookie is httpOnly, so the only way
  // to validate it is calling /auth/me; the response also resolves the user.
  useEffect(() => {
    if (!sessionActive) return;
    let cancelled = false;
    void (async () => {
      try {
        // Backend после обновления поднимается ~30 c; без повторов /auth/me
        // падал 500, а роли/права оставались пустыми до перезагрузки страницы.
        const me = await restoreSessionWithRetry(() => authApi.me());
        if (cancelled) return;
        useAuthStore.getState().setSession(me.userId, me.roles, me.permissions ?? []);
        useAuthStore.getState().setModules(me.modules ?? {});
        await probeAllSections();
      } catch (error) {
        if (cancelled) return;
        // 401 — глобальный logout; 403 — переход на страницу запрета.
        if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
          return;
        }
        useAuthStore
          .getState()
          .setSessionError(
            error instanceof ApiError
              ? error.message
              : 'Не удалось восстановить сессию. Проверьте подключение и попробуйте снова.',
          );
      } finally {
        if (!cancelled) useAuthStore.getState().setChecking(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [sessionActive, restoreAttempt]);

  // route guards: anonymous -> login; logged-in on login -> dashboard
  useEffect(() => {
    if (!sessionActive && route !== 'login') replaceRoute('login');
    if (sessionActive && !checking && route === 'login') replaceRoute('dashboard');
  }, [sessionActive, checking, route]);

  if (!mounted) {
    return <SectionLoader label="Загрузка приложения…" />;
  }

  if (!sessionActive) {
    return <LoginPage />;
  }

  if (checking) {
    return (
      <div aria-busy="true" aria-live="polite">
        <SectionLoader label="Восстановление сессии…" />
      </div>
    );
  }

  if (sessionError) {
    return (
      <div className={styles.sessionError}>
        <ErrorState
          message={sessionError}
          onRetry={() => {
            useAuthStore.getState().setSessionError(null);
            useAuthStore.getState().setChecking(true);
            setRestoreAttempt((attempt) => attempt + 1);
          }}
        />
      </div>
    );
  }

  let page: ReactNode;
  switch (route) {
    case 'login':
      page = <Loader size="m" />;
      break;
    case 'forbidden':
      page = <ForbiddenPage />;
      break;
    case 'not-found':
      page = <NotFoundPage />;
      break;
    case 'profile':
      page = <ProfilePage />;
      break;
    default: {
      const section = ROUTE_SECTION[route];
      page = (
        <ModuleRoute module={ROUTE_MODULE[route]} section={section}>
          {ROUTE_PAGE[route]()}
        </ModuleRoute>
      );
    }
  }

  return (
    <AppShell route={route}>
      {page}
      <PdfTemplateDialog />
    </AppShell>
  );
}
