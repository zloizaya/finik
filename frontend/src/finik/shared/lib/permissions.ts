/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useAuthStore } from '../../features/auth/model/auth-store';

/**
 * Реестр прав, которые использует SPA.
 *
 * Имена совпадают с permissions из `GET /auth/me` и с RBAC-правами на бэкенде.
 * `task/view-all` — служебное право без отдельного маршрута: оно позволяет
 * видеть все задачи проекта, а не только назначенные на пользователя/созданные им.
 * Права закупок — это имена API-маршрутов; серверный 403 остаётся источником
 * истины, UI лишь прячет недоступные действия.
 */
export const PERMISSIONS = {
  taskViewAll: 'task/view-all',
  taskTypeRead: 'task-type/index',
  taskTypeCreate: 'task-type/create',
  taskTypeUpdate: 'task-type/update',
  taskTypeDelete: 'task-type/delete',
  taskWorkspaceRead: 'task-workspace/index',
  taskWorkspaceCreate: 'task-workspace/create',
  taskWorkspaceUpdate: 'task-workspace/update',
  taskWorkspaceDelete: 'task-workspace/delete',
  taskStageRead: 'task-stage/index',
  taskStageCreate: 'task-stage/create',
  taskStageUpdate: 'task-stage/update',
  taskStageDelete: 'task-stage/delete',
  taskStageReorder: 'task-stage/reorder',
  dealCustomFieldRead: 'deal-custom-field/index',
  dealCustomFieldCreate: 'deal-custom-field/create',
  dealCustomFieldUpdate: 'deal-custom-field/update',
  dealCustomFieldDelete: 'deal-custom-field/delete',
  dealCustomFieldReorder: 'deal-custom-field/reorder',
  contactCustomFieldRead: 'contact-custom-field/index',
  contactCustomFieldCreate: 'contact-custom-field/create',
  contactCustomFieldUpdate: 'contact-custom-field/update',
  contactCustomFieldDelete: 'contact-custom-field/delete',
  contactCustomFieldReorder: 'contact-custom-field/reorder',
  counterpartyCustomFieldRead: 'counterparty-custom-field/index',
  counterpartyCustomFieldCreate: 'counterparty-custom-field/create',
  counterpartyCustomFieldUpdate: 'counterparty-custom-field/update',
  counterpartyCustomFieldDelete: 'counterparty-custom-field/delete',
  counterpartyCustomFieldReorder: 'counterparty-custom-field/reorder',
  counterpartyCreate: 'counterparty/create',
  counterpartyUpdate: 'counterparty/update',
  counterpartyDelete: 'counterparty/delete',
  counterpartyEnrich: 'counterparty/enrich',
  counterpartyEnrichBulk: 'counterparty/enrich-bulk',
  counterpartyDeduplicate: 'counterparty/deduplicate',
  counterpartyMerge: 'counterparty/merge',
  counterpartyReconciliationStatement: 'counterparty/reconciliation-statement',
  counterpartyRequisiteIndex: 'counterparty/requisite-index',
  counterpartyRequisiteList: 'counterparty/requisite-list',
  counterpartyRequisiteCreate: 'counterparty/requisite-create',
  counterpartyRequisiteUpdate: 'counterparty/requisite-update',
  counterpartyRequisiteDelete: 'counterparty/requisite-delete',
  settingsView: 'setting/index',
  accountingAccountRead: 'accounting-account/index',
  accountingAccountCreate: 'accounting-account/create',
  accountingAccountUpdate: 'accounting-account/update',
  accountingAccountDelete: 'accounting-account/delete',
  accountingEntryRead: 'accounting-entry/index',
  accountingEntryCreate: 'accounting-entry/create',
  accountingEntryView: 'accounting-entry/view',
  accountingEntryPost: 'accounting-entry/post',
  accountingEntryReverse: 'accounting-entry/reverse',
  accountingTrialBalanceRead: 'accounting-trial-balance/index',
  accountingPeriodRead: 'accounting-period/index',
  accountingPeriodClose: 'accounting-period/close',
  accountingPeriodReopen: 'accounting-period/reopen',
  accountingRuleRead: 'accounting-rule/index',
  accountingRuleUpdate: 'accounting-rule/update',
  productRead: 'product/index',
  productView: 'product/view',
  productCreate: 'product/create',
  productUpdate: 'product/update',
  productDelete: 'product/delete',
  inventoryMovementCreate: 'inventory/movement-create',
  stockReceiptRead: 'stock/receipt-index',
  stockReceiptView: 'stock/receipt-view',
  stockReceiptExport: 'stock/receipt-export',
  purchaseRequestCreate: 'purchase-request/create',
  purchaseRequestUpdate: 'purchase-request/update',
  purchaseRequestDelete: 'purchase-request/delete',
  purchaseRequestApprove: 'purchase-request/approve',
  purchaseRequestReject: 'purchase-request/reject',
  purchaseRequestCancel: 'purchase-request/cancel',
  purchaseBatchCreate: 'purchase-batch/create',
  purchaseBatchPdf: 'purchase-batch/pdf',
  purchaseBatchEmail: 'purchase-batch/email',
  purchaseBatchMarkSent: 'purchase-batch/mark-sent',
  crmAutomationRuleCreate: 'crm-automation/rule-create',
  crmAutomationRuleUpdate: 'crm-automation/rule-update',
  crmAutomationRuleDelete: 'crm-automation/rule-delete',
  crmAutomationRuleActivate: 'crm-automation/rule-activate',
  crmAutomationRuleTest: 'crm-automation/rule-test',
  crmAutomationRuleRun: 'crm-automation/rule-run',
  crmAutomationRuleReorder: 'crm-automation/rule-reorder',
  crmAutomationRuleDuplicate: 'crm-automation/rule-duplicate',
  salebotSend: 'salebot/client/send',
  salebotSync: 'salebot/sync/clients',
  bizon365View: 'bizon365/webinar/index',
  bizon365Sync: 'bizon365/sync/webinars',
  uisView: 'uis/call-log/index',
  uisCallback: 'uis/callback',
  imboxView: 'imbox/conversation/index',
  imboxManage: 'imbox/conversation/status',
  employeeCreate: 'employee/create',
  employeeUpdate: 'employee/update',
  employeeTerminate: 'employee/terminate',
  employeeDelete: 'employee/delete',
  employeeDocumentRead: 'employee/document/index',
  employeeDocumentCreate: 'employee/document/create',
  employeeDocumentUpdate: 'employee/document/update',
  employeeDocumentDelete: 'employee/document/delete',
  employeeDocumentKindRead: 'employee-document-kind/index',
  employeeDocumentKindCreate: 'employee-document-kind/create',
  employeeDocumentKindUpdate: 'employee-document-kind/update',
  employeeContractRead: 'employee/contract/index',
  employeeContractManage: 'employee/contract/create',
  hrOrderRead: 'hr/order/index',
  hrOrderManage: 'hr/order/create',
  employeeHistoryRead: 'employee/history/index',
  employeeEducationRead: 'employee/education/index',
  employeeEducationCreate: 'employee/education/create',
  employeeCertificationRead: 'employee/certification/index',
  employeeCertificationCreate: 'employee/certification/create',
  employeeMilitaryRead: 'employee/military/view',
  employeeMilitaryCreate: 'employee/military/save',
  employeeConsentRead: 'employee/consent/index',
  employeeConsentCreate: 'employee/consent/create',
  employeeContactRead: 'employee/contact/index',
  employeeContactCreate: 'employee/contact/create',
  employeeContactUpdate: 'employee/contact/update',
  employeeContactDelete: 'employee/contact/delete',
  employeeCalendarRead: 'employee/calendar/index',
  staffPositionRead: 'staff-position/index',
  staffPositionCreate: 'staff-position/create',
  staffPositionUpdate: 'staff-position/update',
  staffPositionDelete: 'staff-position/delete',
  staffUnitRead: 'staff-unit/index',
  staffUnitCreate: 'staff-unit/create',
  staffUnitUpdate: 'staff-unit/update',
  staffUnitDelete: 'staff-unit/delete',
  staffUnitRelease: 'staff-unit/release',
  staffingRead: 'staffing/coverage',
  absenceRead: 'absence/index',
  absenceCreate: 'absence/create',
  absenceUpdate: 'absence/update',
  absenceDelete: 'absence/delete',
  absenceTypeRead: 'absence-type/index',
  absenceTypeCreate: 'absence-type/create',
  absenceTypeUpdate: 'absence-type/update',
  absenceTypeDelete: 'absence-type/delete',
  absenceTypeReorder: 'absence-type/reorder',
  payrollRead: 'payroll/index',
  payrollCreate: 'payroll/create',
  payrollCalculate: 'payroll/calculate',
  payrollUpdate: 'payroll/update',
  payrollPay: 'payroll/pay',
  payrollCancel: 'payroll/cancel',
  payrollDelete: 'payroll/delete',
  reportPayroll: 'report/payroll',
  payrollPolicyRead: 'payroll-policy/index',
  payrollPolicyCreate: 'payroll-policy/create',
  payrollPolicyUpdate: 'payroll-policy/update',
  payrollCalendarRead: 'payroll-calendar/view',
  payrollCalendarUpdate: 'payroll-calendar/update',
  payrollCalendarBulk: 'payroll-calendar/bulk',
  payrollCalendarReset: 'payroll-calendar/reset',
  payrollCalendarSync: 'payroll-calendar/sync',
  payrollProfileRead: 'payroll/profile/view',
  payrollProfileUpdate: 'payroll/profile/update',
  payrollAdjustmentRead: 'payroll/adjustment/index',
  payrollAdjustmentCreate: 'payroll/adjustment/create',
  payrollAdjustmentUpdate: 'payroll/adjustment/update',
  payrollAdjustmentDelete: 'payroll/adjustment/delete',
  payrollRecalculate: 'payroll/recalculate',
  payrollSickLeaveRead: 'payroll/sick-leave/index',
  payrollSickLeaveCreate: 'payroll/sick-leave/create',
  payrollSickLeaveUpdate: 'payroll/sick-leave/update',
  payrollSickLeaveDelete: 'payroll/sick-leave/delete',
  payrollSickLeaveApprove: 'payroll/sick-leave/approve',
  payrollSickLeaveCancel: 'payroll/sick-leave/cancel',
  payrollSickLeaveCalculate: 'payroll/sick-leave/calculate',
  payrollVacationRead: 'payroll/vacation/index',
  payrollVacationCreate: 'payroll/vacation/create',
  payrollVacationUpdate: 'payroll/vacation/update',
  payrollVacationDelete: 'payroll/vacation/delete',
  payrollVacationApprove: 'payroll/vacation/approve',
  payrollVacationPay: 'payroll/vacation/pay',
  payrollVacationCancel: 'payroll/vacation/cancel',
  payrollVacationCalculate: 'payroll/vacation/calculate',
  payrollBenefitRead: 'payroll/benefit/index',
  payrollBenefitCreate: 'payroll/benefit/create',
  payrollBenefitUpdate: 'payroll/benefit/update',
  payrollBenefitDelete: 'payroll/benefit/delete',
  payrollBenefitApprove: 'payroll/benefit/approve',
  payrollBenefitPay: 'payroll/benefit/pay',
  payrollBenefitCancel: 'payroll/benefit/cancel',
  payrollBenefitCalculate: 'payroll/benefit/calculate',
  payrollSeveranceRead: 'payroll/severance/index',
  payrollSeveranceCreate: 'payroll/severance/create',
  payrollSeveranceUpdate: 'payroll/severance/update',
  payrollSeveranceDelete: 'payroll/severance/delete',
  payrollSeveranceApprove: 'payroll/severance/approve',
  payrollSeverancePay: 'payroll/severance/pay',
  payrollSeveranceCancel: 'payroll/severance/cancel',
  payrollSeveranceCalculate: 'payroll/severance/calculate',
  payrollEnforcementRead: 'payroll/enforcement-document/index',
  payrollEnforcementCreate: 'payroll/enforcement-document/create',
  payrollEnforcementUpdate: 'payroll/enforcement-document/update',
  payrollEnforcementDelete: 'payroll/enforcement-document/delete',
  payrollEnforcementWithholdingRead: 'payroll/enforcement/withholding/index',
  payrollEnforcementTransfer: 'payroll/enforcement/withholding/transfer',
  payrollEnforcementRegister: 'payroll/enforcement/register',
  payrollTaxReportRead: 'payroll/tax-report/6-ndfl',
  payrollTaxReport2Read: 'payroll/tax-report/2-ndfl',
  payrollTaxReportExport: 'payroll/tax-report/6-ndfl-export',
  payrollTaxReport2Export: 'payroll/tax-report/2-ndfl-export',
  invoiceView: 'invoice/view',
  invoiceCreate: 'invoice/create',
  invoiceUpdate: 'invoice/update',
  invoiceDelete: 'invoice/delete',
  invoiceSend: 'invoice/send',
  invoiceCancel: 'invoice/cancel',
  invoicePayments: 'invoice/payments',
  invoicePaymentsList: 'invoice/payments-list',
  invoicePdf: 'invoice/pdf',
  invoiceActPdf: 'invoice/act-pdf',
  invoiceItemIndex: 'invoice-item/index',
  invoiceItemCreate: 'invoice-item/create',
  invoiceItemUpdate: 'invoice-item/update',
  invoiceItemDelete: 'invoice-item/delete',
  invoiceItemReplace: 'invoice-item/replace',
  documentIndex: 'document/index',
  documentView: 'document/view',
  documentPdf: 'document/pdf',
  documentGenerate: 'document/generate',
  vatInvoiceIndex: 'vat-invoice/index',
  vatInvoiceCreate: 'vat-invoice/create',
  vatInvoicePdf: 'vat-invoice/pdf',
  attachmentIndex: 'attachment/index',
  attachmentView: 'attachment/view',
  attachmentCreate: 'attachment/create',
  attachmentDelete: 'attachment/delete',
  contractView: 'contract/view',
  contractPdf: 'contract/pdf',
  auditHistory: 'audit/history',
} as const;

