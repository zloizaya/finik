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

import type { ReportMethod } from '../../entities/report';
import type { TransactionFilters } from '@/finik/entities/transaction-filters';
import type { RecurringRuleFilters } from '@/finik/entities/recurring';
import type { AuditFilters } from '@/finik/entities/audit';
import type { AbsenceFilters } from '@/finik/entities/absence';
import type { NotificationFilters, NotificationRuleFilters } from '@/finik/entities/notification';
import type { FixedAssetFilters } from '@/finik/entities/fixed-asset';
import type { EmployeeFilters, PayrollFilters } from '@/finik/entities/employee';
import type { SickLeaveFilters } from '@/finik/entities/payroll';
import type { ProductFilters, StockMovementFilters, WarehouseFilters } from '@/finik/entities/inventory';
import type { CrmEventFilters, CrmProviderCode } from '@/finik/entities/crm';
import type { CustomFieldEntityType } from '@/finik/entities/custom-field';
import type {
  AutomationLogFilters,
  AutomationRuleFilters,
} from '@/finik/entities/crm-automation';

/** Параметры постраничной выдачи списочных эндпоинтов (E1). */
export interface PageParams {
  page: number;
  perPage: number;
}

/** Canonical TanStack Query keys (used for caching and invalidation). */
export const qk = {
  authMe: ['auth', 'me'] as const,

  wallets: ['wallets'] as const,
  walletList: (params: PageParams) => ['wallets', params] as const,
  wallet: (id: number) => ['wallet', id] as const,
  walletBalance: (id: number) => ['wallet-balance', id] as const,

  categories: ['categories'] as const,
  categoryList: (params: PageParams & { type?: string | null }) => ['categories', params] as const,
  category: (id: number) => ['category', id] as const,

  transactions: (filters: TransactionFilters & { page?: number; perPage?: number }) =>
    ['transactions', filters] as const,
  transactionsAll: ['transactions'] as const,
  departments: ['departments'] as const,
  departmentList: (filters: object) => ['departments', 'list', filters] as const,
  departmentTree: (legalEntityId: number | null) => ['departments', 'tree', legalEntityId] as const,
  transactionTemplates: (filters: object) => ['transaction-templates', filters] as const,
  transactionTemplatesAll: ['transaction-templates'] as const,
  transactionTemplate: (id: number) => ['transaction-template', id] as const,

  budgets: ['budgets'] as const,
  budgetList: (params: PageParams) => ['budgets', params] as const,
  budget: (id: number) => ['budget', id] as const,
  budgetUsage: (id: number) => ['budget-usage', id] as const,
  budgetPlan: (id: number) => ['budget-plan', id] as const,
  budgetPlanVsFact: (id: number, from: string, to: string) => ['budget-plan-vs-fact', id, from, to] as const,

  funds: ['funds'] as const,
  fundList: (params: PageParams) => ['funds', 'list', params] as const,
  fundBalancesAll: ['fund-balances'] as const,
  fundBalances: (asOf: string | null, baseCurrency: string | null) =>
    ['fund-balances', asOf ?? '', baseCurrency ?? ''] as const,
  fundFreeCashAll: ['fund-free-cash'] as const,
  fundFreeCash: (asOf: string | null, baseCurrency: string | null) =>
    ['fund-free-cash', asOf ?? '', baseCurrency ?? ''] as const,
  fundAllocations: (id: number) => ['fund-allocations', id] as const,

  scheduledPayments: (filters: { walletId?: number | null; direction?: string | null; status?: string | null; from?: string | null; to?: string | null }) =>
    ['scheduled-payments', filters] as const,
  scheduledPayment: (id: number) => ['scheduled-payment', id] as const,
  paymentCalendar: (from: string, to: string, walletId: number | null, currency: string | null = null) =>
    ['payment-calendar', from, to, walletId ?? 0, currency ?? ''] as const,

  recurringRules: (filters: RecurringRuleFilters) => ['recurring-rules', filters] as const,
  recurringRule: (id: number) => ['recurring-rule', id] as const,

  notifications: (filters: NotificationFilters) => ['notifications', filters] as const,
  notification: (id: number) => ['notification', id] as const,
  notificationUnread: ['notifications', 'unread-count'] as const,
  notificationRules: (filters: NotificationRuleFilters) =>
    ['notification-rules', filters] as const,
  notificationRule: (id: number) => ['notification-rule', id] as const,

  reports: ['report'] as const,
  incomeStatement: (from: string, to: string, legalEntityId?: number | null, projectId?: number | null, method: ReportMethod = 'cash') =>
    ['report', 'income-statement', from, to, legalEntityId ?? 0, projectId ?? 0, method] as const,
  cashFlow: (from: string, to: string, legalEntityId?: number | null, projectId?: number | null, method: ReportMethod = 'cash') =>
    ['report', 'cash-flow', from, to, legalEntityId ?? 0, projectId ?? 0, method] as const,
  balanceSheet: (asOf: string, legalEntityId?: number | null, projectId?: number | null, method: ReportMethod = 'cash') =>
    ['report', 'balance-sheet', asOf, legalEntityId ?? 0, projectId ?? 0, method] as const,
  trialBalance: (asOf: string, from: string, to: string, legalEntityId?: number | null, projectId?: number | null) =>
    ['report', 'trial-balance', asOf, from, to, legalEntityId ?? 0, projectId ?? 0] as const,
  accountCard: (categoryId: number, from: string, to: string, legalEntityId?: number | null) =>
    ['report', 'account-card', categoryId, from, to, legalEntityId ?? 0] as const,
  receivables: (asOf: string, legalEntityId?: number | null, projectId?: number | null, method: ReportMethod = 'cash') =>
    ['report', 'receivables', asOf, legalEntityId ?? 0, projectId ?? 0, method] as const,
  payables: (asOf: string, legalEntityId?: number | null, projectId?: number | null, method: ReportMethod = 'cash') =>
    ['report', 'payables', asOf, legalEntityId ?? 0, projectId ?? 0, method] as const,
  cashFlowForecast: (from: string, to: string, horizon: number, legalEntityId?: number | null) =>
    ['report', 'cash-flow-forecast', from, to, horizon, legalEntityId ?? 0] as const,
  anomalies: (from: string, to: string, k: number | null, legalEntityId?: number | null) =>
    ['report', 'anomalies', from, to, k ?? 0, legalEntityId ?? 0] as const,
  customerProfitability: (
    from: string,
    to: string,
    projectId: number | null,
    legalEntityId: number | null,
    page: number,
    perPage: number,
    sort: string,
    counterpartyId: number | null = null,
  ) =>
    [
      'report',
      'customer-profitability',
      from,
      to,
      projectId ?? 0,
      legalEntityId ?? 0,
      page,
      perPage,
      sort,
      counterpartyId ?? 0,
    ] as const,
  customerCohorts: (months: number, legalEntityId?: number | null) =>
    ['report', 'customer-cohorts', months, legalEntityId ?? 0] as const,
  ownerDashboard: (asOf: string) => ['report', 'owner-dashboard', asOf] as const,

  contracts: (filters: { counterpartyId?: number | null; status?: string | null; expiringDays?: number | null; page?: number; perPage?: number }) =>
    ['contracts', filters] as const,
  contract: (id: number) => ['contract', id] as const,
  contractInvoices: (id: number) => ['contract-invoices', id] as const,

  invoices: (filters: { kind?: string | null; status?: string | null; counterpartyId?: number | null; contractId?: number | null; dealId?: number | null; overdue?: boolean; q?: string; from?: string; to?: string; sort?: string; order?: string; page?: number; perPage?: number }) =>
    ['invoices', filters] as const,
  invoice: (id: number) => ['invoice', id] as const,
  invoiceItems: (id: number) => ['invoice', id, 'items'] as const,
  invoicePayments: (id: number) => ['invoice-payments', id] as const,
  invoicePaymentSystems: ['invoice-payment-systems'] as const,

  projectsRoot: ['projects'] as const,
  projects: (filters: { search?: string; status?: string | null; page?: number; perPage?: number }) =>
    ['projects', filters] as const,
  projectNames: (ids: readonly number[]) => ['projects', 'names', ids] as const,
  project: (id: number) => ['project', id] as const,
  projectPlanVsFact: (id: number, from: string, to: string) =>
    ['project', id, 'plan-vs-fact', from, to] as const,
  projectMembers: (id: number) => ['project', id, 'members'] as const,
  projectBudgets: (id: number) => ['project', id, 'budgets'] as const,

  paymentRequests: (
    filters: { status?: string | null; projectId?: number | null; page?: number; perPage?: number },
  ) => ['payment-requests', filters] as const,
  paymentRequest: (id: number) => ['payment-request', id] as const,
  paymentBankStatus: (id: number) => ['payment-request', id, 'bank-status'] as const,
  trafficLightPreview: (amount: number, budgetId: number, dueDate: string) =>
    ['payment-request', 'traffic-light', amount, budgetId, dueDate] as const,

  approvalRoutes: (
    filters: { isActive?: boolean | null; page?: number; perPage?: number },
  ) => ['approval-routes', filters] as const,

  legalEntitiesRoot: ['legal-entities'] as const,
  legalEntities: (filters: { search?: string; status?: string | null; page?: number; perPage?: number }) =>
    ['legal-entities', filters] as const,
  legalEntityNames: (ids: readonly number[]) => ['legal-entities', 'names', ids] as const,
  legalEntity: (id: number) => ['legal-entity', id] as const,
  legalEntityAccess: (id: number) => ['legal-entity', id, 'access'] as const,
  legalEntityConsolidated: (from: string, to: string, legalEntityId: number | null) =>
    ['legal-entity', 'consolidated', from, to, legalEntityId ?? 0] as const,
  legalEntityRequisitesRoot: ['legal-entity-requisites'] as const,
  legalEntityRequisites: (legalEntityId: number | null) =>
    ['legal-entity-requisites', 'list', legalEntityId ?? 0] as const,
  legalEntityRequisite: (id: number) => ['legal-entity-requisite', id] as const,
  approvalRoute: (id: number) => ['approval-route', id] as const,

  fixedAssets: ['fixed-assets'] as const,
  fixedAssetList: (filters: FixedAssetFilters & { page?: number; perPage?: number }) =>
    ['fixed-assets', filters] as const,
  fixedAsset: (id: number) => ['fixed-asset', id] as const,
  fixedAssetDepreciation: (id: number) => ['fixed-asset', id, 'depreciation'] as const,

  employees: ['employees'] as const,
  employeeList: (filters: EmployeeFilters & { page?: number; perPage?: number }) =>
    ['employees', filters] as const,
  employeeRoot: ['employee'] as const,
  employee: (id: number) => ['employee', id] as const,
  employeeCalendar: (from: string, to: string, types: string) =>
    ['employee-calendar', from, to, types] as const,

  payroll: ['payroll'] as const,
  payrollList: (filters: PayrollFilters & { page?: number; perPage?: number }) =>
    ['payroll', filters] as const,
  payrollPayment: (id: number) => ['payroll-payment', id] as const,
  payrollReport: (from: string, to: string, legalEntityId?: number | null) =>
    ['report', 'payroll', from, to, legalEntityId ?? 0] as const,
  payrollPolicies: ['payroll-policies'] as const,
  payrollPolicyCurrent: (date?: string) => ['payroll-policies', 'current', date ?? 'today'] as const,
  payrollCalendar: (year: number) => ['payroll-calendar', year] as const,
  payrollProfile: (employeeId: number) => ['payroll-profile', employeeId] as const,
  payrollAdjustments: ['payroll-adjustments'] as const,
  payrollAdjustmentList: (filters: object & { page?: number; perPage?: number }) =>
    ['payroll-adjustments', filters] as const,
  payrollSickLeaves: ['payroll-sick-leaves'] as const,
  payrollSickLeaveList: (filters: SickLeaveFilters & { page?: number; perPage?: number }) =>
    ['payroll-sick-leaves', filters] as const,
  payrollSickLeave: (id: number) => ['payroll-sick-leave', id] as const,
  payrollVacations: ['payroll-vacations'] as const,
  payrollVacationList: (filters: object & { page?: number; perPage?: number }) =>
    ['payroll-vacations', filters] as const,
  payrollVacation: (id: number) => ['payroll-vacation', id] as const,
  payrollBenefits: ['payroll-benefits'] as const,
  payrollBenefitList: (filters: object & { page?: number; perPage?: number }) =>
    ['payroll-benefits', filters] as const,
  payrollBenefit: (id: number) => ['payroll-benefit', id] as const,
  payrollSeverances: ['payroll-severances'] as const,
  payrollSeveranceList: (filters: object & { page?: number; perPage?: number }) =>
    ['payroll-severances', filters] as const,
  payrollSeverance: (id: number) => ['payroll-severance', id] as const,
  payrollEnforcementDocuments: ['payroll-enforcement-documents'] as const,
  payrollEnforcementDocumentList: (filters: object & { page?: number; perPage?: number }) =>
    ['payroll-enforcement-documents', filters] as const,
  payrollEnforcementWithholdings: ['payroll-enforcement-withholdings'] as const,
  payrollEnforcementWithholdingList: (filters: object & { page?: number; perPage?: number }) =>
    ['payroll-enforcement-withholdings', filters] as const,
  payrollNdfl6: (year: number, quarter: number) => ['payroll-tax-reports', '6-ndfl', year, quarter] as const,
  payrollNdfl2: (year: number, employeeId: number | null) =>
    ['payroll-tax-reports', '2-ndfl', year, employeeId ?? 0] as const,
  payrollReportExports: ['payroll-tax-exports'] as const,
  payrollReportExportList: (filters: object & { page?: number; perPage?: number }) =>
    ['payroll-tax-exports', filters] as const,

  products: ['products'] as const,
  productList: (filters: ProductFilters & { page?: number; perPage?: number }) =>
    ['products', filters] as const,
  product: (id: number) => ['product', id] as const,

  warehouses: ['warehouses'] as const,
  warehouseList: (filters: WarehouseFilters & { page?: number; perPage?: number }) =>
    ['warehouses', filters] as const,
  warehouse: (id: number) => ['warehouse', id] as const,

  stockMovements: ['stock-movements'] as const,
  stockMovementList: (filters: StockMovementFilters & { page?: number; perPage?: number }) =>
    ['stock-movements', filters] as const,
  stockMovement: (id: number) => ['stock-movement', id] as const,
  stockBalances: (warehouseId: number | null, asOf: string | null) =>
    ['stock-balances', warehouseId ?? 0, asOf ?? ''] as const,
  inventoryValuation: (warehouseId: number | null, asOf: string | null) =>
    ['inventory-valuation', warehouseId ?? 0, asOf ?? ''] as const,

  purchaseRequests: (filters: object) => ['purchase-requests', filters] as const,
  purchaseRequestApprovalQueue: (params: PageParams) =>
    ['purchase-requests', 'approval-queue', params] as const,
  purchaseRequest: (id: number) => ['purchase-request', id] as const,

  purchaseBatches: (filters: object) => ['purchase-batches', filters] as const,
  purchaseBatch: (id: number) => ['purchase-batch', id] as const,

  modules: ['modules'] as const,

  settings: ['settings'] as const,
  setting: (key: string) => ['setting', key] as const,

  botSettings: ['bot-settings'] as const,
  botLinks: ['bot-links'] as const,

  crmProviders: ['crm-providers'] as const,
  crmWebhookUrl: (provider: CrmProviderCode) => ['crm-webhook-url', provider] as const,
  crmAmoConnection: ['crm-amocrm-connection'] as const,
  crmAmoImportRuns: ['crm-amocrm-import-runs'] as const,
  crmUserMappings: ['crm-amocrm-user-mappings'] as const,
  crmEvents: (filters: CrmEventFilters & PageParams) => ['crm-events', filters] as const,
  counterpartyCrmEvents: (id: number) => ['counterparty-crm-events', id] as const,

  uisSettings: ['uis', 'settings'] as const,
  uisCalls: (filters: {
    counterpartyId?: number | null;
    dealId?: number | null;
    direction?: string | null;
    status?: string | null;
    page?: number;
    perPage?: number;
  }) => ['uis', 'calls', filters] as const,
  uisMe: ['uis', 'me'] as const,

  bizon365Settings: ['bizon365', 'settings'] as const,
  bizon365SyncStatus: ['bizon365', 'sync-status'] as const,
  bizon365Webinars: (filters: { type?: string | null; page?: number; perPage?: number }) =>
    ['bizon365', 'webinars', filters] as const,
  bizon365Viewers: (id: number, page: number, perPage: number) =>
    ['bizon365', 'webinar', id, 'viewers', page, perPage] as const,
  bizon365Orders: (filters: { counterpartyId?: number | null; page?: number; perPage?: number }) =>
    ['bizon365', 'orders', filters] as const,
  bizon365Counterparty: (id: number) => ['bizon365', 'counterparty', id] as const,

  salebotSettings: ['salebot', 'settings'] as const,
  salebotClients: (filters: { search?: string; unmatched?: boolean | null; page?: number; perPage?: number }) =>
    ['salebot', 'clients', filters] as const,
  salebotClientMessages: (id: number, page: number, perPage: number) =>
    ['salebot', 'client', id, 'messages', page, perPage] as const,
  salebotCounterparty: (id: number) => ['salebot', 'counterparty', id] as const,
  salebotStageMappings: ['salebot', 'stage-mappings'] as const,

  crmAutomationMeta: ['crm-automation', 'meta'] as const,
  crmAutomationActionTypes: ['crm-automation', 'action-types'] as const,
  crmAutomationTemplates: ['crm-automation', 'templates'] as const,
  crmAutomationRulesRoot: ['crm-automation', 'rules'] as const,
  crmAutomationRules: (filters: AutomationRuleFilters) =>
    ['crm-automation', 'rules', filters] as const,
  crmAutomationRule: (id: number) => ['crm-automation', 'rule', id] as const,
  crmAutomationDraft: ['crm-automation', 'draft'] as const,
  crmAutomationLogs: (filters: AutomationLogFilters) =>
    ['crm-automation', 'logs', filters] as const,
  crmAutomationLog: (id: number) => ['crm-automation', 'log', id] as const,

  documentTemplatesAll: ['document-templates'] as const,
  documentTemplates: (params: Record<string, unknown>) => ['document-templates', params] as const,
  documentTemplate: (id: number | string) => ['document-template', id] as const,
  documentTemplatePlaceholders: (documentType?: string | null) =>
    ['document-templates', 'placeholders', documentType ?? 'all'] as const,

  currencyRatesAll: ['currency', 'rates'] as const,
  currencyRates: (params: Record<string, unknown>) => ['currency', 'rates', params] as const,
  currencyConversion: (from: string | null, to: string | null, date: string | null) =>
    ['currency', 'conversion', from, to, date] as const,

  roles: ['rbac', 'roles'] as const,
  role: (name: string) => ['rbac', 'role', name] as const,
  permissions: ['rbac', 'permissions'] as const,

  users: ['users'] as const,
  user: (id: string) => ['user', id] as const,

  counterparties: (filters: {
    search?: string;
    role?: string | null;
    page?: number;
    perPage?: number;
  }) => ['counterparties', filters] as const,
  counterparty: (id: number) => ['counterparty', id] as const,
  counterpartyTransactions: (id: number) => ['counterparty-transactions', id] as const,
  counterpartyRequisitesRoot: ['counterparty-requisites'] as const,
  counterpartyRequisites: (counterpartyId: number | null = null) =>
    ['counterparty-requisites', counterpartyId ?? 0] as const,

  deals: ['deals'] as const,
  dealList: (filters: object) => ['deals', 'list', filters] as const,
  deal: (id: number) => ['deal', id] as const,
  dealKanban: (
    pipelineId: number | null,
    legalEntityId: number | null,
    includeDeals: boolean,
    fresh: boolean,
    mine: boolean,
  ) => ['deals', 'kanban', pipelineId ?? 0, legalEntityId ?? 0, includeDeals, fresh, mine] as const,
  dealKanbanStagePagePrefix: (
    pipelineId: number | null,
    legalEntityId: number | null,
    fresh = false,
    mine = false,
  ) => ['deals', 'kanban-stage', pipelineId ?? 0, legalEntityId ?? 0, fresh, mine] as const,
  dealKanbanStagePage: (
    pipelineId: number | null,
    legalEntityId: number | null,
    stageId: number,
    page: number,
    fresh = false,
    mine = false,
  ) => [...qk.dealKanbanStagePagePrefix(pipelineId, legalEntityId, fresh, mine), stageId, page] as const,
  dealFeed: (id: number) => ['deal', id, 'feed'] as const,
  dealItems: (id: number) => ['deal', id, 'items'] as const,
  dealPostings: (id: number) => ['deal', id, 'postings'] as const,
  dealPayments: (id: number) => ['deal', id, 'payments'] as const,
  dealHistory: (id: number) => ['deal', id, 'history'] as const,
  dealAutomationPreview: (pipelineId: number | null, days: number | null, asOf: string | null) =>
    ['deals', 'automation-preview', pipelineId ?? 0, days, asOf ?? ''] as const,
  dealPipelines: ['deal-pipelines'] as const,
  dealTypes: ['deal-types'] as const,
  dealTags: ['deal-tags'] as const,
  dealCustomFields: ['deal-custom-fields'] as const,
  contactCustomFields: ['contact-custom-fields'] as const,
  counterpartyCustomFields: ['counterparty-custom-fields'] as const,
  customFields: (entityType: CustomFieldEntityType) => {
    switch (entityType) {
      case 'contact':
        return ['contact-custom-fields'] as const;
      case 'counterparty':
        return ['counterparty-custom-fields'] as const;
      default:
        return ['deal-custom-fields'] as const;
    }
  },

  currencies: (onlyActive?: boolean) => ['currencies', onlyActive ?? null] as const,
  currencyCodes: ['currency', 'codes'] as const,

  accountingAccounts: (filters: object) => ['accounting', 'accounts', filters] as const,
  accountingAccountsAll: ['accounting', 'accounts'] as const,
  accountingEntries: (filters: object) => ['accounting', 'entries', filters] as const,
  accountingEntry: (id: number) => ['accounting', 'entry', id] as const,
  accountingTrialBalance: (from: string, to: string, currency: string | null) =>
    ['accounting', 'trial-balance', from, to, currency ?? ''] as const,
  accountingPeriods: ['accounting', 'periods'] as const,
  accountingRules: ['accounting', 'rules'] as const,

  bankProviders: ['bank', 'providers'] as const,
  bankConnections: ['bank', 'connections'] as const,
  bankConnection: (id: number) => ['bank', 'connection', id] as const,

  imboxConversations: (filters: object) => ['imbox', 'conversations', filters] as const,
  imboxConversation: (id: number) => ['imbox', 'conversation', id] as const,
  imboxMessages: (id: number) => ['imbox', 'conversation', id, 'messages'] as const,
  imboxParticipants: (id: number) => ['imbox', 'conversation', id, 'participants'] as const,
  imboxRecent: (params: object) => ['imbox', 'recent', params] as const,
  imboxSync: ['imbox', 'sync'] as const,
  imboxAmoOAuthStatus: ['imbox', 'amocrm-oauth-status'] as const,

  wazzupSettings: ['wazzup', 'settings'] as const,
  wazzupChannels: ['wazzup', 'channels'] as const,

  attachments: (entityType: string, entityId: string) => ['attachments', entityType, entityId] as const,

  imports: (filters: { page?: number; perPage?: number }) => ['imports', filters] as const,
  importsAll: ['imports'] as const,
  importSession: (id: number) => ['import', id] as const,

  auditRoot: ['audit'] as const,
  auditLogs: (filters: AuditFilters & { page?: number; perPage?: number }) => ['audit', filters] as const,
  auditLog: (id: number) => ['audit', 'log', id] as const,
  auditHistory: (entityType: string, entityId: string) => ['audit', 'history', entityType, entityId] as const,
  auditSupervisorProcesses: () => ['audit', 'supervisor', 'processes'] as const,
  auditSupervisorLog: (tail: number) => ['audit', 'supervisor', 'log', tail] as const,
  auditSupervisorProcessLog: (name: string, stream: string, tail: number) =>
    ['audit', 'supervisor', 'process', name, stream, tail] as const,

  absences: (filters: AbsenceFilters) => ['absences', filters] as const,
  absenceCalendar: (from: string, to: string) => ['absences', 'calendar', from, to] as const,
  absenceEmployees: ['absences', 'employees'] as const,
  absenceTypes: (onlyActive: boolean) => ['absence-types', { onlyActive }] as const,
  absenceTypesAll: ['absence-types'] as const,
};
