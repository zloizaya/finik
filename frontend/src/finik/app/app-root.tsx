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
import { SectionLoader } from '../shared/ui';
import { useAuthStore, type SectionKey } from '../features/auth/model/auth-store';
import { isModuleEnabled, type ModuleKey } from '../entities/module';
import { authApi } from '../features/auth/api/auth-api';
import { visibleNavItems } from './nav-config';
import { navigate, replaceRoute, useHashRoute, type RouteName } from './router';
import { AppShell } from './app-shell';
import { LoginPage } from '../pages/login/login-page';
import { DashboardPage } from '../pages/dashboard/dashboard-page';
import { WalletsPage } from '../pages/wallets/wallets-page';
import { WalletDetailPage } from '../pages/wallets/wallet-detail-page';
import { CategoriesPage } from '../pages/categories/categories-page';
import { ArticlesPage } from '../pages/articles/articles-page';
import { DepartmentsPage } from '../pages/departments/departments-page';
import { TransactionsPage } from '../pages/transactions/transactions-page';
import { TransactionDetailPage } from '../pages/transactions/transaction-detail-page';

import { BudgetsPage } from '../pages/budgets/budgets-page';
import { FundsPage } from '../pages/funds/funds-page';
import { RecurringPage } from '../pages/recurring/recurring-page';
import { NotificationsPage } from '../pages/notifications/notifications-page';
import { NotificationRulesPage } from '../pages/notifications/notification-rules-page';



import { ExportPage } from '../pages/export/export-page';
import { ImportsPage } from '../pages/imports/imports-page';
import { SettingsPage } from '../pages/settings/settings-page';
import { AuditPage } from '../pages/audit/audit-page';
import { RbacPage } from '../pages/rbac/rbac-page';
import { UsersPage } from '../pages/users/users-page';
import { ProfilePage } from '../pages/profile/profile-page';
import { CounterpartiesPage } from '../pages/counterparties/counterparties-page';
import { DocumentsPage } from '../pages/documents/documents-page';
import { TaxPage } from '../pages/tax/tax-page';
import { TasksPage } from '../pages/tasks/tasks-page';
import { TaskDetailPage } from '../pages/tasks/task-detail-page';
import { DocumentDetailPage } from '../pages/documents/document-detail-page';
import { ContactsPage } from '../pages/contacts/contacts-page';
import { ContactDetailPage } from '../pages/contacts/contact-detail-page';
import { CounterpartyDetailPage } from '../pages/counterparties/counterparty-detail-page';
import { ContractsPage } from '../pages/contracts/contracts-page';
import { ContractDetailPage } from '../pages/contracts/contract-detail-page';
import { InvoicesPage } from '../pages/invoices/invoices-page';
import { InvoiceDetailPage } from '../pages/invoices/invoice-detail-page';
import { DealsPage } from '../pages/deals/deals-page';
import { DealDetailPage } from '../pages/deals/deal-detail-page';
import { AccountingPage } from '../pages/accounting/accounting-page';
import { ProjectsPage } from '../pages/projects/projects-page';
import { ProjectDetailPage } from '../pages/projects/project-detail-page';
import { FixedAssetDetailPage } from '../pages/fixed-assets/fixed-asset-detail-page';
import { FixedAssetsPage } from '../pages/fixed-assets/fixed-assets-page';
import { ProductsPage } from '../pages/inventory/products-page';
import { ProductDetailPage } from '../pages/inventory/product-detail-page';
import { WarehousesPage } from '../pages/inventory/warehouses-page';
import { StockPage } from '../pages/inventory/stock-page';
import { PurchaseRequestsPage } from '../pages/purchase-requests/purchase-requests-page';
import { PurchaseRequestDetailPage } from '../pages/purchase-requests/purchase-request-detail-page';
import {
  PurchaseRequestCreatePage,
  PurchaseRequestEditPage,
} from '../pages/purchase-requests/purchase-request-form-page';
import { ProcurementPage } from '../pages/procurement/procurement-page';
import { PurchaseBatchDetailPage } from '../pages/procurement/purchase-batch-detail-page';
import { EmployeesPage } from '../pages/payroll/employees-page';
import { EmployeeDetailPage } from '../pages/payroll/employee-detail-page';
import { EmployeeCalendarPage } from '../pages/employee-calendar/employee-calendar-page';
import { PayrollPage } from '../pages/payroll/payroll-page';
import {
  SickLeaveCreatePage,
  SickLeaveEditPage,
} from '../pages/payroll/sick-leave-form-page';
import { StaffingPage } from '../pages/payroll/staffing-page';
import { AbsencesPage } from '../pages/absences/absences-page';
import { PaymentRequestsPage } from '../pages/payment-requests/payment-requests-page';
import { ApprovalRoutesPage } from '../pages/approval-routes/approval-routes-page';
import { LegalEntitiesPage } from '../pages/legal-entities/legal-entities-page';
import { ForbiddenPage } from '../pages/errors/forbidden-page';
import { NotFoundPage } from '../pages/errors/not-found-page';
import { PdfTemplateDialog } from '../features/pdf/ui/pdf-template-dialog';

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

const ROUTE_MODULE: Partial<Record<RouteName, ModuleKey>> = {
  wallets: 'wallet',
  wallet: 'wallet',
  categories: 'category',
  articles: 'article',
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
  absences: 'absence',
  products: 'inventory',
  product: 'inventory',
  warehouses: 'inventory',
  stock: 'inventory',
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
  articles: 'articles',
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
  absences: 'absences',
  products: 'products',
  product: 'products',
  warehouses: 'warehouses',
  stock: 'stock',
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
  articles: () => <ArticlesPage />,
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
  absences: () => <AbsencesPage />,
  products: () => <ProductsPage />,
  product: () => <ProductDetailPage />,
  warehouses: () => <WarehousesPage />,
  stock: () => <StockPage />,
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
        const me = await authApi.me();
        if (cancelled) return;
        useAuthStore.getState().setSession(me.userId, me.roles, me.permissions ?? []);
        useAuthStore.getState().setModules(me.modules ?? {});
        await probeAllSections();
      } catch (error) {
        // 401 already triggers global logout; other errors (backend down, 5xx)
        // still finish boot so pages can show their own error states
        if (!(error instanceof ApiError && error.status === 401)) {
          await probeAllSections();
        }
      } finally {
        if (!cancelled) useAuthStore.getState().setChecking(false);
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [sessionActive]);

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