export type PermissionName = (typeof PERMISSIONS)[keyof typeof PERMISSIONS];

export interface PermissionSubject {
  roles?: readonly string[];
  /** Аддитивное поле `/auth/me`; старые ответы могут его не содержать. */
  permissions?: readonly string[];
}

export interface TaskOwnership {
  authorId: number | null;
  assigneeId: number | null;
  managerId?: number | null;
}

/** Администратор имеет полный доступ ко всем ресурсам (как и на бэкенде). */
export function hasRole(subject: PermissionSubject | null | undefined, role: string): boolean {
  return subject?.roles?.includes(role) === true;
}

export function hasPermission(
  subject: PermissionSubject | null | undefined,
  permission: PermissionName,
): boolean {
  if (hasRole(subject, 'admin')) return true;
  return subject?.permissions?.includes(permission) === true;
}

/** Reactive-проверка права для кнопок и обработчиков. */
export function usePermission(permission: PermissionName): boolean {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);

  return hasPermission({ roles, permissions }, permission);
}

/**
 * Может ли пользователь переключаться между «Мои задачи» и «Все задачи».
 * Fallback по ролям нужен для старых ответов `/auth/me` без `permissions`.
 */
export function canViewAllTasks(subject: PermissionSubject | null | undefined): boolean {
  return (
    hasPermission(subject, PERMISSIONS.taskViewAll) ||
    hasRole(subject, 'manager')
  );
}

/**
 * Полные настройки (`GET /settings`) доступны только роли с правом
 * `setting/index` (на практике — admin). У manager/accountant есть узкий
 * вход в «Настройки → Задачи»: они читают справочник типов, но не остальные
 * вкладки и не мутации.
 */
export function canViewSettings(subject: PermissionSubject | null | undefined): boolean {
  return hasPermission(subject, PERMISSIONS.settingsView);
}

/** Узкий read-only доступ к вкладке «Настройки → Задачи». */
export function canViewTaskSettings(subject: PermissionSubject | null | undefined): boolean {
  return (
    canViewSettings(subject) ||
    hasPermission(subject, PERMISSIONS.taskTypeRead) ||
    hasRole(subject, 'manager') ||
    hasRole(subject, 'accountant')
  );
}

/**
 * Может ли пользователь менять задачу: автор/исполнитель, admin или manager.
 * Право `task/view-all` даёт обзор всех задач, но не право редактировать чужие.
 */
export function canManageTask(
  subject: PermissionSubject | null | undefined,
  task: TaskOwnership,
  userId: number | null,
  isProjectManager = false,
): boolean {
  if (hasRole(subject, 'admin') || hasRole(subject, 'manager')) return true;
  if (isProjectManager) return true;
  if (userId === null) return false;
  return (
    task.authorId === userId ||
    task.assigneeId === userId ||
    task.managerId === userId
  );
}

/**
 * Отсутствия: manager ведёт записи любых сотрудников, accountant — только
 * читает. Fallback по роли нужен для старых ответов `/auth/me`.
 */
export function canManageAbsences(subject: PermissionSubject | null | undefined): boolean {
  return (
    hasRole(subject, 'admin') ||
    hasRole(subject, 'manager') ||
    hasPermission(subject, PERMISSIONS.absenceCreate) ||
    hasPermission(subject, PERMISSIONS.absenceUpdate) ||
    hasPermission(subject, PERMISSIONS.absenceDelete)
  );
}

/** Вкладка «Настройки → Отсутствия» доступна по RBAC-правам справочника типов отсутствий. */
export function canViewAbsenceSettings(subject: PermissionSubject | null | undefined): boolean {
  return (
    hasPermission(subject, PERMISSIONS.absenceTypeRead) ||
    hasPermission(subject, PERMISSIONS.absenceTypeCreate) ||
    hasPermission(subject, PERMISSIONS.absenceTypeUpdate) ||
    hasPermission(subject, PERMISSIONS.absenceTypeDelete) ||
    hasPermission(subject, PERMISSIONS.absenceTypeReorder)
  );
}
