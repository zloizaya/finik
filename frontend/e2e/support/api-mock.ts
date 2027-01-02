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

import { Buffer } from 'node:buffer';
import type { Page, Route } from '@playwright/test';
import type { Invoice } from '../../src/finik/entities/invoice';
import type { User } from '../../src/finik/entities/user';
import type { AutomationAction, AutomationConditions } from '../../src/finik/entities/crm-automation';
import type { PlaceholdersCatalog } from '../../src/finik/entities/document-template';
import {
  calculateInvoiceTotalsPreview,
  calculateManualInvoicePreview,
  percentOf,
} from '../../src/finik/features/invoices/model/invoice-totals';
import { calculateDealLineTotals } from '../../src/finik/features/deals/lib/deal-items';

/** Демо-роли и учётные записи (совпадают с `user:seed` на бэкенде). */
export type DemoRole = 'admin' | 'manager' | 'accountant';

export const DEMO_ACCOUNTS: Record<DemoRole, { email: string; password: string }> = {
  admin: { email: 'admin@finik.local', password: 'secret123' },
  manager: { email: 'manager@finik.local', password: 'mng123' },
  accountant: { email: 'accountant@finik.local', password: 'acc123' },
};

/** GET /users возвращает массив (не страницу), как и authApi.users(). */
const DEMO_USERS: User[] = [
  {
    userId: '1',
    email: DEMO_ACCOUNTS.admin.email,
    firstName: 'Алексей',
    lastName: 'Абрамов',
    middleName: '',
    phone: null,
    roles: ['admin'],
  },
  {
    userId: '2',
    email: DEMO_ACCOUNTS.manager.email,
    firstName: 'Борис',
    lastName: 'Борисов',
    middleName: '',
    phone: null,
    roles: ['manager'],
  },
  {
    userId: '3',
    email: DEMO_ACCOUNTS.accountant.email,
    firstName: 'Виктор',
    lastName: 'Волков',
    middleName: '',
    phone: null,
    roles: ['accountant'],
  },
];

export interface MockWallet {
  id: number;
  name: string;
  currency: string;
  isActive: boolean;
}

export interface MockCategory {
  id: number;
  name: string;
  type: 'income' | 'expense';
  parentId: number | null;
  isActive: boolean;
}

export interface MockInvoiceItemSeed {
  id?: number;
  productId?: number | null;
  name: string;
  unit?: string;
  quantity: string;
  /** Копейки. */
  price: number;
  discountPercent?: number;
  sortOrder?: number;
  vatRate?: number | null;
  createdAt?: string;
  updatedAt?: string | null;
}

/** E2E-фикстура счёта обязана совпадать с доменным DTO. */
export type MockInvoice = Invoice & { items?: MockInvoiceItemSeed[] };

export type MockInvoiceItemInput = MockInvoiceItemSeed & { invoiceId: number };

export interface MockInvoicePaymentSeed {
  id?: number;
  invoiceId: number;
  transactionId?: number;
  /** Копейки. */
  amount: number;
  source?: 'invoice' | 'deal' | 'bank' | 'manual';
  method?: string;
  status?: 'completed' | 'reversed' | 'failed';
  paidAt: string;
  createdAt?: string;
}

export interface MockVatInvoiceSeed {
  id?: number;
  number: string;
  kind: 'sale' | 'purchase';
  status?: 'draft' | 'issued' | 'paid' | 'cancelled';
  issuedAt: string;
  counterpartyId?: number | null;
  counterpartyName?: string | null;
  contactId?: number | null;
  contactName?: string | null;
  contractId?: number | null;
  invoiceId?: number | null;
  /** Копейки. */
  netAmount: number;
  vatAmount?: number;
  grossAmount?: number;
  vatRate: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockDocumentSeed {
  id?: number;
  number?: string;
  kind?: 'upd' | 'torg12' | 'ttn' | 'act' | 'invoice' | 'contract' | 'other';
  status?: 'draft' | 'ready' | 'signed' | 'archived';
  issuedAt?: string;
  counterpartyId?: number | null;
  counterpartyName?: string | null;
  contractId?: number | null;
  invoiceId?: number | null;
  projectId?: number | null;
  legalEntityId?: number | null;
  legalEntityRequisiteId?: number | null;
  amount?: number | null;
  currency?: string;
  title?: string | null;
  description?: string | null;
  extra?: Record<string, unknown> | null;
  signatures?: Array<{ name: string; position: string; signedAt: string }> | null;
  sourceEntityType?: string | null;
  sourceEntityId?: number | null;
  createdAt?: string;
  updatedAt?: string | null;
  deletedAt?: string | null;
  archivedAt?: string | null;
  archiveReason?: string | null;
}

export interface MockAuditEntrySeed {
  id?: number;
  entityType?: string;
  entityId?: string | number;
  action?: 'create' | 'update' | 'delete' | 'restore' | 'approve' | 'reject' | 'sync';
  userId?: string | number | null;
  userName?: string | null;
  userEmail?: string | null;
  changes?: Record<string, unknown>;
  createdAt?: string;
}

export interface MockTransaction {
  id: number;
  date: string;
  type: 'income' | 'expense' | 'transfer';
  amount: number;
  walletId: number;
  walletName: string;
  categoryId: number | null;
  categoryName: string | null;
  description: string | null;
  categoryType?: 'income' | 'expense';
  counterpartyId?: number | null;
  counterpartyName?: string | null;
  vatRate?: number | null;
  transferGroupId?: number | null;
  projectId?: number | null;
  departmentId?: number | null;
  departmentName?: string | null;
  productId?: number | null;
  productName?: string | null;
  employeeId?: number | null;
  employeeName?: string | null;
}

export interface MockProduct {
  id: number;
  name: string;
  sku: string;
  unit: string;
  isActive: boolean;
  costPrice: number | null;
  costPriceSet?: boolean;
  hasMovements?: boolean;
  salePrice: number | null;
  vatRate?: number | null;
  vatEnabled?: boolean;
  quantity?: number;
  article?: string | null;
  code?: string | null;
  barcodes?: string[];
  isWeighted?: boolean;
  isSerialTrackable?: boolean;
  folderId?: number | null;
  description?: string | null;
  minStock?: number | null;
  writeOffStock?: boolean;
  trackingType?: string | null;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockStockBalance {
  productId: number;
  productSku: string;
  productName: string;
  unit: string;
  warehouseId: number;
  warehouseName: string;
  quantity: number;
  reserve?: number;
  available?: number;
  minStock?: number | null;
  costPrice?: number | null;
  costPriceSet?: boolean;
  averageUnitCost?: number;
  totalValue?: number;
  valuationAvailable?: boolean;
  /** product_cost — остаток без приходов; moving_average — приходы с явной ценой. */
  valuationMethod?: 'product_cost' | 'moving_average';
}

export interface MockStockMovement {
  id: number;
  productId: number;
  productSku?: string;
  productName?: string;
  unit?: string;
  warehouseId: number;
  warehouseName?: string;
  type: string;
  quantity: number;
  signedQuantity?: number;
  unitCost?: number | null;
  totalCost?: number;
  date?: string;
  [key: string]: unknown;
}

export interface MockWarehouse {
  id: number;
  name: string;
  address?: string | null;
  code?: string | null;
  isActive?: boolean;
  legalEntityId?: number | null;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockProductFolder {
  id: number;
  name: string;
}

export interface MockStockReceiptItem {
  id?: number;
  productId: number | null;
  sku?: string | null;
  name?: string | null;
  unit?: string | null;
  quantity: number;
  /** Копейки без НДС. */
  unitCost: number;
  vatRate?: number | null;
  amount?: number;
  vatAmount?: number;
  series?: string | null;
  expiresAt?: string | null;
  position?: number;
}

export interface MockStockReceipt {
  id: number;
  number: string;
  date: string;
  warehouseId: number;
  warehouseName?: string | null;
  counterpartyId?: number | null;
  counterpartyName?: string | null;
  comment?: string | null;
  status?: 'draft' | 'posted';
  statusLabel?: string;
  totalQuantity?: number;
  totalAmount?: number;
  totalVat?: number;
  items?: MockStockReceiptItem[];
  createdById?: number | null;
  createdByName?: string | null;
  createdBy?: number | null;
  postedById?: number | null;
  postedByName?: string | null;
  postedBy?: number | null;
  postedAt?: string | null;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockAttachment {
  id?: string | number;
  entityType: string;
  entityId: string | number;
  fileName: string;
  mimeType?: string;
  size?: number;
  uploadedBy?: string;
  createdAt?: string;
  downloadUrl?: string;
  meta?: Record<string, unknown> | null;
  /** Содержимое для скачивания (по умолчанию генерируется по типу файла). */
  contents?: string | Uint8Array;
}

export interface MockProject {
  id: number;
  name: string;
  code: string | null;
}

export interface MockPurchaseRequestItem {
  id: number;
  productId: number | null;
  productSku?: string | null;
  productName?: string | null;
  quantity: number;
  unit: string;
  estimatedUnitPrice: number;
  vatRate?: number | null;
  note?: string | null;
  procuredQuantity?: number;
}

export interface MockPurchaseRequest {
  id: number;
  number: string;
  status: 'new' | 'approved' | 'rejected' | 'in_procurement' | 'closed' | 'cancelled';
  priority?: 'low' | 'normal' | 'high' | 'urgent';
  requestedByUserId?: number;
  requestedByName?: string | null;
  justification?: string | null;
  currency?: string;
  totalAmount?: number;
  createdAt?: string;
  items?: MockPurchaseRequestItem[];
}

export interface MockTaskWorkspace {
  id: number;
  name: string;
  description?: string | null;
  color?: string | null;
  sortOrder?: number;
  isDefault?: boolean;
  doneStageId?: number | null;
  cancelledStageId?: number | null;
  tasksCount?: number;
}

export interface MockTaskStage {
  id: number;
  workspaceId: number;
  name: string;
  color: string | null;
  sortOrder: number;
  tasksCount?: number;
}

export interface MockTaskType {
  id: number;
  name: string;
  color: string | null;
  sortOrder: number;
  isActive: boolean;
  usageCount: number;
}

export interface MockAbsenceType {
  id: number;
  name: string;
  code: string;
  color: string;
  isActive: boolean;
  sortOrder: number;
  usageCount?: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockAbsence {
  id: number;
  employeeId: number;
  typeId: number;
  startDate: string;
  endDate: string;
  comment?: string | null;
  createdByUserId?: number | null;
  createdByName?: string | null;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockDealCustomField {
  id: number;
  entityType?: 'deal' | 'contact' | 'counterparty';
  code: string;
  name: string;
  type:
    | 'text'
    | 'textarea'
    | 'integer'
    | 'money'
    | 'number'
    | 'boolean'
    | 'date'
    | 'datetime'
    | 'select'
    | 'multiselect'
    | 'reference';
  description?: string | null;
  options?: Array<{ value: string; label: string }> | { target: string } | null;
  referenceTarget?: string | null;
  defaultValue?: unknown;
  isRequired?: boolean;
  isActive?: boolean;
  showInCard?: boolean;
  showInForm?: boolean;
  sortOrder?: number;
  archivedAt?: string | null;
  usageCount?: number;
}

/** Задача для in-memory мокирования `POST /tasks` и лент. */
export interface MockTask {
  id: number;
  title: string;
  description?: string | null;
  status?: string;
  priority?: string;
  dueDate?: string | null;
  assigneeId?: number | null;
  assignees?: Array<{ id: number; name?: string | null }>;
  managerId?: number | null;
  managerName?: string | null;
  observers?: Array<{ id: number; name?: string | null }>;
  authorId?: number | null;
  projectId?: number | null;
  entityType?: string | null;
  entityId?: number | null;
  typeId?: number | null;
  workspaceId?: number | null;
  stageId?: number | null;
  completedAt?: string | null;
  createdAt?: string;
}

export interface MockPurchaseBatch {
  id: number;
  number: string;
  kind?: 'purchase' | 'rfq';
  status?: 'draft' | 'pdf_generated' | 'sent' | 'closed' | 'cancelled';
  warehouseId?: number | null;
  warehouseName?: string | null;
  desiredDate?: string | null;
  supplierId?: number | null;
  supplierName?: string | null;
  supplierEmail?: string | null;
  buyerId?: number | null;
  buyerName?: string | null;
  totalAmount?: number;
  currency?: string;
  notes?: string | null;
  pdfGeneratedAt?: string | null;
  sentAt?: string | null;
  createdAt?: string;
  items?: MockPurchaseRequestItem[];
}

export interface MockAutomationRule {
  id: number;
  name: string;
  description?: string | null;
  entity: string;
  event: string;
  conditions: AutomationConditions;
  actions: AutomationAction[];
  isActive?: boolean;
  priority?: number;
  stopOnMatch?: boolean;
  runOnce?: boolean;
  legalEntityId?: number | null;
  createdByUserId?: number | null;
  version?: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockAutomationLog {
  id: number;
  ruleId: number;
  entity: string;
  entityId: number;
  event: string;
  status: 'success' | 'partial' | 'failed' | 'skipped';
  matchedConditions: boolean;
  actionsResult: Array<Record<string, unknown>>;
  causationChain?: number[];
  triggeredByType?: 'user' | 'system' | 'schedule';
  triggeredByUserId?: number | null;
  jobId?: number | null;
  createdAt?: string;
}

export interface MockDepartment {
  id: number;
  name: string;
  code?: string | null;
  isActive?: boolean;
}

export interface MockStaffPositionInput {
  id?: number;
  name: string;
  code: string;
  departmentId?: number | null;
  departmentName?: string | null;
  salaryMinKopecks?: number;
  salaryMaxKopecks?: number;
  rate?: string;
  status?: 'active' | 'archived';
  statusLabel?: string;
  sortOrder?: number;
}

export interface MockStaffUnitInput {
  id?: number;
  positionId: number;
  positionName?: string | null;
  departmentId?: number | null;
  employeeId?: number | null;
  employeeName?: string | null;
  rate?: string;
  salaryKopecks?: number;
  startDate: string;
  endDate?: string | null;
  isActive?: boolean;
}

export interface MockPayrollCalendarOptions {
  /** Источник, который вернёт source-preview/sync. */
  source?: string;
  /** Прогнозный календарь (показывать предупреждение). */
  forecast?: boolean;
  /** Даты конфликтов с ручными правками. */
  conflicts?: string[];
  /** Имитировать недоступность источников (503). */
  previewError?: boolean;
  /** Изначально пустой календарь (кнопка загрузки). */
  empty?: boolean;
}

export interface MockSickLeave {
  id: number;
  employeeId: number;
  certificateNumber: string;
  issueDate?: string;
  startDate: string;
  endDate: string;
  cause?: 'general_illness' | 'work_injury' | 'childcare' | 'other';
  status?: 'draft' | 'approved' | 'cancelled';
  manualEarningsYear1Kopecks?: number | null;
  manualEarningsYear2Kopecks?: number | null;
  insuranceExperienceMonthsOverride?: number | null;
  breakdown?: Record<string, unknown> | null;
  warnings?: string[];
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockDealItemSeed {
  id?: number;
  /** По умолчанию 1. */
  dealId?: number;
  productId?: number | null;
  name: string;
  unit?: string;
  quantity: string | number;
  /** Копейки. */
  price: number;
  /** Скидка позиции, % (0..100). */
  discountPercent?: number;
  vatRate?: number | null;
  sortOrder?: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface MockDealCommentSeed {
  id?: number;
  /** По умолчанию 1. */
  dealId?: number;
  content: string;
  authorId?: number | null;
  createdAt?: string;
}

export interface MockDocumentTemplateSeed {
  /** Числовой id пользовательского шаблона или строковый id встроенного. */
  id?: number | string;
  name: string;
  documentType: string;
  documentTypeLabel?: string;
  fileName?: string;
  /** Исходное имя файла встроенного шаблона (отображается вместо fileName). */
  originalName?: string | null;
  mimeType?: string;
  size?: number;
  isActive?: boolean;
  /** Признак встроенного шаблона (в ответе API — isBuiltin/builtin). */
  isBuiltin?: boolean;
  builtin?: boolean;
  uploadedBy?: string;
  createdAt?: string;
  updatedAt?: string | null;
}

export type DocumentTemplateErrorAction = 'create' | 'replace' | 'update' | 'delete' | 'download';

/** Демо-справочник плейсхолдеров (совпадает по форме с GET /document-templates/placeholders). */
const DEFAULT_DOCUMENT_TEMPLATE_PLACEHOLDERS: PlaceholdersCatalog = {
  invoice: [
    {
      key: 'document.number',
      label: 'Номер счёта',
      description: 'Номер документа.',
      example: 'INV-2026-0142',
    },
    {
      key: 'document.issued_at',
      label: 'Дата выставления',
      description: 'Дата выставления счёта.',
      example: '01.10.2026',
    },
    {
      key: 'document.due_at',
      label: 'Дата оплаты',
      description: 'Срок оплаты по счёту.',
      example: '15.10.2026',
    },
    {
      key: 'legal_entity.name',
      label: 'Наименование юрлица',
      description: 'Наименование компании-поставщика.',
      example: 'ООО «Финик»',
    },
    {
      key: 'legal_entity.inn',
      label: 'ИНН юрлица',
      description: 'ИНН поставщика.',
      example: '7701234567',
    },
    {
      key: 'counterparty.name',
      label: 'Контрагент',
      description: 'Наименование контрагента.',
      example: 'ООО «Ромашка»',
    },
    {
      key: 'invoice.qr_code',
      label: 'QR-код счёта',
      description: 'QR-код с реквизитами счёта.',
      example: 'PNG data URI',
    },
    {
      key: 'amount.total',
      label: 'Сумма',
      description: 'Сумма документа с разделителями.',
      example: '1 234,56 ₽',
    },
    {
      key: 'amount.paid',
      label: 'Оплачено',
      description: 'Оплаченная сумма.',
      example: '500,00 ₽',
    },
    {
      key: 'tax.vat_title',
      label: 'Название налога',
      description: 'Короткое название налога.',
      example: 'НДС',
    },
    {
      key: 'payment.link',
      label: 'Ссылка на оплату',
      description: 'Ссылка на оплату счёта.',
      example: 'https://pay.example/1',
    },
    {
      key: 'generated_at',
      label: 'Дата формирования',
      description: 'Момент выгрузки документа в PDF (не дата документа; для даты используйте document.issued_at).',
      example: '05.10.2026 14:30',
    },
  ],
  act: [
    {
      key: 'document.number',
      label: 'Номер акта',
      description: 'Номер акта выполненных работ.',
      example: 'ACT-2026-0007',
    },
    {
      key: 'document.issued_at',
      label: 'Дата акта',
      description: 'Дата подписания акта.',
      example: '01.10.2026',
    },
    {
      key: 'legal_entity.name',
      label: 'Наименование юрлица',
      description: 'Наименование компании-поставщика.',
      example: 'ООО «Финик»',
    },
    {
      key: 'counterparty.name',
      label: 'Контрагент',
      description: 'Наименование контрагента.',
      example: 'ООО «Ромашка»',
    },
    {
      key: 'amount.total',
      label: 'Сумма',
      description: 'Сумма акта.',
      example: '1 234,56 ₽',
    },
    {
      key: 'generated_at',
      label: 'Дата формирования',
      description: 'Момент выгрузки документа в PDF (не дата документа; для даты используйте document.issued_at).',
      example: '05.10.2026 14:30',
    },
  ],
  contract: [
    {
      key: 'document.number',
      label: 'Номер договора',
      description: 'Номер договора.',
      example: 'Д-2026-001',
    },
    {
      key: 'document.issued_at',
      label: 'Дата договора',
      description: 'Дата заключения договора.',
      example: '01.01.2026',
    },
    {
      key: 'contract.date',
      label: 'Дата договора',
      description: 'Дата заключения договора.',
      example: '01.01.2026',
    },
    {
      key: 'counterparty.name',
      label: 'Контрагент',
      description: 'Наименование контрагента.',
      example: 'ООО «Ромашка»',
    },
    {
      key: 'amount.total',
      label: 'Сумма',
      description: 'Сумма договора.',
      example: '1 234,56 ₽',
    },
    {
      key: 'generated_at',
      label: 'Дата формирования',
      description: 'Момент выгрузки документа в PDF (не дата документа; для даты используйте document.issued_at).',
      example: '05.10.2026 14:30',
    },
  ],
};

export interface MockUisCallLogSeed {
  id?: number;
  externalCallId?: string;
  direction?: 'in' | 'out';
  directionLabel?: string;
  status?: 'ringing' | 'answered' | 'completed' | 'missed' | 'failed';
  statusLabel?: string;
  fromNumber?: string | null;
  toNumber?: string | null;
  startedAt?: string | null;
  endedAt?: string | null;
  durationSeconds?: number;
  recordingUrl?: string | null;
  counterpartyId?: number | null;
  contactId?: number | null;
  dealId?: number | null;
  employeeUserId?: number | null;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface ApiMockOptions {
  wallets?: MockWallet[];
  categories?: MockCategory[];
  projects?: MockProject[];
  invoices?: MockInvoice[];
  /** Позиции счетов (in-memory; можно также задавать в `invoices[].items`). */
  invoiceItems?: MockInvoiceItemInput[];
  /** Платежи по счетам (in-memory). */
  invoicePayments?: MockInvoicePaymentSeed[];
  /** Счета-фактуры (GET/POST /vat-invoices, in-memory). */
  invoiceVatInvoices?: MockVatInvoiceSeed[];
  /** Документы реестра (GET/POST /documents, /documents/generate). */
  documents?: MockDocumentSeed[];
  /** Записи аудита (GET /audit/entities/{type}/{id}/history). */
  auditEntries?: MockAuditEntrySeed[];
  /** Ответ GET /reports/payment-calendar (для e2e платёжного календаря). */
  paymentCalendar?: {
    rows?: Array<{
      date: string;
      openingBalance: number;
      inflow: number;
      outflow: number;
      closingBalance: number;
    }>;
    totals?: {
      openingBalance: number;
      totalInflow: number;
      totalOutflow: number;
      closingBalance: number;
    };
    meta?: {
      openingBalanceDate?: string;
      actualBalance?: number;
      actualBalanceDate?: string;
      baseCurrency?: string;
      wallets?: Array<{
        id: number;
        name: string;
        currency: string;
        balance: number;
        balanceBase: number;
        isActive: boolean;
      }>;
      warnings?: string[];
    };
  };
  paymentCalendarError?: boolean;
  /** Плановые платежи для GET /scheduled-payments. */
  scheduledPayments?: Array<Record<string, unknown>>;
  /** Имитировать ошибку загрузки полной записи аудита (GET /audit/{id}). */
  auditDetailError?: boolean;
  /** Задержка GET /invoices/{id} для проверки скелетона. */
  invoiceDetailDelayMs?: number;
  /** Ошибка загрузки карточки счёта (503). */
  invoiceDetailError?: boolean;
  /** Ошибка загрузки позиций счёта (503). */
  invoiceItemsError?: boolean;
  /** Ошибка загрузки платежей счёта (503). */
  invoicePaymentsError?: boolean;
  /** Ошибка загрузки реестра документов в карточке счёта (503). */
  invoiceDocumentsError?: boolean;
  /** Ошибка загрузки счетов-фактур в карточке счёта (503). */
  invoiceVatError?: boolean;
  /** Ошибка загрузки истории счёта (503). */
  invoiceHistoryError?: boolean;
  /** Ошибка скачивания PDF по счёту (503). */
  invoicePdfError?: boolean;
  /** PDF-эндпоинты возвращают 422 «шаблон не выбран» без доступных шаблонов. */
  documentTemplateMissing?: boolean;
  transactions?: MockTransaction[];
  products?: MockProduct[];
  productFolders?: MockProductFolder[];
  stockBalances?: MockStockBalance[];
  stockMovements?: MockStockMovement[];
  warehouses?: MockWarehouse[];
  /** Приёмки товаров на склад (in-memory CRUD + проведение). */
  stockReceipts?: MockStockReceipt[];
  /** Вложения документов (in-memory upload/meta/delete/download). */
  attachments?: MockAttachment[];
  stockBalancesError?: boolean;
  stockMovementsError?: boolean;
  inventoryValuationError?: boolean;
  /** Имитировать недоступность списка товаров (503) для e2e состояния ошибки. */
  productsError?: boolean;
  /** Имитировать недоступность списка приёмок (503). */
  stockReceiptsError?: boolean;
  /** Имитировать недоступность карточки приёмки (503). */
  stockReceiptError?: boolean;
  /** Имитировать недоступность списка вложений (503). */
  attachmentsError?: boolean;
  purchaseRequests?: MockPurchaseRequest[];
  purchaseBatches?: MockPurchaseBatch[];
  /** Типы задач (in-memory, мутируют POST/PATCH/DELETE `/task-types`). */
  taskTypes?: MockTaskType[];
  /** Рабочие пространства задач (in-memory, мутируют POST/PATCH/DELETE `/task-workspaces`). */
  taskWorkspaces?: MockTaskWorkspace[];
  /** Стадии задач по пространствам (in-memory, мутируют `/task-stages`). */
  taskStages?: MockTaskStage[];
  /** Пользовательские поля сделок (in-memory CRUD `/deal-custom-fields`). */
  dealCustomFields?: MockDealCustomField[];
  /** Пользовательские поля контактов (in-memory CRUD `/contact-custom-fields`). */
  contactCustomFields?: MockDealCustomField[];
  /** Пользовательские поля контрагентов (in-memory CRUD `/counterparty-custom-fields`). */
  counterpartyCustomFields?: MockDealCustomField[];
  /** Значения custom-полей сделки 1 из `GET /deals/1`. */
  dealCustomFieldValues?: Record<string, unknown>;
  /** Переопределения полей детальной карточки сделки 1. */
  dealDetail?: Record<string, unknown>;
  /** Позиции сделки (in-memory CRUD `/deals/{id}/items`). */
  dealItems?: MockDealItemSeed[];
  /** Комментарии сделки (in-memory POST `/deals/{id}/comments`). */
  dealComments?: MockDealCommentSeed[];
  /** Переопределить историю сделки (по умолчанию — демо-события для сделки 1). */
  dealHistory?: Array<Record<string, unknown>>;
  /** Ошибки/задержки загрузки разделов карточки сделки. */
  dealDetailDelayMs?: number;
  dealDetailError?: boolean;
  dealFeedError?: boolean;
  dealHistoryError?: boolean;
  dealItemsError?: boolean;
  dealItemsSaveError?: boolean;
  dealPaymentsError?: boolean;
  /** Шаблоны документов (GET /document-templates); по умолчанию — DOCX для счёта/акта/договора. */
  documentTemplates?: MockDocumentTemplateSeed[];
  documentTemplatesError?: boolean;
  /** Справочник плейсхолдеров (GET /document-templates/placeholders); по умолчанию — демо-набор. */
  documentTemplatesPlaceholders?: PlaceholdersCatalog;
  documentTemplatesPlaceholdersError?: boolean;
  /** Задержка ответа GET /document-templates (мс) для проверки скелетона. */
  documentTemplatesDelayMs?: number;
  /** Задержка ответа GET /document-templates/placeholders (мс). */
  documentTemplatesPlaceholdersDelayMs?: number;
  /** Серверный лимит perPage для GET /document-templates (имитация постраничной загрузки). */
  documentTemplatesMaxPerPage?: number;
  /** Точечные ошибки мутаций/скачивания шаблонов (500). */
  documentTemplateErrors?: Partial<Record<DocumentTemplateErrorAction, boolean>>;
  /** Переопределить роли в GET /auth/me (e2e-сценарии RBAC). */
  roles?: string[];
  /** Переопределить permissions в GET /auth/me (e2e-сценарии RBAC). */
  permissions?: string[];
  /** Журнал звонков UIS и текущий внутренний номер для слотов сделки. */
  uisCallLogs?: MockUisCallLogSeed[];
  uisMe?: Record<string, unknown>;
  uisCallLogsError?: boolean;
  uisCallbackError?: boolean;
  /** Задачи (in-memory, мутируют POST `/tasks`). */
  tasks?: MockTask[];
  counterparties?: Array<{
    id: number;
    name: string;
    inn?: string | null;
    kpp?: string | null;
    ogrn?: string | null;
    accountNumber?: string | null;
    phone?: string | null;
    email?: string | null;
    isCustomer?: boolean;
    isSupplier?: boolean;
    responsibleUserId?: number | null;
    responsibleUserName?: string | null;
    isAvailableForAll?: boolean;
    syncedAt?: string | null;
    dadataSyncedAt?: string | null;
    status?: string;
    legalEntityId?: number | null;
    customFields?: Record<string, unknown>;
  }>;
  contacts?: Array<{
    id: number;
    fullName: string;
    counterpartyId?: number | null;
    customFields?: Record<string, unknown>;
  }>;
  /** Имитировать ошибку загрузки справочника контрагентов (503). */
  counterpartiesError?: boolean;
  /** Курс конвертации pair (USD->RUB на выбранную дату). */
  conversionRate?: number | null;
  /** Куда записываются URL запросов — удобно для ассертов в тестах. */
  requestLog?: string[];
  /** Состояние модулей, возвращаемое в GET /auth/me. */
  modules?: Record<string, boolean>;
  /** Обращения Imbox для e2e сценариев ленты и свойств. */
  imboxConversations?: Array<Record<string, unknown>>;
  /** Сообщения Imbox (in-memory, мутируют POST /wazzup/message). */
  imboxMessages?: Array<Record<string, unknown>>;
  /** Участники Imbox для предзаполнения формы клиента. */
  imboxParticipants?: Array<Record<string, unknown>>;
  /** Ошибка webhook Wazzup для e2e-сценария настроек. */
  wazzupWebhookError?: string | null;
  /** Настройки мока внешнего производственного календаря. */
  payrollCalendar?: MockPayrollCalendarOptions;
  /** Больничные листы для in-memory мока `/payroll/sick-leaves`. */
  sickLeaves?: MockSickLeave[];
  /** Справочник подразделений (GET /departments). */
  departments?: MockDepartment[];
  /** Штатные должности (in-memory CRUD `/staff-positions`). */
  staffPositions?: MockStaffPositionInput[];
  /** Штатные единицы (in-memory CRUD `/staff-units`). */
  staffUnits?: MockStaffUnitInput[];
  /** Правила автоматизации CRM (in-memory, мутируют POST/PATCH). */
  automationRules?: MockAutomationRule[];
  /** Журнал срабатываний автоматизации. */
  automationLogs?: MockAutomationLog[];
  /** Имитировать недоступность списка правил (503) для e2e состояния ошибки. */
  automationRulesError?: boolean;
  /** Имитировать ошибку dry-run теста (500). */
  automationDryRunError?: boolean;
  /** Переопределить ответ dry-run теста (например, matched:false). */
  automationDryRunResult?: Record<string, unknown>;
  /** Отсутствия для in-memory мока `/absences` (CRUD + календарь). */
  absences?: MockAbsence[];
  /** Типы отсутствий для in-memory мока `/absence-types`. */
  absenceTypes?: MockAbsenceType[];
  /** Имитировать недоступность списка типов отсутствий (503). */
  absenceTypesError?: boolean;
  /** Настройки системы для in-memory мока `/settings`. */
  settings?: Array<Record<string, unknown>>;
  /** Настройки нумерации документов (GET /document-numbering). */
  documentNumbering?: Array<Record<string, unknown>>;
  /** Имитировать ошибку загрузки списка транзакций (503). */
  transactionsError?: boolean;
  /** Переопределить ответы `/reports/income-statement` (или функцию от URL). */
  reportIncomeStatement?: Record<string, unknown> | ((url: URL) => Record<string, unknown>);
  /** Имитировать ошибку загрузки P&L (503). */
  reportIncomeStatementError?: boolean;
  /** Задержка ответа P&L для e2e проверки загрузки/обновления. */
  reportIncomeStatementDelayMs?: number;
  /** Переопределить ответы `/reports/customer-profitability` (или функцию от URL). */
  reportCustomerProfitability?: Record<string, unknown> | ((url: URL) => Record<string, unknown>);
  /** Переопределить ответы `/reports/customer-cohorts` (или функцию от URL). */
  reportCustomerCohorts?: Record<string, unknown> | ((url: URL) => Record<string, unknown>);
  /** Имитировать ошибку загрузки рентабельности клиентов (503). */
  reportCustomerProfitabilityError?: boolean;
  /** Имитировать ошибку загрузки когорт (503). */
  reportCustomerCohortsError?: boolean;
  /** Налоговые профили для in-memory мока `/tax/profiles`. */
  taxProfiles?: Array<Record<string, unknown>>;
  /** Правила налогового календаря для in-memory мока `/tax/calendar/rules`. */
  taxRules?: Array<Record<string, unknown>>;
  /** Налоговые обязательства для in-memory мока `/tax/calendar`. */
  taxObligations?: Array<Record<string, unknown>>;
  /** Процессы Supervisor для вкладки «Supervisor» в аудите. */
  supervisorProcesses?: Array<Record<string, unknown>>;
  /** Содержимое activity-лога Supervisor. */
  supervisorActivityLog?: string;
  /** Логи процессов Supervisor по имени: stdout/stderr. */
  supervisorProcessLogs?: Record<string, { stdout?: string; stderr?: string }>;
  /** Имитировать недоступность Supervisor (503) для e2e состояния ошибки. */
  supervisorError?: boolean;
}

/** Префиксы путей, на которые роль отвечает 403 (зеркало RbacService::DEFAULT_ROLES). */
const DENIED_PREFIXES: Record<DemoRole, string[]> = {
  admin: [],
  manager: [
    '/users',
    '/rbac/',
    '/settings',
    '/notification-rules',
    '/export',
    '/audit',
    '/currency',
    '/vat-invoice',
    '/1c/',
    '/tax/',
    '/payroll',
    '/reports/income-statement',
    '/reports/cash-flow',
    '/reports/balance-sheet',
    '/reports/receivables',
    '/reports/payables',
    '/reports/aging',
    '/reports/vat',
    '/reports/payroll',
    '/reports/inventory-valuation',
  ],
  accountant: [
    '/imports',
    '/users',
    '/rbac/',
    '/settings',
    '/notification-rules',
    '/audit',
    '/wallets',
    '/categories',
    '/transactions',
    '/budgets',
    '/recurring-rules',
    '/products',
    '/warehouses',
    '/stock-movements',
    '/stock/',
    '/reports/payment-calendar',
  ],
};

function isDenied(pathname: string, role: DemoRole, method = 'GET'): boolean {
  // `/currency/codes` — read-only справочник для селектов, доступен manager/accountant.
  if (pathname === '/currency/codes') return false;
  // Бухгалтер читает историю изменений счёта (вкладка «История»), но не общий аудит.
  if (
    role === 'accountant' &&
    method === 'GET' &&
    /^\/audit\/entities\/[^/]+\/[^/]+\/history$/.test(pathname)
  ) {
    return false;
  }
  // Бухгалтер ведёт счета, документы и вложения только на чтение.
  if (
    role === 'accountant' &&
    method !== 'GET' &&
    (pathname === '/invoices' ||
      pathname.startsWith('/invoices/') ||
      pathname === '/documents' ||
      pathname.startsWith('/documents/') ||
      pathname === '/vat-invoices' ||
      pathname.startsWith('/vat-invoices/') ||
      pathname === '/attachments' ||
      pathname.startsWith('/attachments/'))
  ) {
    return true;
  }
  // CRM-сделки: бухгалтер только читает карточки, ленту, историю, платежи и проводки.
  if (
    role === 'accountant' &&
    method !== 'GET' &&
    (pathname === '/deals' ||
      pathname.startsWith('/deals/') ||
      pathname.startsWith('/deal-pipelines') ||
      pathname.startsWith('/deal-stages') ||
      pathname.startsWith('/deal-types') ||
      pathname.startsWith('/deal-tags') ||
      pathname.startsWith('/deal-custom-fields'))
  ) {
    return true;
  }
  // Типы задач и пространства: чтение — всем рабочим ролям, мутации — только admin.
  if (pathname.startsWith('/task-types') && method !== 'GET' && role !== 'admin') return true;
  if (pathname.startsWith('/task-workspaces') && method !== 'GET' && role !== 'admin') return true;
  if (pathname.startsWith('/task-stages') && method !== 'GET' && role !== 'admin') return true;
  // Отсутствия: accountant только читает; справочник типов меняет admin.
  if (pathname.startsWith('/absences') && method !== 'GET' && role === 'accountant') return true;
  // Штатное расписание: accountant только читает, manager и admin управляют.
  if (
    (pathname.startsWith('/staff-positions') ||
      pathname.startsWith('/staff-units') ||
      pathname.startsWith('/staffing/')) &&
    role === 'accountant' &&
    method !== 'GET'
  ) {
    return true;
  }
  if (pathname.startsWith('/absence-types') && method !== 'GET' && role !== 'admin') return true;
  // Бухгалтер читает приёмки товаров и их вложения, но не остальные складские маршруты.
  if (
    role === 'accountant' &&
    method === 'GET' &&
    (pathname === '/stock/receipts' ||
      pathname === '/stock/receipts/export' ||
      /^\/stock\/receipts\/\d+$/.test(pathname))
  ) {
    return false;
  }
  if (pathname.startsWith('/crm/automation')) {
    if (role === 'admin') return false;
    if (role === 'accountant') return true;
    // manager: чтение, dry-run, ручной запуск и собственный черновик.
    if (method === 'GET') return false;
    if (pathname.endsWith('/test') || pathname.endsWith('/run')) return false;
    if (pathname === '/crm/automation/draft') return false;
    return true;
  }
  // Производственный календарь: manager получает все календарные маршруты,
  // accountant — только чтение; source-preview требует sync-права.
  if (/^\/payroll\/calendars\/\d{4}(?:\/(?:bulk|reset|sync|source-preview))?$/.test(pathname)) {
    if (pathname.endsWith('/source-preview')) return role !== 'admin' && role !== 'manager';
    if (role === 'accountant' && method !== 'GET') return true;
    return false;
  }
  return DENIED_PREFIXES[role].some((prefix) => pathname.startsWith(prefix));
}

/**
 * Права действий из `/auth/me` (подмножество RBAC-маршрутов, важное для UI).
 * admin не нуждается в списке: `hasPermission` даёт ему полный доступ.
 */
const ROLE_PERMISSIONS: Record<DemoRole, string[]> = {
  admin: [],
  manager: [
    'task-type/index',
    'task-workspace/index',
    'task-stage/index',
    'absence/create',
    'absence/update',
    'absence/delete',
    'absence-type/index',
    'product/create',
    'inventory/movement-create',
    'stock/receipt-index',
    'stock/receipt-view',
    'stock/receipt-export',
    'purchase-request/create',
    'purchase-request/update',
    'purchase-request/delete',
    'purchase-request/approve',
    'purchase-request/reject',
    'purchase-request/cancel',
    'purchase-batch/create',
    'purchase-batch/pdf',
    'purchase-batch/email',
    'purchase-batch/mark-sent',
    'crm-automation/rule-test',
    'crm-automation/rule-run',
    'payroll-calendar/view',
    'payroll-calendar/update',
    'payroll-calendar/bulk',
    'payroll-calendar/reset',
    'payroll-calendar/sync',
    'staff-position/index',
    'staff-position/view',
    'staff-position/create',
    'staff-position/update',
    'staff-position/delete',
    'staff-unit/index',
    'staff-unit/view',
    'staff-unit/create',
    'staff-unit/update',
    'staff-unit/delete',
    'staff-unit/release',
    'staffing/coverage',
    // Счета и связанные сущности: менеджер ведёт счёт, позиции, платежи и документы.
    'invoice/index',
    'invoice/create',
    'invoice/view',
    'invoice/update',
    'invoice/delete',
    'invoice/send',
    'invoice/cancel',
    'invoice/payments',
    'invoice/payments-list',
    'invoice/outstanding',
    'invoice/pdf',
    'invoice/act-pdf',
    'invoice-item/index',
    'invoice-item/create',
    'invoice-item/update',
    'invoice-item/delete',
    'invoice-item/replace',
    'document/index',
    'document/view',
    'document/pdf',
    'document/generate',
    'contract/index',
    'contract/view',
    'contract/pdf',
    'attachment/index',
    'attachment/view',
    'attachment/create',
    'attachment/delete',
    'product/index',
    'counterparty/index',
    'counterparty/view',
  ],
  accountant: [
    'tax-profile/index',
    'tax-profile/view',
    'task-type/index',
    'task-workspace/index',
    'task-stage/index',
    'purchase-request/approve',
    'purchase-request/reject',
    // Приёмки товаров: бухгалтер только читает/экспортирует (без права создания).
    'stock/receipt-index',
    'stock/receipt-view',
    'stock/receipt-export',
    // ФОТ: бухгалтер читает и ведёт операционные документы (префикс payroll/
    // в RBAC), но политики и календарь только читает.
    'payroll/index',
    'payroll/create',
    'payroll/calculate',
    'payroll/update',
    'payroll/pay',
    'payroll/cancel',
    'payroll/delete',
    'payroll/recalculate',
    'payroll/debt/index',
    'payroll/employee-history/index',
    'payroll/adjustment/index',
    'payroll/adjustment/create',
    'payroll/adjustment/update',
    'payroll/adjustment/delete',
    'payroll/profile/view',
    'payroll/profile/update',
    'payroll/sick-leave/index',
    'payroll/sick-leave/create',
    'payroll/sick-leave/update',
    'payroll/sick-leave/delete',
    'payroll/sick-leave/approve',
    'payroll/sick-leave/cancel',
    'payroll/sick-leave/calculate',
    'payroll/vacation/index',
    'payroll/vacation/create',
    'payroll/vacation/update',
    'payroll/vacation/delete',
    'payroll/vacation/approve',
    'payroll/vacation/pay',
    'payroll/vacation/cancel',
    'payroll/vacation/calculate',
    'payroll/benefit/index',
    'payroll/benefit/create',
    'payroll/benefit/update',
    'payroll/benefit/delete',
    'payroll/benefit/approve',
    'payroll/benefit/pay',
    'payroll/benefit/cancel',
    'payroll/benefit/calculate',
    'payroll/severance/index',
    'payroll/severance/create',
    'payroll/severance/update',
    'payroll/severance/delete',
    'payroll/severance/approve',
    'payroll/severance/pay',
    'payroll/severance/cancel',
    'payroll/severance/calculate',
    'payroll/enforcement-document/index',
    'payroll/enforcement-document/create',
    'payroll/enforcement-document/view',
    'payroll/enforcement-document/update',
    'payroll/enforcement-document/delete',
    'payroll/enforcement/withholding/index',
    'payroll/enforcement/withholding/transfer',
    'payroll/enforcement/register',
    'payroll/tax-report/6-ndfl',
    'payroll/tax-report/2-ndfl',
    'payroll/tax-report/6-ndfl-export',
    'payroll/tax-report/2-ndfl-export',
    'payroll/tax-report/export/index',
    'payroll-policy/index',
    'payroll-policy/view',
    'payroll-policy/current',
    'payroll-calendar/view',
    'report/payroll',
    'staff-position/index',
    'staff-position/view',
    'staff-unit/index',
    'staff-unit/view',
    'staffing/coverage',
    // Счета и связанные сущности: бухгалтер только читает и печатает.
    'invoice/index',
    'invoice/view',
    'invoice-item/index',
    'invoice/payments-list',
    'invoice/outstanding',
    'invoice/pdf',
    'invoice/act-pdf',
    'document/index',
    'document/view',
    'document/pdf',
    'vat-invoice/index',
    'vat-invoice/pdf',
    'contract/index',
    'contract/view',
    'contract/pdf',
    'attachment/index',
    'attachment/view',
    'audit/history',
    'counterparty/index',
    'counterparty/view',
  ],
};

function json(route: Route, status: number, body: unknown): Promise<void> {
  return route.fulfill({
    status,
    contentType: 'application/json',
    body: JSON.stringify(body),
  });
}

function ok(route: Route, data: unknown): Promise<void> {
  return json(route, 200, { status: 'success', data });
}

const LIST = (items: unknown[] = []) => ({ items, total: items.length, page: 1, perPage: 50, pages: 1 });

/** Числовые id демо-пользователей для фильтра `mine` и очереди согласования. */
const ROLE_USER_ID: Record<DemoRole, number> = {
  admin: 1,
  manager: 2,
  accountant: 3,
};

const REQUEST_STATUS_LABELS: Record<MockPurchaseRequest['status'], string> = {
  new: 'Новая',
  approved: 'Согласована',
  rejected: 'Отклонена',
  in_procurement: 'В закупке',
  closed: 'Закрыта',
  cancelled: 'Отменена',
};

const PRIORITY_LABELS: Record<NonNullable<MockPurchaseRequest['priority']>, string> = {
  low: 'Низкий',
  normal: 'Обычный',
  high: 'Высокий',
  urgent: 'Срочный',
};

const BATCH_STATUS_LABELS: Record<NonNullable<MockPurchaseBatch['status']>, string> = {
  draft: 'Черновик',
  pdf_generated: 'PDF сформирован',
  sent: 'Отправлена',
  closed: 'Закрыта',
  cancelled: 'Отменена',
};

const BATCH_KIND_LABELS: Record<NonNullable<MockPurchaseBatch['kind']>, string> = {
  purchase: 'Закупка',
  rfq: 'Запрос предложений',
};

function presentMockRequestItem(
  item: MockPurchaseRequestItem,
  products: MockProduct[],
): Record<string, unknown> {
  const product = item.productId === null
    ? undefined
    : products.find((candidate) => candidate.id === item.productId);
  const procuredQuantity = item.procuredQuantity ?? 0;
  const totalAmount = item.quantity * item.estimatedUnitPrice;

  return {
    id: item.id,
    purchaseRequestId: 0,
    productId: item.productId,
    productSku: item.productSku ?? product?.sku ?? null,
    productName: item.productName ?? product?.name ?? null,
    quantity: item.quantity,
    unit: item.unit ?? product?.unit ?? 'шт',
    estimatedUnitPrice: item.estimatedUnitPrice,
    vatRate: item.vatRate ?? product?.vatRate ?? null,
    totalAmount,
    note: item.note ?? null,
    procuredQuantity,
    remainingQuantity: Math.max(0, item.quantity - procuredQuantity),
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
  };
}

function presentMockRequest(
  request: MockPurchaseRequest,
  products: MockProduct[],
): Record<string, unknown> {
  const priority = request.priority ?? 'normal';
  const items: Array<Record<string, unknown>> = (request.items ?? []).map((item) => {
    const presented = presentMockRequestItem(item, products);
    return { ...presented, purchaseRequestId: request.id };
  });
  const totalAmount = request.totalAmount
    ?? items.reduce((sum, item) => sum + Number(item['totalAmount']), 0);
  const approvalStatus =
    request.status === 'new'
      ? 'pending'
      : request.status === 'rejected'
        ? 'rejected'
        : request.status === 'cancelled'
          ? 'cancelled'
          : 'approved';

  return {
    id: request.id,
    number: request.number,
    status: request.status,
    statusLabel: REQUEST_STATUS_LABELS[request.status],
    priority,
    priorityLabel: PRIORITY_LABELS[priority],
    requestedByUserId: request.requestedByUserId ?? ROLE_USER_ID.manager,
    requestedByName: request.requestedByName ?? 'Борисов Борис',
    departmentId: null,
    departmentName: null,
    projectId: null,
    projectName: null,
    justification: request.justification ?? null,
    totalAmount,
    currency: request.currency ?? 'RUB',
    decidedByUserId: request.status === 'new' ? null : ROLE_USER_ID.admin,
    decidedByName: request.status === 'new' ? null : 'Абрамов Алексей',
    decidedAt: request.status === 'new' ? null : '2026-01-02T00:00:00+00:00',
    createdAt: request.createdAt ?? '2026-01-01T00:00:00+00:00',
    updatedAt: null,
    items,
    approvals: [
      {
        id: request.id * 10,
        purchaseRequestId: request.id,
        step: 1,
        status: approvalStatus,
        statusLabel:
          approvalStatus === 'pending'
            ? 'Ожидает решения'
            : approvalStatus === 'rejected'
              ? 'Отклонено'
              : approvalStatus === 'cancelled'
                ? 'Отменено'
                : 'Согласовано',
        decidedByUserId: approvalStatus === 'pending' ? null : ROLE_USER_ID.admin,
        decidedByName: approvalStatus === 'pending' ? null : 'Абрамов Алексей',
        comment: null,
        decidedAt: approvalStatus === 'pending' ? null : '2026-01-02T00:00:00+00:00',
        createdAt: '2026-01-01T00:00:00+00:00',
        updatedAt: null,
      },
    ],
    currentApprovalStep: request.status === 'new' ? 1 : null,
    approvalStepsTotal: 1,
  };
}

function presentMockBatch(
  batch: MockPurchaseBatch,
  products: MockProduct[],
): Record<string, unknown> {
  const kind = batch.kind ?? 'purchase';
  const status = batch.status ?? 'draft';
  const items = (batch.items ?? []).map((item) => {
    const presented = presentMockRequestItem(item, products);
    return {
      ...presented,
      id: item.id + 1000,
      purchaseBatchId: batch.id,
      purchaseRequestItemId: item.id,
      productId: item.productId,
      productSku: presented['productSku'],
      productName: presented['productName'],
      estimatedUnitPrice: item.estimatedUnitPrice,
      vatRate: item.vatRate ?? null,
      totalAmount: item.quantity * item.estimatedUnitPrice,
      note: item.note ?? null,
    };
  });
  const totalAmount = batch.totalAmount
    ?? items.reduce((sum, item) => sum + Number(item['totalAmount']), 0);

  return {
    id: batch.id,
    number: batch.number,
    kind,
    kindLabel: BATCH_KIND_LABELS[kind],
    status,
    statusLabel: BATCH_STATUS_LABELS[status],
    warehouseId: batch.warehouseId ?? null,
    warehouseName: batch.warehouseName ?? null,
    desiredDate: batch.desiredDate ?? null,
    supplierId: batch.supplierId ?? null,
    supplierName: batch.supplierName ?? null,
    supplierEmail: batch.supplierEmail ?? null,
    buyerId: batch.buyerId ?? ROLE_USER_ID.manager,
    buyerName: batch.buyerName ?? 'Борисов Борис',
    totalAmount,
    currency: batch.currency ?? 'RUB',
    notes: batch.notes ?? null,
    pdfGeneratedAt: batch.pdfGeneratedAt ?? null,
    sentAt: batch.sentAt ?? null,
    createdAt: batch.createdAt ?? '2026-01-03T00:00:00+00:00',
    updatedAt: null,
    items,
    requests: [],
  };
}

/** Правдоподобные ответы отчётов — дашборд читает агрегатные поля, а не items. */
const REPORT_DATA: Record<string, unknown> = {
  '/reports/income-statement': {
    income: 0,
    expense: 0,
    profit: 0,
    ebitda: 0,
    ebitdaMarginPercent: null,
    amortization: 0,
    taxes: 0,
    methodology: {
      amortizationIncluded: true,
      taxesIncluded: true,
      taxesBasis: 'cash',
      interestsIncluded: false,
    },
    incomeByCategory: [],
    expenseByCategory: [],
    warnings: [],
  },
  '/reports/balance-sheet': {
    assets: 0,
    liabilities: 0,
    equity: 0,
    baseCurrency: 'RUB',
    wallets: [],
    exchangeDifference: 0,
    warnings: [],
  },
  '/reports/cash-flow': { operating: 0, investing: 0, financing: 0, netChange: 0, warnings: [] },
  '/reports/receivables': { total: 0, byCounterparty: [], warnings: [] },
  '/reports/payables': { total: 0, byCounterparty: [], warnings: [] },
  '/reports/aging': { total: 0, buckets: {}, byCounterparty: [], warnings: [] },
  '/reports/anomalies': {
    items: [],
    frequency: [],
    summary: { checkedTransactions: 0, anomalies: 0, frequencyAnomalies: 0 },
  },
};

const AUTOMATION_FIELDS: Record<string, Record<string, Record<string, unknown>>> = {
  deal: {
    amount: { name: 'amount', label: 'Сумма (копейки)', type: 'money', operators: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'between', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: false, enumValues: null },
    title: { name: 'title', label: 'Название', type: 'string', operators: ['eq', 'neq', 'in', 'not_in', 'contains', 'not_contains', 'starts_with', 'ends_with', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: false, enumValues: null },
    status: { name: 'status', label: 'Статус', type: 'enum', operators: ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: false, enumValues: ['open', 'won', 'lost'] },
    stageId: { name: 'stageId', label: 'Этап', type: 'reference', operators: ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: false, enumValues: null },
    responsibleId: { name: 'responsibleId', label: 'Ответственный', type: 'reference', operators: ['eq', 'neq', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: true, enumValues: null },
    dueDate: { name: 'dueDate', label: 'Срок', type: 'date', operators: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'between', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: true, enumValues: null },
    'custom.priority': { name: 'custom.priority', label: 'Приоритет (custom)', type: 'enum', operators: ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null'], nullable: true, enumValues: ['low', 'normal', 'high'] },
  },
  invoice: {
    amount: { name: 'amount', label: 'Сумма (копейки)', type: 'money', operators: ['eq', 'gt', 'gte', 'lt', 'lte', 'between', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: false, enumValues: null },
    status: { name: 'status', label: 'Статус', type: 'enum', operators: ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'], nullable: false, enumValues: ['draft', 'sent', 'paid', 'overdue', 'cancelled'] },
    overdue: { name: 'overdue', label: 'Просрочен', type: 'boolean', operators: ['eq', 'neq', 'is_null', 'is_not_null', 'changed_from', 'changed_to'], nullable: false, enumValues: null },
  },
  contract: {
    amount: { name: 'amount', label: 'Сумма (копейки)', type: 'money', operators: ['eq', 'gt', 'gte', 'lt', 'lte', 'between', 'is_null', 'is_not_null', 'field_ref'], nullable: true, enumValues: null },
    status: { name: 'status', label: 'Статус', type: 'enum', operators: ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null', 'changed_from', 'changed_to'], nullable: false, enumValues: ['draft', 'active', 'expired', 'terminated'] },
    daysLeft: { name: 'daysLeft', label: 'Дней до истечения', type: 'integer', operators: ['eq', 'gt', 'gte', 'lt', 'lte', 'between', 'is_null', 'is_not_null'], nullable: true, enumValues: null },
  },
  counterparty: {
    name: { name: 'name', label: 'Название', type: 'string', operators: ['eq', 'neq', 'contains', 'is_null', 'is_not_null', 'changed_from', 'changed_to'], nullable: true, enumValues: null },
    status: { name: 'status', label: 'Статус', type: 'enum', operators: ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null'], nullable: false, enumValues: ['active', 'liquidating', 'liquidated', 'bankrupt'] },
  },
  scheduled_payment: {
    amount: { name: 'amount', label: 'Сумма (копейки)', type: 'money', operators: ['eq', 'gt', 'gte', 'lt', 'lte', 'between', 'is_null', 'is_not_null', 'field_ref'], nullable: false, enumValues: null },
    status: { name: 'status', label: 'Статус', type: 'enum', operators: ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null', 'changed_from', 'changed_to'], nullable: false, enumValues: ['planned', 'paid', 'overdue', 'cancelled'] },
    dueDate: { name: 'dueDate', label: 'Дата платежа', type: 'date', operators: ['eq', 'gt', 'gte', 'lt', 'lte', 'between', 'is_null', 'is_not_null'], nullable: false, enumValues: null },
  },
};

const AUTOMATION_ACTIONS = [
  {
    code: 'set_field',
    label: 'Установить поле',
    paramsSchema: { type: 'object', required: ['field', 'value'], properties: { field: { type: 'string' }, value: {} }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'create_task',
    label: 'Создать задачу',
    paramsSchema: { type: 'object', required: ['title'], properties: { title: { type: 'string', minLength: 1, maxLength: 255 }, description: { type: 'string' }, dueAt: { type: 'string' }, assigneeId: { type: ['integer', 'null'], minimum: 1 }, priority: { type: 'string', enum: ['low', 'normal', 'high', 'urgent'] }, taskTypeId: { type: ['integer', 'null'], minimum: 1 } }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'send_notification',
    label: 'Отправить уведомление',
    paramsSchema: { type: 'object', properties: { channel: { type: 'string', enum: ['in_app', 'email', 'telegram', 'webhook'] }, subject: { type: 'string', maxLength: 255 }, body: { type: 'string', maxLength: 10000 } }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'delay',
    label: 'Отложить выполнение',
    paramsSchema: { type: 'object', properties: { minutes: { type: 'integer', minimum: 0 }, hours: { type: 'integer', minimum: 0 }, days: { type: 'integer', minimum: 0 } }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'branch',
    label: 'Условное ветвление',
    paramsSchema: { type: 'object', required: ['if'], properties: { if: { type: ['array', 'object'] }, then: { type: 'array' }, else: { type: 'array' } }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'run_rule',
    label: 'Запустить другое правило',
    paramsSchema: { type: 'object', required: ['ruleId'], properties: { ruleId: { type: 'integer', minimum: 1 } }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'http_request',
    label: 'HTTP-запрос',
    paramsSchema: { type: 'object', required: ['url'], properties: { url: { type: 'string', minLength: 8 }, method: { type: 'string', enum: ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] }, headers: { type: 'object', additionalProperties: { type: 'string' } }, bodyTemplate: { type: 'string' } }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'custom_action',
    label: 'Пользовательское действие',
    paramsSchema: { type: 'object', properties: { note: { type: 'string' } }, additionalProperties: false },
    isEnabled: true,
  },
  {
    code: 'weird_action',
    label: 'Действие с JSON-схемой',
    paramsSchema: { oneOf: [{ type: 'object' }, { type: 'string' }] },
    isEnabled: true,
  },
];

const AUTOMATION_META = {
  entities: [
    { code: 'deal', label: 'Сделка', events: [
      { code: 'deal.created', label: 'Сделка создана' },
      { code: 'deal.stage_changed', label: 'Смена этапа сделки' },
      { code: 'deal.closed_won', label: 'Сделка успешно закрыта' },
      { code: 'deal.amount_changed', label: 'Изменение суммы сделки' },
    ] },
    { code: 'invoice', label: 'Счёт на оплату', events: [
      { code: 'invoice.created', label: 'Счёт создан' },
      { code: 'invoice.paid', label: 'Счёт оплачен' },
      { code: 'invoice.overdue', label: 'Счёт просрочен' },
    ] },
    { code: 'contract', label: 'Договор', events: [
      { code: 'contract.created', label: 'Договор создан' },
      { code: 'contract.expiring', label: 'Договор истекает' },
    ] },
    { code: 'counterparty', label: 'Контрагент', events: [
      { code: 'counterparty.created', label: 'Контрагент создан' },
      { code: 'counterparty.updated', label: 'Контрагент обновлён' },
    ] },
    { code: 'scheduled_payment', label: 'Плановый платёж', events: [
      { code: 'scheduled_payment.created', label: 'Плановый платёж создан' },
      { code: 'scheduled_payment.overdue', label: 'Плановый платёж просрочен' },
    ] },
  ],
  scheduleEvents: [
    { code: 'schedule.daily', label: 'Ежедневно по расписанию' },
    { code: 'schedule.weekly', label: 'Еженедельно по расписанию' },
    { code: 'schedule.monthly', label: 'Ежемесячно по расписанию' },
  ],
  operators: ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'not_in', 'contains', 'not_contains', 'starts_with', 'ends_with', 'is_null', 'is_not_null', 'between', 'changed_from', 'changed_to', 'field_ref'],
  operatorLabels: {
    eq: 'равно', neq: 'не равно', gt: 'больше', gte: 'больше или равно', lt: 'меньше', lte: 'меньше или равно',
    in: 'в списке', not_in: 'не в списке', contains: 'содержит', not_contains: 'не содержит',
    starts_with: 'начинается с', ends_with: 'заканчивается на', is_null: 'пусто', is_not_null: 'не пусто',
    between: 'между', changed_from: 'изменилось с', changed_to: 'изменилось на', field_ref: 'равно полю',
  },
  fieldTypes: ['string', 'text', 'integer', 'money', 'number', 'boolean', 'date', 'datetime', 'enum', 'reference'],
  fields: AUTOMATION_FIELDS,
  customFields: { deal: ['custom.priority'], invoice: [], contract: [], counterparty: [], scheduled_payment: [] },
  supportsCustomFields: true,
  actions: AUTOMATION_ACTIONS,
};

const AUTOMATION_TEMPLATES = [
  {
    code: 'deal-created-task',
    title: 'Новая сделка → задача',
    description: 'Создаёт задачу менеджеру при появлении сделки.',
    entity: 'deal',
    event: 'deal.created',
    conditions: [],
    actions: [{ type: 'create_task', params: { title: 'Взять сделку в работу' } }],
  },
  {
    code: 'deal-large-amount-notification',
    title: 'Крупная сделка → уведомление',
    description: 'Уведомляет о сделке суммой больше 1 млн ₽.',
    entity: 'deal',
    event: 'deal.created',
    conditions: [{ field: 'amount', operator: 'gt', value: 100_000_000 }],
    actions: [{ type: 'send_notification', params: { channel: 'in_app', subject: 'Крупная сделка' } }],
  },
];

function presentAutomationRule(rule: MockAutomationRule): Record<string, unknown> {
  return {
    id: rule.id,
    name: rule.name,
    description: rule.description ?? null,
    entity: rule.entity,
    event: rule.event,
    conditions: rule.conditions,
    actions: rule.actions,
    isActive: rule.isActive ?? true,
    priority: rule.priority ?? 100,
    stopOnMatch: rule.stopOnMatch ?? false,
    runOnce: rule.runOnce ?? false,
    legalEntityId: rule.legalEntityId ?? null,
    createdByUserId: rule.createdByUserId ?? ROLE_USER_ID.admin,
    version: rule.version ?? 1,
    targetFilter: null,
    createdAt: rule.createdAt ?? '2026-11-30T10:00:00+00:00',
    updatedAt: rule.updatedAt ?? null,
    deletedAt: null,
  };
}

function flattenAutomationActions(
  actions: AutomationAction[],
  path = 'actions',
): Array<Record<string, unknown>> {
  const result: Array<Record<string, unknown>> = [];
  actions.forEach((action, index) => {
    const actionPath = `${path}.${index}`;
    result.push({
      index,
      type: action.type,
      params: action.params,
      path: actionPath,
      valid: true,
      errors: [],
    });
    if (action.type === 'branch') {
      for (const key of ['then', 'else'] as const) {
        const nested = action.params[key];
        if (Array.isArray(nested)) {
          result.push(
            ...flattenAutomationActions(
              nested as AutomationAction[],
              `${actionPath}.params.${key}`,
            ),
          );
        }
      }
    }
  });
  return result;
}

function automationActionResult(action: AutomationAction): Record<string, unknown> {
  return {
    type: action.type,
    status: 'success',
    error: null,
    durationMs: action.type === 'delay' ? 0 : 12,
    output: action.type === 'create_task' ? { taskId: 101 } : {},
    ...(action.type === 'branch'
      ? {
          nested: Array.isArray(action.params.then)
            ? (action.params.then as AutomationAction[]).map(automationActionResult)
            : [],
        }
      : {}),
  };
}

const apiPath = (url: URL): string => url.pathname.replace(/^\/finik-api/, '');

/** Базовый справочник типов задач (совпадает с миграцией/seed бэкенда). */
const DEFAULT_TASK_STAGE_DEFS: Array<{ name: string; color: string; sortOrder: number }> = [
  { name: 'К выполнению', color: '#6B7280', sortOrder: 10 },
  { name: 'В работе', color: '#2563EB', sortOrder: 20 },
  { name: 'На проверке', color: '#F59E0B', sortOrder: 30 },
  { name: 'Готово', color: '#16A34A', sortOrder: 40 },
  { name: 'Отменено', color: '#DC2626', sortOrder: 50 },
];

const DEFAULT_TASK_TYPES: MockTaskType[] = [
  { id: 1, name: 'Звонок', color: '#2563EB', sortOrder: 10, isActive: true, usageCount: 0 },
  { id: 2, name: 'Письмо', color: '#16A34A', sortOrder: 20, isActive: true, usageCount: 0 },
  { id: 3, name: 'Встреча', color: '#F59E0B', sortOrder: 30, isActive: true, usageCount: 0 },
  { id: 4, name: 'Другое', color: '#6B7280', sortOrder: 40, isActive: true, usageCount: 0 },
];

const DEFAULT_ABSENCE_EMPLOYEES = [
  { employeeId: 1, fullName: 'Смирнова Анна Сергеевна', position: 'Главный бухгалтер', status: 'active' },
  { employeeId: 2, fullName: 'Кузнецов Дмитрий Игоревич', position: 'Менеджер по продажам', status: 'active' },
  { employeeId: 3, fullName: 'Волкова Мария Павловна', position: 'Финансовый аналитик', status: 'active' },
];

const DEFAULT_ABSENCE_TYPES: MockAbsenceType[] = [
  { id: 1, name: 'Отпуск', code: 'vacation', color: '#4CAF50', isActive: true, sortOrder: 10, usageCount: 0 },
  { id: 2, name: 'Больничный', code: 'sick_leave', color: '#F44336', isActive: true, sortOrder: 20, usageCount: 0 },
  { id: 3, name: 'Иное', code: 'other', color: '#9E9E9E', isActive: true, sortOrder: 30, usageCount: 0 },
];

/**
 * Мокает `/finik-api/*` для роли: auth, права секций, справочники и дефолтные
 * list-ответы. Никаких реальных сетевых вызовов к бэкенду не происходит.
 */
export async function installApiMock(page: Page, role: DemoRole, options: ApiMockOptions = {}): Promise<void> {
  const {
    wallets = [],
    categories = [],
    projects = [],
    invoices = [],
    transactions = [],
    products = [],
    purchaseRequests = [],
    purchaseBatches = [],
    counterparties = [],
    contacts = [],
    conversionRate = null,
    sickLeaves = [],
    supervisorProcesses = [
      {
        name: 'finik-crm-queue',
        state: 'RUNNING',
        pid: 1234,
        uptime: 3661,
        stdoutLogfile: '/var/log/supervisor/finik-crm-queue.log',
        stderrLogfile: '/var/log/supervisor/finik-crm-queue.err.log',
      },
    ],
    supervisorActivityLog = '2026-12-28 10:00:00 supervisord started\n2026-12-28 10:01:00 finik-crm-queue entered RUNNING state\n',
    supervisorProcessLogs = {
      'finik-crm-queue': {
        stdout: 'processed notification batch\nqueue:listen ready\n',
        stderr: 'warning: retry later\n',
      },
    },
    supervisorError = false,
  } = options;

  const mockSettings: Array<Record<string, unknown>> = (options.settings ?? []).map((setting) => ({ ...setting }));

  const DEFAULT_NUMBERING_TYPES: Array<[string, string, string]> = [
    ['invoice', 'Счёт на оплату', 'INV'],
    ['act', 'Акт выполненных работ', 'ACT'],
    ['upd', 'УПД', 'UPD'],
    ['vat-invoice', 'Счёт-фактура (УПД)', 'SF'],
    ['contract', 'Договор', 'CONTRACT'],
    ['torg12', 'ТОРГ-12', 'TORG12'],
    ['ttn', 'ТТН', 'TTN'],
    ['dividend-decision', 'Решение о дивидендах', 'DIV'],
    ['reconciliation-statement', 'Акт сверки', 'RECON'],
    ['other', 'Документ', 'DOC'],
  ];
  const defaultNumbering = DEFAULT_NUMBERING_TYPES.map(([documentType, label, prefix]) => {
    const defaults = {
      template: '{prefix}{separator}{year}{separator}{number}',
      prefix,
      padding: 4,
      startNumber: 1,
      resetPeriod: 'yearly',
      separator: '-',
    };
    return {
      documentType,
      label,
      enabled: false,
      template: defaults.template,
      prefix: defaults.prefix,
      padding: defaults.padding,
      startNumber: defaults.startNumber,
      resetPeriod: defaults.resetPeriod,
      separator: defaults.separator,
      customized: false,
      defaults,
      example: `${prefix}-2026-0001`,
    };
  });
  const customNumbering = new Map<string, Record<string, unknown>>();
  for (const item of options.documentNumbering ?? []) {
    const type = String(item.documentType ?? '');
    if (!type) continue;
    const base = defaultNumbering.find((entry) => entry.documentType === type);
    const merged = { ...(base ?? defaultNumbering[0]), ...item, documentType: type, customized: true };
    customNumbering.set(type, merged);
  }
  const numberingItems = () =>
    defaultNumbering.map((base) => customNumbering.get(base.documentType) ?? base);

  const embeddedInvoiceItems: Array<{ invoiceId: number; item: MockInvoiceItemSeed }> = [];
  const mockInvoices: Array<Record<string, unknown>> = invoices.map((invoice) => {
    const { items: invoiceItemsSeed, ...invoiceRest } = invoice;
    const invoiceId = Number(invoiceRest.id);
    if (Array.isArray(invoiceItemsSeed)) {
      for (const item of invoiceItemsSeed) embeddedInvoiceItems.push({ invoiceId, item });
    }
    const amount = Number(invoiceRest.amount ?? 0);
    const totalAmount = invoiceRest.totalAmount === undefined ? amount : Number(invoiceRest.totalAmount);
    const paidAmount = Number(invoiceRest.paidAmount ?? 0);
    return {
      ...(invoiceRest as unknown as Record<string, unknown>),
      description: invoiceRest.description ?? null,
      discountPercent: invoiceRest.discountPercent ?? 0,
      subtotal: invoiceRest.subtotal ?? amount,
      lineDiscountAmount: invoiceRest.lineDiscountAmount ?? 0,
      invoiceDiscountAmount: invoiceRest.invoiceDiscountAmount ?? 0,
      vatAmount: invoiceRest.vatAmount ?? 0,
      totalAmount,
      amount: invoiceRest.amount ?? totalAmount,
      paidAmount,
      outstanding: invoiceRest.outstanding ?? Math.max(0, totalAmount - paidAmount),
      departmentId: invoiceRest.departmentId ?? null,
      contactId: invoiceRest.contactId ?? null,
      contactName: invoiceRest.contactName ?? null,
      dueAt: invoiceRest.dueAt ?? null,
      updatedAt: invoiceRest.updatedAt ?? null,
    };
  });
  let nextInvoiceId = Math.max(0, ...mockInvoices.map((item) => Number(item.id))) + 1;
  let nextLegalEntityRequisiteId = 1;
  const mockLegalEntityRequisites: Array<Record<string, unknown>> = [];
  const mockTaxProfiles: Array<Record<string, unknown>> = (options.taxProfiles ?? []).map((profile) => ({
    id: Number(profile.id ?? 0),
    name: null,
    regime: 'usn_income',
    rate: 6,
    region: null,
    legalEntityId: null,
    isActive: true,
    periodStart: null,
    periodEnd: null,
    archivedAt: null,
    note: null,
    createdAt: '2026-01-01T00:00:00+00:00',
    ...profile,
  }));
  let nextTaxProfileId = Math.max(0, ...mockTaxProfiles.map((profile) => Number(profile.id ?? 0))) + 1;
  const mockTaxRules: Array<Record<string, unknown>> = (options.taxRules ?? []).map((rule) => ({ ...rule }));
  let nextTaxRuleId = Math.max(0, ...mockTaxRules.map((rule) => Number(rule.id ?? 0))) + 1;
  const mockTaxObligations: Array<Record<string, unknown>> = (options.taxObligations ?? []).map((item) => ({ ...item }));
  let nextTaxObligationId = Math.max(0, ...mockTaxObligations.map((item) => Number(item.id ?? 0))) + 1;

  const mockContacts = contacts.map((contact) => ({
    position: null,
    phone: null,
    email: null,
    counterpartyId: null,
    responsibleId: ROLE_USER_ID[role],
    responsibleName: null,
    isAvailableForAll: true,
    status: 'active',
    statusLabel: 'Активный',
    tags: [] as string[],
    notes: null,
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
    deletedAt: null,
    ...contact,
    customFields: { ...(contact.customFields ?? {}) },
  }));
  let contactNextId = Math.max(0, ...mockContacts.map((contact) => contact.id)) + 1;
  const mockImboxConversations: Array<Record<string, unknown>> = (options.imboxConversations ?? []).map(
    (conversation) => ({ ...conversation }),
  );
  const mockImboxMessages: Array<Record<string, unknown>> = (options.imboxMessages ?? []).map(
    (message) => ({ ...message }),
  );
  const mockImboxParticipants: Array<Record<string, unknown>> = (options.imboxParticipants ?? []).map(
    (participant) => ({ ...participant }),
  );
  let imboxMessageNextId =
    Math.max(0, ...mockImboxMessages.map((message) => Number(message.id ?? 0))) + 1;
  const UIS_STATUS_LABELS: Record<string, string> = {
    ringing: 'Идёт вызов',
    answered: 'Отвечен',
    completed: 'Завершён',
    missed: 'Пропущен',
    failed: 'Ошибка',
  };
  const normalizeUisCallLog = (
    seed: MockUisCallLogSeed,
    id: number,
  ): Record<string, unknown> => {
    const direction = seed.direction === 'out' ? 'out' : 'in';
    const status = seed.status ?? 'completed';
    return {
      id,
      externalCallId: seed.externalCallId ?? `uis-call-${id}`,
      direction,
      directionLabel: seed.directionLabel ?? (direction === 'in' ? 'Входящий' : 'Исходящий'),
      status,
      statusLabel: seed.statusLabel ?? UIS_STATUS_LABELS[status] ?? status,
      fromNumber: seed.fromNumber ?? null,
      toNumber: seed.toNumber ?? null,
      startedAt: seed.startedAt ?? '2026-12-28T10:15:00+00:00',
      endedAt: seed.endedAt ?? null,
      durationSeconds: seed.durationSeconds ?? 0,
      recordingUrl: seed.recordingUrl ?? null,
      counterpartyId: seed.counterpartyId ?? null,
      contactId: seed.contactId ?? null,
      dealId: seed.dealId ?? null,
      employeeUserId: seed.employeeUserId ?? ROLE_USER_ID[role],
      createdAt: seed.createdAt ?? seed.startedAt ?? new Date().toISOString(),
      updatedAt: seed.updatedAt ?? null,
    };
  };
  const mockUisCallLogs: Array<Record<string, unknown>> = (options.uisCallLogs ?? []).map(
    (seed, index) => normalizeUisCallLog(seed, seed.id ?? index + 1),
  );
  let uisCallNextId =
    Math.max(0, ...mockUisCallLogs.map((call) => Number(call.id ?? 0))) + 1;
  const mockCounterparties = counterparties.map((counterparty) => ({
    inn: null,
    kpp: null,
    ogrn: null,
    accountNumber: null,
    bankName: null,
    bik: null,
    correspondentAccount: null,
    externalId: null,
    syncedAt: null,
    legalEntityId: null,
    phone: null,
    email: null,
    isCustomer: false,
    isSupplier: false,
    responsibleUserId: null,
    responsibleUserName: null,
    isAvailableForAll: true,
    dadataSyncedAt: null,
    status: 'active',
    okved: null,
    legalAddress: null,
    actualAddress: null,
    directorName: null,
    mergedIntoId: null,
    ...counterparty,
    customFields: { ...(counterparty.customFields ?? {}) },
  }));
  let counterpartyNextId =
    Math.max(0, ...mockCounterparties.map((counterparty) => counterparty.id)) + 1;
  type MockCounterpartyRequisite = {
    id: number;
    counterpartyId: number;
    name: string;
    bankName: string | null;
    bankBik: string | null;
    bankAccount: string | null;
    bankCorrespondentAccount: string | null;
    isDefault: boolean;
    sortOrder: number;
    createdAt: string | null;
    updatedAt: string | null;
  };
  const mockCounterpartyRequisites: MockCounterpartyRequisite[] = mockCounterparties.flatMap((counterparty, index) => {
    const bankName = (counterparty as { bankName?: string | null }).bankName ?? null;
    const bankBik = (counterparty as { bik?: string | null }).bik ?? null;
    const bankAccount = (counterparty as { accountNumber?: string | null }).accountNumber ?? null;
    const bankCorrespondentAccount =
      (counterparty as { correspondentAccount?: string | null }).correspondentAccount ?? null;
    if (!bankName && !bankBik && !bankAccount && !bankCorrespondentAccount) return [];
    return [{
      id: index + 1,
      counterpartyId: counterparty.id,
      name: 'Основные реквизиты',
      bankName,
      bankBik,
      bankAccount,
      bankCorrespondentAccount,
      isDefault: true,
      sortOrder: 0,
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: '2026-01-01T00:00:00+00:00',
    }];
  });
  let counterpartyRequisiteNextId =
    Math.max(0, ...mockCounterpartyRequisites.map((requisite) => requisite.id)) + 1;
  const mockRequests = purchaseRequests.map((request) => presentMockRequest(request, products));
  const mockBatches = purchaseBatches.map((batch) => presentMockBatch(batch, products));

  const mockWarehouses: MockWarehouse[] = (options.warehouses ?? []).map((warehouse) => ({
    address: null,
    code: null,
    isActive: true,
    legalEntityId: null,
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
    ...warehouse,
  }));
  const normalizeMockProductRecord = (input: Record<string, unknown>): Record<string, unknown> => {
    const costPriceSet = input.costPriceSet === true;
    const quantityRaw = Number(input.quantity ?? 0);
    const quantity = Number.isFinite(quantityRaw) ? quantityRaw : 0;
    const reserveRaw = Number(input.reserveQuantity ?? 0);
    const reserveQuantity = Number.isFinite(reserveRaw) ? reserveRaw : 0;
    const availableRaw = Number(input.availableQuantity);
    const barcodes = Array.isArray(input.barcodes)
      ? input.barcodes.map((barcode) => String(barcode)).filter((barcode) => barcode !== '')
      : [];
    return {
      ...input,
      article: input.article ?? null,
      code: input.code ?? null,
      barcodes,
      isWeighted: input.isWeighted === true,
      isSerialTrackable: input.isSerialTrackable === true,
      trackingType: input.trackingType ?? null,
      vatEnabled: input.vatEnabled !== false,
      folderId: input.folderId ?? null,
      description: input.description ?? null,
      minStock: input.minStock ?? null,
      writeOffStock: input.writeOffStock !== false,
      isActive: input.isActive !== false,
      salePrices: Array.isArray(input.salePrices) ? input.salePrices : [],
      quantity,
      reserveQuantity,
      availableQuantity: Number.isFinite(availableRaw) ? availableRaw : quantity,
      costPrice: costPriceSet ? Number(input.costPrice ?? 0) : 0,
      costPriceSet,
      hasMovements: input.hasMovements === true,
    };
  };
  const mockProducts: Array<Record<string, unknown>> = products.map((product) => {
    const costPriceSet =
      product.costPriceSet ?? (product.costPrice !== null && product.costPrice !== undefined && product.costPrice > 0);
    return normalizeMockProductRecord({
      article: null,
      code: null,
      description: null,
      barcodes: [],
      isWeighted: false,
      isSerialTrackable: false,
      trackingType: null,
      vatEnabled: true,
      folderId: null,
      vatRate: null,
      minStock: null,
      writeOffStock: true,
      quantity: 0,
      reserveQuantity: 0,
      availableQuantity: 0,
      salePrices: [],
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: '2026-01-01T00:00:00+00:00',
      ...product,
      costPrice: product.costPrice ?? 0,
      costPriceSet,
      hasMovements: product.hasMovements ?? false,
    });
  });
  let productNextId = Math.max(0, ...products.map((product) => product.id)) + 1;
  const mockBalances: Array<Record<string, unknown>> = (options.stockBalances ?? []).map((balance) => {
    const costPriceSet = balance.costPriceSet ?? (balance.costPrice ?? 0) > 0;
    const reserve = balance.reserve ?? 0;
    return {
      reserve,
      available: balance.quantity - reserve,
      minStock: null,
      costPrice: balance.costPrice ?? 0,
      costPriceSet,
      averageUnitCost: balance.averageUnitCost ?? balance.costPrice ?? 0,
      totalValue: balance.totalValue ?? 0,
      valuationAvailable: balance.valuationAvailable ?? costPriceSet,
      valuationMethod: balance.valuationMethod ?? 'product_cost',
      ...balance,
    };
  });
  const mockMovements: Array<Record<string, unknown>> = (options.stockMovements ?? []).map((movement) => ({
    unit: 'шт',
    signedQuantity: movement.signedQuantity ?? movement.quantity,
    ...movement,
  }));
  let movementNextId = Math.max(0, ...mockMovements.map((movement) => Number(movement.id ?? 0))) + 1;
  const presentMockProduct = (product: Record<string, unknown>) => {
    const quantityRaw = Number(product.quantity ?? 0);
    return {
      ...product,
      article: product.article ?? null,
      code: product.code ?? null,
      barcodes: Array.isArray(product.barcodes) ? product.barcodes : [],
      isWeighted: product.isWeighted === true,
      isSerialTrackable: product.isSerialTrackable === true,
      trackingType: product.trackingType ?? null,
      vatEnabled: product.vatEnabled !== false,
      folderId: product.folderId ?? null,
      minStock: product.minStock ?? null,
      writeOffStock: product.writeOffStock !== false,
      isActive: product.isActive !== false,
      quantity: Number.isFinite(quantityRaw) ? quantityRaw : 0,
      costPrice: product.costPriceSet ? product.costPrice : 0,
      costPriceSet: product.costPriceSet === true,
      hasMovements: product.hasMovements === true,
    };
  };
  const presentMockBalance = (balance: Record<string, unknown>) => ({
    ...balance,
    costPrice: balance.costPriceSet ? balance.costPrice : 0,
    costPriceSet: balance.costPriceSet === true,
    valuationAvailable: balance.valuationAvailable === true,
  });
  const syncProductStock = (product: Record<string, unknown>) => {
    for (const balance of mockBalances) {
      if (balance.productId !== product.id) continue;
      balance.costPrice = product.costPrice;
      balance.costPriceSet = product.costPriceSet;
      if (balance.valuationMethod === 'product_cost') {
        balance.averageUnitCost = product.costPriceSet ? product.costPrice : 0;
        balance.totalValue = product.costPriceSet ? Number(balance.quantity) * Number(product.costPrice) : 0;
        balance.valuationAvailable = product.costPriceSet === true;
      }
    }
  };

  const productTrackingTypes = [
    { value: 'NOT_TRACKED', label: 'Не маркируется' },
    { value: 'FOOD_SUPPLEMENT', label: 'Пищевые добавки' },
    { value: 'MEDICAL_DEVICES', label: 'Медицинские изделия' },
    { value: 'PET_FOOD', label: 'Корма для животных' },
    { value: 'AUTO_FLUIDS', label: 'Автомобильные жидкости' },
    { value: 'GROCERY', label: 'Бакалея' },
    { value: 'CHEMISTRY', label: 'Химия' },
  ];

  const productStockQuantity = (product: Record<string, unknown>, warehouseId: number | null): number => {
    const productId = Number(product.id);
    const balances = mockBalances.filter((balance) => Number(balance.productId) === productId);
    if (warehouseId !== null) {
      return balances
        .filter((balance) => Number(balance.warehouseId) === warehouseId)
        .reduce((sum, balance) => sum + Number(balance.quantity ?? 0), 0);
    }
    if (balances.length > 0) {
      return balances.reduce((sum, balance) => sum + Number(balance.quantity ?? 0), 0);
    }
    return Number(product.quantity ?? 0);
  };

  const filterMockProducts = (url: URL) => {
    const params = url.searchParams;
    const page = Math.max(1, Number(params.get('page')) || 1);
    const perPage = Math.min(200, Math.max(1, Number(params.get('perPage')) || 50));
    const hasPaginationParams = params.has('page') || params.has('perPage');
    const queryBool = (key: string): boolean | null => {
      const raw = params.get(key);
      if (raw === null || raw === '') return null;
      if (raw === 'true' || raw === '1') return true;
      if (raw === 'false' || raw === '0') return false;
      return null;
    };
    const queryInt = (key: string): number | null => {
      const raw = params.get(key);
      if (raw === null || raw.trim() === '') return null;
      const parsed = Number(raw);
      return Number.isFinite(parsed) ? parsed : null;
    };
    const queryId = (key: string): number | null => {
      const raw = params.get(key);
      if (raw === null || !/^[1-9]\d*$/.test(raw)) return null;
      return Number(raw);
    };

    const warehouseId = queryId('warehouseId');
    const q = (params.get('q') ?? params.get('search') ?? '').trim();
    const tokens = q.toLowerCase().split(/\s+/).filter(Boolean);
    const rawStatus = params.get('status');
    let statusFilter: 'active' | 'archived' | null =
      rawStatus === 'active' || rawStatus === 'archived' ? rawStatus : null;
    if (!rawStatus) {
      const legacyActive = queryBool('isActive');
      if (legacyActive === true) statusFilter = 'active';
      else if (legacyActive === false) statusFilter = 'archived';
    }
    let tokenStatus: 'active' | 'archived' | null = null;
    const textTokens: string[] = [];
    for (const token of tokens) {
      if (['активен', 'активный', 'active'].includes(token)) tokenStatus = 'active';
      else if (['архив', 'архивный', 'archived'].includes(token)) tokenStatus = 'archived';
      else textTokens.push(token);
    }
    const statusConflict =
      tokenStatus !== null && statusFilter !== null && tokenStatus !== statusFilter;
    if (tokenStatus !== null) statusFilter = tokenStatus;

    const skuFilter = (params.get('sku') ?? '').trim().toLowerCase();
    const articleFilter = (params.get('article') ?? '').trim().toLowerCase();
    const codeFilter = (params.get('code') ?? '').trim().toLowerCase();
    const barcodeFilter = (params.get('barcode') ?? '').trim().toLowerCase();
    const inStock = queryBool('inStock');
    const quantityFrom = queryInt('quantityFrom');
    const quantityTo = queryInt('quantityTo');
    const costFrom = queryInt('costFrom');
    const costTo = queryInt('costTo');
    const saleFrom = queryInt('saleFrom');
    const saleTo = queryInt('saleTo');
    const vatEnabled = queryBool('vatEnabled');
    const vatRateRaw = params.get('vatRate');
    const vatRate = vatRateRaw !== null && vatRateRaw.trim() !== '' ? Number(vatRateRaw) : null;
    const unitFilter = (params.get('unit') ?? '').trim();
    const trackingTypeFilter = (params.get('trackingType') ?? '').trim();
    const folderId = queryId('folderId');
    const isWeighted = queryBool('isWeighted');
    const isSerialTrackable = queryBool('isSerialTrackable');
    const writeOffStock = queryBool('writeOffStock');
    const minStockState = params.get('minStockState');

    const rows: Array<{ product: Record<string, unknown>; quantity: number }> = [];
    if (!statusConflict) {
      for (const product of mockProducts) {
        const isActive = product.isActive !== false;
        if (statusFilter === 'active' && !isActive) continue;
        if (statusFilter === 'archived' && isActive) continue;
        const quantity = productStockQuantity(product, warehouseId);
        if (inStock === true && quantity <= 0) continue;
        if (inStock === false && quantity > 0) continue;

        const barcodes = Array.isArray(product.barcodes)
          ? product.barcodes.map((barcode) => String(barcode))
          : [];
        const constTextValues = [
          product.sku,
          product.name,
          product.article,
          product.code,
          barcodes.join(' '),
        ]
          .filter((value) => value !== null && value !== undefined && String(value) !== '')
          .map((value) => String(value).toLowerCase());
        const haystack = constTextValues.join(' ');
        const haystackWithUnit = `${haystack} ${String(product.unit ?? '').toLowerCase()}`.trim();
        if (skuFilter !== '' && !haystack.includes(skuFilter)) continue;
        if (articleFilter !== '' && !haystack.includes(articleFilter)) continue;
        if (codeFilter !== '' && !haystack.includes(codeFilter)) continue;
        if (
          barcodeFilter !== '' &&
          !barcodes.some((barcode) => barcode.toLowerCase().includes(barcodeFilter))
        ) {
          continue;
        }
        if (
          textTokens.length > 0 &&
          !textTokens.every((token) => haystackWithUnit.includes(token))
        ) {
          continue;
        }

        if (quantityFrom !== null && quantity < quantityFrom) continue;
        if (quantityTo !== null && quantity > quantityTo) continue;
        const cost =
          product.costPriceSet === true ? Number(product.costPrice ?? 0) : null;
        if (costFrom !== null && (cost === null || cost < costFrom)) continue;
        if (costTo !== null && (cost === null || cost > costTo)) continue;
        const salePrice = Number(product.salePrice ?? 0);
        if (saleFrom !== null && salePrice < saleFrom) continue;
        if (saleTo !== null && salePrice > saleTo) continue;
        if (vatEnabled !== null && (product.vatEnabled !== false) !== vatEnabled) continue;
        if (vatRate !== null) {
          const productVatRate =
            product.vatRate === null || product.vatRate === undefined
              ? null
              : Number(product.vatRate);
          if (productVatRate !== vatRate) continue;
        }
        if (unitFilter !== '' && String(product.unit ?? '') !== unitFilter) continue;
        if (
          trackingTypeFilter !== '' &&
          String(product.trackingType ?? '') !== trackingTypeFilter
        ) {
          continue;
        }
        if (
          folderId !== null &&
          (product.folderId === null ||
            product.folderId === undefined ||
            Number(product.folderId) !== folderId)
        ) {
          continue;
        }
        if (isWeighted !== null && (product.isWeighted === true) !== isWeighted) continue;
        if (
          isSerialTrackable !== null &&
          (product.isSerialTrackable === true) !== isSerialTrackable
        ) {
          continue;
        }
        if (writeOffStock !== null && (product.writeOffStock !== false) !== writeOffStock) {
          continue;
        }
        if (minStockState === 'below' || minStockState === 'above') {
          const minStock =
            product.minStock === null || product.minStock === undefined
              ? null
              : Number(product.minStock);
          if (minStock === null) continue;
          if (minStockState === 'below' && quantity >= minStock) continue;
          if (minStockState === 'above' && quantity <= minStock) continue;
        }
        rows.push({ product, quantity });
      }
    }

    const sortRaw = params.get('sort') ?? '';
    const orderFactor = params.get('order') === 'desc' ? -1 : 1;
    const sorters: Record<
      string,
      (left: { product: Record<string, unknown>; quantity: number }, right: { product: Record<string, unknown>; quantity: number }) => number
    > = {
      name: (left, right) =>
        String(left.product.name).localeCompare(String(right.product.name), 'ru', {
          numeric: true,
          sensitivity: 'base',
        }),
      sku: (left, right) =>
        String(left.product.sku).localeCompare(String(right.product.sku), 'ru', {
          numeric: true,
          sensitivity: 'base',
        }),
      quantity: (left, right) => left.quantity - right.quantity,
      costPrice: (left, right) =>
        (left.product.costPriceSet === true ? Number(left.product.costPrice ?? 0) : -1) -
        (right.product.costPriceSet === true ? Number(right.product.costPrice ?? 0) : -1),
      salePrice: (left, right) =>
        Number(left.product.salePrice ?? 0) - Number(right.product.salePrice ?? 0),
      vatRate: (left, right) =>
        (left.product.vatRate === null || left.product.vatRate === undefined
          ? -1
          : Number(left.product.vatRate)) -
        (right.product.vatRate === null || right.product.vatRate === undefined
          ? -1
          : Number(right.product.vatRate)),
      isActive: (left, right) =>
        (left.product.isActive !== false ? 1 : 0) - (right.product.isActive !== false ? 1 : 0),
    };
    if (Object.prototype.hasOwnProperty.call(sorters, sortRaw)) {
      const sorter = sorters[sortRaw] as NonNullable<(typeof sorters)[string]>;
      rows.sort((left, right) => {
        const cmp =
          sorter(left, right) || Number(left.product.id) - Number(right.product.id);
        return cmp * orderFactor;
      });
    }

    const total = rows.length;
    const pages = Math.max(1, Math.ceil(total / perPage));
    const sliced = hasPaginationParams
      ? rows.slice((page - 1) * perPage, page * perPage)
      : rows;
    return {
      items: sliced.map((row) => presentMockProduct(row.product)),
      total,
      page: hasPaginationParams ? page : 1,
      perPage: hasPaginationParams ? perPage : 50,
      pages: hasPaginationParams ? pages : 1,
    };
  };

  const productFilterOptions = () => {
    const units = Array.from(
      new Set(
        mockProducts
          .map((product) => String(product.unit ?? '').trim())
          .filter((unit) => unit !== ''),
      ),
    ).sort((left, right) =>
      left.localeCompare(right, 'ru', { numeric: true, sensitivity: 'base' }),
    );
    const folderNames = new Map<number, string>();
    for (const folder of options.productFolders ?? []) {
      folderNames.set(Number(folder.id), folder.name);
    }
    for (const product of mockProducts) {
      if (product.folderId === null || product.folderId === undefined) continue;
      const folderId = Number(product.folderId);
      if (!folderNames.has(folderId)) folderNames.set(folderId, `Папка #${folderId}`);
    }
    const folders = [...folderNames.entries()]
      .map(([id, name]) => ({ id, name }))
      .sort((left, right) => left.id - right.id);
    const warehouses = mockWarehouses.map((warehouse) => ({
      id: warehouse.id,
      name: warehouse.name,
    }));
    return {
      units,
      folders,
      warehouses,
      trackingTypes: productTrackingTypes,
    };
  };

  const nextProductSku = (): string => {
    const used = new Set(mockProducts.map((product) => String(product.sku ?? '').trim()));
    for (let index = 1; index < 10000; index += 1) {
      const sku = `SKU-${String(index).padStart(4, '0')}`;
      if (!used.has(sku)) return sku;
    }
    return `SKU-${String(Date.now()).slice(-8)}`;
  };

  const mockActorName = (userId: number | null | undefined): string | null => {
    if (userId === null || userId === undefined) return null;
    const entry = (Object.entries(ROLE_USER_ID) as Array<[DemoRole, number]>).find(
      ([, id]) => id === userId,
    );
    if (!entry) return `Пользователь #${userId}`;
    return {
      admin: 'Абрамов Алексей',
      manager: 'Борисов Борис',
      accountant: 'Волков Виктор',
    }[entry[0]];
  };

  const halfUpDiv = (value: number, divisor: number): number =>
    divisor <= 0 ? 0 : Math.floor((2 * value + divisor) / (2 * divisor));

  type MockReceiptRecord = {
    id: number;
    number: string;
    date: string;
    warehouseId: number;
    warehouseName?: string | null;
    counterpartyId: number | null;
    counterpartyName?: string | null;
    comment: string | null;
    status: 'draft' | 'posted';
    createdById: number | null;
    postedById: number | null;
    postedAt: string | null;
    createdAt: string;
    updatedAt: string | null;
    items: Array<{
      id: number;
      productId: number | null;
      sku: string | null;
      name: string | null;
      unit: string;
      quantity: number;
      unitCost: number;
      vatRate: number | null;
      series: string | null;
      expiresAt: string | null;
      position: number;
    }>;
  };

  let receiptItemNextId = 1;
  const resolveSeededReceiptItem = (
    input: MockStockReceiptItem,
    index: number,
  ): MockReceiptRecord['items'][number] => {
    const productId =
      input.productId === null || input.productId === undefined ? null : Number(input.productId);
    const product =
      productId === null
        ? undefined
        : mockProducts.find((candidate) => Number(candidate.id) === productId);
    let itemId = receiptItemNextId;
    if (input.id !== undefined) {
      itemId = Number(input.id);
      receiptItemNextId = Math.max(receiptItemNextId, itemId + 1);
    } else {
      receiptItemNextId += 1;
    }
    const productVatRate =
      product?.vatRate === null || product?.vatRate === undefined
        ? null
        : Number(product.vatRate);
    return {
      id: itemId,
      productId,
      sku: input.sku ?? (product?.sku as string | undefined) ?? null,
      name: input.name ?? (product?.name as string | undefined) ?? null,
      unit: input.unit ?? (product?.unit as string | undefined) ?? 'шт',
      quantity: Number(input.quantity ?? 0),
      unitCost: Number(input.unitCost ?? 0),
      vatRate:
        input.vatRate === undefined
          ? productVatRate
          : input.vatRate === null
            ? null
            : Number(input.vatRate),
      series: input.series ?? null,
      expiresAt: input.expiresAt ?? null,
      position: input.position ?? index + 1,
    };
  };
  const mockReceipts: MockReceiptRecord[] = (options.stockReceipts ?? []).map((receipt) => {
    const status: 'draft' | 'posted' = receipt.status === 'posted' ? 'posted' : 'draft';
    const createdById =
      receipt.createdById ?? receipt.createdBy ?? ROLE_USER_ID.manager;
    const postedById =
      receipt.postedById ?? receipt.postedBy ?? (status === 'posted' ? ROLE_USER_ID.manager : null);
    return {
      id: receipt.id,
      number: receipt.number,
      date: receipt.date,
      warehouseId: Number(receipt.warehouseId),
      warehouseName: receipt.warehouseName ?? null,
      counterpartyId:
        receipt.counterpartyId === null || receipt.counterpartyId === undefined
          ? null
          : Number(receipt.counterpartyId),
      counterpartyName: receipt.counterpartyName ?? null,
      comment: receipt.comment ?? null,
      status,
      createdById,
      postedById,
      postedAt:
        receipt.postedAt ?? (status === 'posted' ? '2026-01-01T00:00:00+00:00' : null),
      createdAt: receipt.createdAt ?? '2026-01-01T00:00:00+00:00',
      updatedAt: receipt.updatedAt ?? null,
      items: (receipt.items ?? []).map((item, index) => resolveSeededReceiptItem(item, index)),
    };
  });
  let receiptNextId = Math.max(0, ...mockReceipts.map((receipt) => receipt.id)) + 1;

  const presentMockReceipt = (receipt: MockReceiptRecord) => {
    const warehouseName =
      mockWarehouses.find((warehouse) => warehouse.id === receipt.warehouseId)?.name ??
      receipt.warehouseName ??
      null;
    const counterpartyName =
      receipt.counterpartyId === null
        ? null
        : (mockCounterparties.find(
            (counterparty) => counterparty.id === receipt.counterpartyId,
          )?.name ??
          receipt.counterpartyName ??
          null);
    const items = [...receipt.items]
      .sort((left, right) => left.position - right.position)
      .map((item) => {
        const amount = item.quantity * item.unitCost;
        const vatAmount =
          item.vatRate !== null && item.vatRate > 0
            ? Math.floor((amount * item.vatRate + 50) / 100)
            : 0;
        return { ...item, amount, vatAmount };
      });
    return {
      id: receipt.id,
      number: receipt.number,
      date: receipt.date,
      warehouseId: receipt.warehouseId,
      warehouseName,
      counterpartyId: receipt.counterpartyId,
      counterpartyName,
      comment: receipt.comment,
      status: receipt.status,
      statusLabel: receipt.status === 'posted' ? 'Проведена' : 'Черновик',
      totalQuantity: items.reduce((sum, item) => sum + item.quantity, 0),
      totalAmount: items.reduce((sum, item) => sum + item.amount, 0),
      totalVat: items.reduce((sum, item) => sum + item.vatAmount, 0),
      items,
      createdById: receipt.createdById,
      createdByName: mockActorName(receipt.createdById),
      createdBy: receipt.createdById,
      postedById: receipt.postedById,
      postedByName: mockActorName(receipt.postedById),
      postedBy: receipt.postedById,
      postedAt: receipt.postedAt,
      createdAt: receipt.createdAt,
      updatedAt: receipt.updatedAt,
    };
  };

  const nextStockReceiptNumber = (date: string | null | undefined): string => {
    const year =
      date && /^\d{4}/.test(date) ? date.slice(0, 4) : String(new Date().getFullYear());
    const pattern = new RegExp(`^ПР-${year}-(\\d+)$`);
    let max = 0;
    for (const receipt of mockReceipts) {
      const match = pattern.exec(receipt.number);
      if (match) max = Math.max(max, Number(match[1]));
    }
    return `ПР-${year}-${String(max + 1).padStart(4, '0')}`;
  };

  const buildReceiptItemsFromPayload = (
    rawItems: unknown,
  ): MockReceiptRecord['items'] | null => {
    if (!Array.isArray(rawItems) || rawItems.length === 0) return null;
    const items: MockReceiptRecord['items'] = [];
    for (let index = 0; index < rawItems.length; index += 1) {
      const raw = rawItems[index];
      if (raw === null || typeof raw !== 'object') return null;
      const row = raw as Record<string, unknown>;
      const productId = Number(row['productId']);
      const product = mockProducts.find((candidate) => Number(candidate.id) === productId);
      if (!Number.isInteger(productId) || productId < 1 || !product) return null;
      const quantity = Number(row['quantity']);
      const unitCost =
        row['unitCost'] === null || row['unitCost'] === undefined
          ? Number(product.costPrice ?? 0)
          : Number(row['unitCost']);
      if (!Number.isInteger(quantity) || quantity <= 0) return null;
      if (!Number.isInteger(unitCost) || unitCost < 0) return null;
      const vatRaw = row['vatRate'];
      const vatRate =
        vatRaw === null || vatRaw === undefined || vatRaw === ''
          ? null
          : Number(vatRaw);
      if (vatRate !== null && (!Number.isInteger(vatRate) || vatRate < 0 || vatRate > 100)) {
        return null;
      }
      items.push({
        id: receiptItemNextId++,
        productId,
        sku: (product.sku as string | undefined) ?? null,
        name: (product.name as string | undefined) ?? null,
        unit: (product.unit as string | undefined) ?? 'шт',
        quantity,
        unitCost,
        vatRate,
        series: typeof row['series'] === 'string' && row['series'] !== '' ? row['series'] : null,
        expiresAt:
          typeof row['expiresAt'] === 'string' && row['expiresAt'] !== ''
            ? row['expiresAt']
            : null,
        position: index + 1,
      });
    }
    return items;
  };

  const filterMockReceipts = (params: URLSearchParams): MockReceiptRecord[] => {
    const status = params.get('status');
    const warehouseRaw = params.get('warehouseId');
    const warehouseId =
      warehouseRaw && /^[1-9]\d*$/.test(warehouseRaw) ? Number(warehouseRaw) : null;
    const dateFrom = params.get('dateFrom') ?? '';
    const dateTo = params.get('dateTo') ?? '';
    const q = (params.get('q') ?? '').trim().toLowerCase();
    const filtered = mockReceipts.filter((receipt) => {
      if (status === 'draft' || status === 'posted') {
        if (receipt.status !== status) return false;
      }
      if (warehouseId !== null && receipt.warehouseId !== warehouseId) return false;
      if (dateFrom !== '' && receipt.date < dateFrom) return false;
      if (dateTo !== '' && receipt.date > dateTo) return false;
      if (q !== '') {
        const haystack = `${receipt.number} ${receipt.comment ?? ''}`.toLowerCase();
        if (!haystack.includes(q)) return false;
      }
      return true;
    });
    const sortRaw = params.get('sort') ?? 'date';
    const orderFactor = params.get('order') === 'asc' ? 1 : -1;
    const sortField =
      sortRaw === 'number' || sortRaw === 'status' || sortRaw === 'id' ? sortRaw : 'date';
    filtered.sort((left, right) => {
      let cmp = 0;
      if (sortField === 'id') cmp = left.id - right.id;
      else if (sortField === 'status') cmp = left.status.localeCompare(right.status);
      else if (sortField === 'number') cmp = left.number.localeCompare(right.number, 'ru');
      else cmp = left.date.localeCompare(right.date);
      if (cmp === 0) cmp = left.id - right.id;
      return cmp * orderFactor;
    });
    return filtered;
  };

  const attachmentDefaultContents = (fileName: string, mimeType: string): Buffer => {
    if (mimeType.includes('pdf') || fileName.toLowerCase().endsWith('.pdf')) {
      return Buffer.from('%PDF-1.4\n% Finik mock attachment\n', 'utf8');
    }
    if (mimeType.startsWith('image/')) {
      return Buffer.from(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        'base64',
      );
    }
    return Buffer.from(`Finik mock attachment: ${fileName}\n`, 'utf8');
  };

  type MockAttachmentRecord = {
    id: string;
    entityType: string;
    entityId: string;
    fileName: string;
    mimeType: string;
    size: number;
    uploadedBy: string;
    createdAt: string;
    downloadUrl: string;
    meta: Record<string, unknown> | null;
    contents: Buffer;
  };
  const usedAttachmentIds = new Set(
    (options.attachments ?? [])
      .filter((attachment) => attachment.id !== undefined)
      .map((attachment) => String(attachment.id)),
  );
  let attachmentNextId = 1;
  const allocateAttachmentId = (): string => {
    while (usedAttachmentIds.has(String(attachmentNextId))) attachmentNextId += 1;
    const id = String(attachmentNextId);
    attachmentNextId += 1;
    usedAttachmentIds.add(id);
    return id;
  };
  const mockAttachments: MockAttachmentRecord[] = (options.attachments ?? []).map(
    (attachment) => {
      const id = attachment.id !== undefined ? String(attachment.id) : allocateAttachmentId();
      const mimeType = attachment.mimeType ?? 'application/octet-stream';
      const contents =
        attachment.contents !== undefined
          ? Buffer.from(attachment.contents)
          : attachmentDefaultContents(attachment.fileName, mimeType);
      return {
        id,
        entityType: attachment.entityType,
        entityId: String(attachment.entityId),
        fileName: attachment.fileName,
        mimeType,
        size: attachment.size ?? contents.length,
        uploadedBy: attachment.uploadedBy ?? String(ROLE_USER_ID[role]),
        createdAt: attachment.createdAt ?? '2026-12-01T10:00:00+00:00',
        downloadUrl: attachment.downloadUrl ?? `/attachments/${id}`,
        meta: attachment.meta ? { ...attachment.meta } : null,
        contents,
      };
    },
  );
  const presentMockAttachment = (attachment: MockAttachmentRecord) => ({
    id: attachment.id,
    entityType: attachment.entityType,
    entityId: attachment.entityId,
    fileName: attachment.fileName,
    mimeType: attachment.mimeType,
    size: attachment.size,
    uploadedBy: attachment.uploadedBy,
    createdAt: attachment.createdAt,
    downloadUrl: attachment.downloadUrl,
    meta: attachment.meta,
  });

  const parseMultipartFormData = (
    buffer: Buffer,
    contentType: string,
  ): {
    fields: Record<string, string>;
    file: { fileName: string; mimeType: string; data: Buffer } | null;
  } => {
    const boundaryMatch = /boundary=(?:"([^"]+)"|([^;]+))/i.exec(contentType);
    const boundary = (boundaryMatch?.[1] ?? boundaryMatch?.[2] ?? '').trim();
    const fields: Record<string, string> = {};
    let file: { fileName: string; mimeType: string; data: Buffer } | null = null;
    if (boundary === '') return { fields, file };
    const delimiter = Buffer.from(`--${boundary}`);
    let cursor = buffer.indexOf(delimiter);
    while (cursor !== -1) {
      const partStart = cursor + delimiter.length;
      if (buffer.subarray(partStart, partStart + 2).toString('latin1') === '--') break;
      const nextCursor = buffer.indexOf(delimiter, partStart);
      if (nextCursor === -1) break;
      let part = buffer.subarray(partStart, nextCursor);
      if (part.subarray(0, 2).toString('latin1') === '\r\n') part = part.subarray(2);
      if (part.length >= 2 && part.subarray(part.length - 2).toString('latin1') === '\r\n') {
        part = part.subarray(0, part.length - 2);
      }
      const headerEnd = part.indexOf('\r\n\r\n');
      if (headerEnd !== -1) {
        const headers = part.subarray(0, headerEnd).toString('utf8');
        const data = part.subarray(headerEnd + 4);
        const nameMatch = /name="([^"]+)"/i.exec(headers);
        const fileNameMatch = /filename="([^"]*)"/i.exec(headers);
        const mimeMatch = /content-type:\s*([^\r\n]+)/i.exec(headers);
        const name = nameMatch?.[1];
        if (name !== undefined) {
          if (fileNameMatch !== null) {
            file = {
              fileName: fileNameMatch[1] || 'file',
              mimeType: mimeMatch?.[1]?.trim() || 'application/octet-stream',
              data: Buffer.from(data),
            };
          } else {
            fields[name] = data.toString('utf8');
          }
        }
      }
      cursor = nextCursor;
    }
    return { fields, file };
  };

  const uploadReceiptToStock = (
    receipt: MockReceiptRecord,
    item: MockReceiptRecord['items'][number],
  ): void => {
    const product = mockProducts.find((candidate) => Number(candidate.id) === item.productId);
    if (!product) return;
    const warehouse = mockWarehouses.find(
      (candidate) => Number(candidate.id) === receipt.warehouseId,
    );
    const warehouseName =
      warehouse?.name ?? receipt.warehouseName ?? `Склад #${receipt.warehouseId}`;
    let balance = mockBalances.find(
      (candidate) =>
        Number(candidate.productId) === Number(product.id) &&
        Number(candidate.warehouseId) === receipt.warehouseId,
    );
    if (balance) {
      const quantityBefore = Number(balance.quantity ?? 0);
      const reserve = Number(balance.reserve ?? 0);
      const valueBefore =
        balance.valuationAvailable === true
          ? Number(balance.totalValue ?? 0)
          : balance.costPriceSet === true
            ? quantityBefore * Number(balance.costPrice ?? 0)
            : 0;
      const quantityAfter = quantityBefore + item.quantity;
      const valueAfter = valueBefore + item.quantity * item.unitCost;
      balance.quantity = quantityAfter;
      balance.available = quantityAfter - reserve;
      balance.averageUnitCost = halfUpDiv(valueAfter, quantityAfter);
      balance.totalValue = valueAfter;
      balance.valuationAvailable = true;
      balance.valuationMethod = 'moving_average';
      balance.costPrice = product.costPriceSet === true ? product.costPrice : 0;
      balance.costPriceSet = product.costPriceSet === true;
      balance.minStock = product.minStock ?? balance.minStock ?? null;
      balance.productSku = product.sku;
      balance.productName = product.name;
      balance.unit = product.unit ?? 'шт';
    } else {
      balance = {
        productId: product.id,
        productSku: product.sku,
        productName: product.name,
        unit: product.unit ?? 'шт',
        warehouseId: receipt.warehouseId,
        warehouseName,
        quantity: item.quantity,
        reserve: 0,
        available: item.quantity,
        minStock: product.minStock ?? null,
        costPrice: product.costPriceSet === true ? product.costPrice : 0,
        costPriceSet: product.costPriceSet === true,
        averageUnitCost: item.unitCost,
        totalValue: item.quantity * item.unitCost,
        valuationAvailable: true,
        valuationMethod: 'moving_average',
      };
      mockBalances.push(balance);
    }
    const productBalances = mockBalances.filter(
      (candidate) => Number(candidate.productId) === Number(product.id),
    );
    const totalQuantity = productBalances.reduce(
      (sum, candidate) => sum + Number(candidate.quantity ?? 0),
      0,
    );
    const totalReserve = productBalances.reduce(
      (sum, candidate) => sum + Number(candidate.reserve ?? 0),
      0,
    );
    product.quantity = totalQuantity;
    product.reserveQuantity = totalReserve;
    product.availableQuantity = totalQuantity - totalReserve;
    product.hasMovements = true;
  };
  const presentMockValuation = (warehouseId: number | null) => {
    const balances = mockBalances.filter(
      (balance) => warehouseId === null || Number(balance.warehouseId) === warehouseId,
    );
    const items = balances.map((balance) => ({
      productId: balance.productId,
      sku: balance.productSku,
      name: balance.productName,
      unit: balance.unit,
      warehouseId: balance.warehouseId,
      warehouseName: balance.warehouseName,
      quantity: balance.quantity,
      averageUnitCost: balance.averageUnitCost,
      totalValue: balance.totalValue,
      movements: balance.valuationMethod === 'moving_average' ? 1 : 0,
      costPrice: balance.costPriceSet ? balance.costPrice : 0,
      costPriceSet: balance.costPriceSet === true,
      valuationAvailable: balance.valuationAvailable === true,
      valuationMethod: balance.valuationMethod,
      salePrice: 0,
      vatRate: null,
    }));
    return {
      asOf: '',
      method: 'moving_average',
      totalValue: items.reduce((sum, item) => sum + Number(item.totalValue ?? 0), 0),
      totalQuantity: items.reduce((sum, item) => sum + Number(item.quantity ?? 0), 0),
      productCount: items.length,
      missingCostCount: items.filter((item) => item.valuationAvailable !== true).length,
      items,
    };
  };
  const mockTaskTypes: MockTaskType[] = (options.taskTypes ?? DEFAULT_TASK_TYPES).map((type) => ({
    ...type,
  }));
  let taskTypeNextId = Math.max(0, ...mockTaskTypes.map((type) => type.id)) + 1;

  const mockAbsenceTypes: MockAbsenceType[] = (options.absenceTypes ?? DEFAULT_ABSENCE_TYPES).map(
    (type) => ({ ...type }),
  );
  const mockAbsences: MockAbsence[] = (options.absences ?? []).map((absence) => ({
    ...absence,
  }));
  let absenceNextId = Math.max(0, ...mockAbsences.map((absence) => absence.id)) + 1;

  const presentMockAbsence = (absence: MockAbsence): Record<string, unknown> => {
    const employee = DEFAULT_ABSENCE_EMPLOYEES.find((item) => item.employeeId === absence.employeeId);
    const type = mockAbsenceTypes.find((item) => item.id === absence.typeId);
    return {
      id: absence.id,
      employeeId: absence.employeeId,
      employeeName: employee?.fullName ?? null,
      typeId: absence.typeId,
      typeName: type?.name ?? null,
      color: type?.color ?? '#9E9E9E',
      startDate: absence.startDate,
      endDate: absence.endDate,
      comment: absence.comment ?? null,
      createdByUserId: absence.createdByUserId ?? ROLE_USER_ID[role],
      createdByName: absence.createdByName ?? null,
      createdAt: absence.createdAt ?? '2026-12-01T10:00:00+00:00',
      updatedAt: absence.updatedAt ?? null,
      deletedAt: null,
    };
  };

  const mockTaskWorkspaces: MockTaskWorkspace[] = (
    options.taskWorkspaces ?? [
      {
        id: 1,
        name: 'Общие задачи',
        description: 'Пространство по умолчанию для задач',
        color: '#2563EB',
        sortOrder: 0,
        isDefault: true,
      },
    ]
  ).map((workspace) => ({ ...workspace }));
  let taskWorkspaceNextId =
    Math.max(0, ...mockTaskWorkspaces.map((workspace) => workspace.id)) + 1;
  const defaultTaskWorkspace =
    mockTaskWorkspaces.find((workspace) => workspace.isDefault) ?? mockTaskWorkspaces[0];

  const mockTaskStages: MockTaskStage[] = (options.taskStages ?? []).map((stage) => ({ ...stage }));
  let taskStageNextId = Math.max(0, ...mockTaskStages.map((stage) => stage.id)) + 1;

  const ensureWorkspaceStages = (workspace: MockTaskWorkspace): MockTaskStage[] => {
    let stages = mockTaskStages.filter((stage) => stage.workspaceId === workspace.id);
    if (stages.length === 0) {
      for (const definition of DEFAULT_TASK_STAGE_DEFS) {
        const created: MockTaskStage = {
          id: taskStageNextId++,
          workspaceId: workspace.id,
          name: definition.name,
          color: definition.color,
          sortOrder: definition.sortOrder,
        };
        mockTaskStages.push(created);
      }
      stages = mockTaskStages.filter((stage) => stage.workspaceId === workspace.id);
    }
    if (workspace.doneStageId === undefined) {
      workspace.doneStageId = stages.find((stage) => stage.name === 'Готово')?.id ?? null;
    }
    if (workspace.cancelledStageId === undefined) {
      workspace.cancelledStageId = stages.find((stage) => stage.name === 'Отменено')?.id ?? null;
    }

    return stages;
  };
  for (const workspace of mockTaskWorkspaces) {
    ensureWorkspaceStages(workspace);
  }

  const presentTaskStage = (stageId: number | null | undefined): Record<string, unknown> | null => {
    if (stageId === null || stageId === undefined) return null;
    const stage = mockTaskStages.find((candidate) => candidate.id === stageId);
    return stage
      ? {
          id: stage.id,
          workspaceId: stage.workspaceId,
          name: stage.name,
          color: stage.color,
          sortOrder: stage.sortOrder,
        }
      : null;
  };

  const resolveTaskStageId = (task: MockTask, workspaceId: number | null): number | null => {
    if (task.stageId !== undefined && task.stageId !== null) {
      if (mockTaskStages.some((stage) => stage.id === task.stageId)) {
        return task.stageId;
      }
    }
    const workspace =
      (workspaceId !== null
        ? mockTaskWorkspaces.find((candidate) => candidate.id === workspaceId)
        : undefined) ?? defaultTaskWorkspace;
    if (!workspace) return null;
    const stages = ensureWorkspaceStages(workspace).sort(
      (left, right) => left.sortOrder - right.sortOrder || left.id - right.id,
    );
    const status = task.status ?? 'todo';
    if (status === 'done' && workspace.doneStageId) return workspace.doneStageId;
    if (status === 'cancelled' && workspace.cancelledStageId) return workspace.cancelledStageId;
    const legacyName: Record<string, string> = {
      todo: 'К выполнению',
      in_progress: 'В работе',
      review: 'На проверке',
      done: 'Готово',
      cancelled: 'Отменено',
    };
    const name = legacyName[status] ?? 'К выполнению';
    return stages.find((stage) => stage.name === name)?.id ?? stages[0]?.id ?? null;
  };

  const taskTypeRef = (typeId: number | null | undefined): Record<string, unknown> | null => {
    if (typeId === null || typeId === undefined) return null;
    const type = mockTaskTypes.find((candidate) => candidate.id === typeId);

    return type
      ? { id: type.id, name: type.name, color: type.color, isActive: type.isActive }
      : null;
  };

  const mockUserName = (id: number): string => {
    const user = DEMO_USERS.find((candidate) => Number(candidate.userId) === id);
    if (!user) return `Пользователь #${id}`;
    const name = [user.lastName, user.firstName].filter(Boolean).join(' ').trim();
    return name || user.email;
  };

  const presentMockTask = (task: MockTask): Record<string, unknown> => {
    const typeId = task.typeId ?? null;
    const workspaceId = task.workspaceId ?? defaultTaskWorkspace?.id ?? null;
    const workspace = mockTaskWorkspaces.find((candidate) => candidate.id === workspaceId);
    const stageId = resolveTaskStageId(task, workspaceId);
    const rawAssignees =
      task.assignees && task.assignees.length > 0
        ? task.assignees
        : task.assigneeId !== null && task.assigneeId !== undefined
          ? [{ id: task.assigneeId, name: null }]
          : [];
    const assignees = rawAssignees.map((assignee) => ({
      id: assignee.id,
      name: assignee.name ?? `Пользователь #${assignee.id}`,
    }));
    const assigneeId = assignees[0]?.id ?? null;
    const assigneeName = assignees[0]?.name ?? null;
    const managerId = task.managerId ?? null;
    const managerName =
      managerId === null
        ? null
        : (task.managerName ?? mockUserName(managerId));
    const observers = (task.observers ?? []).map((observer) => ({
      id: observer.id,
      name: observer.name ?? mockUserName(observer.id),
    }));

    return {
      id: task.id,
      title: task.title,
      description: task.description ?? null,
      status: task.status ?? 'todo',
      stageId,
      stage: presentTaskStage(stageId),
      priority: task.priority ?? 'normal',
      dueDate: task.dueDate ?? null,
      completedAt: task.completedAt ?? null,
      assigneeId,
      assigneeName,
      assignees,
      managerId,
      managerName,
      observers,
      authorId: task.authorId ?? ROLE_USER_ID[role],
      projectId: task.projectId ?? null,
      counterpartyId: null,
      documentId: null,
      legalEntityId: null,
      entityType: task.entityType ?? null,
      entityId: task.entityId ?? null,
      typeId,
      taskTypeId: typeId,
      taskType: taskTypeRef(typeId),
      workspaceId,
      workspaceName: workspace?.name ?? null,
      boardPosition: task.id,
      createdAt: task.createdAt ?? '2026-12-01T10:00:00+00:00',
      updatedAt: null,
      deletedAt: null,
    };
  };

  const mockTasks: Array<Record<string, unknown>> = (options.tasks ?? []).map((task) =>
    presentMockTask(task),
  );
  let taskNextId = Math.max(0, ...mockTasks.map((task) => Number(task.id))) + 1;

  const filterMockTasks = (params: URLSearchParams): Array<Record<string, unknown>> => {
    const entityType = params.get('entityType');
    const entityId = params.get('entityId');
    const projectId = params.get('projectId');
    const typeId = params.get('typeId');
    const status = params.get('status');
    const stageId = params.get('stageId');
    const priority = params.get('priority');
    const workspaceId = params.get('workspaceId');
    const mine = params.get('mine');
    const query = (params.get('q') ?? '').trim().toLowerCase();

    return mockTasks.filter((task) => {
      if (entityType && task.entityType !== entityType) return false;
      if (entityId && String(task.entityId ?? '') !== entityId) return false;
      if (projectId && String(task.projectId ?? '') !== projectId) return false;
      if (typeId && String(task.taskTypeId ?? '') !== typeId) return false;
      if (status && task.status !== status) return false;
      if (stageId && String(task.stageId ?? '') !== stageId) return false;
      if (priority && task.priority !== priority) return false;
      if (workspaceId && String(task.workspaceId ?? '') !== workspaceId) return false;
      const currentUserId = ROLE_USER_ID[role];
      const assigneeIds = Array.isArray(task.assignees)
        ? task.assignees.map((assignee) => Number(assignee.id))
        : [];
      const observerIds = Array.isArray(task.observers)
        ? task.observers.map((observer) => Number(observer.id))
        : [];
      const isAssignee =
        assigneeIds.includes(currentUserId) || Number(task.assigneeId ?? 0) === currentUserId;
      const isManager = Number(task.managerId ?? 0) === currentUserId;
      const isObserver = observerIds.includes(currentUserId);
      const isParticipant = isAssignee || isManager || isObserver;
      if (mine === 'assignee' && !isParticipant) return false;
      if (mine === '1' && !isParticipant && Number(task.authorId ?? 0) !== currentUserId) return false;
      if (query !== '' && !String(task.title).toLowerCase().includes(query)) return false;

      return true;
    });
  };

  const mockAutomationRules: MockAutomationRule[] = (options.automationRules ?? []).map((rule) => ({
    ...rule,
    conditions: rule.conditions,
    actions: rule.actions.map((action) => ({ ...action, params: { ...action.params } })),
  }));
  const mockAutomationLogs: MockAutomationLog[] = (options.automationLogs ?? []).map((log) => ({ ...log }));
  let automationNextRuleId = Math.max(0, ...mockAutomationRules.map((rule) => rule.id)) + 1;
  let automationNextLogId = Math.max(0, ...mockAutomationLogs.map((log) => log.id)) + 1;
  let automationDraft: { id: number; payload: Record<string, unknown>; legalEntityId: number | null; updatedAt: string } | null = null;

  const cloneCustomFields = (fields: MockDealCustomField[]): MockDealCustomField[] =>
    fields.map((field) => ({
      ...field,
      options: Array.isArray(field.options)
        ? field.options.map((option) => ({ ...option }))
        : field.options,
    }));

  const mockDealCustomFields: MockDealCustomField[] = cloneCustomFields(
    options.dealCustomFields ?? [],
  );
  const mockContactCustomFields: MockDealCustomField[] = cloneCustomFields(
    options.contactCustomFields ?? [],
  );
  const mockCounterpartyCustomFields: MockDealCustomField[] = cloneCustomFields(
    options.counterpartyCustomFields ?? [],
  );
  const customFieldCollections: Record<
    'deal' | 'contact' | 'counterparty',
    MockDealCustomField[]
  > = {
    deal: mockDealCustomFields,
    contact: mockContactCustomFields,
    counterparty: mockCounterpartyCustomFields,
  };
  const customFieldNextIds: Record<'deal' | 'contact' | 'counterparty', number> = {
    deal: Math.max(0, ...mockDealCustomFields.map((field) => field.id)) + 1,
    contact: Math.max(0, ...mockContactCustomFields.map((field) => field.id)) + 1,
    counterparty: Math.max(0, ...mockCounterpartyCustomFields.map((field) => field.id)) + 1,
  };

  const defaultDealCounterpartySeed = mockCounterparties.find(
    (item) => Number(item.id) === 1,
  );
  const defaultDealDetail: Record<string, unknown> = {
    title: 'Внедрение CRM',
    description: null,
    amount: 150000,
    currency: 'RUB',
    pipelineId: 1,
    stageId: 1,
    typeId: null,
    counterpartyId: 1,
    contactId: null,
    responsibleId: 1,
    projectId: null,
    contractId: null,
    legalEntityId: null,
    status: 'open',
    closedAt: null,
    dueDate: '2026-12-01',
    createdAt: '2026-11-01T10:00:00+00:00',
    updatedAt: null,
    automationPaused: false,
    pipeline: {
      id: 1,
      name: 'Продажи',
      isDefault: true,
      sortOrder: 0,
      autoWonStageId: 3,
      autoLostStageId: 4,
      dealsCount: 1,
      stages: [
        { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' },
        { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open' },
        { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won' },
        { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost' },
      ],
    },
    stage: { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' },
    tags: [],
    counterparty: {
      id: Number(defaultDealCounterpartySeed?.id ?? 1),
      name: String(defaultDealCounterpartySeed?.name ?? 'ООО Ромашка'),
      phone: defaultDealCounterpartySeed?.phone ?? '+7 999 000-00-01',
      email: defaultDealCounterpartySeed?.email ?? 'client@example.com',
    },
    responsible: { id: 1, name: 'Борисов Борис' },
    project: null,
    contract: null,
    type: null,
    ...(options.dealDetail ?? {}),
    id: 1,
    customFields: {
      ...(options.dealCustomFieldValues ?? {}),
      ...((options.dealDetail?.customFields as Record<string, unknown> | undefined) ?? {}),
    },
  };
  const mockDeals = new Map<number, Record<string, unknown>>([
    [1, defaultDealDetail],
  ]);
  let dealNextId = 2;

  const dealHistoryUserName = (() => {
    const user = DEMO_USERS.find((candidate) => Number(candidate.userId) === ROLE_USER_ID[role]);
    if (!user) return role;
    return [user.lastName, user.firstName, user.middleName]
      .filter((part): part is string => typeof part === 'string' && part.trim() !== '')
      .join(' ');
  })();

  type MockDealItemRecord = {
    id: number;
    dealId: number;
    productId: number | null;
    name: string;
    unit: string;
    quantity: string;
    price: number;
    discountPercent: number;
    vatRate: number | null;
    sortOrder: number;
    source: 'manual' | 'amocrm';
    externalId: string | null;
    createdAt: string;
    updatedAt: string | null;
  };

  const normalizeDealQuantity = (value: string): string => {
    const trimmed = String(value).trim().replace(',', '.');
    if (!/^\d{1,11}(?:\.\d{1,4})?$/.test(trimmed)) return trimmed;
    const [integerRaw, fractionRaw = ''] = trimmed.split('.');
    const integer = integerRaw.replace(/^0+(?=\d)/, '') || '0';
    const fraction = fractionRaw.replace(/0+$/, '');
    return fraction === '' ? integer : `${integer}.${fraction}`;
  };
  const normalizeDealPercent = (value: unknown): number => {
    const parsed = Number(value);
    if (!Number.isFinite(parsed)) return 0;
    return Math.min(100, Math.max(0, Math.trunc(parsed)));
  };

  const mockDealItems: MockDealItemRecord[] = [];
  const usedDealItemIds = new Set<number>();
  for (const seed of options.dealItems ?? []) {
    if (seed.id !== undefined) usedDealItemIds.add(Number(seed.id));
  }
  let nextDealItemId = Math.max(0, ...usedDealItemIds) + 1;
  const allocateDealItemId = (): number => {
    while (usedDealItemIds.has(nextDealItemId)) nextDealItemId += 1;
    const id = nextDealItemId;
    nextDealItemId += 1;
    usedDealItemIds.add(id);
    return id;
  };
  for (const [index, seed] of (options.dealItems ?? []).entries()) {
    const id = seed.id !== undefined ? Number(seed.id) : allocateDealItemId();
    usedDealItemIds.add(id);
    const dealId = Number(seed.dealId ?? 1);
    if (!mockDeals.has(dealId)) mockDeals.set(dealId, { ...defaultDealDetail, id: dealId });
    mockDealItems.push({
      id,
      dealId,
      productId: seed.productId == null ? null : Number(seed.productId),
      name: String(seed.name ?? '').trim(),
      unit: (seed.unit ?? 'шт').trim() || 'шт',
      quantity: normalizeDealQuantity(String(seed.quantity ?? '1')),
      price: Math.trunc(Number(seed.price ?? 0)),
      discountPercent: normalizeDealPercent(seed.discountPercent),
      vatRate: seed.vatRate == null ? null : Number(seed.vatRate),
      sortOrder:
        seed.sortOrder !== undefined ? Math.max(0, Math.trunc(Number(seed.sortOrder))) : index * 10,
      source: 'manual',
      externalId: null,
      createdAt: seed.createdAt ?? '2026-12-01T10:00:00+00:00',
      updatedAt: seed.updatedAt ?? null,
    });
  }
  const getDealItems = (dealId: number): MockDealItemRecord[] =>
    mockDealItems
      .filter((item) => item.dealId === dealId)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
  const dealItemLine = (item: MockDealItemRecord) =>
    calculateDealLineTotals(item.quantity, item.price, item.discountPercent, item.vatRate);
  const presentDealItem = (item: MockDealItemRecord): Record<string, unknown> => {
    const line = dealItemLine(item);
    return {
      id: item.id,
      dealId: item.dealId,
      productId: item.productId,
      name: item.name,
      unit: item.unit,
      quantity: item.quantity,
      price: item.price,
      discountPercent: item.discountPercent,
      subtotal: line.subtotal,
      discountAmount: line.discountAmount,
      amount: line.amount,
      totalAmount: line.amount,
      vatRate: item.vatRate,
      vatAmount: line.vatAmount,
      sortOrder: item.sortOrder,
      source: item.source,
      externalId: item.externalId,
      createdAt: item.createdAt,
      updatedAt: item.updatedAt,
    };
  };
  const recalculateDealFromItems = (dealId: number): void => {
    const items = getDealItems(dealId);
    if (items.length === 0) return;
    const total = items.reduce((sum, item) => sum + Number(dealItemLine(item).amount), 0);
    const deal = mockDeals.get(dealId);
    if (deal) {
      deal.amount = total;
      deal.updatedAt = '2026-12-02T10:00:00+00:00';
    }
  };
  const validateDealItemPayload = (
    body: Record<string, unknown>,
    partial: boolean,
  ): { errors: Record<string, string[]>; data: Record<string, unknown> } => {
    const errors: Record<string, string[]> = {};
    const data: Record<string, unknown> = {};
    const has = (key: string) => Object.prototype.hasOwnProperty.call(body, key);

    if (!partial || has('name')) {
      const name = typeof body.name === 'string' ? body.name.trim() : '';
      if (name === '' || name.length > 255) {
        errors.name = ['Наименование должно быть от 1 до 255 символов.'];
      } else {
        data.name = name;
      }
    }
    if (!partial || has('quantity')) {
      const raw = body.quantity === undefined || body.quantity === null ? '' : String(body.quantity).trim();
      if (!/^\d{1,11}(?:[.,]\d{1,4})?$/.test(raw)) {
        errors.quantity = ['Количество должно быть положительным числом до 4 знаков после запятой.'];
      } else {
        const normalized = normalizeDealQuantity(raw);
        if (Number(normalized) <= 0) errors.quantity = ['Количество должно быть больше нуля.'];
        else data.quantity = normalized;
      }
    }
    if (!partial || has('price')) {
      const price = Number(body.price);
      if (!Number.isInteger(price) || price < 0) {
        errors.price = ['Цена должна быть неотрицательным целым числом (копейки).'];
      } else {
        data.price = price;
      }
    }
    if (has('unit')) {
      const unit = typeof body.unit === 'string' ? body.unit.trim() : '';
      if (unit === '' || unit.length > 16) errors.unit = ['Единица должна быть от 1 до 16 символов.'];
      else data.unit = unit;
    } else if (!partial) {
      data.unit = 'шт';
    }
    if (has('productId')) {
      if (body.productId === null || body.productId === '') data.productId = null;
      else {
        const productId = Number(body.productId);
        if (!Number.isInteger(productId) || productId < 1) errors.productId = ['Некорректный товар.'];
        else data.productId = productId;
      }
    } else if (!partial) {
      data.productId = null;
    }
    if (has('vatRate')) {
      if (body.vatRate === null || body.vatRate === '') data.vatRate = null;
      else {
        const vatRate = Number(body.vatRate);
        if (!Number.isInteger(vatRate) || vatRate < 0 || vatRate > 100) {
          errors.vatRate = ['Ставка НДС от 0 до 100%.'];
        } else {
          data.vatRate = vatRate;
        }
      }
    } else if (!partial) {
      data.vatRate = null;
    }
    if (has('discountPercent')) {
      const raw = body.discountPercent;
      const discount =
        raw === null || raw === undefined || raw === '' ? 0 : Number(raw);
      if (!Number.isInteger(discount) || discount < 0 || discount > 100) {
        errors.discountPercent = ['Скидка должна быть от 0 до 100%.'];
      } else {
        data.discountPercent = discount;
      }
    } else if (!partial) {
      data.discountPercent = 0;
    }
    if (has('sortOrder')) {
      const sortOrder = Number(body.sortOrder);
      if (!Number.isInteger(sortOrder) || sortOrder < 0) {
        errors.sortOrder = ['Порядок сортировки должен быть неотрицательным.'];
      } else {
        data.sortOrder = sortOrder;
      }
    }
    return { errors, data };
  };

  type MockDealCommentRecord = {
    id: number;
    dealId: number;
    content: string;
    authorId: number | null;
    createdAt: string;
  };
  const mockDealComments: MockDealCommentRecord[] = [];
  const usedDealCommentIds = new Set<number>();
  for (const seed of options.dealComments ?? []) {
    if (seed.id !== undefined) usedDealCommentIds.add(Number(seed.id));
  }
  let nextDealCommentId = Math.max(0, ...usedDealCommentIds) + 1;
  for (const seed of options.dealComments ?? []) {
    const id = seed.id !== undefined ? Number(seed.id) : nextDealCommentId++;
    usedDealCommentIds.add(id);
    const dealId = Number(seed.dealId ?? 1);
    if (!mockDeals.has(dealId)) mockDeals.set(dealId, { ...defaultDealDetail, id: dealId });
    mockDealComments.push({
      id,
      dealId,
      content: String(seed.content ?? ''),
      authorId: seed.authorId === undefined ? ROLE_USER_ID[role] : seed.authorId,
      createdAt: seed.createdAt ?? '2026-12-01T10:00:00+00:00',
    });
  }

  const defaultDealHistory: Array<Record<string, unknown>> = [
    {
      id: 5,
      entityType: 'deal',
      entityId: '1',
      action: 'update',
      userId: '1',
      userName: 'Абрамов Алексей Викторович',
      userRoles: ['admin'],
      changes: {
        event: 'deal.payment_link_sent',
        invoiceId: 1,
        invoiceNumber: 'СЧ-2026-0001',
        recipient: 'client@example.com',
        channel: 'email',
      },
      labels: {},
      createdAt: '2026-11-23 12:40:00',
    },
    {
      id: 4,
      entityType: 'deal',
      entityId: '1',
      action: 'update',
      userId: '1',
      userName: 'Абрамов Алексей Викторович',
      userRoles: ['admin'],
      changes: {
        event: 'deal.stage_changed',
        reason: 'manual',
        stageId: { old: 1, new: 2 },
        status: { old: 'open', new: 'open' },
      },
      labels: { stageId: { old: 'Новая', new: 'Переговоры' } },
      createdAt: '2026-11-23 12:35:00',
    },
    {
      id: 3,
      entityType: 'deal',
      entityId: '1',
      action: 'update',
      userId: null,
      userName: null,
      userRoles: [],
      changes: {
        event: 'deal.document_attached',
        documentId: 1,
        documentTitle: 'КП по внедрению CRM.docx',
        documentKind: 'other',
        documentSource: 'generate',
      },
      labels: {},
      createdAt: '2026-11-22 17:10:00',
    },
    {
      id: 2,
      entityType: 'deal',
      entityId: '1',
      action: 'update',
      userId: '2',
      userName: 'Борисов Борис Борисович',
      userRoles: ['manager'],
      changes: {
        amount: { old: 100000, new: 150000 },
        currency: { old: 'RUB', new: 'RUB' },
        tags: { old: [1], new: [1] },
      },
      labels: { tags: { old: ['VIP'], new: ['VIP'] } },
      createdAt: '2026-11-21 09:15:00',
    },
    {
      id: 1,
      entityType: 'deal',
      entityId: '1',
      action: 'create',
      userId: '2',
      userName: 'Борисов Борис Борисович',
      userRoles: ['manager'],
      changes: {},
      labels: {},
      createdAt: '2026-11-20 08:00:00',
    },
  ];
  const dealHistoryStore = new Map<number, Array<Record<string, unknown>>>();
  const initialDealHistory = options.dealHistory ?? defaultDealHistory;
  dealHistoryStore.set(
    1,
    initialDealHistory.map((entry) => ({ ...entry })),
  );
  let dealHistoryNextId =
    Math.max(0, ...initialDealHistory.map((entry) => Number(entry.id ?? 0))) + 1;
  const pushDealHistory = (
    dealId: number,
    action: 'create' | 'update' | 'delete' | 'restore',
    changes: Record<string, unknown> = {},
    labels: Record<string, unknown> = {},
  ): void => {
    const entries = dealHistoryStore.get(dealId) ?? [];
    entries.unshift({
      id: dealHistoryNextId++,
      entityType: 'deal',
      entityId: String(dealId),
      action,
      userId: String(ROLE_USER_ID[role]),
      userName: dealHistoryUserName,
      userRoles: [role],
      changes,
      labels,
      createdAt: new Date().toISOString().replace('T', ' ').slice(0, 19),
    });
    dealHistoryStore.set(dealId, entries);
  };

  const countCustomFieldUsage = (
    entityType: 'deal' | 'contact' | 'counterparty',
    code: string,
  ): number => {
    const records =
      entityType === 'deal'
        ? [...mockDeals.values()]
        : entityType === 'contact'
          ? mockContacts
          : mockCounterparties;
    let count = 0;
    for (const record of records) {
      const values =
        record.customFields !== null && typeof record.customFields === 'object'
          ? (record.customFields as Record<string, unknown>)
          : {};
      const value = values[code];
      if (value !== null && value !== undefined && value !== '' && !(Array.isArray(value) && value.length === 0)) {
        count += 1;
      }
    }
    return count;
  };

  const presentCustomField = (
    field: MockDealCustomField,
    entityType: 'deal' | 'contact' | 'counterparty' = 'deal',
  ): Record<string, unknown> => {
    const referenceTarget =
      field.referenceTarget ??
      (field.options !== null &&
      typeof field.options === 'object' &&
      !Array.isArray(field.options) &&
      typeof field.options.target === 'string'
        ? field.options.target
        : null);

    return {
      id: field.id,
      entityType,
      code: field.code,
      name: field.name,
      type: field.type,
      description: field.description ?? null,
      options: Array.isArray(field.options)
        ? field.options
        : referenceTarget
          ? { target: referenceTarget }
          : null,
      referenceTarget,
      defaultValue: field.defaultValue ?? null,
      isRequired: field.isRequired ?? false,
      isActive: field.isActive ?? true,
      showInCard: field.showInCard ?? true,
      showInForm: field.showInForm ?? true,
      sortOrder: field.sortOrder ?? 0,
      archivedAt: field.archivedAt ?? null,
      createdByUserId: 1,
      usageCount: countCustomFieldUsage(entityType, field.code),
      createdAt: '2026-12-01T10:00:00+00:00',
      updatedAt: null,
    };
  };

  const customFieldAutomationType = (type: MockDealCustomField['type']): string => {
    switch (type) {
      case 'text':
        return 'string';
      case 'textarea':
        return 'text';
      case 'select':
        return 'enum';
      case 'multiselect':
        return 'array';
      case 'reference':
        return 'reference';
      default:
        return type;
    }
  };

  const customFieldOperators = (type: string): string[] => {
    switch (type) {
      case 'integer':
      case 'money':
      case 'number':
      case 'date':
      case 'datetime':
        return ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'not_in', 'between', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'];
      case 'boolean':
        return ['eq', 'neq', 'is_null', 'is_not_null', 'changed_from', 'changed_to'];
      case 'enum':
      case 'reference':
        return ['eq', 'neq', 'in', 'not_in', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'];
      case 'array':
        return ['eq', 'neq', 'in', 'not_in', 'contains', 'not_contains', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'];
      default:
        return ['eq', 'neq', 'in', 'not_in', 'contains', 'not_contains', 'starts_with', 'ends_with', 'is_null', 'is_not_null', 'changed_from', 'changed_to', 'field_ref'];
    }
  };

  const buildAutomationMeta = (): Record<string, unknown> => {
    const customMeta: Record<string, Record<string, unknown>> = {};
    for (const field of mockDealCustomFields) {
      if (!(field.isActive ?? true) || field.archivedAt) continue;
      const type = customFieldAutomationType(field.type);
      const options = Array.isArray(field.options) ? field.options : null;
      const enumValues = options ? options.map((option) => option.value) : null;
      customMeta[`custom.${field.code}`] = {
        name: `custom.${field.code}`,
        label: field.name,
        type,
        operators: customFieldOperators(type),
        nullable: !(field.isRequired ?? false),
        enumValues,
        options,
        referenceTarget: field.referenceTarget ?? null,
      };
    }

    const dealFields = {
      ...(AUTOMATION_META.fields.deal ?? {}),
      ...customMeta,
    };
    const names = new Set([
      ...(AUTOMATION_META.customFields.deal ?? []),
      ...Object.keys(customMeta),
    ]);

    return {
      ...AUTOMATION_META,
      fields: {
        ...AUTOMATION_META.fields,
        deal: dealFields,
      },
      customFields: {
        ...AUTOMATION_META.customFields,
        deal: [...names],
      },
    };
  };


  // === Payroll / production calendar mocks ===
  const payrollYearNow = new Date().getFullYear();
  type MockCalendarDay = {
    date: string;
    isWorking: boolean;
    note: string | null;
    dayType: 'working' | 'weekend' | 'holiday' | 'shortened';
    hours: number;
    source?: string;
    isOverride?: boolean;
  };
  const mockPayrollEmployees = [
    {
      id: 1,
      fullName: 'Смирнова Анна Сергеевна',
      position: 'Главный бухгалтер',
      phone: null,
      email: 'smirnova@finik.local',
      birthDate: '1988-03-12',
      managerId: null,
      managerName: null,
      employmentType: 'full-time',
      schedule: '5/2',
      probationEndDate: null,
      address: 'Москва, ул. Тверская, 1',
      hireDate: '2020-01-15',
      terminationDate: null,
      salary: 12000000,
      currency: 'RUB',
      paymentDay: 10,
      status: 'active',
      createdAt: '2020-01-15T00:00:00+00:00',
      updatedAt: null,
      departmentId: null,
      departmentName: null,
      userId: null,
      userName: null,
      userEmail: null,
    },
    {
      id: 2,
      fullName: 'Кузнецов Дмитрий Игоревич',
      position: 'Менеджер по продажам',
      phone: null,
      email: 'kuznetsov@finik.local',
      birthDate: '1991-07-20',
      managerId: null,
      managerName: null,
      employmentType: 'full-time',
      schedule: '5/2',
      probationEndDate: null,
      address: 'Москва, ул. Арбат, 5',
      hireDate: '2022-02-01',
      terminationDate: null,
      salary: 9000000,
      currency: 'RUB',
      paymentDay: 10,
      status: 'active',
      createdAt: '2022-02-01T00:00:00+00:00',
      updatedAt: null,
      departmentId: null,
      departmentName: null,
      userId: null,
      userName: null,
      userEmail: null,
    },
    {
      id: 3,
      fullName: 'Волкова Мария Павловна',
      position: 'Финансовый аналитик',
      phone: null,
      email: 'volkova@finik.local',
      birthDate: null,
      managerId: null,
      managerName: null,
      employmentType: 'full-time',
      schedule: '5/2',
      probationEndDate: null,
      address: null,
      hireDate: '2023-04-10',
      terminationDate: null,
      salary: 8000000,
      currency: 'RUB',
      paymentDay: 10,
      status: 'active',
      createdAt: '2023-04-10T00:00:00+00:00',
      updatedAt: null,
      departmentId: null,
      departmentName: null,
      userId: null,
      userName: null,
      userEmail: null,
    },
  ];
  const employeeNameById = (id: number): string =>
    mockPayrollEmployees.find((employee) => employee.id === id)?.fullName ?? 'Сотрудник';

  const makeMockContract = (
    id: number,
    employeeId: number,
    salaryKopecks: number,
    status: 'draft' | 'active' | 'terminated' = 'active',
  ) => ({
    id,
    employeeId,
    number: `ТД-${String(id).padStart(4, '0')}`,
    type: 'main',
    typeLabel: 'Основной',
    signedAt: `${mockPayrollEmployees.find((item) => item.id === employeeId)?.hireDate ?? '2025-01-01'}T00:00:00+00:00`,
    startDate: mockPayrollEmployees.find((item) => item.id === employeeId)?.hireDate ?? '2025-01-01',
    endDate: null,
    position: mockPayrollEmployees.find((item) => item.id === employeeId)?.position ?? 'Специалист',
    salaryKopecks,
    probationMonths: 0,
    status,
    statusLabel: status === 'active' ? 'Действует' : status === 'draft' ? 'Черновик' : 'Расторгнут',
    terminationDate: null,
    terminationReason: null,
    orderId: null,
  });
  const mockEmploymentContracts: Record<number, Array<Record<string, unknown>>> = {
    1: [makeMockContract(1, 1, 12000000)],
    2: [makeMockContract(2, 2, 9000000)],
    3: [makeMockContract(3, 3, 8000000)],
  };
  let mockContractNextId = 100;

  // === Staffing (штатное расписание) mocks ===
  type MockDepartmentRecord = {
    id: number;
    name: string;
    code: string | null;
    legalEntityId: number | null;
    legalEntityName: string | null;
    parentId: number | null;
    parentName: string | null;
    responsibleUserId: number | null;
    responsibleUserName: string | null;
    isActive: boolean;
    description: string | null;
    createdAt: string;
    updatedAt: string | null;
  };
  type MockStaffPositionRecord = {
    id: number;
    name: string;
    code: string;
    departmentId: number | null;
    departmentName: string | null;
    salaryMinKopecks: number;
    salaryMaxKopecks: number;
    rate: string;
    status: 'active' | 'archived';
    statusLabel: string;
    sortOrder: number;
    createdAt: string;
    updatedAt: string | null;
  };
  type MockStaffUnitRecord = {
    id: number;
    positionId: number;
    positionName: string | null;
    departmentId: number | null;
    employeeId: number | null;
    employeeName: string | null;
    rate: string;
    salaryKopecks: number;
    startDate: string;
    endDate: string | null;
    isActive: boolean;
    createdAt: string;
    updatedAt: string | null;
  };

  const todayApiDate = (): string => {
    const now = new Date();
    const pad = (value: number): string => String(value).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
  };
  const normalizeMockRate = (rate: string | undefined): string => {
    if (rate === undefined || rate.trim() === '') return '1.00';
    const parts = rate.trim().replace(',', '.').split('.');
    const whole = Math.max(0, Number.parseInt(parts[0] ?? '0', 10) || 0);
    const fraction = (parts[1] ?? '').padEnd(2, '0').slice(0, 2);
    return `${whole}.${fraction}`;
  };
  const mockRateHundredths = (rate: string): number => {
    const [whole = '0', fraction = '00'] = normalizeMockRate(rate).split('.');
    return Number(whole) * 100 + Number(fraction);
  };
  const mockFormatHundredths = (value: number): string =>
    `${Math.floor(value / 100)}.${String(value % 100).padStart(2, '0')}`;
  const mockUnitIsActive = (startDate: string, endDate: string | null): boolean => {
    const current = todayApiDate();
    return startDate <= current && (endDate === null || endDate >= current);
  };

  const mockDepartments: MockDepartmentRecord[] = (options.departments ?? []).map((department) => ({
    id: department.id,
    name: department.name,
    code: department.code ?? null,
    legalEntityId: null,
    legalEntityName: null,
    parentId: null,
    parentName: null,
    responsibleUserId: null,
    responsibleUserName: null,
    isActive: department.isActive ?? true,
    description: null,
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
  }));

  const mockStaffPositions: MockStaffPositionRecord[] = (options.staffPositions ?? []).map(
    (input, index) => {
      const status = input.status ?? 'active';
      const min = input.salaryMinKopecks ?? 0;
      const max = input.salaryMaxKopecks ?? min;
      const department =
        input.departmentId == null
          ? undefined
          : mockDepartments.find((item) => item.id === input.departmentId);
      return {
        id: input.id ?? index + 1,
        name: input.name,
        code: input.code,
        departmentId: input.departmentId ?? null,
        departmentName: input.departmentName ?? department?.name ?? null,
        salaryMinKopecks: min,
        salaryMaxKopecks: max,
        rate: normalizeMockRate(input.rate),
        status,
        statusLabel: input.statusLabel ?? (status === 'archived' ? 'В архиве' : 'Активна'),
        sortOrder: input.sortOrder ?? (index + 1) * 10,
        createdAt: '2026-01-01T00:00:00+00:00',
        updatedAt: null,
      };
    },
  );
  let staffPositionNextId = Math.max(0, ...mockStaffPositions.map((position) => position.id)) + 1;

  const mockStaffUnits: MockStaffUnitRecord[] = (options.staffUnits ?? []).map((input, index) => {
    const position = mockStaffPositions.find((item) => item.id === input.positionId);
    const employee =
      input.employeeId == null
        ? undefined
        : mockPayrollEmployees.find((item) => item.id === input.employeeId);
    const endDate = input.endDate ?? null;
    return {
      id: input.id ?? index + 1,
      positionId: input.positionId,
      positionName: input.positionName ?? position?.name ?? null,
      departmentId: input.departmentId ?? position?.departmentId ?? null,
      employeeId: input.employeeId ?? null,
      employeeName: input.employeeName ?? employee?.fullName ?? null,
      rate: normalizeMockRate(input.rate ?? position?.rate),
      salaryKopecks: input.salaryKopecks ?? position?.salaryMinKopecks ?? 0,
      startDate: input.startDate,
      endDate,
      isActive: input.isActive ?? mockUnitIsActive(input.startDate, endDate),
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: null,
    };
  });
  let staffUnitNextId = Math.max(0, ...mockStaffUnits.map((unit) => unit.id)) + 1;

  const buildMockCoverage = (departmentId: number | null) => {
    const current = todayApiDate();
    const rows = mockStaffPositions
      .filter(
        (position) =>
          position.status === 'active' &&
          (departmentId === null || position.departmentId === departmentId),
      )
      .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id)
      .map((position) => {
        const units = mockStaffUnits.filter(
          (unit) =>
            unit.positionId === position.id &&
            unit.startDate <= current &&
            (unit.endDate === null || unit.endDate >= current),
        );
        let occupied = 0;
        let occupiedRateH = 0;
        let vacantRateH = 0;
        for (const unit of units) {
          const rateH = mockRateHundredths(unit.rate);
          if (unit.employeeId !== null) {
            occupied += 1;
            occupiedRateH += rateH;
          } else {
            vacantRateH += rateH;
          }
        }
        return {
          positionId: position.id,
          name: position.name,
          code: position.code,
          departmentId: position.departmentId,
          departmentName: position.departmentName,
          units: units.length,
          occupied,
          vacant: units.length - occupied,
          occupiedRate: mockFormatHundredths(occupiedRateH),
          vacantRate: mockFormatHundredths(vacantRateH),
        };
      });
    const totals = rows.reduce(
      (acc, row) => ({
        units: acc.units + row.units,
        occupied: acc.occupied + row.occupied,
        vacant: acc.vacant + row.vacant,
        occupiedRateH: acc.occupiedRateH + mockRateHundredths(row.occupiedRate),
        vacantRateH: acc.vacantRateH + mockRateHundredths(row.vacantRate),
      }),
      { units: 0, occupied: 0, vacant: 0, occupiedRateH: 0, vacantRateH: 0 },
    );
    return {
      asOf: current,
      departmentId,
      positions: rows,
      totals: {
        units: totals.units,
        occupied: totals.occupied,
        vacant: totals.vacant,
        occupiedRate: mockFormatHundredths(totals.occupiedRateH),
        vacantRate: mockFormatHundredths(totals.vacantRateH),
      },
    };
  };

  const MOCK_SICK_LEAVE_CAUSE_LABEL: Record<string, string> = {
    general_illness: 'Общее заболевание',
    work_injury: 'Производственная травма',
    childcare: 'Уход за ребёнком',
    other: 'Иное',
  };
  const MOCK_SICK_LEAVE_STATUS_LABEL: Record<string, string> = {
    draft: 'Черновик',
    approved: 'Утверждён',
    cancelled: 'Отменён',
  };
  const padSickDate = (value: number): string => String(value).padStart(2, '0');
  type MockSickLeaveRecord = MockSickLeave & {
    status: 'draft' | 'approved' | 'cancelled';
    cause: 'general_illness' | 'work_injury' | 'childcare' | 'other';
    issueDate: string;
  };
  const mockSickLeaves: MockSickLeaveRecord[] = sickLeaves.map((item) => ({
    ...item,
    status: item.status ?? 'draft',
    cause: item.cause ?? 'general_illness',
    issueDate: item.issueDate ?? item.startDate,
  }));
  let nextSickLeaveId =
    Math.max(0, ...mockSickLeaves.map((item) => item.id)) + 1;

  const buildMockSickLeaveCalculation = (input: {
    employeeId: number;
    certificateNumber: string;
    issueDate: string;
    startDate: string;
    endDate: string;
    cause: string;
    manualEarningsYear1Kopecks?: number | null;
    manualEarningsYear2Kopecks?: number | null;
    insuranceExperienceMonthsOverride?: number | null;
  }) => {
    const startYear = Number(input.startDate.slice(0, 4)) || payrollYearNow;
    const referenceYear1 = startYear - 2;
    const referenceYear2 = startYear - 1;
    const manual1 = input.manualEarningsYear1Kopecks ?? null;
    const manual2 = input.manualEarningsYear2Kopecks ?? null;
    const experienceOverride = input.insuranceExperienceMonthsOverride ?? null;
    const earnings1 = manual1 ?? 36500000;
    const earnings2 = manual2 ?? 48000000;
    const limit1 = 222500000;
    const limit2 = 266700000;
    const capped1 = Math.min(earnings1, limit1);
    const capped2 = Math.min(earnings2, limit2);
    const averageDaily = Math.round((capped1 + capped2) / 730);
    const mrotMonthly = 2709300;
    const mrotDaily = Math.round((mrotMonthly * 24) / 730);
    const mrotApplied = mrotDaily > averageDaily;
    const dailyBase = mrotApplied ? mrotDaily : averageDaily;
    const experienceMonths = experienceOverride ?? 96;
    const rateBps = experienceMonths >= 96 ? 10000 : experienceMonths >= 60 ? 8000 : 6000;
    const dailyBenefit = Math.round((dailyBase * rateBps) / 10000);

    const parseDate = (value: string): Date | null => {
      if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
      const [year, month, day] = value.split('-').map(Number);
      const date = new Date(Date.UTC(year, month - 1, day));
      return Number.isNaN(date.getTime()) ? null : date;
    };
    const startDate = parseDate(input.startDate);
    const endDate = parseDate(input.endDate);
    let calendarDays = 10;
    if (startDate && endDate && endDate >= startDate) {
      calendarDays = Math.min(
        366,
        Math.max(1, Math.round((endDate.getTime() - startDate.getTime()) / 86400000) + 1),
      );
    }
    const startBase = startDate ?? new Date(Date.UTC(startYear, 0, 1));
    const employerPaidDays = Math.min(3, calendarDays);
    const monthMap = new Map<string, {
      month: string;
      startDate: string;
      endDate: string;
      calendarDays: number;
      employerDays: number;
      sfrDays: number;
    }>();
    for (let index = 0; index < calendarDays; index += 1) {
      const cursor = new Date(startBase.getTime() + index * 86400000);
      const date = `${cursor.getUTCFullYear()}-${padSickDate(cursor.getUTCMonth() + 1)}-${padSickDate(cursor.getUTCDate())}`;
      const monthKey = date.slice(0, 7);
      const existing = monthMap.get(monthKey) ?? {
        month: monthKey,
        startDate: date,
        endDate: date,
        calendarDays: 0,
        employerDays: 0,
        sfrDays: 0,
      };
      existing.endDate = date;
      existing.calendarDays += 1;
      if (index < employerPaidDays) existing.employerDays += 1;
      else existing.sfrDays += 1;
      monthMap.set(monthKey, existing);
    }
    const months = [...monthMap.values()].map((month) => ({
      ...month,
      employerAmount: month.employerDays * dailyBenefit,
      sfrAmount: month.sfrDays * dailyBenefit,
      totalAmount: month.calendarDays * dailyBenefit,
      limitApplied: false,
      limitKopecks: null as number | null,
    }));
    const employerAmount = employerPaidDays * dailyBenefit;
    const sfrAmount = (calendarDays - employerPaidDays) * dailyBenefit;
    const grossAmount = employerAmount + sfrAmount;
    const ndfl = Math.round((grossAmount * 1300) / 10000);
    const ndflEmployer = Math.round((employerAmount * 1300) / 10000);
    const ndflSfr = ndfl - ndflEmployer;
    const contributions = Math.round((employerAmount * 3000) / 10000);
    const netAmount = employerAmount - ndflEmployer;
    const netSfrAmount = sfrAmount - ndflSfr;
    const totalNetAmount = netAmount + netSfrAmount;
    const warnings: string[] = [];
    if (manual1 !== null) warnings.push(`manual_earnings_year_${referenceYear1}_used`);
    if (manual2 !== null) warnings.push(`manual_earnings_year_${referenceYear2}_used`);
    if (experienceOverride !== null) warnings.push('manual_experience_override_used');
    const causeLabel =
      MOCK_SICK_LEAVE_CAUSE_LABEL[input.cause] ?? input.cause;
    const employeeName = employeeNameById(input.employeeId);
    const breakdown = {
      version: 1,
      calculatedAt: new Date().toISOString(),
      policy: { id: 1, name: `Политика ФОТ РФ на ${startYear} год`, effectiveFrom: `${startYear}-01-01` },
      employee: { id: input.employeeId, fullName: employeeName, currency: 'RUB' },
      certificateNumber: input.certificateNumber,
      issueDate: input.issueDate || input.startDate,
      startDate: input.startDate,
      endDate: input.endDate,
      cause: input.cause,
      causeLabel,
      days: {
        totalCalendarDays: calendarDays,
        employerPaidDays,
        employerDays: employerPaidDays,
        sfrDays: calendarDays - employerPaidDays,
      },
      reference: {
        year1: {
          year: referenceYear1,
          earningsKopecks: earnings1,
          cappedEarningsKopecks: capped1,
          limitKopecks: limit1,
          manual: manual1 !== null,
        },
        year2: {
          year: referenceYear2,
          earningsKopecks: earnings2,
          cappedEarningsKopecks: capped2,
          limitKopecks: limit2,
          manual: manual2 !== null,
        },
        totalCappedEarningsKopecks: capped1 + capped2,
        averageDailyKopecks: averageDaily,
      },
      mrot: {
        monthlyKopecks: mrotMonthly,
        dailyKopecks: mrotDaily,
        source: 'policy',
        applied: mrotApplied,
      },
      experience: {
        months: experienceMonths,
        source: experienceOverride !== null ? 'manual' : 'profile',
        overrideMonths: experienceOverride,
        rateBps,
        rateSource: 'experience',
      },
      daily: {
        baseKopecks: dailyBase,
        rateBps,
        benefitKopecks: dailyBenefit,
        mrotApplied,
      },
      months,
      employerAmount,
      sfrAmount,
      grossAmount,
      ndfl,
      ndflEmployer,
      ndflSfr,
      contributions,
      netAmount,
      netSfrAmount,
      totalNetAmount,
      warnings,
    };
    return {
      employeeId: input.employeeId,
      employeeName,
      certificateNumber: input.certificateNumber,
      issueDate: input.issueDate || input.startDate,
      startDate: input.startDate,
      endDate: input.endDate,
      cause: input.cause,
      causeLabel,
      policyId: 1,
      policyName: `Политика ФОТ РФ на ${startYear} год`,
      currency: 'RUB',
      employerAmount,
      sfrAmount,
      grossAmount,
      ndfl,
      ndflEmployer,
      ndflSfr,
      contributions,
      netAmount,
      netSfrAmount,
      totalNetAmount,
      breakdown,
      warnings,
    };
  };
  const presentMockSickLeave = (record: MockSickLeaveRecord): Record<string, unknown> => {
    const calculated = buildMockSickLeaveCalculation({
      employeeId: record.employeeId,
      certificateNumber: record.certificateNumber,
      issueDate: record.issueDate,
      startDate: record.startDate,
      endDate: record.endDate,
      cause: record.cause,
      manualEarningsYear1Kopecks: record.manualEarningsYear1Kopecks,
      manualEarningsYear2Kopecks: record.manualEarningsYear2Kopecks,
      insuranceExperienceMonthsOverride: record.insuranceExperienceMonthsOverride,
    });
    return {
      ...calculated,
      id: record.id,
      status: record.status,
      statusLabel: MOCK_SICK_LEAVE_STATUS_LABEL[record.status] ?? record.status,
      manualEarningsYear1Kopecks: record.manualEarningsYear1Kopecks ?? null,
      manualEarningsYear2Kopecks: record.manualEarningsYear2Kopecks ?? null,
      insuranceExperienceMonthsOverride: record.insuranceExperienceMonthsOverride ?? null,
      referenceYear1: Number(record.startDate.slice(0, 4)) - 2,
      referenceYear2: Number(record.startDate.slice(0, 4)) - 1,
      breakdown: record.breakdown ?? calculated.breakdown,
      warnings: record.warnings ?? calculated.warnings,
      createdByUserId: 1,
      createdAt: record.createdAt ?? '2026-04-01T00:00:00+00:00',
      updatedAt: record.updatedAt ?? null,
    };
  };

  const padCalendar = (value: number): string => String(value).padStart(2, '0');
  const buildMockCalendarBase = (year: number): Map<string, MockCalendarDay> => {
    const days = new Map<string, MockCalendarDay>();
    const cursor = new Date(year, 0, 1);
    while (cursor.getFullYear() === year) {
      const date = `${year}-${padCalendar(cursor.getMonth() + 1)}-${padCalendar(cursor.getDate())}`;
      const dayOfWeek = cursor.getDay();
      const isWorking = dayOfWeek !== 0 && dayOfWeek !== 6;
      days.set(date, {
        date,
        isWorking,
        note: null,
        dayType: isWorking ? 'working' : 'weekend',
        hours: isWorking ? 8 : 0,
        source: 'base',
        isOverride: false,
      });
      cursor.setDate(cursor.getDate() + 1);
    }
    return days;
  };
  const mockCalendarBaseYears = new Map<number, Map<string, MockCalendarDay>>();
  const mockCalendarYears = new Map<number, Map<string, MockCalendarDay>>();
  const mockCalendarMeta = new Map<number, { source: string; fetchedAt: string | null; forecast: boolean }>();
  const ensureMockBase = (year: number): Map<string, MockCalendarDay> | null => {
    if (year === payrollYearNow || year === payrollYearNow + 1) {
      if (!mockCalendarBaseYears.has(year)) {
        mockCalendarBaseYears.set(year, buildMockCalendarBase(year));
      }
      return mockCalendarBaseYears.get(year) ?? null;
    }
    return mockCalendarBaseYears.get(year) ?? null;
  };
  const ensureMockCalendar = (year: number): Map<string, MockCalendarDay> => {
    if (!mockCalendarYears.has(year)) {
      if (options.payrollCalendar?.empty) {
        mockCalendarYears.set(year, new Map());
      } else {
        const base = ensureMockBase(year);
        mockCalendarYears.set(year, base ? new Map(base) : new Map());
      }
    }
    return mockCalendarYears.get(year) as Map<string, MockCalendarDay>;
  };
  const presentMockCalendar = (year: number): Record<string, unknown> => {
    const days = [...ensureMockCalendar(year).values()].sort((left, right) => left.date.localeCompare(right.date));
    const meta = mockCalendarMeta.get(year) ?? {
      source: 'base',
      fetchedAt: null as string | null,
      forecast: false,
    };
    return {
      year,
      totalDays: days.length,
      workingDays: days.filter((day) => day.isWorking).length,
      weekendDays: days.filter((day) => day.dayType === 'weekend').length,
      holidayDays: days.filter((day) => day.dayType === 'holiday').length,
      shortenedDays: days.filter((day) => day.dayType === 'shortened').length,
      totalHours: days.reduce((sum, day) => sum + day.hours, 0),
      days,
      source: meta.source,
      fetchedAt: meta.fetchedAt,
      forecast: meta.forecast,
      overridesCount: days.filter((day) => day.isOverride === true).length,
    };
  };
  const calendarTypeDefaults = { working: 8, shortened: 7, weekend: 0, holiday: 0 } as const;
  const calendarTypeWorking = { working: true, shortened: true, weekend: false, holiday: false } as const;

  const mockPayrollProfiles = new Map<number, Record<string, unknown>>();
  const defaultProfileFor = (employeeId: number): Record<string, unknown> => ({
    employeeId,
    employeeName: employeeNameById(employeeId),
    isDefault: true,
    taxResidency: 'resident',
    insuranceExperienceMonths: 0,
    districtCoefficientBps: null,
    contributionTariffCode: 'default',
    monthlyNdflDeduction: 0,
    regionalMrotKopecks: null,
    createdAt: '2026-01-01T00:00:00+00:00',
    updatedAt: null,
  });
  const mockPayrollPolicies: Array<{
    id: number;
    effectiveFrom: string;
    name: string;
    status: string;
    config: Record<string, unknown>;
    createdAt: string;
    updatedAt: string | null;
  }> = [
    {
      id: 1,
      effectiveFrom: `${payrollYearNow}-01-01`,
      name: `Политика ФОТ РФ на ${payrollYearNow} год`,
      status: 'active',
      config: {
        ndflBrackets: [
          { upToKopecks: 240000000, rateBps: 1300 },
          { upToKopecks: null, rateBps: 1500 },
        ],
        contributionBaseLimitKopecks: 222500000,
        contributionTariffs: [{ code: 'default', withinLimitBps: 3000, aboveLimitBps: 1510 }],
        mrotKopecks: 2709300,
        districtCoefficientBps: 10000,
        nonResidentNdflBps: 3000,
      },
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: null,
    },
  ];
  const mockEnforcementDocuments: Array<Record<string, unknown>> = [];
  let nextEnforcementDocumentId = 1;
  const mockEnforcementWithholdings: Array<Record<string, unknown>> = [];
  const mockNdflExports: Array<Record<string, unknown>> = [];
  let nextNdflExportId = 1;
  const mockReport2Items = [
    {
      employeeId: 1,
      employeeName: 'Смирнова Анна Сергеевна',
      inn: '770123456789',
      birthDate: '1988-03-12',
      address: 'Москва, ул. Тверская, 1',
      status: 'active',
      ready: true,
      missingFields: [] as string[],
      incomeCodes: [
        {
          incomeCode: '2000',
          amountKopecks: 12000000,
          deductionKopecks: 0,
          taxableBaseKopecks: 12000000,
          taxAssessedKopecks: 1560000,
          taxWithheldKopecks: 1560000,
          entriesCount: 12,
        },
      ],
      totalIncomeKopecks: 12000000,
      totalDeductionKopecks: 0,
      totalTaxableBaseKopecks: 12000000,
      totalTaxAssessedKopecks: 1560000,
      totalTaxWithheldKopecks: 1560000,
      entriesCount: 12,
      warnings: [] as string[],
    },
    {
      employeeId: 3,
      employeeName: 'Волкова Мария Павловна',
      inn: null,
      birthDate: null,
      address: null,
      status: 'active',
      ready: false,
      missingFields: ['inn', 'birthDate', 'address'],
      incomeCodes: [],
      totalIncomeKopecks: 8000000,
      totalDeductionKopecks: 0,
      totalTaxableBaseKopecks: 8000000,
      totalTaxAssessedKopecks: 1040000,
      totalTaxWithheldKopecks: 1040000,
      entriesCount: 12,
      warnings: ['employee_required_data_missing:inn,birthDate,address'],
    },
  ];

  // ── Карточка счёта: позиции, платежи, счета-фактуры, документы, аудит ──────
  type MockInvoiceItemRecord = {
    id: number;
    invoiceId: number;
    productId: number | null;
    name: string;
    unit: string;
    quantity: string;
    price: number;
    discountPercent: number;
    vatRate: number | null;
    sortOrder: number;
    createdAt: string;
    updatedAt: string | null;
  };
  type MockInvoicePaymentRecord = {
    id: number;
    invoiceId: number;
    transactionId: number;
    amount: number;
    source: 'invoice' | 'deal' | 'bank' | 'manual';
    method: string;
    status: 'completed' | 'reversed' | 'failed';
    paidAt: string;
    createdAt: string;
  };
  type MockVatInvoiceRecord = {
    id: number;
    number: string;
    kind: 'sale' | 'purchase';
    status: 'draft' | 'issued' | 'paid' | 'cancelled';
    issuedAt: string;
    counterpartyId: number | null;
    counterpartyName: string | null;
    contactId: number | null;
    contactName: string | null;
    contractId: number | null;
    invoiceId: number | null;
    netAmount: number;
    vatAmount: number;
    grossAmount: number;
    vatRate: number;
    createdAt: string;
    updatedAt: string | null;
  };
  type MockAuditRecord = {
    id: number;
    entityType: string;
    entityId: string;
    action: 'create' | 'update' | 'delete' | 'restore' | 'approve' | 'reject' | 'sync';
    userId: string | null;
    userName: string | null;
    userEmail: string | null;
    changes: Record<string, unknown>;
    createdAt: string;
  };

  const documentKindLabels: Record<string, string> = {
    upd: 'УПД',
    torg12: 'ТОРГ-12',
    ttn: 'ТТН',
    act: 'Акт',
    invoice: 'Счёт',
    contract: 'Договор',
    other: 'Другой',
  };
  const documentStatusLabels: Record<string, string> = {
    draft: 'Черновик',
    ready: 'Готов',
    signed: 'Подписан',
    archived: 'В архиве',
  };
  const auditRoleUser = DEMO_USERS.find((user) => Number(user.userId) === ROLE_USER_ID[role]);
  const auditRoleName = auditRoleUser
    ? [auditRoleUser.lastName, auditRoleUser.firstName, auditRoleUser.middleName]
        .filter((part) => Boolean(part && part.trim()))
        .join(' ')
    : role;
  const auditRoleEmail = auditRoleUser?.email ?? DEMO_ACCOUNTS[role].email;

  const formatAuditDate = (value?: string | null): string => {
    const raw = value ?? new Date().toISOString();
    if (raw.includes('T')) return raw.replace('T', ' ').replace(/\.\d+Z?$/, '').replace(/Z$/, '').slice(0, 19);
    return raw.replace(/\..*$/, '').slice(0, 19);
  };
  const normalizePercentValue = (value: unknown): number => {
    const parsed = Number(value);
    if (!Number.isFinite(parsed)) return 0;
    return Math.min(100, Math.max(0, Math.trunc(parsed)));
  };
  const normalizeQuantityString = (value: string): string => {
    const trimmed = String(value).trim().replace(',', '.');
    if (!/^\d{1,11}(?:\.\d{1,4})?$/.test(trimmed)) return trimmed;
    const [integerRaw, fractionRaw = ''] = trimmed.split('.');
    const integer = integerRaw.replace(/^0+(?=\d)/, '') || '0';
    const fraction = fractionRaw.replace(/0+$/, '');
    return fraction === '' ? integer : `${integer}.${fraction}`;
  };
  const findInvoiceRecord = (id: number): Record<string, unknown> | undefined =>
    mockInvoices.find((item) => Number(item.id) === id);
  const invoiceCounterpartyName = (id: unknown): string | null => {
    if (id === null || id === undefined || id === '') return null;
    const numeric = Number(id);
    return mockCounterparties.find((item) => Number(item.id) === numeric)?.name ?? null;
  };
  const invoiceContactName = (id: unknown): string | null => {
    if (id === null || id === undefined || id === '') return null;
    const numeric = Number(id);
    return mockContacts.find((item) => Number(item.id) === numeric)?.fullName ?? null;
  };

  const mockInvoiceItems: MockInvoiceItemRecord[] = [];
  const usedInvoiceItemIds = new Set<number>();
  const seedItems: Array<{ invoiceId: number; item: MockInvoiceItemSeed }> = [
    ...embeddedInvoiceItems,
    ...(options.invoiceItems ?? []).map((item) => ({ invoiceId: item.invoiceId, item })),
  ];
  for (const seed of seedItems) {
    if (!findInvoiceRecord(seed.invoiceId)) continue;
    if (seed.item.id !== undefined) usedInvoiceItemIds.add(Number(seed.item.id));
  }
  let nextInvoiceItemId = Math.max(0, ...usedInvoiceItemIds) + 1;
  const allocateInvoiceItemId = (): number => {
    while (usedInvoiceItemIds.has(nextInvoiceItemId)) nextInvoiceItemId += 1;
    const id = nextInvoiceItemId;
    nextInvoiceItemId += 1;
    usedInvoiceItemIds.add(id);
    return id;
  };
  const seedSortCounters = new Map<number, number>();
  for (const seed of seedItems) {
    const invoice = findInvoiceRecord(seed.invoiceId);
    if (!invoice) continue;
    const item = seed.item;
    const ordinal = seedSortCounters.get(seed.invoiceId) ?? 0;
    seedSortCounters.set(seed.invoiceId, ordinal + 1);
    mockInvoiceItems.push({
      id: item.id !== undefined ? Number(item.id) : allocateInvoiceItemId(),
      invoiceId: seed.invoiceId,
      productId: item.productId != null ? Number(item.productId) : null,
      name: String(item.name ?? '').trim(),
      unit: (item.unit ?? 'шт').trim() || 'шт',
      quantity: normalizeQuantityString(item.quantity ?? '1'),
      price: Math.trunc(Number(item.price ?? 0)),
      discountPercent: normalizePercentValue(item.discountPercent),
      vatRate: item.vatRate === null || item.vatRate === undefined ? null : Number(item.vatRate),
      sortOrder: item.sortOrder !== undefined ? Math.max(0, Math.trunc(Number(item.sortOrder))) : ordinal * 10,
      createdAt: item.createdAt ?? String(invoice.createdAt ?? '2026-01-01T00:00:00+00:00'),
      updatedAt: item.updatedAt ?? null,
    });
  }
  const getInvoiceItems = (invoiceId: number): MockInvoiceItemRecord[] =>
    mockInvoiceItems
      .filter((item) => item.invoiceId === invoiceId)
      .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
  const mockInvoicePayments: MockInvoicePaymentRecord[] = [];
  const usedInvoicePaymentIds = new Set<number>();
  for (const seed of options.invoicePayments ?? []) {
    if (seed.id !== undefined) usedInvoicePaymentIds.add(Number(seed.id));
  }
  let nextInvoicePaymentId = Math.max(0, ...usedInvoicePaymentIds) + 1;
  let nextInvoiceTransactionId = 9000;
  for (const seed of options.invoicePayments ?? []) {
    const paymentId = seed.id !== undefined ? Number(seed.id) : nextInvoicePaymentId++;
    usedInvoicePaymentIds.add(paymentId);
    mockInvoicePayments.push({
      id: paymentId,
      invoiceId: Number(seed.invoiceId),
      transactionId:
        seed.transactionId !== undefined ? Number(seed.transactionId) : nextInvoiceTransactionId++,
      amount: Math.trunc(Number(seed.amount ?? 0)),
      source:
        seed.source === 'deal' || seed.source === 'bank' || seed.source === 'manual'
          ? seed.source
          : 'invoice',
      method: seed.method && seed.method.trim() !== '' ? seed.method : 'manual',
      status:
        seed.status === 'reversed' || seed.status === 'failed' ? seed.status : 'completed',
      paidAt: seed.paidAt,
      createdAt: seed.createdAt ?? new Date().toISOString(),
    });
  }

  const mockVatInvoices: MockVatInvoiceRecord[] = [];
  const usedVatInvoiceIds = new Set<number>();
  for (const seed of options.invoiceVatInvoices ?? []) {
    if (seed.id !== undefined) usedVatInvoiceIds.add(Number(seed.id));
  }
  let nextVatInvoiceId = Math.max(0, ...usedVatInvoiceIds) + 1;
  for (const seed of options.invoiceVatInvoices ?? []) {
    const id = seed.id !== undefined ? Number(seed.id) : nextVatInvoiceId++;
    usedVatInvoiceIds.add(id);
    const vatRate = Number(seed.vatRate ?? 0);
    const netAmount = Math.trunc(Number(seed.netAmount ?? 0));
    const vatAmount =
      seed.vatAmount !== undefined ? Math.trunc(Number(seed.vatAmount)) : percentOf(netAmount, vatRate);
    mockVatInvoices.push({
      id,
      number: seed.number,
      kind: seed.kind,
      status: seed.status ?? 'draft',
      issuedAt: seed.issuedAt,
      counterpartyId: seed.counterpartyId ?? null,
      counterpartyName:
        seed.counterpartyName ?? invoiceCounterpartyName(seed.counterpartyId),
      contactId: seed.contactId ?? null,
      contactName: seed.contactName ?? invoiceContactName(seed.contactId),
      contractId: seed.contractId ?? null,
      invoiceId: seed.invoiceId ?? null,
      netAmount,
      vatAmount,
      grossAmount:
        seed.grossAmount !== undefined ? Math.trunc(Number(seed.grossAmount)) : netAmount + vatAmount,
      vatRate,
      createdAt: seed.createdAt ?? new Date().toISOString(),
      updatedAt: seed.updatedAt ?? null,
    });
  }

  const mockDocuments: Array<Record<string, unknown>> = [];
  const normalizeDocumentRecord = (
    seed: MockDocumentSeed,
    forcedId?: number,
  ): Record<string, unknown> => {
    const id =
      forcedId ?? (seed.id !== undefined ? Number(seed.id) : Math.max(0, ...mockDocuments.map((item) => Number(item.id))) + 1);
    const kind = seed.kind ?? 'upd';
    const status = seed.status ?? 'draft';
    const issuedAt = seed.issuedAt ?? '2026-01-15';
    return {
      id,
      number: seed.number ?? `DOC-${String(id).padStart(4, '0')}`,
      kind,
      kindLabel: documentKindLabels[kind] ?? kind,
      status,
      statusLabel: documentStatusLabels[status] ?? status,
      issuedAt,
      counterpartyId: seed.counterpartyId ?? null,
      counterpartyName:
        seed.counterpartyName ?? invoiceCounterpartyName(seed.counterpartyId),
      contractId: seed.contractId ?? null,
      invoiceId: seed.invoiceId ?? null,
      projectId: seed.projectId ?? null,
      legalEntityId: seed.legalEntityId ?? null,
      legalEntityRequisiteId: seed.legalEntityRequisiteId ?? null,
      amount: seed.amount ?? null,
      currency: seed.currency ?? 'RUB',
      title: seed.title ?? null,
      description: seed.description ?? null,
      extra: seed.extra ?? null,
      signatures: seed.signatures ?? null,
      sourceEntityType: seed.sourceEntityType ?? null,
      sourceEntityId: seed.sourceEntityId ?? null,
      createdAt: seed.createdAt ?? `${issuedAt}T00:00:00+00:00`,
      updatedAt: seed.updatedAt ?? null,
      deletedAt: seed.deletedAt ?? null,
      archivedAt: seed.archivedAt ?? null,
      archiveReason: seed.archiveReason ?? null,
    };
  };
  if (options.documents !== undefined) {
    for (const seed of options.documents) mockDocuments.push(normalizeDocumentRecord(seed));
  } else {
    mockDocuments.push(
      normalizeDocumentRecord(
        {
          id: 1,
          number: 'UPD-2026-0001',
          kind: 'upd',
          status: 'draft',
          issuedAt: '2026-01-15',
          title: 'УПД',
          amount: 100000,
        },
        1,
      ),
    );
  }
  let nextDocumentId = Math.max(0, ...mockDocuments.map((item) => Number(item.id))) + 1;

  const documentTemplateTypeLabels: Record<string, string> = {
    invoice: 'Счёт',
    act: 'Акт',
    contract: 'Договор',
    'vat-invoice': 'Счёт-фактура',
    'dividend-decision': 'Решение о дивидендах',
    'reconciliation-statement': 'Акт сверки',
    upd: 'УПД',
    torg12: 'ТОРГ-12',
    ttn: 'ТТН',
    other: 'Прочий документ',
  };
  const templateMimeFromFileName = (fileName: string): string => {
    const lower = fileName.toLowerCase();
    if (lower.endsWith('.xlsx')) {
      return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }
    if (lower.endsWith('.html') || lower.endsWith('.htm')) return 'text/html';
    return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
  };
  const defaultDocumentTemplates: MockDocumentTemplateSeed[] = [
    {
      id: 1,
      name: 'Шаблон счёта DOCX',
      documentType: 'invoice',
      fileName: 'invoice-template.docx',
    },
    {
      id: 2,
      name: 'Шаблон акта DOCX',
      documentType: 'act',
      fileName: 'act-template.docx',
    },
    {
      id: 3,
      name: 'Шаблон договора DOCX',
      documentType: 'contract',
      fileName: 'contract-template.docx',
    },
  ];
  const mockDocumentTemplates: Array<Record<string, unknown>> = (
    options.documentTemplates ?? defaultDocumentTemplates
  ).map((seed, index) => {
    const id = seed.id !== undefined ? seed.id : index + 1;
    const documentType = String(seed.documentType);
    const fileName = seed.fileName ?? `${documentType}-template.docx`;
    return {
      id: String(id),
      name: seed.name,
      documentType,
      documentTypeLabel:
        seed.documentTypeLabel ?? documentTemplateTypeLabels[documentType] ?? documentType,
      fileName,
      originalName: seed.originalName ?? null,
      mimeType: seed.mimeType ?? templateMimeFromFileName(fileName),
      size: seed.size ?? 12000,
      isActive: seed.isActive ?? true,
      isBuiltin: seed.isBuiltin ?? seed.builtin ?? false,
      uploadedBy: seed.uploadedBy ?? '1',
      createdAt: seed.createdAt ?? '2026-01-10T10:00:00+00:00',
      updatedAt: seed.updatedAt ?? null,
      downloadUrl: `/document-templates/${String(id)}/download`,
    };
  });
  const numericTemplateIds = mockDocumentTemplates
    .map((item) => Number(item.id))
    .filter((value) => Number.isSafeInteger(value) && value > 0);
  let nextDocumentTemplateId = Math.max(0, ...numericTemplateIds) + 1;
  const findDocumentTemplate = (id: string): Record<string, unknown> | undefined =>
    mockDocumentTemplates.find((item) => String(item.id) === id);
  const deactivateDocumentTemplateSiblings = (documentType: string, exceptId: string): void => {
    for (const item of mockDocumentTemplates) {
      if (String(item.id) !== exceptId && item.documentType === documentType) {
        item.isActive = false;
      }
    }
  };
  const parseMultipartRequest = (
    request: {
      headers(): Record<string, string>;
      postData(): string | null;
      postDataBuffer(): Buffer | null;
    },
  ): Record<string, unknown> => {
    const raw = request.postDataBuffer()?.toString('utf8') ?? request.postData() ?? '';
    const contentType = request.headers()['content-type'] ?? '';
    const boundaryMatch = /boundary=(?:"([^"]+)"|([^;]+))/i.exec(contentType);
    if (!boundaryMatch) {
      try {
        return JSON.parse(raw) as Record<string, unknown>;
      } catch {
        return {};
      }
    }
    const boundary = boundaryMatch[1] ?? boundaryMatch[2];
    const result: Record<string, unknown> = {};
    for (const part of raw.split(`--${boundary}`)) {
      const separatorIndex = part.indexOf('\r\n\r\n');
      if (separatorIndex === -1) continue;
      const partHeaders = part.slice(0, separatorIndex);
      let value = part.slice(separatorIndex + 4);
      if (value.endsWith('\r\n')) value = value.slice(0, -2);
      const nameMatch = /name="([^"]+)"/.exec(partHeaders);
      if (!nameMatch) continue;
      const fieldName = nameMatch[1];
      const filenameMatch = /filename="([^"]*)"/.exec(partHeaders);
      if (filenameMatch) {
        result.file = {
          name: filenameMatch[1],
          size: Buffer.byteLength(value, 'utf8'),
          content: value,
        };
      } else {
        result[fieldName] = value;
      }
    }
    return result;
  };
  const templateUploadOutcome = (
    template: Record<string, unknown>,
    warnings: { unknownPlaceholders?: string[]; withoutPlaceholders?: boolean } = {},
  ): Record<string, unknown> => ({
    template,
    unknownPlaceholders: warnings.unknownPlaceholders ?? [],
    withoutPlaceholders: warnings.withoutPlaceholders ?? false,
  });

  const buildDealFeed = (dealId: number): Record<string, unknown> => {
    const dealTasks = filterMockTasks(
      new URLSearchParams(`entityType=deal&entityId=${dealId}`),
    ).map((task) => ({ type: 'task', ...task }));
    const dealDocuments = mockDocuments
      .filter(
        (document) =>
          !document.deletedAt &&
          document.sourceEntityType === 'deal' &&
          Number(document.sourceEntityId ?? 0) === dealId,
      )
      .map((document) => ({ type: 'document', ...document }));
    const dealInvoices = mockInvoices
      .filter((invoice) => Number(invoice.dealId ?? 0) === dealId)
      .map((invoice) => ({ type: 'invoice', ...invoice }));
    const dealComments = mockDealComments
      .filter((comment) => comment.dealId === dealId)
      .sort((left, right) => right.createdAt.localeCompare(left.createdAt) || right.id - left.id)
      .map((comment) => ({ type: 'comment', ...comment }));
    const postings: Array<Record<string, unknown>> = [];
    return {
      tasks: dealTasks,
      documents: dealDocuments,
      invoices: dealInvoices,
      comments: dealComments,
      postings,
      counts: {
        tasks: dealTasks.length,
        documents: dealDocuments.length,
        invoices: dealInvoices.length,
        comments: dealComments.length,
        postings: postings.length,
      },
    };
  };

  const buildDealPayments = (dealId: number): Record<string, unknown> => {
    const deal = mockDeals.get(dealId) ?? defaultDealDetail;
    const dealCurrency = String(deal.currency ?? 'RUB');
    const total = Number(deal.amount ?? 0);
    const invoiceById = new Map<number, Record<string, unknown>>();
    for (const invoice of mockInvoices) {
      if (Number(invoice.dealId ?? 0) === dealId) {
        invoiceById.set(Number(invoice.id), invoice);
      }
    }
    const rawItems = mockInvoicePayments
      .flatMap((payment) => {
        const invoice = invoiceById.get(payment.invoiceId);
        if (!invoice) return [];
        const source =
          payment.source === 'invoice' || payment.source === 'deal' || payment.source === 'bank'
            ? payment.source
            : 'deal';
        return [
          {
            id: payment.id,
            paidAt: payment.paidAt,
            amount: payment.amount,
            currency: String(invoice.currency ?? 'RUB'),
            source,
            method: payment.method,
            status: payment.status,
            invoiceId: payment.invoiceId,
            invoiceNumber: String(invoice.number ?? ''),
            transactionId: payment.transactionId,
            createdByName: source === 'deal' ? dealHistoryUserName : null,
            createdByType: source === 'deal' ? 'user' : null,
          },
        ];
      })
      .sort((left, right) => {
        const byDate = String(right.paidAt).localeCompare(String(left.paidAt));
        return byDate !== 0 ? byDate : right.id - left.id;
      });
    let paid = 0;
    const missingRates = new Set<string>();
    for (const item of rawItems) {
      if (item.status !== 'completed') continue;
      if (item.currency === dealCurrency) paid += item.amount;
      else missingRates.add(item.currency);
    }
    const missing = [...missingRates].sort();
    const paidValue = missing.length === 0 ? paid : null;
    const remaining = paidValue === null ? null : Math.max(0, total - paidValue);
    const overpaid = paidValue === null ? 0 : Math.max(0, paidValue - total);
    const progressPercent =
      paidValue === null
        ? null
        : total > 0
          ? Math.round(Math.min(100, (paidValue / total) * 100) * 10) / 10
          : 0;
    return {
      items: rawItems,
      summary: {
        currency: dealCurrency,
        total,
        paid: paidValue,
        remaining,
        overpaid,
        progressPercent,
        paymentsCount: rawItems.length,
        missingRates: missing,
      },
    };
  };

  const mockAuditEntries: MockAuditRecord[] = [];
  const usedAuditIds = new Set<number>();
  if (options.auditEntries !== undefined) {
    for (const seed of options.auditEntries) {
      if (seed.id !== undefined) usedAuditIds.add(Number(seed.id));
    }
  }
  let nextAuditId = Math.max(0, ...usedAuditIds) + 1;
  const normalizeAuditEntry = (seed: MockAuditEntrySeed): MockAuditRecord => {
    const id = seed.id !== undefined ? Number(seed.id) : nextAuditId++;
    usedAuditIds.add(id);
    const userId =
      seed.userId === undefined ? String(ROLE_USER_ID[role]) : seed.userId === null ? null : String(seed.userId);
    return {
      id,
      entityType: seed.entityType ?? 'invoice',
      entityId: String(seed.entityId ?? ''),
      action: seed.action ?? 'create',
      userId,
      userName:
        seed.userName !== undefined
          ? seed.userName
          : userId === null
            ? null
            : auditRoleName,
      userEmail:
        seed.userEmail !== undefined
          ? seed.userEmail
          : userId === null
            ? null
            : auditRoleEmail,
      changes: { ...(seed.changes ?? {}) },
      createdAt: formatAuditDate(seed.createdAt),
    };
  };
  if (options.auditEntries !== undefined) {
    for (const seed of options.auditEntries) mockAuditEntries.push(normalizeAuditEntry(seed));
  } else {
    for (const invoice of mockInvoices) {
      mockAuditEntries.push(
        normalizeAuditEntry({
          entityType: 'invoice',
          entityId: Number(invoice.id),
          action: 'create',
          changes: {},
          createdAt: String(invoice.createdAt ?? '2026-01-01T00:00:00+00:00'),
        }),
      );
    }
  }
  const recordAudit = (
    entityType: string,
    entityId: string | number,
    action: MockAuditRecord['action'],
    changes: Record<string, unknown> = {},
  ): void => {
    const entry: MockAuditRecord = {
      id: nextAuditId++,
      entityType,
      entityId: String(entityId),
      action,
      userId: String(ROLE_USER_ID[role]),
      userName: auditRoleName,
      userEmail: auditRoleEmail,
      changes,
      createdAt: formatAuditDate(new Date().toISOString()),
    };
    usedAuditIds.add(entry.id);
    mockAuditEntries.push(entry);
  };

  const presentInvoicePayments = (invoiceId: number): MockInvoicePaymentRecord[] =>
    mockInvoicePayments
      .filter((payment) => payment.invoiceId === invoiceId)
      .sort((left, right) => left.id - right.id);

  const totalsFromInvoiceItems = (
    items: readonly MockInvoiceItemRecord[],
    discountPercent: number,
  ) =>
    calculateInvoiceTotalsPreview(
      items.map((item) => ({
        quantity: item.quantity,
        price: item.price,
        vatRate: item.vatRate,
        discountPercent: item.discountPercent,
      })),
      discountPercent,
    );

  const applyTotalsToInvoice = (
    invoice: Record<string, unknown>,
    totals: {
      subtotal: number;
      lineDiscountAmount: number;
      invoiceDiscountAmount: number;
      vatAmount: number;
      totalAmount: number;
      invoiceDiscountPercent: number;
    },
    syncStatus = true,
  ): void => {
    const paid = Number(invoice.paidAmount ?? 0);
    invoice.discountPercent = totals.invoiceDiscountPercent;
    invoice.subtotal = totals.subtotal;
    invoice.lineDiscountAmount = totals.lineDiscountAmount;
    invoice.invoiceDiscountAmount = totals.invoiceDiscountAmount;
    invoice.vatAmount = totals.vatAmount;
    invoice.amount = totals.totalAmount;
    invoice.totalAmount = totals.totalAmount;
    invoice.outstanding = Math.max(0, totals.totalAmount - paid);
    if (syncStatus) {
      if (totals.totalAmount > 0 && paid >= totals.totalAmount) {
        invoice.status = 'paid';
      } else if (paid > 0) {
        invoice.status = 'partially_paid';
      }
    }
  };

  for (const invoice of mockInvoices) {
    const invoiceId = Number(invoice.id);
    const items = getInvoiceItems(invoiceId);
    if (items.length > 0) {
      const totals = totalsFromInvoiceItems(items, normalizePercentValue(invoice.discountPercent));
      applyTotalsToInvoice(invoice, totals, false);
    } else {
      const totals = calculateManualInvoicePreview(
        Math.trunc(Number(invoice.subtotal ?? invoice.amount ?? 0)),
        normalizePercentValue(invoice.discountPercent),
      );
      applyTotalsToInvoice(invoice, totals, false);
    }
    const payments = presentInvoicePayments(invoiceId);
    if (payments.length > 0) {
      const paid = payments
        .filter((payment) => payment.status === 'completed')
        .reduce((sum, payment) => sum + payment.amount, 0);
      invoice.paidAmount = paid;
      const total = Number(invoice.totalAmount ?? invoice.amount ?? 0);
      invoice.outstanding = Math.max(0, total - paid);
      if (total > 0 && paid >= total) invoice.status = 'paid';
      else if (paid > 0) invoice.status = 'partially_paid';
    }
  }

  const presentInvoiceItems = (invoice: Record<string, unknown>): Array<Record<string, unknown>> => {
    const invoiceId = Number(invoice.id);
    const items = getInvoiceItems(invoiceId);
    const preview = totalsFromInvoiceItems(items, normalizePercentValue(invoice.discountPercent));
    return items.map((item, index) => {
      const line = preview.lines[index];
      const amount = line?.amount ?? 0;
      return {
        id: item.id,
        invoiceId,
        productId: item.productId,
        name: item.name,
        unit: item.unit,
        quantity: item.quantity,
        price: item.price,
        discountPercent: item.discountPercent,
        subtotal: line?.subtotal ?? 0,
        discountAmount: line?.discountAmount ?? 0,
        netAmount: line?.netAmount ?? 0,
        allocatedInvoiceDiscount: line?.allocatedDiscount ?? 0,
        amount,
        totalAmount: amount,
        vatRate: item.vatRate,
        vatAmount: line?.vatAmount ?? 0,
        sortOrder: item.sortOrder,
        createdAt: item.createdAt,
        updatedAt: item.updatedAt,
      };
    });
  };

  const validateInvoiceItemPayload = (
    body: Record<string, unknown>,
    partial: boolean,
  ): { errors: Record<string, string[]>; data: Record<string, unknown> } => {
    const errors: Record<string, string[]> = {};
    const data: Record<string, unknown> = {};
    const has = (key: string) => Object.prototype.hasOwnProperty.call(body, key);
    if (!partial || has('name')) {
      const name = typeof body.name === 'string' ? body.name.trim() : '';
      if (name === '' || name.length > 255) errors.name = ['Наименование должно быть от 1 до 255 символов.'];
      else data.name = name;
    }
    if (!partial || has('quantity')) {
      const raw = body.quantity === undefined || body.quantity === null ? '' : String(body.quantity).trim();
      if (!/^\d{1,11}(?:[.,]\d{1,4})?$/.test(raw)) {
        errors.quantity = ['Количество должно быть положительным числом до 4 знаков после запятой.'];
      } else {
        const normalized = normalizeQuantityString(raw);
        if (Number(normalized) <= 0) {
          errors.quantity = ['Количество должно быть больше нуля.'];
        } else {
          data.quantity = normalized;
        }
      }
    }
    if (!partial || has('price')) {
      const price = Number(body.price);
      if (!Number.isInteger(price) || price < 0) {
        errors.price = ['Цена должна быть неотрицательным целым числом (копейки).'];
      } else {
        data.price = price;
      }
    }
    if (has('unit')) {
      const unit = typeof body.unit === 'string' ? body.unit.trim() : '';
      if (unit === '' || unit.length > 16) errors.unit = ['Единица должна быть от 1 до 16 символов.'];
      else data.unit = unit;
    } else if (!partial) {
      data.unit = 'шт';
    }
    if (has('productId')) {
      if (body.productId === null || body.productId === '') data.productId = null;
      else {
        const productId = Number(body.productId);
        if (!Number.isInteger(productId) || productId < 1) errors.productId = ['Некорректный товар.'];
        else data.productId = productId;
      }
    } else if (!partial) {
      data.productId = null;
    }
    if (has('vatRate')) {
      if (body.vatRate === null || body.vatRate === '') data.vatRate = null;
      else {
        const vatRate = Number(body.vatRate);
        if (!Number.isInteger(vatRate) || vatRate < 0 || vatRate > 100) {
          errors.vatRate = ['Ставка НДС от 0 до 100%.'];
        } else {
          data.vatRate = vatRate;
        }
      }
    } else if (!partial) {
      data.vatRate = null;
    }
    if (has('sortOrder')) {
      const sortOrder = Number(body.sortOrder);
      if (!Number.isInteger(sortOrder) || sortOrder < 0) errors.sortOrder = ['Порядок сортировки должен быть неотрицательным. '];
      else data.sortOrder = sortOrder;
    }
    if (has('discountPercent')) {
      const discount = Number(body.discountPercent);
      if (!Number.isInteger(discount) || discount < 0 || discount > 100) {
        errors.discountPercent = ['Скидка должна быть от 0 до 100%.'];
      } else {
        data.discountPercent = discount;
      }
    } else if (!partial) {
      data.discountPercent = 0;
    }
    return { errors, data };
  };

  const presentVatInvoice = (record: MockVatInvoiceRecord): Record<string, unknown> => ({
    id: record.id,
    number: record.number,
    kind: record.kind,
    status: record.status,
    issuedAt: record.issuedAt,
    counterpartyId: record.counterpartyId,
    counterpartyName:
      record.counterpartyName ?? invoiceCounterpartyName(record.counterpartyId),
    contactId: record.contactId,
    contactName: record.contactName ?? invoiceContactName(record.contactId),
    contractId: record.contractId,
    invoiceId: record.invoiceId,
    netAmount: record.netAmount,
    vatAmount: record.vatAmount,
    grossAmount: record.grossAmount,
    vatRate: record.vatRate,
    createdAt: record.createdAt,
    updatedAt: record.updatedAt,
  });

  const formatPdfDate = (value: unknown): string | null => {
    if (typeof value !== 'string' || value.trim() === '') return null;
    const datePart = value.slice(0, 10);
    const parts = datePart.split('-');
    if (parts.length !== 3) return null;
    return `${parts[2]}.${parts[1]}.${parts[0]}`;
  };
  const pdfDocumentName = (
    label: string,
    number: unknown,
    date: unknown,
  ): string => {
    const parts = [label];
    if (typeof number === 'string' && number.trim() !== '') parts.push(number.trim());
    const formattedDate = formatPdfDate(date);
    if (formattedDate) parts.push('от', formattedDate);
    return `${parts.join(' ')}.pdf`;
  };
  const pdfResponse = (route: Route, filename: string): Promise<void> => {
    const body = Buffer.from('%PDF-1.4\n% Finik mock PDF\n', 'utf8');
    const asciiName = filename.replace(/[^\x20-\x7E]/g, '_').replace(/["\r\n]/g, '');
    return route.fulfill({
      status: 200,
      headers: {
        'Content-Type': 'application/pdf',
        'Content-Length': String(body.length),
        'Content-Disposition': `attachment; filename="${asciiName}"; filename*=UTF-8''${encodeURIComponent(filename)}`,
      },
      body,
    });
  };
  const pdfGuard = (route: Route, documentType: string): Promise<void> | null => {
    if (options.invoicePdfError) {
      return json(route, 503, {
        status: 'failed',
        error_message: 'Не удалось сформировать PDF.',
      });
    }
    if (options.documentTemplateMissing) {
      return json(route, 422, {
        status: 'failed',
        error_message: 'Для печати не выбран шаблон документа.',
        error_data: {
          code: 'document_template_required',
          documentType,
          availableTemplates: [],
          templatesUrl: '#/settings?tab=templates',
        },
      });
    }
    return null;
  };

  await page.route('**/finik-api/**', async (route) => {
    const request = route.request();
    const method = request.method();
    const url = new URL(request.url());
    const pathname = apiPath(url);
    void options.requestLog?.push(`${method} ${pathname}${url.search ? url.search : ''}`);

    // Авторизация: POST /auth/tokens и GET /auth/me
    if (method === 'POST' && pathname === '/auth/tokens') {
      const body = request.postDataJSON() as { email?: string; password?: string };
      const account = DEMO_ACCOUNTS[role];
      if (body?.email === account.email && body?.password === account.password) {
        return ok(route, { token: `e2e-token-${role}` });
      }
      return json(route, 401, { status: 'failed', error_message: 'Invalid credentials' });
    }
    if (method === 'GET' && pathname === '/auth/me') {
      return ok(route, {
        userId: String(ROLE_USER_ID[role]),
        email: DEMO_ACCOUNTS[role].email,
        firstName: role === 'admin' ? 'Абрамов' : role === 'manager' ? 'Борисов' : 'Волков',
        lastName: role === 'admin' ? 'Алексей' : role === 'manager' ? 'Борис' : 'Виктор',
        middleName: '',
        phone: null,
        roles: options.roles ?? [role],
        permissions: options.permissions ?? ROLE_PERMISSIONS[role],
        modules: options.modules ?? {},
      });
    }

    // RBAC: роль без права на секцию → 403 (флоу probeSection и редиректы)
    const explicitSettingsPermission =
      options.permissions?.includes('setting/index') === true &&
      (pathname === '/settings' || pathname.startsWith('/settings/'));
    if (!explicitSettingsPermission && isDenied(pathname, role, method)) {
      return json(route, 403, { status: 'failed', error_message: 'Forbidden' });
    }

    // Пользователи: authApi.users() ждёт User[], а не постраничный LIST.
    if (method === 'GET' && pathname === '/users') {
      return ok(route, DEMO_USERS);
    }

    // Audit → Supervisor: процессы и логи (администратор; остальным ролям /audit закрыт выше)
    if (method === 'GET' && pathname.startsWith('/audit/supervisor/')) {
      if (supervisorError) {
        return json(route, 503, { status: 'failed', error_message: 'Supervisor недоступен' });
      }
      if (pathname === '/audit/supervisor/processes') {
        return ok(route, { items: supervisorProcesses });
      }
      if (pathname === '/audit/supervisor/log') {
        const tail = Number(url.searchParams.get('tail') ?? 200);
        const content = supervisorActivityLog.trimEnd().split('\n').slice(-tail).join('\n');
        return ok(route, {
          content,
          offset: Math.max(0, supervisorActivityLog.length - content.length),
          length: content.length,
          totalSize: supervisorActivityLog.length,
          truncated: content.length < supervisorActivityLog.length,
          source: 'rpc',
        });
      }
      const processLogMatch = pathname.match(/^\/audit\/supervisor\/process\/([^/]+)\/log$/);
      if (processLogMatch) {
        const name = decodeURIComponent(processLogMatch[1]);
        if (!supervisorProcesses.some((process) => process.name === name)) {
          return json(route, 404, { status: 'failed', error_message: 'Процесс не найден' });
        }
        const stream = url.searchParams.get('stream') === 'stderr' ? 'stderr' : 'stdout';
        const tail = Number(url.searchParams.get('tail') ?? 200);
        const full = supervisorProcessLogs[name]?.[stream] ?? '';
        const content = full.trimEnd().split('\n').slice(-tail).join('\n');
        return ok(route, {
          content,
          offset: Math.max(0, full.length - content.length),
          length: content.length,
          totalSize: full.length,
          truncated: content.length < full.length,
          source: 'rpc',
        });
      }
    }


    // Справочники
    if (method === 'GET' && pathname === '/wallets') {
      return ok(route, LIST(wallets));
    }
    if (method === 'GET' && pathname === '/categories') {
      const type = url.searchParams.get('type');
      const filtered = type ? categories.filter((category) => category.type === type) : categories;
      return ok(route, LIST(filtered));
    }
    if (method === 'GET' && pathname === '/counterparties') {
      if (options.counterpartiesError) {
        return json(route, 503, { status: 'failed', error_message: 'Counterparties unavailable' });
      }
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const role = url.searchParams.get('role');
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.min(200, Math.max(1, Number(url.searchParams.get('perPage') ?? 50) || 50));
      let filtered = mockCounterparties.filter((item) => !item.mergedIntoId);
      if (role === 'customer') filtered = filtered.filter((item) => item.isCustomer === true);
      if (role === 'supplier') filtered = filtered.filter((item) => item.isSupplier === true);
      if (search !== '') {
        filtered = filtered.filter((item) =>
          [item.name, item.inn ?? '', item.accountNumber ?? '']
            .join(' ')
            .toLowerCase()
            .includes(search),
        );
      }
      const total = filtered.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      const itemsPage = filtered.slice((page - 1) * perPage, page * perPage);
      return ok(route, { items: itemsPage, total, page, perPage, pages });
    }
    if (method === 'POST' && pathname === '/counterparties/enrich') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const ids = Array.isArray(body.ids)
        ? body.ids.map((id) => Number(id)).filter((id) => Number.isFinite(id))
        : [];
      const apply = body.apply === true;
      if (apply) {
        const now = '2026-12-28T10:00:00+00:00';
        for (const item of mockCounterparties) {
          if (ids.length === 0 || ids.includes(item.id)) item.dadataSyncedAt = now;
        }
      }
      return ok(route, {
        applied: apply ? (ids.length > 0 ? ids.length : mockCounterparties.length) : 0,
        skipped: 0,
        errors: [],
        candidates: ids.map((id) => {
          const item = mockCounterparties.find((entry) => entry.id === id);
          return {
            id,
            name: item?.name ?? '',
            inn: item?.inn ?? null,
            hasInn: Boolean(item?.inn),
          };
        }),
      });
    }
    if (method === 'POST' && pathname === '/counterparties/deduplicate') {
      return ok(route, { groups: [] });
    }
    if (method === 'POST' && pathname === '/counterparties/merge') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const canonicalId = Number(body.canonical_id);
      const mergedId = Number(body.merged_id);
      const mergedIndex = mockCounterparties.findIndex((item) => item.id === mergedId);
      if (mergedIndex !== -1) {
        mockCounterparties[mergedIndex] = {
          ...mockCounterparties[mergedIndex],
          mergedIntoId: canonicalId,
        } as unknown as (typeof mockCounterparties)[number];
      }
      return ok(route, { canonicalId, mergedId });
    }
    const counterpartyEnrich = pathname.match(/^\/counterparties\/(\d+)\/enrich$/);
    if (method === 'POST' && counterpartyEnrich) {
      const id = Number(counterpartyEnrich[1]);
      const item = mockCounterparties.find((entry) => entry.id === id);
      if (!item) return json(route, 404, { status: 'failed', error_message: 'Counterparty not found.' });
      item.dadataSyncedAt = '2026-12-28T10:00:00+00:00';
      return ok(route, { enriched: true, changes: [] });
    }
    const counterpartyRequisites = pathname.match(/^\/counterparties\/(\d+)\/requisites$/);
    if (counterpartyRequisites) {
      const counterpartyId = Number(counterpartyRequisites[1]);
      if (method === 'GET') {
        return ok(
          route,
          mockCounterpartyRequisites
            .filter((item) => item.counterpartyId === counterpartyId)
            .sort((a, b) => Number(b.isDefault) - Number(a.isDefault) || a.sortOrder - b.sortOrder || a.id - b.id),
        );
      }
      if (method === 'POST') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const existing = mockCounterpartyRequisites.filter((item) => item.counterpartyId === counterpartyId);
        const makeDefault = body.isDefault === true || existing.length === 0;
        if (makeDefault) {
          for (const item of existing) item.isDefault = false;
        }
        const created = {
          id: counterpartyRequisiteNextId++,
          counterpartyId,
          name: String(body.name ?? 'Основные реквизиты'),
          bankName: (body.bankName as string | null) ?? null,
          bankBik: (body.bankBik as string | null) ?? null,
          bankAccount: (body.bankAccount as string | null) ?? null,
          bankCorrespondentAccount: (body.bankCorrespondentAccount as string | null) ?? null,
          isDefault: makeDefault,
          sortOrder: Number(body.sortOrder ?? 0),
          createdAt: '2026-12-28T10:00:00+00:00',
          updatedAt: '2026-12-28T10:00:00+00:00',
        };
        mockCounterpartyRequisites.push(created);
        return json(route, 201, { status: 'success', data: created });
      }
    }
    const counterpartyRequisiteById = pathname.match(/^\/counterparties\/(\d+)\/requisites\/(\d+)$/);
    if (counterpartyRequisiteById) {
      const counterpartyId = Number(counterpartyRequisiteById[1]);
      const requisiteId = Number(counterpartyRequisiteById[2]);
      const index = mockCounterpartyRequisites.findIndex(
        (item) => item.id === requisiteId && item.counterpartyId === counterpartyId,
      );
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Requisite not found.' });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (body.isDefault === true) {
          for (const item of mockCounterpartyRequisites) {
            if (item.counterpartyId === counterpartyId) item.isDefault = false;
          }
        }
        mockCounterpartyRequisites[index] = {
          ...mockCounterpartyRequisites[index],
          ...body,
          id: requisiteId,
          counterpartyId,
          updatedAt: '2026-12-28T10:00:00+00:00',
        } as MockCounterpartyRequisite;
        return ok(route, mockCounterpartyRequisites[index]);
      }
      if (method === 'DELETE') {
        const wasDefault = mockCounterpartyRequisites[index].isDefault;
        mockCounterpartyRequisites.splice(index, 1);
        if (wasDefault) {
          const next = mockCounterpartyRequisites.find((item) => item.counterpartyId === counterpartyId);
          if (next) next.isDefault = true;
        }
        return ok(route, { deleted: true });
      }
    }
    const counterpartyById = pathname.match(/^\/counterparties\/(\d+)$/);
    if (method === 'GET' && counterpartyById) {
      const id = Number(counterpartyById[1]);
      const counterparty = mockCounterparties.find((item) => item.id === id);
      return counterparty
        ? ok(route, counterparty)
        : json(route, 404, { status: 'failed', error_message: 'Counterparty not found.' });
    }
    if (method === 'POST' && pathname === '/counterparties') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const created = {
        id: counterpartyNextId++,
        inn: null,
        kpp: null,
        ogrn: null,
        accountNumber: null,
        bankName: null,
        bik: null,
        correspondentAccount: null,
        externalId: null,
        syncedAt: null,
        legalEntityId: null,
        responsibleUserId: null,
        responsibleUserName: null,
        isAvailableForAll: true,
        dadataSyncedAt: null,
        status: 'active',
        okved: null,
        legalAddress: null,
        actualAddress: null,
        directorName: null,
        mergedIntoId: null,
        ...body,
        customFields: { ...((body.customFields as Record<string, unknown> | undefined) ?? {}) },
      };
      mockCounterparties.push(created as unknown as (typeof mockCounterparties)[number]);
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'PATCH' && counterpartyById) {
      const id = Number(counterpartyById[1]);
      const index = mockCounterparties.findIndex((item) => item.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Counterparty not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const current = mockCounterparties[index];
      const nextCustomFields = {
        ...current.customFields,
        ...((body.customFields as Record<string, unknown> | undefined) ?? {}),
      };
      for (const [code, value] of Object.entries(nextCustomFields)) {
        if (value === null) delete nextCustomFields[code];
      }
      let responsibleUserName = current.responsibleUserName;
      if (Object.prototype.hasOwnProperty.call(body, 'responsibleUserId')) {
        const rid = body.responsibleUserId === null ? null : Number(body.responsibleUserId);
        if (rid === null || !Number.isFinite(rid)) {
          responsibleUserName = null;
        } else {
          const user = DEMO_USERS.find((entry) => Number(entry.userId) === rid);
          responsibleUserName = user
            ? [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ') || user.email
            : null;
        }
      }
      mockCounterparties[index] = {
        ...current,
        ...body,
        id,
        responsibleUserName,
        customFields: nextCustomFields,
        updatedAt: '2026-12-02T10:00:00+00:00',
      } as unknown as (typeof mockCounterparties)[number];
      return ok(route, mockCounterparties[index]);
    }
    if (method === 'DELETE' && counterpartyById) {
      const id = Number(counterpartyById[1]);
      const index = mockCounterparties.findIndex((item) => item.id === id);
      if (index === -1) return json(route, 404, { status: 'failed', error_message: 'Counterparty not found.' });
      mockCounterparties.splice(index, 1);
      return ok(route, { deleted: true });
    }
    const counterpartyTransactions = pathname.match(
      /^\/counterparties\/(\d+)\/transactions$/,
    );
    if (method === 'GET' && counterpartyTransactions) {
      return ok(route, []);
    }
    const counterpartyContacts = pathname.match(/^\/counterparties\/(\d+)\/contacts$/);
    if (method === 'GET' && counterpartyContacts) {
      const counterpartyId = Number(counterpartyContacts[1]);
      return ok(
        route,
        LIST(
          mockContacts.filter(
            (contact) => String(contact.counterpartyId ?? '') === String(counterpartyId),
          ),
        ),
      );
    }
    if (method === 'GET' && pathname === '/contacts') {
      const counterpartyId = url.searchParams.get('counterpartyId');
      const status = url.searchParams.get('status');
      const standalone = url.searchParams.get('standalone');
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = mockContacts
        .filter((contact) =>
          counterpartyId ? String(contact.counterpartyId ?? '') === counterpartyId : true,
        )
        .filter((contact) => (status ? contact.status === status : true))
        .filter((contact) => (standalone === 'true' ? contact.counterpartyId == null : true))
        .filter((contact) => {
          if (search === '') return true;
          return [contact.fullName, contact.phone, contact.email].some((value) =>
            String(value ?? '').toLowerCase().includes(search),
          );
        });
      const page = Number(url.searchParams.get('page') ?? '1') || 1;
      const perPage = Number(url.searchParams.get('perPage') ?? '50') || 50;
      const start = (page - 1) * perPage;
      return ok(route, {
        items: filtered.slice(start, start + perPage),
        total: filtered.length,
        page,
        perPage,
        pages: Math.max(1, Math.ceil(filtered.length / perPage)),
      });
    }
    if (method === 'POST' && pathname === '/contacts') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const created = {
        id: contactNextId++,
        fullName: 'Контакт',
        position: null,
        phone: null,
        email: null,
        counterpartyId: null,
        counterpartyName: null,
        responsibleId: ROLE_USER_ID[role],
        responsibleName: null,
        isAvailableForAll: true,
        status: 'active',
        statusLabel: 'Активный',
        tags: [],
        notes: null,
        createdAt: '2026-01-01T00:00:00+00:00',
        updatedAt: null,
        deletedAt: null,
        ...body,
        customFields: { ...((body.customFields as Record<string, unknown> | undefined) ?? {}) },
      };
      mockContacts.push(created as unknown as (typeof mockContacts)[number]);
      return json(route, 201, { status: 'success', data: created });
    }
    const contactById = pathname.match(/^\/contacts\/(\d+)$/);
    if (method === 'GET' && contactById) {
      const id = Number(contactById[1]);
      const contact = mockContacts.find((item) => item.id === id);
      return ok(
        route,
        contact ?? {
          id,
          fullName: `Контакт ${id}`,
          position: null,
          phone: null,
          email: null,
          counterpartyId: null,
          counterpartyName: null,
          responsibleId: ROLE_USER_ID[role],
          responsibleName:
            DEMO_USERS.find((user) => user.email === DEMO_ACCOUNTS[role].email)?.firstName ??
            null,
          isAvailableForAll: true,
          status: 'active',
          statusLabel: 'Активный',
          tags: [],
          notes: null,
          customFields: {},
          createdAt: '2026-01-01T00:00:00+00:00',
          updatedAt: null,
          deletedAt: null,
        },
      );
    }
    if (method === 'PATCH' && contactById) {
      const id = Number(contactById[1]);
      const index = mockContacts.findIndex((item) => item.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Contact not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const current = mockContacts[index];
      const nextCustomFields = {
        ...current.customFields,
        ...((body.customFields as Record<string, unknown> | undefined) ?? {}),
      };
      for (const [code, value] of Object.entries(nextCustomFields)) {
        if (value === null) delete nextCustomFields[code];
      }
      mockContacts[index] = {
        ...current,
        ...body,
        id,
        customFields: nextCustomFields,
        updatedAt: '2026-12-02T10:00:00+00:00',
      } as unknown as (typeof mockContacts)[number];
      return ok(route, mockContacts[index]);
    }
    const contactFeedById = pathname.match(/^\/contacts\/(\d+)\/feed$/);
    if (method === 'GET' && contactFeedById) {
      const contactId = Number(contactFeedById[1]);
      const contactTasks = mockTasks.filter(
        (task) => task.entityType === 'contact' && Number(task.entityId) === contactId,
      );
      return ok(route, {
        comments: [],
        counts: {
          tasks: contactTasks.length,
          deals: 0,
          documents: 0,
          comments: 0,
        },
      });
    }
    if (method === 'GET' && pathname === '/transactions') {
      if (options.transactionsError) {
        return json(route, 503, { status: 'failed', error_message: 'Транзакции временно недоступны' });
      }
      const pageNumber = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPageNumber = Math.max(1, Number(url.searchParams.get('perPage') ?? 50) || 50);
      const walletFilter = url.searchParams.get('walletId');
      const typeFilter = url.searchParams.get('type');
      const fromFilter = url.searchParams.get('from');
      const toFilter = url.searchParams.get('to');
      const filtered = transactions.filter((transaction) => {
        if (walletFilter && String(transaction.walletId) !== walletFilter) return false;
        if (typeFilter && transaction.type !== typeFilter) return false;
        if (fromFilter && transaction.date < fromFilter) return false;
        if (toFilter && transaction.date > toFilter) return false;
        return true;
      });
      const total = filtered.length;
      const pages = Math.max(1, Math.ceil(total / perPageNumber));
      const start = (pageNumber - 1) * perPageNumber;
      return ok(route, {
        items: filtered.slice(start, start + perPageNumber),
        total,
        page: pageNumber,
        perPage: perPageNumber,
        pages,
      });
    }
    const transactionById = pathname.match(/^\/transactions\/(\d+)$/);
    if (method === 'GET' && transactionById) {
      const transaction = transactions.find((item) => item.id === Number(transactionById[1]));
      if (!transaction) {
        return json(route, 404, { status: 'failed', error_message: 'Transaction not found' });
      }
      return ok(route, {
        ...transaction,
        categoryType: transaction.categoryType ?? transaction.type,
        counterpartyId: transaction.counterpartyId ?? null,
        counterpartyName: transaction.counterpartyName ?? null,
        vatRate: transaction.vatRate ?? null,
        transferGroupId: transaction.transferGroupId ?? null,
        projectId: transaction.projectId ?? null,
        departmentId: transaction.departmentId ?? null,
        departmentName: transaction.departmentName ?? null,
        productId: transaction.productId ?? null,
        productName: transaction.productName ?? null,
        employeeId: transaction.employeeId ?? null,
        employeeName: transaction.employeeName ?? null,
      });
    }
    // Вложения документов (in-memory upload/meta/delete/download)
    if (method === 'GET' && pathname === '/attachments') {
      if (options.attachmentsError) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Вложения временно недоступны',
        });
      }
      const entityType = url.searchParams.get('entityType');
      const entityId = url.searchParams.get('entityId');
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.min(
        200,
        Math.max(1, Number(url.searchParams.get('perPage') ?? 50) || 50),
      );
      const filtered = mockAttachments.filter((attachment) => {
        if (entityType && attachment.entityType !== entityType) return false;
        if (entityId && attachment.entityId !== entityId) return false;
        return true;
      });
      const total = filtered.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      const start = (page - 1) * perPage;
      return ok(route, {
        items: filtered.slice(start, start + perPage).map(presentMockAttachment),
        total,
        page,
        perPage,
        pages,
      });
    }
    if (method === 'POST' && pathname === '/attachments') {
      const contentType = request.headers()['content-type'] ?? '';
      const buffer = request.postDataBuffer();
      if (!buffer) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Некорректный multipart-запрос.',
        });
      }
      const parsed = parseMultipartFormData(buffer, contentType);
      const entityType = (parsed.fields.entityType ?? '').trim();
      const entityId = (parsed.fields.entityId ?? '').trim();
      if (!entityType || !entityId || !parsed.file) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
        });
      }
      if (parsed.file.data.length === 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Файл пуст.',
        });
      }
      if (parsed.file.data.length > 10 * 1024 * 1024) {
        return json(route, 413, {
          status: 'failed',
          error_message: 'File is too large (limit: 10485760 bytes).',
        });
      }
      let meta: Record<string, unknown> | null = null;
      if ((parsed.fields.meta ?? '').trim() !== '') {
        try {
          const decoded = JSON.parse(parsed.fields.meta) as unknown;
          if (decoded === null || typeof decoded !== 'object' || Array.isArray(decoded)) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'meta: must be a JSON object.',
            });
          }
          meta = decoded as Record<string, unknown>;
        } catch {
          return json(route, 422, {
            status: 'failed',
            error_message: 'meta: must be a JSON object.',
          });
        }
      }
      const id = allocateAttachmentId();
      const record: MockAttachmentRecord = {
        id,
        entityType,
        entityId,
        fileName: parsed.file.fileName,
        mimeType: parsed.file.mimeType,
        size: parsed.file.data.length,
        uploadedBy: String(ROLE_USER_ID[role]),
        createdAt: new Date().toISOString(),
        downloadUrl: `/attachments/${id}`,
        meta,
        contents: parsed.file.data,
      };
      mockAttachments.push(record);
      return json(route, 201, {
        status: 'success',
        data: presentMockAttachment(record),
      });
    }
    const attachmentById = pathname.match(/^\/attachments\/([^/]+)$/);
    if (method === 'GET' && attachmentById) {
      const id = decodeURIComponent(attachmentById[1]);
      const attachment = mockAttachments.find((candidate) => candidate.id === id);
      if (!attachment) {
        return json(route, 404, {
          status: 'failed',
          error_message: 'Attachment not found.',
        });
      }
      const safeName = attachment.fileName.replace(/["\r\n]/g, '');
      return route.fulfill({
        status: 200,
        headers: {
          'Content-Type': attachment.mimeType || 'application/octet-stream',
          'Content-Length': String(attachment.contents.length),
          'Content-Disposition': `attachment; filename="${safeName}"; filename*=UTF-8''${encodeURIComponent(attachment.fileName)}`,
        },
        body: attachment.contents,
      });
    }
    if (method === 'PATCH' && attachmentById) {
      const id = decodeURIComponent(attachmentById[1]);
      const attachment = mockAttachments.find((candidate) => candidate.id === id);
      if (!attachment) {
        return json(route, 404, {
          status: 'failed',
          error_message: 'Attachment not found.',
        });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const hasMeta = Object.prototype.hasOwnProperty.call(body, 'meta');
      const hasDocumentType = Object.prototype.hasOwnProperty.call(body, 'documentType');
      if (!hasMeta && !hasDocumentType) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Поле meta или documentType обязательно.',
        });
      }
      let nextMeta: Record<string, unknown> | null = attachment.meta
        ? { ...attachment.meta }
        : null;
      if (hasMeta) {
        if (body.meta === null || body.meta === '') {
          nextMeta = null;
        } else if (
          body.meta !== null &&
          typeof body.meta === 'object' &&
          !Array.isArray(body.meta)
        ) {
          nextMeta = { ...(body.meta as Record<string, unknown>) };
        } else {
          return json(route, 422, {
            status: 'failed',
            error_message: 'meta: должен быть JSON-объектом.',
          });
        }
      }
      if (hasDocumentType) {
        nextMeta = { ...(nextMeta ?? {}), documentType: body.documentType };
      }
      attachment.meta = nextMeta;
      return ok(route, presentMockAttachment(attachment));
    }
    if (method === 'DELETE' && attachmentById) {
      const id = decodeURIComponent(attachmentById[1]);
      const index = mockAttachments.findIndex((candidate) => candidate.id === id);
      if (index === -1) {
        return json(route, 404, {
          status: 'failed',
          error_message: 'Attachment not found.',
        });
      }
      mockAttachments.splice(index, 1);
      return ok(route, { deleted: true });
    }

    // Приёмки товаров на склад (in-memory CRUD, проведение и экспорт)
    if (method === 'GET' && pathname === '/stock/receipts') {
      if (options.stockReceiptsError) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Приёмки временно недоступны',
        });
      }
      const rows = filterMockReceipts(url.searchParams);
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.min(
        200,
        Math.max(1, Number(url.searchParams.get('perPage') ?? 20) || 20),
      );
      const total = rows.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      const start = (page - 1) * perPage;
      return ok(route, {
        items: rows.slice(start, start + perPage).map(presentMockReceipt),
        total,
        page,
        perPage,
        pages,
      });
    }
    if (method === 'GET' && pathname === '/stock/receipts/export') {
      const rows = filterMockReceipts(url.searchParams).map(presentMockReceipt);
      const header = [
        'number',
        'date',
        'warehouse',
        'status',
        'itemsCount',
        'totalQuantity',
        'totalAmount',
        'totalVat',
      ];
      const lines = rows.map((receipt) =>
        [
          receipt.number,
          receipt.date,
          receipt.warehouseName ?? '',
          receipt.status,
          receipt.items.length,
          receipt.totalQuantity,
          receipt.totalAmount,
          receipt.totalVat,
        ]
          .map((value) => `"${String(value).replace(/"/g, '""')}"`)
          .join(';'),
      );
      const csv = `\uFEFF${[header.join(';'), ...lines].join('\r\n')}`;
      return route.fulfill({
        status: 200,
        headers: {
          'Content-Type': 'text/csv; charset=utf-8',
          'Content-Disposition': 'attachment; filename="stock-receipts.csv"',
        },
        body: csv,
      });
    }
    if (method === 'GET' && pathname === '/stock/receipts/next-number') {
      const date = url.searchParams.get('date');
      if (date !== null && date !== '' && !/^\d{4}-\d{2}-\d{2}$/.test(date)) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Некорректная дата.',
        });
      }
      return ok(route, { number: nextStockReceiptNumber(date) });
    }
    if (method === 'POST' && pathname === '/stock/receipts') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const dateValue =
        typeof body.date === 'string' && body.date !== ''
          ? body.date
          : new Date().toISOString().slice(0, 10);
      if (!/^\d{4}-\d{2}-\d{2}$/.test(dateValue)) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { date: ['Некорректная дата.'] },
        });
      }
      const warehouseId = Number(body.warehouseId);
      if (!Number.isInteger(warehouseId) || warehouseId < 1) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { warehouseId: ['Выберите склад.'] },
        });
      }
      const items = buildReceiptItemsFromPayload(body.items);
      if (items === null) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { items: ['Проверьте состав позиций приёмки.'] },
        });
      }
      let number = typeof body.number === 'string' ? body.number.trim() : '';
      if (number === '') {
        number = nextStockReceiptNumber(dateValue);
      } else if (mockReceipts.some((receipt) => receipt.number === number)) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Приёмка с таким номером уже существует.',
          error_data: { number: ['Номер уже занят.'] },
        });
      }
      const counterpartyRaw = body.counterpartyId;
      const counterpartyId =
        counterpartyRaw === null || counterpartyRaw === undefined || counterpartyRaw === ''
          ? null
          : Number(counterpartyRaw);
      const comment =
        typeof body.comment === 'string' && body.comment.trim() !== ''
          ? body.comment.trim()
          : null;
      const record: MockReceiptRecord = {
        id: receiptNextId++,
        number,
        date: dateValue,
        warehouseId,
        warehouseName: null,
        counterpartyId,
        counterpartyName: null,
        comment,
        status: 'draft',
        createdById: ROLE_USER_ID[role],
        postedById: null,
        postedAt: null,
        createdAt: new Date().toISOString(),
        updatedAt: null,
        items,
      };
      mockReceipts.push(record);
      return json(route, 201, {
        status: 'success',
        data: presentMockReceipt(record),
      });
    }
    const stockReceiptById = pathname.match(/^\/stock\/receipts\/(\d+)$/);
    if (method === 'GET' && stockReceiptById) {
      if (options.stockReceiptError) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Приёмка временно недоступна',
        });
      }
      const receipt = mockReceipts.find(
        (candidate) => candidate.id === Number(stockReceiptById[1]),
      );
      if (!receipt) {
        return json(route, 404, {
          status: 'failed',
          error_message: 'Приёмка не найдена.',
        });
      }
      return ok(route, presentMockReceipt(receipt));
    }
    if (method === 'PATCH' && stockReceiptById) {
      const receipt = mockReceipts.find(
        (candidate) => candidate.id === Number(stockReceiptById[1]),
      );
      if (!receipt) {
        return json(route, 404, {
          status: 'failed',
          error_message: 'Приёмка не найдена.',
        });
      }
      if (receipt.status === 'posted') {
        return json(route, 409, {
          status: 'failed',
          error_message: 'Проведённую приёмку нельзя изменить.',
        });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      if (Object.keys(body).length === 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Нет полей для обновления.',
        });
      }
      if (Object.prototype.hasOwnProperty.call(body, 'number')) {
        const number = typeof body.number === 'string' ? body.number.trim() : '';
        if (number === '') {
          receipt.number = nextStockReceiptNumber(receipt.date);
        } else if (
          mockReceipts.some(
            (candidate) => candidate.id !== receipt.id && candidate.number === number,
          )
        ) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Приёмка с таким номером уже существует.',
            error_data: { number: ['Номер уже занят.'] },
          });
        } else {
          receipt.number = number;
        }
      }
      if (typeof body.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(body.date)) {
        receipt.date = body.date;
      }
      if (Object.prototype.hasOwnProperty.call(body, 'warehouseId')) {
        const warehouseId = Number(body.warehouseId);
        if (!Number.isInteger(warehouseId) || warehouseId < 1) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { warehouseId: ['Выберите склад.'] },
          });
        }
        receipt.warehouseId = warehouseId;
        receipt.warehouseName = null;
      }
      if (Object.prototype.hasOwnProperty.call(body, 'counterpartyId')) {
        const raw = body.counterpartyId;
        receipt.counterpartyId =
          raw === null || raw === undefined || raw === '' ? null : Number(raw);
        receipt.counterpartyName = null;
      }
      if (Object.prototype.hasOwnProperty.call(body, 'comment')) {
        receipt.comment =
          typeof body.comment === 'string' && body.comment.trim() !== ''
            ? body.comment.trim()
            : null;
      }
      if (Object.prototype.hasOwnProperty.call(body, 'items')) {
        const items = buildReceiptItemsFromPayload(body.items);
        if (items === null) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { items: ['Проверьте состав позиций приёмки.'] },
          });
        }
        receipt.items = items;
      }
      receipt.updatedAt = new Date().toISOString();
      return ok(route, presentMockReceipt(receipt));
    }
    if (method === 'DELETE' && stockReceiptById) {
      const index = mockReceipts.findIndex(
        (candidate) => candidate.id === Number(stockReceiptById[1]),
      );
      if (index === -1) {
        return json(route, 404, {
          status: 'failed',
          error_message: 'Приёмка не найдена.',
        });
      }
      if (mockReceipts[index].status === 'posted') {
        return json(route, 409, {
          status: 'failed',
          error_message: 'Проведённую приёмку нельзя удалить.',
        });
      }
      const removed = mockReceipts[index];
      mockReceipts.splice(index, 1);
      for (let i = mockAttachments.length - 1; i >= 0; i -= 1) {
        if (
          mockAttachments[i].entityType === 'stock-receipt' &&
          mockAttachments[i].entityId === String(removed.id)
        ) {
          mockAttachments.splice(i, 1);
        }
      }
      return ok(route, { deleted: true });
    }
    const stockReceiptPost = pathname.match(/^\/stock\/receipts\/(\d+)\/post$/);
    if (method === 'POST' && stockReceiptPost) {
      const receipt = mockReceipts.find(
        (candidate) => candidate.id === Number(stockReceiptPost[1]),
      );
      if (!receipt) {
        return json(route, 404, {
          status: 'failed',
          error_message: 'Приёмка не найдена.',
        });
      }
      if (receipt.status === 'posted') {
        return ok(route, presentMockReceipt(receipt));
      }
      if (receipt.items.length === 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Приёмка должна содержать хотя бы одну позицию.',
        });
      }
      for (const item of receipt.items) {
        if (
          item.productId === null ||
          !mockProducts.some((candidate) => Number(candidate.id) === item.productId)
        ) {
          return json(route, 404, {
            status: 'failed',
            error_message: 'Товар не найден.',
          });
        }
      }
      const postedAt = new Date().toISOString();
      const warehouseName =
        mockWarehouses.find((warehouse) => warehouse.id === receipt.warehouseId)?.name ??
        receipt.warehouseName ??
        `Склад #${receipt.warehouseId}`;
      for (const item of receipt.items) {
        if (item.productId === null) continue;
        const warehouse = mockWarehouses.find(
          (candidate) => candidate.id === receipt.warehouseId,
        );
        mockMovements.push({
          id: movementNextId++,
          productId: item.productId,
          productSku: item.sku,
          productName: item.name,
          unit: item.unit,
          warehouseId: warehouse?.id ?? receipt.warehouseId,
          warehouseName,
          type: 'in',
          quantity: item.quantity,
          signedQuantity: item.quantity,
          unitCost: item.unitCost,
          totalCost: item.quantity * item.unitCost,
          date: receipt.date,
          transactionId: null,
          toWarehouseId: null,
          documentId: receipt.id,
          documentNumber: receipt.number,
          stockReceiptId: receipt.id,
          comment: `Приёмка №${receipt.number}`,
          dealId: null,
          createdAt: postedAt,
        });
        uploadReceiptToStock(receipt, item);
      }
      receipt.status = 'posted';
      receipt.postedById = ROLE_USER_ID[role];
      receipt.postedAt = postedAt;
      receipt.updatedAt = postedAt;
      return ok(route, presentMockReceipt(receipt));
    }

    if (method === 'GET' && pathname === '/warehouses') {
      return ok(route, LIST(mockWarehouses));
    }
    if (method === 'GET' && pathname === '/inventory/stock') {
      return ok(route, mockBalances.map(presentMockBalance));
    }
    if (method === 'GET' && pathname === '/stock-movements') {
      if (options.stockMovementsError) {
        return json(route, 503, { status: 'failed', error_message: 'Движения временно недоступны' });
      }
      return ok(route, LIST(mockMovements));
    }
    if (method === 'GET' && pathname === '/stock/balances') {
      if (options.stockBalancesError) {
        return json(route, 503, { status: 'failed', error_message: 'Остатки временно недоступны' });
      }
      const warehouseFilter = url.searchParams.get('warehouseId');
      const balances = mockBalances
        .filter((balance) => !warehouseFilter || String(balance.warehouseId) === warehouseFilter)
        .map(presentMockBalance);
      return ok(route, balances);
    }
    if (method === 'GET' && pathname === '/reports/inventory-valuation') {
      if (options.inventoryValuationError) {
        return json(route, 503, { status: 'failed', error_message: 'Оценка временно недоступна' });
      }
      const warehouseFilter = url.searchParams.get('warehouseId');
      return ok(route, presentMockValuation(warehouseFilter ? Number(warehouseFilter) : null));
    }
    if (method === 'POST' && pathname === '/stock/recalculate-valuation') {
      const body = (request.postDataJSON() ?? {}) as {
        dryRun?: boolean;
        productId?: number;
        warehouseId?: number;
      };
      const dryRun = body.dryRun === true;
      const affected = mockBalances.filter((balance) => {
        if (balance.valuationMethod !== 'moving_average') return false;
        if (body.productId !== undefined && body.productId !== null && Number(balance.productId) !== Number(body.productId)) return false;
        if (body.warehouseId !== undefined && body.warehouseId !== null && Number(balance.warehouseId) !== Number(body.warehouseId)) return false;
        const product = mockProducts.find((candidate) => candidate.id === balance.productId);
        const costSet = product ? product.costPriceSet === true : balance.costPriceSet === true;
        if (!costSet) return false;
        const cost = Number(product ? product.costPrice : balance.costPrice);
        return (
          Number(balance.averageUnitCost) !== cost ||
          Number(balance.totalValue) !== Number(balance.quantity) * cost ||
          balance.valuationAvailable !== true
        );
      });
      const affectedMovements = mockMovements.filter((movement) => {
        if (!['in', 'supply', 'enter', 'sales_return'].includes(String(movement.type))) return false;
        if (body.productId !== undefined && body.productId !== null && Number(movement.productId) !== Number(body.productId)) return false;
        if (body.warehouseId !== undefined && body.warehouseId !== null && Number(movement.warehouseId) !== Number(body.warehouseId)) return false;
        const product = mockProducts.find((candidate) => candidate.id === movement.productId);
        if (!product || product.costPriceSet !== true) return false;
        return Number(movement.unitCost ?? -1) !== Number(product.costPrice);
      });
      if (!dryRun) {
        for (const balance of affected) {
          const product = mockProducts.find((candidate) => candidate.id === balance.productId);
          const cost = Number(product?.costPrice ?? balance.costPrice);
          balance.averageUnitCost = cost;
          balance.totalValue = Number(balance.quantity) * cost;
          balance.valuationAvailable = true;
        }
        for (const movement of affectedMovements) {
          const product = mockProducts.find((candidate) => candidate.id === movement.productId);
          const cost = Number(product?.costPrice ?? 0);
          movement.unitCost = cost;
          movement.totalCost = Number(movement.signedQuantity ?? movement.quantity) * cost;
        }
      }
      const positions = affected.length;
      const movements = Math.min(positions, affectedMovements.length) || (positions > 0 ? 1 : 0);
      return ok(route, {
        dryRun,
        affectedPositions: positions,
        affectedMovements: movements,
        updatedPositions: dryRun ? 0 : positions,
        updatedMovements: dryRun ? 0 : movements,
      });
    }
    if (method === 'POST' && pathname === '/products') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const hasCost = Object.prototype.hasOwnProperty.call(body, 'costPrice');
      const costPriceSet = hasCost && body.costPrice !== null && body.costPrice !== undefined;
      const costPrice = costPriceSet ? Number(body.costPrice) : 0;
      const quantity = Number(body.quantity ?? 0);
      const warehouseId =
        body.warehouseId === null || body.warehouseId === undefined
          ? null
          : Number(body.warehouseId);
      const product = normalizeMockProductRecord({
        ...body,
        id: productNextId++,
        name: body.name ?? '',
        sku: body.sku ?? '',
        unit: body.unit || 'шт',
        costPrice,
        costPriceSet,
        quantity: Number.isFinite(quantity) ? quantity : 0,
        isActive: body.isActive !== false,
        salePrice: Number(body.salePrice ?? 0),
        vatRate: body.vatRate === undefined ? null : body.vatRate,
        createdAt: new Date().toISOString(),
        updatedAt: new Date().toISOString(),
      });
      mockProducts.push(product);
      if (warehouseId !== null && Number.isFinite(quantity) && quantity > 0) {
        const warehouse = mockWarehouses.find((candidate) => candidate.id === warehouseId);
        mockBalances.push({
          productId: product.id,
          productSku: product.sku,
          productName: product.name,
          unit: product.unit ?? 'шт',
          warehouseId,
          warehouseName: warehouse?.name ?? `Склад #${warehouseId}`,
          quantity,
          reserve: 0,
          available: quantity,
          minStock: product.minStock ?? null,
          costPrice,
          costPriceSet,
          averageUnitCost: costPriceSet ? costPrice : 0,
          totalValue: costPriceSet ? quantity * costPrice : 0,
          valuationAvailable: costPriceSet,
          valuationMethod: 'product_cost',
        });
      }
      return ok(route, presentMockProduct(product));
    }
    if (method === 'GET' && pathname === '/products/filter-options') {
      return ok(route, productFilterOptions());
    }
    if (method === 'GET' && pathname === '/products/next-sku') {
      return ok(route, { sku: nextProductSku() });
    }
    const productById = pathname.match(/^\/products\/(\d+)$/);
    if (method === 'GET' && productById) {
      const product = mockProducts.find((candidate) => candidate.id === Number(productById[1]));
      if (!product) return json(route, 404, { status: 'failed', error_message: 'Товар не найден' });
      return ok(route, presentMockProduct(product));
    }
    if (method === 'PATCH' && productById) {
      const product = mockProducts.find((candidate) => candidate.id === Number(productById[1]));
      if (!product) return json(route, 404, { status: 'failed', error_message: 'Товар не найден' });
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      for (const [key, value] of Object.entries(body)) {
        if (key === 'id' || key === 'createdAt') continue;
        product[key] = value;
      }
      if (Object.prototype.hasOwnProperty.call(body, 'costPrice')) {
        const costPriceSet = body.costPrice !== null && body.costPrice !== undefined;
        product.costPriceSet = costPriceSet;
        product.costPrice = costPriceSet ? Number(body.costPrice) : 0;
        syncProductStock(product);
      }
      product.updatedAt = new Date().toISOString();
      for (const balance of mockBalances) {
        if (balance.productId === product.id) {
          balance.productSku = product.sku;
          balance.productName = product.name;
          balance.unit = product.unit ?? 'шт';
          balance.minStock = product.minStock ?? null;
          balance.costPrice = product.costPrice;
          balance.costPriceSet = product.costPriceSet;
        }
      }
      return ok(route, presentMockProduct(product));
    }
    if (method === 'GET' && pathname === '/products') {
      if (options.productsError) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Товары временно недоступны',
        });
      }
      return ok(route, filterMockProducts(url));
    }

    // Заявки на закупку и партии закупок
    if (method === 'GET' && pathname === '/purchase-requests') {
      const status = url.searchParams.get('status');
      const mine = url.searchParams.get('mine') === '1' || url.searchParams.get('mine') === 'true';
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = mockRequests.filter((request) => {
        if (status && request['status'] !== status) return false;
        if (mine && request['requestedByUserId'] !== ROLE_USER_ID[role]) return false;
        if (search !== '') {
          const number = String(request['number'] ?? '').toLowerCase();
          const justification = String(request['justification'] ?? '').toLowerCase();
          if (!number.includes(search) && !justification.includes(search)) return false;
        }
        return true;
      });
      return ok(route, LIST(filtered));
    }
    if (method === 'POST' && pathname === '/purchase-requests') {
      const body = request.postDataJSON() as {
        priority?: string;
        justification?: string | null;
        items?: Array<{
          productId: number;
          quantity: number;
          unit?: string | null;
          estimatedUnitPrice?: number;
          vatRate?: number | null;
          note?: string | null;
        }>;
      };
      const id = Math.max(0, ...mockRequests.map((item) => Number(item['id']))) + 1;
      const items = (body.items ?? []).map((row, index) => {
        const product = products.find((candidate) => candidate.id === row.productId);
        return {
          id: id * 100 + index,
          productId: row.productId,
          productSku: product?.sku ?? null,
          productName: product?.name ?? null,
          quantity: row.quantity,
          unit: row.unit ?? product?.unit ?? 'шт',
          // Форма заявки не присылает цену/НДС — сервер берёт их из товара.
          estimatedUnitPrice: row.estimatedUnitPrice ?? product?.costPrice ?? 0,
          vatRate: row.vatRate !== undefined ? row.vatRate : (product?.vatRate ?? null),
          note: row.note ?? null,
        } satisfies MockPurchaseRequestItem;
      });
      const created = presentMockRequest(
        {
          id,
          number: `PRQ-20261130-${String(id).padStart(3, '0')}`,
          status: 'new',
          priority: (body.priority as MockPurchaseRequest['priority']) ?? 'normal',
          requestedByUserId: ROLE_USER_ID[role],
          requestedByName: DEMO_USERS.find((user) => user.email === DEMO_ACCOUNTS[role].email)
            ?.firstName ?? null,
          justification: body.justification ?? null,
          items,
        },
        products,
      );
      mockRequests.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'GET' && pathname === '/purchase-requests/approval-queue') {
      const queue = mockRequests.filter(
        (request) =>
          request['status'] === 'new'
          && request['requestedByUserId'] !== ROLE_USER_ID[role],
      );
      return ok(route, LIST(queue));
    }
    const purchaseRequestById = pathname.match(/^\/purchase-requests\/(\d+)$/);
    if (method === 'GET' && purchaseRequestById) {
      const found = mockRequests.find((item) => item['id'] === Number(purchaseRequestById[1]));
      return found
        ? ok(route, found)
        : json(route, 404, { status: 'failed', error_message: 'Purchase request not found.' });
    }
    if ((method === 'PATCH' || method === 'DELETE') && purchaseRequestById) {
      const id = Number(purchaseRequestById[1]);
      const index = mockRequests.findIndex((item) => item['id'] === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase request not found.' });
      }
      if (method === 'DELETE') {
        mockRequests.splice(index, 1);
        return ok(route, null);
      }

      const body = request.postDataJSON() as {
        priority?: string;
        justification?: string | null;
        projectId?: number | null;
        departmentId?: number | null;
        items?: Array<{
          productId: number;
          quantity: number;
          unit?: string | null;
          estimatedUnitPrice?: number;
          vatRate?: number | null;
          note?: string | null;
        }>;
      };
      const current = mockRequests[index];
      const nextItems = body.items === undefined
        ? (current['items'] as Array<Record<string, unknown>>)
        : body.items.map((row, itemIndex) => {
            const product = products.find((candidate) => candidate.id === row.productId);
            const estimatedUnitPrice = row.estimatedUnitPrice ?? product?.costPrice ?? 0;
            return {
              id: id * 100 + itemIndex,
              purchaseRequestId: id,
              productId: row.productId,
              productSku: product?.sku ?? null,
              productName: product?.name ?? null,
              quantity: row.quantity,
              unit: row.unit ?? product?.unit ?? 'шт',
              estimatedUnitPrice,
              vatRate: row.vatRate !== undefined ? row.vatRate : (product?.vatRate ?? null),
              totalAmount: row.quantity * estimatedUnitPrice,
              note: row.note ?? null,
              procuredQuantity: 0,
              remainingQuantity: row.quantity,
              createdAt: '2026-01-01T00:00:00+00:00',
              updatedAt: null,
            };
          });
      const totalAmount = nextItems.reduce(
        (sum, item) => sum + Number(item['totalAmount'] ?? Number(item['quantity']) * Number(item['estimatedUnitPrice'])),
        0,
      );
      const updated = {
        ...current,
        priority: body.priority ?? current['priority'],
        priorityLabel: PRIORITY_LABELS[(body.priority as NonNullable<MockPurchaseRequest['priority']>) ?? (current['priority'] as NonNullable<MockPurchaseRequest['priority']>)],
        justification: body.justification ?? null,
        projectId: body.projectId ?? null,
        departmentId: body.departmentId ?? null,
        totalAmount,
        items: nextItems,
      };
      mockRequests[index] = updated;
      return ok(route, updated);
    }
    const purchaseRequestDecision = pathname.match(
      /^\/purchase-requests\/(\d+)\/(approve|reject|cancel)$/,
    );
    if (method === 'POST' && purchaseRequestDecision) {
      const id = Number(purchaseRequestDecision[1]);
      const action = purchaseRequestDecision[2];
      const index = mockRequests.findIndex((item) => item['id'] === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase request not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as { comment?: string };
      if (action === 'reject' && (body.comment ?? '').trim() === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Comment is required when rejecting a purchase request.',
          error_data: { comment: ['Comment is required.'] },
        });
      }

      const current = mockRequests[index];
      const nextStatus = action === 'approve'
        ? 'approved'
        : action === 'reject'
          ? 'rejected'
          : 'cancelled';
      const approvalStatus = action === 'approve'
        ? 'approved'
        : action === 'reject'
          ? 'rejected'
          : 'cancelled';
      const approvals = (current['approvals'] as Array<Record<string, unknown>>).map((approval) => ({
        ...approval,
        status: approvalStatus,
        statusLabel:
          approvalStatus === 'approved'
            ? 'Согласовано'
            : approvalStatus === 'rejected'
              ? 'Отклонено'
              : 'Отменено',
        decidedByUserId: ROLE_USER_ID[role],
        decidedByName: 'Абрамов Алексей',
        comment: body.comment ?? null,
        decidedAt: '2026-01-02T00:00:00+00:00',
      }));
      const updated = {
        ...current,
        status: nextStatus,
        statusLabel: REQUEST_STATUS_LABELS[nextStatus],
        decidedByUserId: ROLE_USER_ID[role],
        decidedByName: 'Абрамов Алексей',
        decidedAt: '2026-01-02T00:00:00+00:00',
        approvals,
      };
      mockRequests[index] = updated;
      return ok(route, updated);
    }

    if (method === 'GET' && pathname === '/purchase-batches') {
      const status = url.searchParams.get('status');
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = mockBatches.filter((batch) => {
        if (status && batch['status'] !== status) return false;
        if (search !== '') {
          const number = String(batch['number'] ?? '').toLowerCase();
          const notes = String(batch['notes'] ?? '').toLowerCase();
          if (!number.includes(search) && !notes.includes(search)) return false;
        }
        return true;
      });
      return ok(route, LIST(filtered));
    }
    if (method === 'POST' && pathname === '/purchase-batches') {
      const body = request.postDataJSON() as {
        kind?: string;
        warehouseId?: number | null;
        desiredDate?: string | null;
        supplierId?: number | null;
        notes?: string | null;
        items?: Array<{ purchaseRequestItemId: number; quantity: number }>;
      };
      const id = Math.max(0, ...mockBatches.map((item) => Number(item['id']))) + 1;
      const batchItems: MockPurchaseRequestItem[] = [];
      const requestIds = new Set<number>();

      for (const row of body.items ?? []) {
        for (const request of mockRequests) {
          const requestItems = (request['items'] as Array<Record<string, unknown>>) ?? [];
          const source = requestItems.find((item) => item['id'] === row.purchaseRequestItemId);
          if (!source) continue;

          requestIds.add(Number(request['id']));
          batchItems.push({
            id: Number(source['id']),
            productId: source['productId'] as number | null,
            productSku: source['productSku'] as string | null,
            productName: source['productName'] as string | null,
            quantity: row.quantity,
            unit: String(source['unit'] ?? 'шт'),
            estimatedUnitPrice: Number(source['estimatedUnitPrice']),
            vatRate: source['vatRate'] as number | null,
            note: source['note'] as string | null,
          });
        }
      }

      const supplier = body.supplierId
        ? counterparties.find((item) => item.id === body.supplierId)
        : undefined;

      const created = presentMockBatch(
        {
          id,
          number: `PB-20261130-${String(id).padStart(3, '0')}`,
          kind: (body.kind as MockPurchaseBatch['kind']) ?? 'purchase',
          warehouseId: body.warehouseId ?? null,
          desiredDate: body.desiredDate ?? null,
          supplierId: body.supplierId ?? null,
          supplierName: supplier?.name ?? null,
          notes: body.notes ?? null,
          items: batchItems,
        },
        products,
      );
      created['requests'] = Array.from(requestIds).map((requestId, index) => {
        const source = mockRequests.find((item) => item['id'] === requestId);
        return {
          id: id * 100 + index,
          purchaseRequestId: requestId,
          purchaseRequestNumber: source?.['number'] ?? null,
          includedAt: '2026-01-03T00:00:00+00:00',
        };
      });
      mockBatches.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const purchaseBatchPdf = pathname.match(/^\/purchase-batches\/(\d+)\/pdf$/);
    if (method === 'GET' && purchaseBatchPdf) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchPdf[1]));
      if (!found) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
      }
      if (found['status'] === 'draft') {
        found['status'] = 'pdf_generated';
        found['statusLabel'] = BATCH_STATUS_LABELS.pdf_generated;
      }
      found['pdfGeneratedAt'] = '2026-01-03T10:00:00+00:00';
      return route.fulfill({
        status: 200,
        headers: {
          'Content-Type': 'application/pdf',
          'Content-Disposition': `attachment; filename="purchase-batch-${String(found['number'])}.pdf"`,
        },
        body: '%PDF-1.4\n% Finik procurement PDF mock\n',
      });
    }

    const purchaseBatchMarkSent = pathname.match(/^\/purchase-batches\/(\d+)\/mark-sent$/);
    if (method === 'POST' && purchaseBatchMarkSent) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchMarkSent[1]));
      if (!found) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
      }
      if (found['status'] !== 'draft' && found['status'] !== 'pdf_generated') {
        return json(route, 409, {
          status: 'failed',
          error_message: 'Purchase request cannot transition to "sent".',
        });
      }
      found['status'] = 'sent';
      found['statusLabel'] = BATCH_STATUS_LABELS.sent;
      found['sentAt'] = '2026-01-03T10:05:00+00:00';
      return ok(route, found);
    }

    const purchaseBatchEmail = pathname.match(/^\/purchase-batches\/(\d+)\/email$/);
    if (method === 'POST' && purchaseBatchEmail) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchEmail[1]));
      if (!found) {
        return json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as { recipient?: string | null };
      const recipient = String(body.recipient ?? found['supplierEmail'] ?? '').trim();
      if (recipient === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Email recipient is required.',
        });
      }
      if (found['status'] === 'draft') {
        found['status'] = 'pdf_generated';
        found['statusLabel'] = BATCH_STATUS_LABELS.pdf_generated;
      }
      found['pdfGeneratedAt'] = '2026-01-03T10:00:00+00:00';
      return ok(route, { ...found, emailRecipient: recipient });
    }

    const purchaseBatchById = pathname.match(/^\/purchase-batches\/(\d+)$/);
    if (method === 'GET' && purchaseBatchById) {
      const found = mockBatches.find((item) => item['id'] === Number(purchaseBatchById[1]));
      return found
        ? ok(route, found)
        : json(route, 404, { status: 'failed', error_message: 'Purchase batch not found.' });
    }
    if (method === 'GET' && pathname === '/projects') {
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = search === ''
        ? projects
        : projects.filter((project) =>
          project.name.toLowerCase().includes(search) ||
          (project.code ?? '').toLowerCase().includes(search),
        );
      return ok(route, LIST(filtered.map((project) => ({
        id: project.id,
        name: project.name,
        code: project.code,
        status: 'active',
        statusLabel: 'Активный',
        startsAt: null,
        endsAt: null,
        budgetAmount: null,
        currency: 'RUB',
        customerId: null,
        customerName: null,
        responsibleUserId: null,
        responsibleUserName: null,
        description: null,
        createdAt: null,
        updatedAt: null,
        deletedAt: null,
      }))));
    }
    const projectById = pathname.match(/^\/projects\/(\d+)$/);
    if (method === 'GET' && projectById) {
      const id = Number(projectById[1]);
      const project = projects.find((item) => item.id === id);
      return ok(route, {
        id,
        name: project?.name ?? `Проект ${id}`,
        code: project?.code ?? null,
        status: 'active',
        statusLabel: 'Активный',
        startsAt: null,
        endsAt: null,
        budgetAmount: null,
        currency: 'RUB',
        customerId: null,
        customerName: null,
        responsibleUserId: null,
        responsibleUserName: null,
        description: null,
        createdAt: '2026-01-01T00:00:00+00:00',
        updatedAt: null,
        deletedAt: null,
      });
    }
    const projectMembers = pathname.match(/^\/projects\/(\d+)\/members$/);
    if (method === 'GET' && projectMembers) {
      return ok(route, []);
    }
    const projectPlan = pathname.match(/^\/projects\/(\d+)\/plan-vs-fact$/);
    if (method === 'GET' && projectPlan) {
      return ok(route, {
        from: url.searchParams.get('from') ?? '2026-12-01',
        to: url.searchParams.get('to') ?? '2026-12-31',
        plan: 0,
        income: 0,
        expense: 0,
        margin: 0,
        marginPercent: null,
        variance: 0,
        outOfPlanAmount: 0,
        outOfPlanCount: 0,
        byCategory: [],
        outOfPlan: [],
      });
    }
    if (method === 'GET' && pathname === '/funds') {
      return ok(route, LIST([]));
    }
    if (method === 'GET' && pathname === '/funds/balances') {
      return ok(route, {
        asOf: '2026-11-07',
        baseCurrency: 'RUB',
        funds: [],
        totalAllocated: 0,
        warnings: [],
      });
    }
    if (method === 'GET' && pathname === '/funds/free-cash') {
      return ok(route, {
        asOf: '2026-11-07',
        baseCurrency: 'RUB',
        total: 0,
        allocated: 0,
        free: 0,
        safetyRatioPermille: 300,
        warnings: [],
      });
    }
    if (method === 'GET' && pathname === '/currency/rates') {
      const from = url.searchParams.get('from');
      const to = url.searchParams.get('to');
      return ok(route, {
        items: [],
        total: 0,
        page: 1,
        perPage: 1,
        pages: 0,
        conversion: { from, to, rate: conversionRate },
      });
    }

    // Batch-названия для селекторов/таблиц: массив, а не постраничный конверт.
    if (method === 'GET' && pathname === '/projects/names') {
      const ids = (url.searchParams.get('ids') ?? '').split(',').filter(Boolean).map(Number);
      return ok(route, projects.filter((project) => ids.includes(project.id)));
    }
    const mockLegalEntity = {
      id: 1,
      name: 'ООО Ромашка',
      inn: '7701234567',
      kpp: '770101001',
      ogrn: '1027700132195',
      taxRegime: 'usn_income',
      taxRegimeLabel: 'УСН «Доходы»',
      taxRate: 6,
      region: 'Москва',
      currency: 'RUB',
      isActive: true,
      createdAt: '2026-01-01T00:00:00+00:00',
      updatedAt: '2026-01-01T00:00:00+00:00',
    };
    if (method === 'GET' && pathname === '/legal-entities') {
      return ok(route, { items: [mockLegalEntity], total: 1, page: 1, perPage: 20, pages: 1 });
    }
    if (method === 'GET' && pathname === '/legal-entities/names') {
      const ids = (url.searchParams.get('ids') ?? '').split(',').filter(Boolean).map(Number);
      return ok(route, ids.includes(1) ? [{ id: 1, name: mockLegalEntity.name }] : []);
    }
    if (method === 'GET' && pathname === '/legal-entities/requisites') {
      const entityId = url.searchParams.get('legalEntityId');
      const rows = entityId
        ? mockLegalEntityRequisites.filter((item) => String(item.legalEntityId) === entityId)
        : mockLegalEntityRequisites;
      return ok(route, rows);
    }
    const legalEntityRequisites = pathname.match(/^\/legal-entities\/(\d+)\/requisites$/);
    if (legalEntityRequisites && method === 'GET') {
      const entityId = Number(legalEntityRequisites[1]);
      return ok(route, mockLegalEntityRequisites.filter((item) => Number(item.legalEntityId) === entityId));
    }
    if (legalEntityRequisites && method === 'POST') {
      const entityId = Number(legalEntityRequisites[1]);
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const isDefault = body.isDefault === true;
      if (isDefault) {
        for (const item of mockLegalEntityRequisites) {
          if (Number(item.legalEntityId) === entityId) item.isDefault = false;
        }
      }
      const now = new Date().toISOString();
      const created = {
        id: nextLegalEntityRequisiteId++,
        legalEntityId: entityId,
        name: typeof body.name === 'string' && body.name.trim() !== '' ? body.name.trim() : 'Реквизиты',
        bankName: body.bankName ?? null,
        bankBik: body.bankBik ?? null,
        bankAccount: body.bankAccount ?? null,
        bankCorrespondentAccount: body.bankCorrespondentAccount ?? null,
        isDefault: isDefault || mockLegalEntityRequisites.every((item) => Number(item.legalEntityId) !== entityId),
        sortOrder: Number(body.sortOrder ?? 0),
        createdAt: now,
        updatedAt: null,
      };
      mockLegalEntityRequisites.push(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const legalEntityRequisiteById = pathname.match(/^\/legal-entities\/(\d+)\/requisites\/(\d+)$/);
    if (legalEntityRequisiteById) {
      const entityId = Number(legalEntityRequisiteById[1]);
      const requisiteId = Number(legalEntityRequisiteById[2]);
      const index = mockLegalEntityRequisites.findIndex(
        (item) => Number(item.id) === requisiteId && Number(item.legalEntityId) === entityId,
      );
      if (index === -1) return json(route, 404, { status: 'failed', error_message: 'Legal entity requisite not found.' });
      if (method === 'DELETE') {
        const [removed] = mockLegalEntityRequisites.splice(index, 1);
        if (removed?.isDefault) {
          const next = mockLegalEntityRequisites.find((item) => Number(item.legalEntityId) === entityId);
          if (next) next.isDefault = true;
        }
        return ok(route, { deleted: true });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (body.isDefault === true) {
          for (const item of mockLegalEntityRequisites) {
            if (Number(item.legalEntityId) === entityId) item.isDefault = false;
          }
        }
        const updated = {
          ...mockLegalEntityRequisites[index],
          ...body,
          id: requisiteId,
          legalEntityId: entityId,
          updatedAt: new Date().toISOString(),
        };
        mockLegalEntityRequisites[index] = updated;
        return ok(route, updated);
      }
    }
    const legalEntityById = pathname.match(/^\/legal-entities\/(\d+)$/);
    if (method === 'GET' && legalEntityById) {
      return ok(route, mockLegalEntity);
    }

    if (method === 'GET' && pathname === '/document-numbering') {
      return ok(route, { items: numberingItems() });
    }
    const numberingMatch = pathname.match(/^\/document-numbering\/([^/]+)$/);
    if (numberingMatch) {
      const type = decodeURIComponent(numberingMatch[1]);
      const base = defaultNumbering.find((entry) => entry.documentType === type);
      if (!base) return json(route, 404, { status: 'failed', error_message: 'Unknown document type.' });
      if (method === 'DELETE') {
        customNumbering.delete(type);
        return ok(route, base);
      }
      if (method === 'PUT') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const merged = { ...base, ...body, documentType: type, customized: true };
        merged.example = `${String(merged.prefix ?? '')}${String(merged.separator ?? '')}2026${String(merged.separator ?? '')}${String(merged.startNumber ?? 1).padStart(Number(merged.padding ?? 4), '0')}`;
        customNumbering.set(type, merged);
        return ok(route, merged);
      }
    }

    const filterInvoices = (url: URL) => {
      const p = url.searchParams;
      const q = (p.get('q') ?? '').trim().toLowerCase();
      let rows = [...mockInvoices];
      if (q) {
        rows = rows.filter((item) =>
          [item.number, item.counterpartyName, item.contactName, item.description]
            .filter(Boolean)
            .some((value) => String(value).toLowerCase().includes(q)),
        );
      }
      if (p.get('kind')) rows = rows.filter((item) => item.kind === p.get('kind'));
      if (p.get('status')) rows = rows.filter((item) => item.status === p.get('status'));
      if (p.get('counterpartyId')) rows = rows.filter((item) => String(item.counterpartyId) === p.get('counterpartyId'));
      if (p.get('dealId')) rows = rows.filter((item) => String(item.dealId ?? '') === p.get('dealId'));
      if (p.get('from')) rows = rows.filter((item) => String(item.issuedAt) >= String(p.get('from')));
      if (p.get('to')) rows = rows.filter((item) => String(item.issuedAt) <= String(p.get('to')));
      const sort = p.get('sort') ?? 'issuedAt';
      const order = p.get('order') === 'asc' ? 1 : -1;
      const field = ({ issuedAt: 'issuedAt', number: 'number', amount: 'amount', dueAt: 'dueAt', status: 'status', id: 'id' } as Record<string, string>)[sort] ?? 'issuedAt';
      rows.sort((a, b) => {
        const av = a[field] ?? '';
        const bv = b[field] ?? '';
        const cmp = typeof av === 'number' && typeof bv === 'number' ? av - bv : String(av).localeCompare(String(bv), 'ru-RU');
        return (cmp || Number(a.id) - Number(b.id)) * order;
      });
      return rows;
    };

    if (method === 'GET' && pathname === '/invoices') {
      const rows = filterInvoices(url);
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1));
      const perPage = Math.max(1, Number(url.searchParams.get('perPage') ?? 20));
      const items = rows.slice((page - 1) * perPage, page * perPage);
      return ok(route, { items, total: rows.length, page, perPage, pages: Math.max(1, Math.ceil(rows.length / perPage)) });
    }
    if (method === 'GET' && pathname === '/invoices/export') {
      const ids = (url.searchParams.get('ids') ?? '').split(',').filter(Boolean).map(Number);
      const rows = ids.length > 0 ? mockInvoices.filter((item) => ids.includes(Number(item.id))) : filterInvoices(url);
      const csv = ['Номер;Дата;Сумма', ...rows.map((item) => `${item.number};${item.issuedAt};${item.amount}`)].join('\r\n');
      return route.fulfill({ status: 200, contentType: 'text/csv; charset=utf-8', body: csv });
    }
    if (method === 'POST' && pathname === '/invoices/bulk-status') {
      const body = (request.postDataJSON() ?? {}) as { ids?: number[]; status?: string };
      let applied = 0;
      for (const id of body.ids ?? []) {
        const invoice = mockInvoices.find((item) => Number(item.id) === Number(id));
        if (!invoice) continue;
        if (body.status === 'sent' && invoice.status === 'draft') { invoice.status = 'sent'; applied++; }
        if (body.status === 'cancelled' && (invoice.status === 'draft' || invoice.status === 'sent')) { invoice.status = 'cancelled'; applied++; }
      }
      return ok(route, { applied, skipped: (body.ids?.length ?? 0) - applied, errors: [] });
    }
    if (method === 'POST' && pathname === '/invoices/bulk-delete') {
      const body = (request.postDataJSON() ?? {}) as { ids?: number[] };
      let deleted = 0;
      for (const id of body.ids ?? []) {
        const index = mockInvoices.findIndex((item) => Number(item.id) === Number(id));
        if (index >= 0) { mockInvoices.splice(index, 1); deleted++; }
      }
      return ok(route, { deleted, skipped: (body.ids?.length ?? 0) - deleted, errors: [] });
    }
    if (method === 'POST' && pathname === '/invoices') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      let number = String(body.number ?? '').trim();
      if (!number) {
        const invoiceNumbering = customNumbering.get('invoice');
        if (invoiceNumbering?.enabled) {
          number = String(invoiceNumbering.example ?? 'INV-2026-0001');
        }
      }
      const subtotal = Math.trunc(Number(body.amount ?? 0));
      const discountPercent = normalizePercentValue(body.discountPercent);
      const totals = calculateManualInvoicePreview(subtotal, discountPercent);
      const now = new Date().toISOString();
      const created = {
        id: nextInvoiceId++,
        number,
        issuedAt: body.issuedAt ?? '2026-01-01',
        dueAt: body.dueAt ?? null,
        discountPercent: totals.invoiceDiscountPercent,
        subtotal: totals.subtotal,
        lineDiscountAmount: totals.lineDiscountAmount,
        invoiceDiscountAmount: totals.invoiceDiscountAmount,
        vatAmount: totals.vatAmount,
        totalAmount: totals.totalAmount,
        amount: totals.totalAmount,
        paidAmount: 0,
        outstanding: totals.totalAmount,
        currency: body.currency ?? 'RUB',
        status: 'draft',
        kind: body.kind ?? 'receivable',
        counterpartyId: body.counterpartyId ?? null,
        counterpartyName: invoiceCounterpartyName(body.counterpartyId),
        contactId: body.contactId ?? null,
        contactName: invoiceContactName(body.contactId),
        contractId: body.contractId ?? null,
        dealId: body.dealId ?? null,
        projectId: body.projectId ?? null,
        legalEntityId: body.legalEntityId ?? null,
        legalEntityRequisiteId: body.legalEntityRequisiteId ?? null,
        departmentId: body.departmentId ?? null,
        description: body.description ?? null,
        createdAt: now,
        updatedAt: null,
      };
      mockInvoices.unshift(created);
      recordAudit('invoice', created.id, 'create', {});
      return json(route, 201, { status: 'success', data: created });
    }
    const invoiceFromDeal = pathname.match(/^\/invoices\/from-deal\/(\d+)$/);
    if (method === 'POST' && invoiceFromDeal) {
      const dealId = Number(invoiceFromDeal[1]);
      const deal = mockDeals.get(dealId);
      if (!deal) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      if (deal.counterpartyId == null && deal.contactId == null) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'У сделки не заполнен контрагент или контакт.',
        });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const issuedAt =
        typeof body.issuedAt === 'string' && body.issuedAt !== ''
          ? body.issuedAt
          : new Date().toISOString().slice(0, 10);
      let dueAt: string | null = null;
      if (typeof body.dueAt === 'string' && body.dueAt !== '') {
        dueAt = body.dueAt;
      } else {
        const due = new Date(`${issuedAt}T00:00:00Z`);
        due.setUTCDate(due.getUTCDate() + 30);
        dueAt = due.toISOString().slice(0, 10);
      }
      const now = new Date().toISOString();
      const number =
        typeof body.number === 'string' && body.number.trim() !== ''
          ? body.number.trim()
          : `СЧ-${dealId}-${issuedAt.replace(/-/g, '')}`;
      const created: Record<string, unknown> = {
        id: nextInvoiceId++,
        number,
        issuedAt,
        dueAt,
        discountPercent: 0,
        subtotal: 0,
        lineDiscountAmount: 0,
        invoiceDiscountAmount: 0,
        vatAmount: 0,
        totalAmount: 0,
        amount: 0,
        paidAmount: 0,
        outstanding: 0,
        currency: String(deal.currency ?? 'RUB'),
        status: 'draft',
        kind: body.kind ?? 'receivable',
        counterpartyId: deal.counterpartyId ?? null,
        counterpartyName: invoiceCounterpartyName(deal.counterpartyId),
        contactId: deal.contactId ?? null,
        contactName: invoiceContactName(deal.contactId),
        contractId: deal.contractId ?? null,
        dealId,
        projectId: deal.projectId ?? null,
        legalEntityId: deal.legalEntityId ?? null,
        legalEntityRequisiteId: body.legalEntityRequisiteId ?? null,
        departmentId: null,
        description:
          body.description ??
          `Счёт по сделке «${String(deal.title ?? '')}»`,
        createdAt: now,
        updatedAt: null,
      };
      mockInvoices.unshift(created);
      const dealItems = getDealItems(dealId);
      for (const [index, item] of dealItems.entries()) {
        mockInvoiceItems.push({
          id: allocateInvoiceItemId(),
          invoiceId: Number(created.id),
          productId: item.productId,
          name: item.name,
          unit: item.unit,
          quantity: item.quantity,
          price: item.price,
          discountPercent: item.discountPercent,
          vatRate: item.vatRate,
          sortOrder: index * 10,
          createdAt: now,
          updatedAt: now,
        });
      }
      const invoiceDiscount = normalizePercentValue(body.discountPercent);
      if (dealItems.length > 0) {
        const invoiceItems = getInvoiceItems(Number(created.id));
        applyTotalsToInvoice(
          created,
          totalsFromInvoiceItems(invoiceItems, invoiceDiscount),
        );
      } else {
        applyTotalsToInvoice(
          created,
          calculateManualInvoicePreview(Math.trunc(Number(deal.amount ?? 0)), invoiceDiscount),
        );
      }
      recordAudit('invoice', Number(created.id), 'create', { dealId });
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'GET' && pathname === '/invoices/payment-systems') {
      return ok(route, [
        {
          id: 1,
          name: 'Демо-подключение банка',
          providerCode: 'modulbank',
          providerName: 'Модульбанк',
          walletId: 1,
          walletName: 'Основной счёт',
          accountLast4: '0001',
          isActive: true,
          capabilities: ['payment_link', 'messenger', 'email'],
        },
      ]);
    }

    // Позиции счёта: GET/POST/PUT /invoices/{id}/items, PATCH/DELETE /invoices/{id}/items/{itemId}
    const invoiceItemsRoute = pathname.match(/^\/invoices\/(\d+)\/items$/);
    if (invoiceItemsRoute) {
      const invoice = findInvoiceRecord(Number(invoiceItemsRoute[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      const invoiceId = Number(invoice.id);
      if (method === 'GET') {
        if (options.invoiceItemsError) {
          return json(route, 503, { status: 'failed', error_message: 'Позиции временно недоступны' });
        }
        return ok(route, presentInvoiceItems(invoice));
      }
      if (method === 'POST') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const validated = validateInvoiceItemPayload(body, false);
        if (Object.keys(validated.errors).length > 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: validated.errors,
          });
        }
        const items = getInvoiceItems(invoiceId);
        const maxSort = items.reduce((max, item) => Math.max(max, item.sortOrder), 0);
        const now = new Date().toISOString();
        const item: MockInvoiceItemRecord = {
          id: allocateInvoiceItemId(),
          invoiceId,
          productId: (validated.data.productId as number | null) ?? null,
          name: String(validated.data.name),
          unit: String(validated.data.unit ?? 'шт'),
          quantity: String(validated.data.quantity),
          price: Number(validated.data.price),
          discountPercent: Number(validated.data.discountPercent ?? 0),
          vatRate: validated.data.vatRate === null ? null : Number(validated.data.vatRate),
          sortOrder:
            validated.data.sortOrder !== undefined
              ? Math.max(0, Number(validated.data.sortOrder))
              : maxSort + 10,
          createdAt: now,
          updatedAt: now,
        };
        const totals = totalsFromInvoiceItems([...items, item], normalizePercentValue(invoice.discountPercent));
        if (totals.totalAmount < Number(invoice.paidAmount ?? 0)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Сумма счёта не может быть меньше оплаченной суммы.',
          });
        }
        mockInvoiceItems.push(item);
        applyTotalsToInvoice(invoice, totals);
        const presented = presentInvoiceItems(invoice).find((row) => Number(row.id) === item.id) ?? null;
        recordAudit('invoice', invoiceId, 'update', { itemAdded: item.name });
        return json(route, 201, { status: 'success', data: presented });
      }
      if (method === 'PUT') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const rawItems = body.items;
        if (!Array.isArray(rawItems)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Field "items" must be an array.',
          });
        }
        const now = new Date().toISOString();
        const prepared: MockInvoiceItemRecord[] = [];
        for (let index = 0; index < rawItems.length; index += 1) {
          const raw = rawItems[index];
          if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Each item must be an object.',
            });
          }
          const validated = validateInvoiceItemPayload(raw as Record<string, unknown>, false);
          if (Object.keys(validated.errors).length > 0) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: validated.errors,
            });
          }
          prepared.push({
            id: 0,
            invoiceId,
            productId: (validated.data.productId as number | null) ?? null,
            name: String(validated.data.name),
            unit: String(validated.data.unit ?? 'шт'),
            quantity: String(validated.data.quantity),
            price: Number(validated.data.price),
            discountPercent: Number(validated.data.discountPercent ?? 0),
            vatRate: validated.data.vatRate === null ? null : Number(validated.data.vatRate),
            sortOrder:
              validated.data.sortOrder !== undefined
                ? Math.max(0, Number(validated.data.sortOrder))
                : index * 10,
            createdAt: now,
            updatedAt: now,
          });
        }
        const totals = totalsFromInvoiceItems(prepared, normalizePercentValue(invoice.discountPercent));
        if (totals.totalAmount < Number(invoice.paidAmount ?? 0)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Сумма счёта не может быть меньше оплаченной суммы.',
          });
        }
        for (let index = mockInvoiceItems.length - 1; index >= 0; index -= 1) {
          if (mockInvoiceItems[index].invoiceId === invoiceId) mockInvoiceItems.splice(index, 1);
        }
        for (const item of prepared) {
          item.id = allocateInvoiceItemId();
          mockInvoiceItems.push(item);
        }
        applyTotalsToInvoice(invoice, totals);
        recordAudit('invoice', invoiceId, 'update', { itemsReplaced: prepared.length });
        return ok(route, presentInvoiceItems(invoice));
      }
    }
    const invoiceItemByIdRoute = pathname.match(/^\/invoices\/(\d+)\/items\/(\d+)$/);
    if (invoiceItemByIdRoute) {
      const invoice = findInvoiceRecord(Number(invoiceItemByIdRoute[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      const invoiceId = Number(invoice.id);
      const itemId = Number(invoiceItemByIdRoute[2]);
      const item = mockInvoiceItems.find(
        (candidate) => candidate.invoiceId === invoiceId && candidate.id === itemId,
      );
      if (!item) {
        return json(route, 404, { status: 'failed', error_message: 'Invoice item not found.' });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (Object.keys(body).length === 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Request body must contain at least one field.',
          });
        }
        const validated = validateInvoiceItemPayload(body, true);
        if (Object.keys(validated.errors).length > 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: validated.errors,
          });
        }
        const patch: Partial<MockInvoiceItemRecord> = {};
        if (validated.data.name !== undefined) patch.name = String(validated.data.name);
        if (validated.data.quantity !== undefined) patch.quantity = String(validated.data.quantity);
        if (validated.data.price !== undefined) patch.price = Number(validated.data.price);
        if (validated.data.unit !== undefined) patch.unit = String(validated.data.unit);
        if (validated.data.productId !== undefined) patch.productId = validated.data.productId as number | null;
        if (validated.data.vatRate !== undefined) {
          patch.vatRate = validated.data.vatRate === null ? null : Number(validated.data.vatRate);
        }
        if (validated.data.sortOrder !== undefined) {
          patch.sortOrder = Math.max(0, Number(validated.data.sortOrder));
        }
        if (validated.data.discountPercent !== undefined) {
          patch.discountPercent = Number(validated.data.discountPercent);
        }
        const prospective = getInvoiceItems(invoiceId).map((candidate) =>
          candidate.id === itemId ? { ...candidate, ...patch } : candidate,
        );
        const totals = totalsFromInvoiceItems(prospective, normalizePercentValue(invoice.discountPercent));
        if (totals.totalAmount < Number(invoice.paidAmount ?? 0)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Сумма счёта не может быть меньше оплаченной суммы.',
          });
        }
        Object.assign(item, patch, { updatedAt: new Date().toISOString() });
        applyTotalsToInvoice(invoice, totals);
        const presented = presentInvoiceItems(invoice).find((row) => Number(row.id) === item.id) ?? null;
        recordAudit('invoice', invoiceId, 'update', { itemUpdated: item.name });
        return ok(route, presented);
      }
      if (method === 'DELETE') {
        const remaining = getInvoiceItems(invoiceId).filter((candidate) => candidate.id !== itemId);
        const totals = totalsFromInvoiceItems(remaining, normalizePercentValue(invoice.discountPercent));
        if (totals.totalAmount < Number(invoice.paidAmount ?? 0)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Сумма счёта не может быть меньше оплаченной суммы.',
          });
        }
        const index = mockInvoiceItems.findIndex((candidate) => candidate.id === itemId);
        if (index >= 0) mockInvoiceItems.splice(index, 1);
        applyTotalsToInvoice(invoice, totals);
        recordAudit('invoice', invoiceId, 'update', { itemDeleted: item.name });
        return ok(route, null);
      }
    }

    // Платежи по счёту: GET/POST /invoices/{id}/payments
    const invoicePaymentsRoute = pathname.match(/^\/invoices\/(\d+)\/payments$/);
    if (invoicePaymentsRoute) {
      const invoice = findInvoiceRecord(Number(invoicePaymentsRoute[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      const invoiceId = Number(invoice.id);
      if (method === 'GET') {
        if (options.invoicePaymentsError) {
          return json(route, 503, { status: 'failed', error_message: 'Платежи временно недоступны' });
        }
        return ok(route, presentInvoicePayments(invoiceId));
      }
      if (method === 'POST') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const errors: Record<string, string[]> = {};
        const amount = Number(body.amount);
        const walletId = Number(body.walletId);
        const date = typeof body.date === 'string' ? body.date.trim() : '';
        if (!Number.isInteger(amount) || amount < 1) errors.amount = ['Сумма должна быть целым числом больше нуля.'];
        if (!Number.isInteger(walletId) || walletId < 1) errors.walletId = ['Выберите кошелёк.'];
        if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) errors.date = ['Укажите дату в формате YYYY-MM-DD.'];
        if (body.method !== undefined && body.method !== null && body.method !== '' && body.method !== 'manual') {
          errors.method = ['Недопустимый способ проведения.'];
        }
        if (
          body.source !== undefined &&
          body.source !== null &&
          body.source !== '' &&
          !['invoice', 'deal', 'bank', 'manual'].includes(String(body.source))
        ) {
          errors.source = ['Недопустимый источник платежа.'];
        }
        if (Object.keys(errors).length > 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: errors,
          });
        }
        if (invoice.status === 'cancelled') {
          return json(route, 409, { status: 'failed', error_message: 'Invoice is cancelled.' });
        }
        const paid = Number(invoice.paidAmount ?? 0);
        const total = Number(invoice.totalAmount ?? invoice.amount ?? 0);
        const outstanding = Math.max(0, total - paid);
        if (outstanding <= 0) {
          return json(route, 409, { status: 'failed', error_message: 'Invoice is already paid.' });
        }
        if (amount > outstanding) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Payment amount exceeds outstanding amount.',
            error_data: { amount: ['Сумма превышает остаток к оплате.'] },
          });
        }
        const paymentId = nextInvoicePaymentId++;
        usedInvoicePaymentIds.add(paymentId);
        const payment: MockInvoicePaymentRecord = {
          id: paymentId,
          invoiceId,
          transactionId:
            body.transactionId !== undefined && Number.isInteger(Number(body.transactionId))
              ? Number(body.transactionId)
              : nextInvoiceTransactionId++,
          amount,
          source:
            body.source === 'deal' || body.source === 'bank' || body.source === 'manual'
              ? body.source
              : 'invoice',
          method: typeof body.method === 'string' && body.method.trim() !== '' ? body.method : 'manual',
          status: 'completed',
          paidAt: date,
          createdAt: new Date().toISOString(),
        };
        mockInvoicePayments.push(payment);
        const paidAfter = paid + amount;
        const statusBefore = String(invoice.status ?? 'draft');
        invoice.paidAmount = paidAfter;
        invoice.outstanding = Math.max(0, total - paidAfter);
        if (total > 0 && paidAfter >= total) invoice.status = 'paid';
        else if (paidAfter > 0) invoice.status = 'partially_paid';
        recordAudit('invoice', invoiceId, 'update', {
          paidAmount: { from: paid, to: paidAfter },
          status: { from: statusBefore, to: invoice.status },
        });
        return json(route, 201, { status: 'success', data: payment });
      }
    }

    const invoiceById = pathname.match(/^\/invoices\/(\d+)$/);
    if (invoiceById) {
      const invoice = mockInvoices.find((item) => String(item.id) === invoiceById[1]);
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      if (method === 'GET') {
        if (options.invoiceDetailError) {
          return json(route, 503, { status: 'failed', error_message: 'Счёт временно недоступен' });
        }
        if (options.invoiceDetailDelayMs && options.invoiceDetailDelayMs > 0) {
          await new Promise((resolve) => setTimeout(resolve, options.invoiceDetailDelayMs));
        }
        return ok(route, invoice);
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (Object.keys(body).length === 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Request body must contain at least one field.',
          });
        }
        if (invoice.status === 'paid' || invoice.status === 'cancelled') {
          return json(route, 409, {
            status: 'failed',
            error_message: 'Счёт оплачен или отменён и не может быть изменён.',
          });
        }
        let discountPercent = normalizePercentValue(invoice.discountPercent);
        if (Object.prototype.hasOwnProperty.call(body, 'discountPercent')) {
          const parsed = Number(body.discountPercent);
          if (!Number.isInteger(parsed) || parsed < 0 || parsed > 100) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: { discountPercent: ['Скидка должна быть от 0 до 100%.'] },
            });
          }
          discountPercent = parsed;
        }
        if (Object.prototype.hasOwnProperty.call(body, 'amount')) {
          const parsedAmount = Number(body.amount);
          if (!Number.isInteger(parsedAmount) || parsedAmount < 0) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: { amount: ['Сумма должна быть неотрицательным целым числом.'] },
            });
          }
        }
        const paid = Number(invoice.paidAmount ?? 0);
        const items = getInvoiceItems(Number(invoice.id));
        const manualSubtotal = Object.prototype.hasOwnProperty.call(body, 'amount')
          ? Math.trunc(Number(body.amount))
          : Math.trunc(Number(invoice.subtotal ?? invoice.amount ?? 0));
        const totals =
          items.length > 0
            ? totalsFromInvoiceItems(items, discountPercent)
            : calculateManualInvoicePreview(manualSubtotal, discountPercent);
        if (
          totals.totalAmount < paid ||
          (items.length > 0 &&
            Object.prototype.hasOwnProperty.call(body, 'amount') &&
            Number(body.amount) < paid)
        ) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Сумма счёта не может быть меньше оплаченной суммы.',
          });
        }
        if (Object.prototype.hasOwnProperty.call(body, 'number')) {
          const nextNumber = String(body.number ?? '').trim();
          if (nextNumber === '') {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: { number: ['Введите номер счёта.'] },
            });
          }
          const duplicate = mockInvoices.some(
            (item) =>
              Number(item.id) !== Number(invoice.id) &&
              Number(item.counterpartyId ?? 0) === Number(invoice.counterpartyId ?? 0) &&
              String(item.number) === nextNumber,
          );
          if (duplicate) {
            return json(route, 409, {
              status: 'failed',
              error_message: `Invoice with number '${nextNumber}' already exists for this counterparty.`,
            });
          }
        }
        if (Object.prototype.hasOwnProperty.call(body, 'issuedAt')) {
          const raw = String(body.issuedAt ?? '').trim();
          if (raw === '' || !/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: { issuedAt: ['Укажите корректную дату счёта.'] },
            });
          }
        }
        const before: Record<string, unknown> = { ...invoice };
        const scalarFields = [
          'number',
          'counterpartyId',
          'contactId',
          'contractId',
          'dealId',
          'projectId',
          'legalEntityId',
          'departmentId',
          'departmentName',
          'issuedAt',
          'dueAt',
          'currency',
          'description',
        ];
        for (const field of scalarFields) {
          if (!Object.prototype.hasOwnProperty.call(body, field)) continue;
          if (field === 'number') {
            const nextNumber = String(body.number ?? '').trim();
            if (nextNumber === '') continue;
            invoice.number = nextNumber;
          } else if (
            field === 'counterpartyId' ||
            field === 'contactId' ||
            field === 'contractId' ||
            field === 'dealId' ||
            field === 'projectId' ||
            field === 'legalEntityId' ||
            field === 'departmentId'
          ) {
            const raw = body[field];
            invoice[field] = raw === null || raw === '' || raw === undefined ? null : Number(raw);
          } else if (field === 'dueAt') {
            const raw = body.dueAt;
            invoice.dueAt = raw === null || raw === '' || raw === undefined ? null : String(raw);
          } else if (field === 'description') {
            const raw = body.description;
            invoice.description = raw === null || raw === '' || raw === undefined ? null : String(raw);
          } else if (field === 'issuedAt' || field === 'currency') {
            if (body[field] !== null && body[field] !== '' && body[field] !== undefined) {
              invoice[field] = String(body[field]);
            }
          } else {
            invoice[field] = body[field];
          }
        }
        if (Object.prototype.hasOwnProperty.call(body, 'counterpartyId')) {
          invoice.counterpartyName = invoiceCounterpartyName(invoice.counterpartyId);
        }
        if (Object.prototype.hasOwnProperty.call(body, 'contactId')) {
          invoice.contactName = invoiceContactName(invoice.contactId);
        }
        invoice.discountPercent = discountPercent;
        applyTotalsToInvoice(invoice, totals);
        invoice.updatedAt = new Date().toISOString();
        if (before.issuedAt !== invoice.issuedAt) {
          for (const document of mockDocuments) {
            if (document.deletedAt) continue;
            const linked =
              Number(document.invoiceId ?? 0) === Number(invoice.id) ||
              (document.sourceEntityType === 'invoice' &&
                Number(document.sourceEntityId ?? 0) === Number(invoice.id));
            if (linked) {
              document.issuedAt = String(invoice.issuedAt);
            }
          }
        }
        const changes: Record<string, unknown> = {};
        for (const field of [
          ...scalarFields,
          'discountPercent',
          'subtotal',
          'lineDiscountAmount',
          'invoiceDiscountAmount',
          'vatAmount',
          'amount',
          'totalAmount',
        ]) {
          if (JSON.stringify(before[field]) !== JSON.stringify(invoice[field])) {
            changes[field] = { from: before[field] ?? null, to: invoice[field] ?? null };
          }
        }
        if (Object.keys(changes).length > 0) {
          recordAudit('invoice', Number(invoice.id), 'update', changes);
        }
        return ok(route, invoice);
      }
      if (method === 'DELETE') {
        if (presentInvoicePayments(Number(invoice.id)).length > 0) {
          return json(route, 409, {
            status: 'failed',
            error_message: 'Cannot delete invoice with payments.',
          });
        }
        const invoiceId = Number(invoice.id);
        for (let index = mockInvoiceItems.length - 1; index >= 0; index -= 1) {
          if (mockInvoiceItems[index].invoiceId === invoiceId) mockInvoiceItems.splice(index, 1);
        }
        const index = mockInvoices.findIndex((item) => String(item.id) === invoiceById[1]);
        if (index >= 0) mockInvoices.splice(index, 1);
        return ok(route, { deleted: true });
      }
    }
    const invoiceOutstanding = pathname.match(/^\/invoices\/(\d+)\/outstanding$/);
    if (method === 'GET' && invoiceOutstanding) {
      const invoice = findInvoiceRecord(Number(invoiceOutstanding[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      const total = Number(invoice.totalAmount ?? invoice.amount ?? 0);
      const paid = Number(invoice.paidAmount ?? 0);
      return ok(route, { outstanding: Math.max(0, total - paid) });
    }
    const invoicePdf = pathname.match(/^\/invoices\/(\d+)\/(pdf|act\/pdf)$/);
    if (method === 'GET' && invoicePdf) {
      const invoice = findInvoiceRecord(Number(invoicePdf[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      const isAct = invoicePdf[2] === 'act/pdf';
      const guard = pdfGuard(route, isAct ? 'act' : 'invoice');
      if (guard) return guard;
      return pdfResponse(route, pdfDocumentName(isAct ? 'Акт' : 'Счет', invoice.number, invoice.issuedAt));
    }
    const invoiceSend = pathname.match(/^\/invoices\/(\d+)\/send$/);
    if (method === 'POST' && invoiceSend) {
      const invoice = findInvoiceRecord(Number(invoiceSend[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      if (invoice.status === 'cancelled') {
        return json(route, 409, { status: 'failed', error_message: 'Invoice is cancelled.' });
      }
      const statusBefore = String(invoice.status ?? 'draft');
      invoice.status = 'sent';
      recordAudit('invoice', Number(invoice.id), 'update', {
        status: { from: statusBefore, to: 'sent' },
      });
      return ok(route, invoice);
    }
    const invoiceCancel = pathname.match(/^\/invoices\/(\d+)\/cancel$/);
    if (method === 'POST' && invoiceCancel) {
      const invoice = findInvoiceRecord(Number(invoiceCancel[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
      if (
        invoice.status === 'paid' ||
        invoice.status === 'cancelled' ||
        Number(invoice.paidAmount ?? 0) > 0
      ) {
        return json(route, 409, {
          status: 'failed',
          error_message: 'Invoice cannot be cancelled.',
        });
      }
      const statusBefore = String(invoice.status ?? 'draft');
      invoice.status = 'cancelled';
      recordAudit('invoice', Number(invoice.id), 'update', {
        status: { from: statusBefore, to: 'cancelled' },
      });
      return ok(route, invoice);
    }

    // Шаблоны документов (DOCX/XLSX/HTML) и справочник плейсхолдеров
    if (method === 'GET' && pathname === '/document-templates/placeholders') {
      if (options.documentTemplatesPlaceholdersDelayMs) {
        await new Promise((resolve) => setTimeout(resolve, options.documentTemplatesPlaceholdersDelayMs));
      }
      if (options.documentTemplatesPlaceholdersError) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Справочник плейсхолдеров временно недоступен',
        });
      }
      const documentType = url.searchParams.get('documentType');
      const catalog = options.documentTemplatesPlaceholders ?? DEFAULT_DOCUMENT_TEMPLATE_PLACEHOLDERS;
      if (documentType && documentType !== 'all') {
        return ok(route, { [documentType]: catalog[documentType] ?? [] });
      }
      return ok(route, catalog);
    }
    const documentTemplateDownloadMatch = pathname.match(
      /^\/document-templates\/([^/]+)\/download$/,
    );
    if (method === 'GET' && documentTemplateDownloadMatch) {
      if (options.documentTemplateErrors?.download) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Файл шаблона временно недоступен',
        });
      }
      const id = decodeURIComponent(documentTemplateDownloadMatch[1]);
      const template = findDocumentTemplate(id);
      if (!template) {
        return json(route, 404, { status: 'failed', error_message: 'Document template not found.' });
      }
      const fileName = String(template.originalName ?? template.fileName ?? 'template.docx');
      const asciiName = fileName.replace(/["\r\n]/g, '');
      return route.fulfill({
        status: 200,
        headers: {
          'Content-Type': String(template.mimeType ?? 'application/octet-stream'),
          'Content-Disposition': `attachment; filename="${asciiName}"; filename*=UTF-8''${encodeURIComponent(fileName)}`,
        },
        body: Buffer.from(`mock document template: ${String(template.name)}`, 'utf8'),
      });
    }
    const documentTemplateFileMatch = pathname.match(/^\/document-templates\/([^/]+)\/file$/);
    if (method === 'POST' && documentTemplateFileMatch) {
      if (options.documentTemplateErrors?.replace) {
        return json(route, 500, {
          status: 'failed',
          error_message: 'Не удалось заменить файл шаблона: сервер недоступен',
        });
      }
      const id = decodeURIComponent(documentTemplateFileMatch[1]);
      const template = findDocumentTemplate(id);
      if (!template) {
        return json(route, 404, { status: 'failed', error_message: 'Document template not found.' });
      }
      if (template.isBuiltin === true) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Built-in template file cannot be replaced.',
        });
      }
      const form = parseMultipartRequest(request);
      const file = form.file as { name?: string; size?: number } | undefined;
      if (!file) {
        return json(route, 422, { status: 'failed', error_message: '"file" is required.' });
      }
      const fileName = file.name && file.name.trim() !== '' ? file.name : String(template.fileName);
      template.fileName = fileName;
      template.originalName = null;
      template.mimeType = templateMimeFromFileName(fileName);
      template.size = file.size ?? template.size;
      if (typeof form.name === 'string' && form.name.trim() !== '') {
        template.name = form.name.trim();
      }
      if (form.isActive !== undefined) {
        const active = ['1', 'true', 'on', 'yes'].includes(String(form.isActive).toLowerCase());
        if (active) deactivateDocumentTemplateSiblings(String(template.documentType), id);
        template.isActive = active;
      }
      template.updatedAt = new Date().toISOString();
      return ok(route, templateUploadOutcome(template));
    }
    if (method === 'GET' && pathname === '/document-templates') {
      if (options.documentTemplatesDelayMs) {
        await new Promise((resolve) => setTimeout(resolve, options.documentTemplatesDelayMs));
      }
      if (options.documentTemplatesError) {
        return json(route, 503, { status: 'failed', error_message: 'Шаблоны документов временно недоступны' });
      }
      const documentType = url.searchParams.get('documentType');
      const isActiveRaw = url.searchParams.get('isActive');
      let rows = [...mockDocumentTemplates];
      if (documentType) rows = rows.filter((template) => template.documentType === documentType);
      if (isActiveRaw === 'true' || isActiveRaw === '1') {
        rows = rows.filter((template) => template.isActive === true);
      } else if (isActiveRaw === 'false' || isActiveRaw === '0') {
        rows = rows.filter((template) => template.isActive === false);
      }
      const rawPage = Number(url.searchParams.get('page') ?? 1);
      const page = Math.max(1, Number.isFinite(rawPage) ? Math.trunc(rawPage) : 1);
      const maxPerPage = Math.min(
        200,
        Math.max(1, Math.trunc(options.documentTemplatesMaxPerPage ?? 200) || 200),
      );
      const rawPerPage = Number(url.searchParams.get('perPage') ?? 50);
      const perPage = Math.min(
        maxPerPage,
        Math.max(1, Number.isFinite(rawPerPage) ? Math.trunc(rawPerPage) : 50),
      );
      const total = rows.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      return ok(route, {
        items: rows.slice((page - 1) * perPage, page * perPage),
        total,
        page,
        perPage,
        pages,
      });
    }
    if (method === 'POST' && pathname === '/document-templates') {
      if (options.documentTemplateErrors?.create) {
        return json(route, 500, {
          status: 'failed',
          error_message: 'Не удалось загрузить шаблон: сервер недоступен',
        });
      }
      const form = parseMultipartRequest(request);
      const file = form.file as { name?: string; size?: number } | undefined;
      const name = typeof form.name === 'string' ? form.name.trim() : '';
      const documentType = typeof form.documentType === 'string' ? form.documentType : '';
      const errors: Record<string, string[]> = {};
      if (name === '') errors.name = ['Укажите название шаблона'];
      if (!(documentType in documentTemplateTypeLabels)) {
        errors.documentType = ['Выберите вид документа'];
      }
      if (Object.keys(errors).length > 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: errors,
        });
      }
      if (!file) {
        return json(route, 422, { status: 'failed', error_message: '"file" is required.' });
      }
      const id = nextDocumentTemplateId++;
      const fileName = file.name && file.name.trim() !== '' ? file.name : `${documentType}-template.docx`;
      const now = new Date().toISOString();
      const active = form.isActive !== undefined &&
        ['1', 'true', 'on', 'yes'].includes(String(form.isActive).toLowerCase());
      const row: Record<string, unknown> = {
        id: String(id),
        name,
        documentType,
        documentTypeLabel: documentTemplateTypeLabels[documentType] ?? documentType,
        fileName,
        originalName: null,
        mimeType: templateMimeFromFileName(fileName),
        size: file.size ?? 1000,
        isActive: false,
        isBuiltin: false,
        uploadedBy: String(ROLE_USER_ID[role]),
        createdAt: now,
        updatedAt: now,
        downloadUrl: `/document-templates/${id}/download`,
      };
      if (active) {
        deactivateDocumentTemplateSiblings(documentType, String(id));
        row.isActive = true;
      }
      mockDocumentTemplates.push(row);
      return json(route, 201, {
        status: 'success',
        data: templateUploadOutcome(row),
      });
    }
    const documentTemplateById = pathname.match(/^\/document-templates\/([^/]+)$/);
    if (documentTemplateById) {
      const id = decodeURIComponent(documentTemplateById[1]);
      const template = findDocumentTemplate(id);
      if (method === 'GET') {
        return template
          ? ok(route, template)
          : json(route, 404, { status: 'failed', error_message: 'Document template not found.' });
      }
      if (method === 'PATCH') {
        if (options.documentTemplateErrors?.update) {
          return json(route, 500, {
            status: 'failed',
            error_message: 'Не удалось обновить шаблон: сервер недоступен',
          });
        }
        if (!template) {
          return json(route, 404, { status: 'failed', error_message: 'Document template not found.' });
        }
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const hasFields =
          Object.prototype.hasOwnProperty.call(body, 'name') ||
          Object.prototype.hasOwnProperty.call(body, 'documentType') ||
          Object.prototype.hasOwnProperty.call(body, 'isActive');
        if (!hasFields) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Nothing to update: pass name, documentType or isActive.',
          });
        }
        const errors: Record<string, string[]> = {};
        if (body.name !== undefined && (typeof body.name !== 'string' || body.name.trim() === '')) {
          errors.name = ['Укажите название шаблона'];
        }
        if (
          body.documentType !== undefined &&
          (typeof body.documentType !== 'string' || !(body.documentType in documentTemplateTypeLabels))
        ) {
          errors.documentType = ['Недопустимый вид документа.'];
        }
        if (Object.keys(errors).length > 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: errors,
          });
        }
        if (typeof body.name === 'string') template.name = body.name.trim();
        if (typeof body.documentType === 'string' && body.documentType !== template.documentType) {
          template.documentType = body.documentType;
          template.documentTypeLabel =
            documentTemplateTypeLabels[body.documentType] ?? body.documentType;
          template.isActive = false;
        }
        if (body.isActive !== undefined) {
          const active = body.isActive === true || ['1', 'true', 'on', 'yes'].includes(String(body.isActive).toLowerCase());
          if (active) deactivateDocumentTemplateSiblings(String(template.documentType), id);
          template.isActive = active;
        }
        template.updatedAt = new Date().toISOString();
        return ok(route, template);
      }
      if (method === 'DELETE') {
        if (options.documentTemplateErrors?.delete) {
          return json(route, 500, {
            status: 'failed',
            error_message: 'Не удалось удалить шаблон: сервер недоступен',
          });
        }
        if (!template) {
          return json(route, 404, { status: 'failed', error_message: 'Document template not found.' });
        }
        if (template.isBuiltin === true) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Built-in template cannot be deleted.',
          });
        }
        const index = mockDocumentTemplates.indexOf(template);
        if (index >= 0) mockDocumentTemplates.splice(index, 1);
        return ok(route, { deleted: true });
      }
    }

    // Документы — реестр, генерация из счёта, PDF и контрольные отчёты
    if (method === 'GET' && pathname === '/documents') {
      if (options.invoiceDocumentsError) {
        return json(route, 503, { status: 'failed', error_message: 'Документы временно недоступны' });
      }
      const q = (url.searchParams.get('q') ?? '').trim().toLowerCase();
      const contractId = url.searchParams.get('contractId');
      const invoiceId = url.searchParams.get('invoiceId');
      const kindFilter = url.searchParams.get('kind');
      const statusFilter = url.searchParams.get('status');
      let rows = mockDocuments.filter((document) => !document.deletedAt);
      if (q !== '') {
        rows = rows.filter((document) =>
          [document.number, document.title, document.description, document.counterpartyName]
            .filter((value) => value !== null && value !== undefined)
            .some((value) => String(value).toLowerCase().includes(q)),
        );
      }
      if (contractId) rows = rows.filter((document) => String(document.contractId ?? '') === contractId);
      if (invoiceId) rows = rows.filter((document) => String(document.invoiceId ?? '') === invoiceId);
      if (kindFilter) rows = rows.filter((document) => document.kind === kindFilter);
      if (statusFilter) rows = rows.filter((document) => document.status === statusFilter);
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.min(200, Math.max(1, Number(url.searchParams.get('perPage') ?? 50) || 50));
      const total = rows.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      const items = rows.slice((page - 1) * perPage, page * perPage);
      return ok(route, { items, total, page, perPage, pages });
    }
    if (method === 'POST' && pathname === '/documents/generate') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const kind = typeof body.kind === 'string' ? body.kind : '';
      const sourceType = typeof body.source_entity_type === 'string' ? body.source_entity_type : '';
      const sourceId = Number(body.source_entity_id ?? 0);
      if (!kind || !sourceType || !Number.isInteger(sourceId) || sourceId < 1) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'kind, source_entity_type and source_entity_id are required.',
        });
      }
      if (!documentKindLabels[kind]) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { kind: ['Недопустимый вид документа.'] },
        });
      }
      let seed: MockDocumentSeed;
      if (sourceType === 'invoice') {
        const invoice = findInvoiceRecord(sourceId);
        if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Invoice not found.' });
        const baseNumber = `DOC-${String(invoice.number)}`;
        const exists = mockDocuments.some(
          (document) =>
            document.kind === kind &&
            String(document.number) === baseNumber &&
            Number(document.counterpartyId ?? 0) === Number(invoice.counterpartyId ?? 0),
        );
        const number = exists ? `${baseNumber}-${nextDocumentId}` : baseNumber;
        seed = {
          id: nextDocumentId++,
          number,
          kind: kind as MockDocumentSeed['kind'],
          status: 'draft',
          issuedAt: String(invoice.issuedAt ?? '2026-01-01'),
          counterpartyId: invoice.counterpartyId !== null && invoice.counterpartyId !== undefined ? Number(invoice.counterpartyId) : null,
          counterpartyName: String(invoice.counterpartyName ?? '') || null,
          invoiceId: Number(invoice.id),
          amount: Number(invoice.totalAmount ?? invoice.amount ?? 0),
          currency: String(invoice.currency ?? 'RUB'),
          title: `Документ по счёту ${String(invoice.number)}`,
          sourceEntityType: 'invoice',
          sourceEntityId: Number(invoice.id),
          createdAt: new Date().toISOString(),
        };
      } else if (sourceType === 'transaction') {
        seed = {
          id: nextDocumentId++,
          number: `DOC-TX-${sourceId}`,
          kind: kind as MockDocumentSeed['kind'],
          status: 'draft',
          issuedAt: '2026-01-01',
          title: `Документ по операции #${sourceId}`,
          sourceEntityType: 'transaction',
          sourceEntityId: sourceId,
          createdAt: new Date().toISOString(),
        };
      } else {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { source_entity_type: ['Недопустимый источник документа.'] },
        });
      }
      const created = normalizeDocumentRecord(seed, Number(seed.id));
      mockDocuments.push(created);
      recordAudit('document', Number(created.id), 'create', {});
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'POST' && pathname === '/documents') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const kind = typeof body.kind === 'string' ? body.kind : 'other';
      if (!documentKindLabels[kind]) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { kind: ['Недопустимый вид документа.'] },
        });
      }
      const id = nextDocumentId++;
      const issuedAt =
        typeof body.issued_at === 'string' && body.issued_at !== ''
          ? body.issued_at
          : typeof body.issuedAt === 'string' && body.issuedAt !== ''
            ? body.issuedAt
            : '2026-01-01';
      const created = normalizeDocumentRecord(
        {
          id,
          number: typeof body.number === 'string' && body.number.trim() !== '' ? body.number.trim() : undefined,
          kind: kind as MockDocumentSeed['kind'],
          status: 'draft',
          issuedAt,
          counterpartyId: (body.counterparty_id ?? body.counterpartyId ?? null) as number | null,
          legalEntityId: (body.legal_entity_id ?? body.legalEntityId ?? null) as number | null,
          legalEntityRequisiteId: (body.legal_entity_requisite_id ?? body.legalEntityRequisiteId ?? null) as number | null,
          amount: (body.amount ?? null) as number | null,
          currency: typeof body.currency === 'string' ? body.currency : 'RUB',
          title: (body.title ?? null) as string | null,
          description: (body.description ?? null) as string | null,
          sourceEntityType:
            typeof body.source_entity_type === 'string'
              ? body.source_entity_type
              : typeof body.sourceEntityType === 'string'
                ? body.sourceEntityType
                : null,
          sourceEntityId:
            body.source_entity_id !== undefined && body.source_entity_id !== null
              ? Number(body.source_entity_id)
              : body.sourceEntityId !== undefined && body.sourceEntityId !== null
                ? Number(body.sourceEntityId)
                : null,
          createdAt: new Date().toISOString(),
        },
        id,
      );
      mockDocuments.push(created);
      recordAudit('document', id, 'create', {});
      if (created.sourceEntityType === 'deal') {
        const dealId = Number(created.sourceEntityId ?? 0);
        if (mockDeals.has(dealId)) {
          pushDealHistory(dealId, 'update', {
            event: 'deal.document_attached',
            documentId: created.id,
            documentTitle: created.title,
            documentKind: created.kind,
            documentSource: 'upload',
          });
        }
      }
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'GET' && pathname === '/documents/controls/incomplete') {
      return ok(route, { items: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/documents/controls/duplicates') {
      return ok(route, { groups: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/documents/controls/stale-drafts') {
      return ok(route, { items: [], total: 0 });
    }
    const documentPdfById = pathname.match(/^\/documents\/(\d+)\/pdf$/);
    if (method === 'GET' && documentPdfById) {
      const document = mockDocuments.find((item) => Number(item.id) === Number(documentPdfById[1]));
      if (!document) return json(route, 404, { status: 'failed', error_message: 'Document not found.' });
      const guard = pdfGuard(route, 'document');
      if (guard) return guard;
      const kind = String(document.kind ?? 'other');
      const linkedInvoice =
        (kind === 'invoice' || kind === 'act') && document.invoiceId
          ? mockInvoices.find((item) => Number(item.id) === Number(document.invoiceId))
          : null;
      const label =
        kind === 'invoice'
          ? 'Счет'
          : kind === 'act'
            ? 'Акт'
            : kind === 'upd'
              ? 'УПД'
              : kind === 'torg12'
                ? 'ТОРГ-12'
                : kind === 'ttn'
                  ? 'ТТН'
                  : kind === 'contract'
                    ? 'Договор'
                    : 'Документ';
      const pdfNumber =
        kind === 'invoice' && linkedInvoice
          ? linkedInvoice.number
          : (document.number ?? String(document.id));
      return pdfResponse(route, pdfDocumentName(label, pdfNumber, document.issuedAt));
    }
    const documentCompleteness = pathname.match(/^\/documents\/(\d+)\/completeness$/);
    if (method === 'GET' && documentCompleteness) {
      return ok(route, { complete: true, missing: [] });
    }
    const documentById = pathname.match(/^\/documents\/(\d+)$/);
    if (method === 'GET' && documentById) {
      const document = mockDocuments.find((item) => Number(item.id) === Number(documentById[1]));
      if (!document) return json(route, 404, { status: 'failed', error_message: 'Document not found.' });
      return ok(route, document);
    }
    if (method === 'PATCH' && documentById) {
      const document = mockDocuments.find((item) => Number(item.id) === Number(documentById[1]));
      if (!document) return json(route, 404, { status: 'failed', error_message: 'Document not found.' });
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      if (Object.prototype.hasOwnProperty.call(body, 'issued_at')) {
        const raw = String(body.issued_at ?? '').trim();
        if (raw === '' || !/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { issued_at: ['Укажите корректную дату документа.'] },
          });
        }
        document.issuedAt = raw;
      }
      if (typeof body.title === 'string') document.title = body.title;
      if (body.title === null) document.title = null;
      if (typeof body.number === 'string' && body.number.trim() !== '') {
        document.number = body.number.trim();
      }
      if (body.amount === null || typeof body.amount === 'number') document.amount = body.amount;
      if (typeof body.legal_entity_id === 'number') document.legalEntityId = body.legal_entity_id;
      if (body.legal_entity_id === null) document.legalEntityId = null;
      if (typeof body.legal_entity_requisite_id === 'number') {
        document.legalEntityRequisiteId = body.legal_entity_requisite_id;
      }
      if (body.legal_entity_requisite_id === null) document.legalEntityRequisiteId = null;
      return ok(route, document);
    }
    if (method === 'DELETE' && documentById) {
      const index = mockDocuments.findIndex((item) => Number(item.id) === Number(documentById[1]));
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Document not found.' });
      }
      mockDocuments.splice(index, 1);
      return ok(route, { deleted: true });
    }

    // Счета-фактуры (in-memory)
    if (method === 'GET' && pathname === '/vat-invoices') {
      if (options.invoiceVatError) {
        return json(route, 503, { status: 'failed', error_message: 'Счета-фактуры временно недоступны' });
      }
      const kindFilter = url.searchParams.get('kind');
      const statusFilter = url.searchParams.get('status');
      const counterpartyId = url.searchParams.get('counterpartyId');
      let rows = [...mockVatInvoices];
      if (kindFilter) rows = rows.filter((item) => item.kind === kindFilter);
      if (statusFilter) rows = rows.filter((item) => item.status === statusFilter);
      if (counterpartyId) rows = rows.filter((item) => String(item.counterpartyId ?? '') === counterpartyId);
      rows.sort((left, right) => left.id - right.id);
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.min(200, Math.max(1, Number(url.searchParams.get('perPage') ?? 50) || 50));
      const total = rows.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      return ok(route, {
        items: rows.slice((page - 1) * perPage, page * perPage).map(presentVatInvoice),
        total,
        page,
        perPage,
        pages,
      });
    }
    if (method === 'POST' && pathname === '/vat-invoices') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const errors: Record<string, string[]> = {};
      const number = typeof body.number === 'string' ? body.number.trim() : '';
      if (number === '' || number.length > 64) errors.number = ['Укажите номер (до 64 символов).'];
      if (body.kind !== 'sale' && body.kind !== 'purchase') errors.kind = ['Недопустимый вид счёта-фактуры.'];
      const netAmount = Number(body.netAmount);
      if (!Number.isInteger(netAmount) || netAmount < 0) errors.netAmount = ['Сумма без НДС должна быть неотрицательной.'];
      const vatRate = Number(body.vatRate);
      if (!Number.isInteger(vatRate) || vatRate < 0 || vatRate > 100) errors.vatRate = ['Ставка НДС от 0 до 100%.'];
      const counterpartyId =
        body.counterpartyId === null || body.counterpartyId === undefined || body.counterpartyId === ''
          ? null
          : Number(body.counterpartyId);
      const contactId =
        body.contactId === null || body.contactId === undefined || body.contactId === ''
          ? null
          : Number(body.contactId);
      if (counterpartyId === null && contactId === null) {
        errors.counterpartyId = ['Укажите контрагента или контакт.'];
      }
      if (Object.keys(errors).length > 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: errors,
        });
      }
      if (mockVatInvoices.some((item) => item.number === number)) {
        return json(route, 409, { status: 'failed', error_message: 'VAT invoice with this number already exists.' });
      }
      const invoiceId =
        body.invoiceId === null || body.invoiceId === undefined || body.invoiceId === ''
          ? null
          : Number(body.invoiceId);
      const contractId =
        body.contractId === null || body.contractId === undefined || body.contractId === ''
          ? null
          : Number(body.contractId);
      const issuedAt =
        typeof body.issuedAt === 'string' && body.issuedAt !== ''
          ? body.issuedAt
          : new Date().toISOString().slice(0, 10);
      const vatAmount = percentOf(netAmount, vatRate);
      const created: MockVatInvoiceRecord = {
        id: nextVatInvoiceId++,
        number,
        kind: body.kind as 'sale' | 'purchase',
        status: 'draft',
        issuedAt,
        counterpartyId,
        counterpartyName: invoiceCounterpartyName(counterpartyId) ?? null,
        contactId,
        contactName: invoiceContactName(contactId) ?? null,
        contractId,
        invoiceId,
        netAmount,
        vatAmount,
        grossAmount: netAmount + vatAmount,
        vatRate,
        createdAt: new Date().toISOString(),
        updatedAt: null,
      };
      usedVatInvoiceIds.add(created.id);
      mockVatInvoices.push(created);
      recordAudit('vat_invoice', created.id, 'create', {});
      return json(route, 201, { status: 'success', data: presentVatInvoice(created) });
    }
    const vatInvoicePdf = pathname.match(/^\/vat-invoices\/(\d+)\/pdf$/);
    if (method === 'GET' && vatInvoicePdf) {
      const invoice = mockVatInvoices.find((item) => item.id === Number(vatInvoicePdf[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Vat invoice not found.' });
      const guard = pdfGuard(route, 'vat-invoice');
      if (guard) return guard;
      return pdfResponse(route, pdfDocumentName('Счет-фактура', invoice.number, invoice.issuedAt));
    }
    const vatInvoiceById = pathname.match(/^\/vat-invoices\/(\d+)$/);
    if (vatInvoiceById) {
      const invoice = mockVatInvoices.find((item) => item.id === Number(vatInvoiceById[1]));
      if (!invoice) return json(route, 404, { status: 'failed', error_message: 'Vat invoice not found.' });
      if (method === 'GET') return ok(route, presentVatInvoice(invoice));
      if (method === 'DELETE') {
        const index = mockVatInvoices.findIndex((item) => item.id === invoice.id);
        if (index >= 0) mockVatInvoices.splice(index, 1);
        return ok(route, { deleted: true });
      }
    }

    // История аудита сущности (вкладка «История»)
    const auditHistoryMatch = pathname.match(/^\/audit\/entities\/([^/]+)\/([^/]+)\/history$/);
    if (method === 'GET' && auditHistoryMatch) {
      if (options.invoiceHistoryError) {
        return json(route, 503, { status: 'failed', error_message: 'История временно недоступна' });
      }
      const entityType = decodeURIComponent(auditHistoryMatch[1]);
      const entityId = decodeURIComponent(auditHistoryMatch[2]);
      const rows = mockAuditEntries
        .filter((entry) => entry.entityType === entityType && entry.entityId === entityId)
        .sort((left, right) => right.createdAt.localeCompare(left.createdAt) || right.id - left.id);
      return ok(route, rows);
    }
    const auditById = pathname.match(/^\/audit\/(\d+)$/);
    if (method === 'GET' && auditById) {
      if (options.auditDetailError) {
        return json(route, 503, { status: 'failed', error_message: 'Полная запись временно недоступна' });
      }
      const entry = mockAuditEntries.find((item) => item.id === Number(auditById[1]));
      if (!entry) return json(route, 404, { status: 'failed', error_message: 'Audit log not found.' });
      return ok(route, entry);
    }
    if (method === 'GET' && pathname === '/audit') {
      let rows = [...mockAuditEntries];
      const entityType = url.searchParams.get('entityType');
      const entityId = url.searchParams.get('entityId');
      if (entityType) rows = rows.filter((entry) => entry.entityType === entityType);
      if (entityId) rows = rows.filter((entry) => entry.entityId === entityId);
      rows.sort((left, right) => right.createdAt.localeCompare(left.createdAt) || right.id - left.id);
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.min(200, Math.max(1, Number(url.searchParams.get('perPage') ?? 50) || 50));
      const total = rows.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      return ok(route, {
        items: rows.slice((page - 1) * perPage, page * perPage),
        total,
        page,
        perPage,
        pages,
      });
    }

    // PDF договора (для карточки счёта и ссылки «Договор»)
    const contractPdf = pathname.match(/^\/contracts\/(\d+)\/pdf$/);
    if (method === 'GET' && contractPdf) {
      const guard = pdfGuard(route, 'contract');
      if (guard) return guard;
      return pdfResponse(route, pdfDocumentName('Договор', contractPdf[1], null));
    }

    // Пользовательские поля: сделки, контакты, контрагенты (in-memory CRUD)
    const customFieldsRoute = pathname.match(
      /^\/(deal|contact|counterparty)-custom-fields(?:\/(reorder|\d+))?$/,
    );
    if (customFieldsRoute) {
      const entityType = customFieldsRoute[1] as 'deal' | 'contact' | 'counterparty';
      const action = customFieldsRoute[2];
      const collection = customFieldCollections[entityType];
      const entityTitle = `${entityType[0].toUpperCase()}${entityType.slice(1)} custom field`;

      if (action === undefined && method === 'GET') {
        const includeArchived = url.searchParams.get('includeArchived') === 'true';
        const items = [...collection]
          .filter((field) => includeArchived || !field.archivedAt)
          .sort((left, right) => (left.sortOrder ?? 0) - (right.sortOrder ?? 0) || left.id - right.id)
          .map((field) => presentCustomField(field, entityType));
        return ok(route, items);
      }
      if (action === undefined && method === 'POST') {
        const body = (request.postDataJSON() ?? {}) as Partial<MockDealCustomField> & {
          options?: Array<{ value: string; label: string }> | { target: string } | null;
        };
        const code = String(body.code ?? '').trim();
        const name = String(body.name ?? '').trim();
        const type = body.type ?? 'text';
        if (name === '') {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { name: ['Name must not be empty.'] },
          });
        }
        if (!/^[a-z][a-z0-9_]*$/.test(code) || code.length > 64) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { code: ['Code must start with a lowercase letter and contain only a-z, 0-9 and underscore.'] },
          });
        }
        if (collection.some((field) => field.code === code)) {
          return json(route, 409, {
            status: 'failed',
            error_message: `${entityTitle} with code "${code}" already exists.`,
          });
        }
        if (collection.some((field) => field.name.toLowerCase() === name.toLowerCase())) {
          return json(route, 409, {
            status: 'failed',
            error_message: `${entityTitle} with name "${name}" already exists.`,
          });
        }
        if ((type === 'select' || type === 'multiselect') && (!Array.isArray(body.options) || body.options.length === 0)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { options: ['Select fields require a non-empty options list.'] },
          });
        }
        const referenceTarget =
          type === 'reference' &&
          body.options !== null &&
          typeof body.options === 'object' &&
          !Array.isArray(body.options)
            ? body.options.target
            : null;
        if (type === 'reference' && !referenceTarget) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { options: ['Reference fields require options.target.'] },
          });
        }
        const created: MockDealCustomField = {
          id: customFieldNextIds[entityType]++,
          entityType,
          code,
          name,
          type,
          description: body.description ?? null,
          options: Array.isArray(body.options) ? body.options : referenceTarget ? { target: referenceTarget } : null,
          referenceTarget,
          defaultValue: body.defaultValue ?? null,
          isRequired: body.isRequired ?? false,
          isActive: body.isActive ?? true,
          showInCard: body.showInCard ?? true,
          showInForm: body.showInForm ?? true,
          sortOrder:
            body.sortOrder ??
            Math.max(0, ...collection.map((field) => field.sortOrder ?? 0)) + 1,
          archivedAt: null,
        };
        collection.push(created);
        return json(route, 201, {
          status: 'success',
          data: presentCustomField(created, entityType),
        });
      }
      if (action === 'reorder' && method === 'POST') {
        const body = (request.postDataJSON() ?? {}) as { fieldIds?: number[]; ids?: number[] };
        const ids = body.fieldIds ?? body.ids ?? [];
        for (const [index, id] of ids.entries()) {
          const field = collection.find((candidate) => candidate.id === Number(id));
          if (field) field.sortOrder = index;
        }
        const ordered = ids
          .map((id) => collection.find((field) => field.id === Number(id)))
          .filter((field): field is MockDealCustomField => field !== undefined)
          .map((field) => presentCustomField(field, entityType));
        return ok(route, ordered);
      }
      if (action !== undefined && /^\d+$/.test(action)) {
        const id = Number(action);
        const index = collection.findIndex((field) => field.id === id);
        if (index === -1) {
          return json(route, 404, {
            status: 'failed',
            error_message: `${entityTitle} not found.`,
          });
        }
        const current = collection[index];
        if (method === 'PATCH') {
          const body = (request.postDataJSON() ?? {}) as Partial<MockDealCustomField> & {
            options?: Array<{ value: string; label: string }> | { target: string } | null;
          };
          if (body.code !== undefined && body.code !== current.code) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: { code: [`${entityTitle} code cannot be changed after creation.`] },
            });
          }
          if (
            body.name !== undefined &&
            collection.some(
              (field) => field.id !== id && field.name.toLowerCase() === body.name?.toLowerCase(),
            )
          ) {
            return json(route, 409, {
              status: 'failed',
              error_message: `${entityTitle} with name "${body.name}" already exists.`,
            });
          }
          if (body.type !== undefined && body.type !== current.type && countCustomFieldUsage(entityType, current.code) > 0) {
            return json(route, 409, {
              status: 'failed',
              error_message: `${entityTitle} ${id} cannot change type: values already exist.`,
            });
          }
          const nextType = body.type ?? current.type;
          const nextReferenceTarget =
            body.referenceTarget ??
            (body.options !== null &&
            body.options !== undefined &&
            typeof body.options === 'object' &&
            !Array.isArray(body.options)
              ? body.options.target
              : current.referenceTarget);
          collection[index] = {
            ...current,
            ...body,
            type: nextType,
            referenceTarget: nextType === 'reference' ? nextReferenceTarget ?? null : null,
            options:
              nextType === 'reference'
                ? nextReferenceTarget
                  ? { target: nextReferenceTarget }
                  : null
                : Array.isArray(body.options)
                  ? body.options
                  : nextType === 'select' || nextType === 'multiselect'
                    ? current.options
                    : null,
          };
          return ok(route, presentCustomField(collection[index], entityType));
        }
        if (method === 'DELETE') {
          const usageCount = countCustomFieldUsage(entityType, current.code);
          if (usageCount > 0) {
            current.isActive = false;
            current.archivedAt = '2026-12-02T10:00:00+00:00';
            return ok(route, { archived: true, usageCount });
          }
          collection.splice(index, 1);
          return ok(route, { archived: false, usageCount: 0 });
        }
      }
    }

    // CRM: сделки, воронки, справочники
    if (method === 'GET' && pathname === '/deal-pipelines') {
      return ok(route, [
        {
          id: 1,
          name: 'Продажи',
          isDefault: true,
          sortOrder: 0,
          autoWonStageId: 3,
          autoLostStageId: 4,
          dealsCount: 1,
          stages: [
            { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open', dealsCount: 1 },
            { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open', dealsCount: 0 },
            { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won', dealsCount: 0 },
            { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost', dealsCount: 0 },
          ],
        },
      ]);
    }
    if (method === 'GET' && pathname === '/deal-types') {
      return ok(route, [{ id: 1, name: 'Новый клиент', color: '#4f8cff', sortOrder: 0, isActive: true, usageCount: 1 }]);
    }
    if (method === 'GET' && pathname === '/deal-tags') {
      return ok(route, [{ id: 1, name: 'VIP', color: '#8f5cff', sortOrder: 0, isActive: true, usageCount: 1 }]);
    }
    if (method === 'GET' && pathname === '/currency/codes') {
      return ok(route, [
        { code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isDefault: true },
        { code: 'USD', name: 'Доллар США', symbol: '$', minorUnits: 2, isDefault: false },
        { code: 'JPY', name: 'Японская иена', symbol: '¥', minorUnits: 0, isDefault: false },
        { code: 'KWD', name: 'Кувейтский динар', symbol: 'KD', minorUnits: 3, isDefault: false },
      ]);
    }
    if (method === 'GET' && pathname === '/currencies') {
      return ok(route, [
        { code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isActive: true, sortOrder: 0, usageCount: 1 },
        { code: 'JPY', name: 'Японская иена', symbol: '¥', minorUnits: 0, isActive: true, sortOrder: 1, usageCount: 0 },
      ]);
    }
    if (method === 'GET' && pathname === '/deals/kanban') {
      const deal = {
        id: 1,
        title: 'Внедрение CRM',
        amount: 150000,
        currency: 'RUB',
        pipelineId: 1,
        stageId: 1,
        status: 'open',
        dueDate: '2026-12-01',
        tags: [{ id: 1, name: 'VIP', color: '#8f5cff' }],
        counterparty: { id: 1, name: 'ООО Ромашка', phone: null, email: null },
        responsible: { id: 1, name: 'Борисов Борис' },
      };
      return ok(route, {
        pipeline: {
          id: 1,
          name: 'Продажи',
          isDefault: true,
          sortOrder: 0,
          autoWonStageId: 3,
          autoLostStageId: 4,
          dealsCount: 1,
          stages: [
            { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open', dealsCount: 1 },
            { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open', dealsCount: 0 },
            { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won', dealsCount: 0 },
            { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost', dealsCount: 0 },
          ],
        },
        stages: [
          { stage: { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' }, totals: [{ stageId: 1, currency: 'RUB', amount: 150000, count: 1 }], convertedTotal: 150000, conversionComplete: true, missingRates: [], total: 1, deals: [deal] },
          { stage: { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: '#ffcc00', group: 'open' }, totals: [], convertedTotal: 0, conversionComplete: true, missingRates: [], total: 0, deals: [] },
          { stage: { id: 3, pipelineId: 1, name: 'Успех', sortOrder: 2, color: '#2ecc71', group: 'won' }, totals: [], convertedTotal: 0, conversionComplete: true, missingRates: [], total: 0, deals: [] },
          { stage: { id: 4, pipelineId: 1, name: 'Провал', sortOrder: 3, color: '#e74c3c', group: 'lost' }, totals: [], convertedTotal: 0, conversionComplete: true, missingRates: [], total: 0, deals: [] },
        ],
        totals: [{ stageId: 1, currency: 'RUB', amount: 150000, count: 1 }],
        convertedTotal: 150000,
        conversionComplete: true,
        missingRates: [],
      });
    }
    if (method === 'GET' && pathname === '/deals') {
      const stageId = url.searchParams.get('stageId');
      if (stageId !== null && stageId !== '1') {
        return ok(route, { items: [], total: 0, page: 1, perPage: 50, pages: 0 });
      }
      return ok(route, LIST([
        {
          id: 1,
          title: 'Внедрение CRM',
          amount: 150000,
          currency: 'RUB',
          pipelineId: 1,
          stageId: 1,
          status: 'open',
          dueDate: '2026-12-01',
          stage: { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: '#4f8cff', group: 'open' },
          counterparty: { id: 1, name: 'ООО Ромашка', phone: null, email: null },
          responsible: { id: 1, name: 'Борисов Борис' },
          tags: [],
        },
      ]));
    }
    if (method === 'GET' && pathname === '/deals/automation/preview') {
      return ok(route, { items: [], total: 0 });
    }
    const dealHistoryMatch = pathname.match(/^\/deals\/(\d+)\/history$/);
    if (method === 'GET' && dealHistoryMatch) {
      const dealId = Number(dealHistoryMatch[1]);
      if (!mockDeals.has(dealId)) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      if (options.dealHistoryError) {
        return json(route, 503, { status: 'failed', error_message: 'История сделки временно недоступна' });
      }
      return ok(route, dealHistoryStore.get(dealId) ?? []);
    }
    const dealFeedMatch = pathname.match(/^\/deals\/(\d+)\/feed$/);
    if (method === 'GET' && dealFeedMatch) {
      const dealId = Number(dealFeedMatch[1]);
      if (!mockDeals.has(dealId)) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      if (options.dealFeedError) {
        return json(route, 503, { status: 'failed', error_message: 'Лента сделки временно недоступна' });
      }
      return ok(route, buildDealFeed(dealId));
    }
    const dealPaymentsMatch = pathname.match(/^\/deals\/(\d+)\/payments$/);
    if (method === 'GET' && dealPaymentsMatch) {
      const dealId = Number(dealPaymentsMatch[1]);
      if (!mockDeals.has(dealId)) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      if (options.dealPaymentsError) {
        return json(route, 503, { status: 'failed', error_message: 'Платежи сделки временно недоступны' });
      }
      return ok(route, buildDealPayments(dealId));
    }
    const dealCommentsRoute = pathname.match(/^\/deals\/(\d+)\/comments$/);
    if (method === 'POST' && dealCommentsRoute) {
      const dealId = Number(dealCommentsRoute[1]);
      if (!mockDeals.has(dealId)) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const content = typeof body.content === 'string' ? body.content : '';
      if (content.trim() === '' || content.length > 10000) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { content: ['Комментарий должен быть от 1 до 10000 символов.'] },
        });
      }
      const created = {
        id: nextDealCommentId++,
        dealId,
        content,
        authorId: ROLE_USER_ID[role],
        createdAt: new Date().toISOString(),
      };
      mockDealComments.push(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const dealDocumentsRoute = pathname.match(/^\/deals\/(\d+)\/documents$/);
    if (method === 'POST' && dealDocumentsRoute) {
      const dealId = Number(dealDocumentsRoute[1]);
      const deal = mockDeals.get(dealId);
      if (!deal) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const documentType = typeof body.documentType === 'string' ? body.documentType : '';
      const templateId = Number(body.templateId);
      const errors: Record<string, string[]> = {};
      if (!documentKindLabels[documentType]) {
        errors.documentType = ['Недопустимый вид документа.'];
      }
      if (!Number.isInteger(templateId) || templateId < 1) {
        errors.templateId = ['Выберите шаблон документа.'];
      }
      if (Object.keys(errors).length > 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: errors,
        });
      }
      if (options.documentTemplateMissing) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Шаблон документа должен быть в формате DOCX.',
        });
      }
      const template = mockDocumentTemplates.find((item) => Number(item.id) === templateId);
      if (!template) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Шаблон документа не найден.',
        });
      }
      if (!String(template.mimeType ?? '').includes('wordprocessingml')) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Шаблон документа должен быть в формате DOCX.',
        });
      }
      const created = normalizeDocumentRecord(
        {
          id: nextDocumentId++,
          kind: documentType as MockDocumentSeed['kind'],
          status: 'draft',
          issuedAt: new Date().toISOString().slice(0, 10),
          counterpartyId:
            deal.counterpartyId === null || deal.counterpartyId === undefined
              ? null
              : Number(deal.counterpartyId),
          counterpartyName: invoiceCounterpartyName(deal.counterpartyId),
          contractId:
            deal.contractId === null || deal.contractId === undefined
              ? null
              : Number(deal.contractId),
          projectId:
            deal.projectId === null || deal.projectId === undefined
              ? null
              : Number(deal.projectId),
          legalEntityId:
            deal.legalEntityId === null || deal.legalEntityId === undefined
              ? null
              : Number(deal.legalEntityId),
          amount: Number(deal.amount ?? 0),
          currency: String(deal.currency ?? 'RUB'),
          title: `Документ по сделке: ${String(deal.title ?? '')}`.slice(0, 255),
          sourceEntityType: 'deal',
          sourceEntityId: dealId,
          extra: {
            template_id: templateId,
            template_name: String(template.name ?? ''),
          },
          createdAt: new Date().toISOString(),
        },
        nextDocumentId - 1,
      );
      mockDocuments.push(created);
      pushDealHistory(dealId, 'update', {
        event: 'deal.document_attached',
        documentId: created.id,
        documentTitle: created.title,
        documentKind: created.kind,
        documentSource: 'generate',
      });
      recordAudit('document', Number(created.id), 'create', {});
      return json(route, 201, { status: 'success', data: created });
    }
    const dealDocxRoute = pathname.match(/^\/deals\/(\d+)\/documents\/(\d+)\/docx$/);
    if (method === 'GET' && dealDocxRoute) {
      const dealId = Number(dealDocxRoute[1]);
      const documentId = Number(dealDocxRoute[2]);
      const deal = mockDeals.get(dealId);
      if (!deal) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      const document = mockDocuments.find(
        (item) =>
          Number(item.id) === documentId &&
          item.sourceEntityType === 'deal' &&
          Number(item.sourceEntityId ?? 0) === dealId,
      );
      if (!document) {
        return json(route, 422, {
          status: 'failed',
          error_message: `Document ${documentId} does not belong to deal ${dealId}.`,
        });
      }
      const body = Buffer.from('PK\x03\x04 fake docx for e2e', 'utf8');
      const fileName = `${String(document.number ?? `deal-${dealId}-document-${documentId}`)}.docx`;
      return route.fulfill({
        status: 200,
        headers: {
          'Content-Type':
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
          'Content-Length': String(body.length),
          'Content-Disposition': `attachment; filename="${fileName}"; filename*=UTF-8''${encodeURIComponent(fileName)}`,
        },
        body,
      });
    }
    const dealItemsRoute = pathname.match(/^\/deals\/(\d+)\/items$/);
    if (dealItemsRoute) {
      const dealId = Number(dealItemsRoute[1]);
      if (!mockDeals.has(dealId)) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      if (method === 'GET') {
        if (options.dealItemsError) {
          return json(route, 503, { status: 'failed', error_message: 'Позиции сделки временно недоступны' });
        }
        return ok(route, getDealItems(dealId).map(presentDealItem));
      }
      if (method === 'POST') {
        if (options.dealItemsSaveError) {
          return json(route, 503, { status: 'failed', error_message: 'Не удалось сохранить позиции' });
        }
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const validated = validateDealItemPayload(body, false);
        if (Object.keys(validated.errors).length > 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: validated.errors,
          });
        }
        const existing = getDealItems(dealId);
        const maxSort = existing.reduce((max, item) => Math.max(max, item.sortOrder), 0);
        const now = new Date().toISOString();
        const record: MockDealItemRecord = {
          id: allocateDealItemId(),
          dealId,
          productId: (validated.data.productId as number | null) ?? null,
          name: String(validated.data.name),
          unit: String(validated.data.unit ?? 'шт'),
          quantity: String(validated.data.quantity),
          price: Number(validated.data.price),
          discountPercent: Number(validated.data.discountPercent ?? 0),
          vatRate: validated.data.vatRate === null ? null : Number(validated.data.vatRate),
          sortOrder:
            validated.data.sortOrder !== undefined
              ? Number(validated.data.sortOrder)
              : maxSort + 10,
          source: 'manual',
          externalId: null,
          createdAt: now,
          updatedAt: now,
        };
        mockDealItems.push(record);
        recalculateDealFromItems(dealId);
        return json(route, 201, { status: 'success', data: presentDealItem(record) });
      }
      if (method === 'PUT') {
        if (options.dealItemsSaveError) {
          return json(route, 503, { status: 'failed', error_message: 'Не удалось сохранить позиции' });
        }
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const rawItems = body.items;
        if (!Array.isArray(rawItems)) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Field "items" must be an array.',
          });
        }
        const now = new Date().toISOString();
        const prepared: MockDealItemRecord[] = [];
        for (const [index, rawItem] of rawItems.entries()) {
          if (rawItem === null || typeof rawItem !== 'object' || Array.isArray(rawItem)) {
            return json(route, 422, { status: 'failed', error_message: 'Each item must be an object.' });
          }
          const validated = validateDealItemPayload(rawItem as Record<string, unknown>, false);
          if (Object.keys(validated.errors).length > 0) {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: validated.errors,
            });
          }
          prepared.push({
            id: 0,
            dealId,
            productId: (validated.data.productId as number | null) ?? null,
            name: String(validated.data.name),
            unit: String(validated.data.unit ?? 'шт'),
            quantity: String(validated.data.quantity),
            price: Number(validated.data.price),
            discountPercent: Number(validated.data.discountPercent ?? 0),
            vatRate: validated.data.vatRate === null ? null : Number(validated.data.vatRate),
            sortOrder:
              validated.data.sortOrder !== undefined
                ? Number(validated.data.sortOrder)
                : index * 10,
            source: 'manual',
            externalId: null,
            createdAt: now,
            updatedAt: now,
          });
        }
        for (let index = mockDealItems.length - 1; index >= 0; index -= 1) {
          if (mockDealItems[index].dealId === dealId) mockDealItems.splice(index, 1);
        }
        for (const item of prepared) {
          item.id = allocateDealItemId();
          mockDealItems.push(item);
        }
        recalculateDealFromItems(dealId);
        return ok(route, getDealItems(dealId).map(presentDealItem));
      }
    }
    const dealItemById = pathname.match(/^\/deals\/(\d+)\/items\/(\d+)$/);
    if (dealItemById) {
      const dealId = Number(dealItemById[1]);
      const itemId = Number(dealItemById[2]);
      if (!mockDeals.has(dealId)) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      const item = mockDealItems.find(
        (candidate) => candidate.dealId === dealId && candidate.id === itemId,
      );
      if (!item) {
        return json(route, 404, { status: 'failed', error_message: 'Deal item not found.' });
      }
      if (method === 'PATCH') {
        if (options.dealItemsSaveError) {
          return json(route, 503, { status: 'failed', error_message: 'Не удалось сохранить позиции' });
        }
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (Object.keys(body).length === 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Request body must contain at least one field.',
          });
        }
        const validated = validateDealItemPayload(body, true);
        if (Object.keys(validated.errors).length > 0) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: validated.errors,
          });
        }
        if (validated.data.name !== undefined) item.name = String(validated.data.name);
        if (validated.data.quantity !== undefined) item.quantity = String(validated.data.quantity);
        if (validated.data.price !== undefined) item.price = Number(validated.data.price);
        if (validated.data.unit !== undefined) item.unit = String(validated.data.unit);
        if (validated.data.productId !== undefined) {
          item.productId = validated.data.productId as number | null;
        }
        if (validated.data.vatRate !== undefined) {
          item.vatRate = validated.data.vatRate === null ? null : Number(validated.data.vatRate);
        }
        if (validated.data.discountPercent !== undefined) {
          item.discountPercent = Number(validated.data.discountPercent);
        }
        if (validated.data.sortOrder !== undefined) {
          item.sortOrder = Number(validated.data.sortOrder);
        }
        item.updatedAt = new Date().toISOString();
        recalculateDealFromItems(dealId);
        return ok(route, presentDealItem(item));
      }
      if (method === 'DELETE') {
        if (options.dealItemsSaveError) {
          return json(route, 503, { status: 'failed', error_message: 'Не удалось сохранить позиции' });
        }
        const index = mockDealItems.findIndex(
          (candidate) => candidate.dealId === dealId && candidate.id === itemId,
        );
        if (index >= 0) mockDealItems.splice(index, 1);
        recalculateDealFromItems(dealId);
        return ok(route, null);
      }
    }
    const dealById = pathname.match(/^\/deals\/(\d+)$/);
    if (dealById && method === 'GET') {
      if (options.dealDetailDelayMs && options.dealDetailDelayMs > 0) {
        await new Promise((resolve) => setTimeout(resolve, options.dealDetailDelayMs));
      }
      if (options.dealDetailError) {
        return json(route, 503, { status: 'failed', error_message: 'Сделка временно недоступна' });
      }
      const deal = mockDeals.get(Number(dealById[1]));
      return deal
        ? ok(route, deal)
        : json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
    }
    if (dealById && method === 'PATCH') {
      const id = Number(dealById[1]);
      const current = mockDeals.get(id);
      if (!current) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const nextCustomFields = {
        ...((current.customFields as Record<string, unknown> | undefined) ?? {}),
        ...((body.customFields as Record<string, unknown> | undefined) ?? {}),
      };
      for (const [code, value] of Object.entries(nextCustomFields)) {
        if (value === null) delete nextCustomFields[code];
      }
      const next: Record<string, unknown> = {
        ...current,
        ...body,
        id,
        customFields: nextCustomFields,
        updatedAt: '2026-12-02T10:00:00+00:00',
      };
      if (body.stageId !== undefined && body.stageId !== null) {
        const targetStageId = Number(body.stageId);
        const stages = Array.isArray((current.pipeline as Record<string, unknown> | null)?.stages)
          ? ((current.pipeline as Record<string, unknown>).stages as Array<Record<string, unknown>>)
          : [];
        const targetStage = stages.find((stage) => Number(stage.id) === targetStageId);
        if (!targetStage) {
          return json(route, 422, {
            status: 'failed',
            error_message: `Stage ${targetStageId} does not belong to pipeline ${String(current.pipelineId)}.`,
          });
        }
        const oldStage = (current.stage as Record<string, unknown> | null) ?? null;
        next.stageId = targetStageId;
        next.stage = targetStage;
        const group = String(targetStage.group ?? 'open');
        next.status = group === 'won' ? 'won' : group === 'lost' ? 'lost' : 'open';
        if (group === 'won' || group === 'lost') {
          next.closedAt = current.closedAt ?? new Date().toISOString();
        } else {
          next.closedAt = null;
        }
        pushDealHistory(
          id,
          'update',
          {
            event: 'deal.stage_changed',
            reason: 'manual',
            stageId: { old: current.stageId, new: targetStageId },
            status: { old: current.status, new: next.status },
          },
          {
            stageId: {
              old: oldStage?.name ?? String(current.stageId ?? ''),
              new: targetStage.name,
            },
          },
        );
      }
      if (Object.prototype.hasOwnProperty.call(body, 'responsibleId')) {
        const raw = body.responsibleId;
        if (raw === null || raw === '') {
          next.responsible = null;
          next.responsibleId = null;
        } else {
          const userId = Number(raw);
          const user = DEMO_USERS.find((candidate) => Number(candidate.userId) === userId);
          next.responsible = {
            id: userId,
            name: user
              ? [user.lastName, user.firstName].filter(Boolean).join(' ').trim() || user.email
              : `Пользователь #${userId}`,
          };
        }
      }
      if (Object.prototype.hasOwnProperty.call(body, 'counterpartyId')) {
        const raw = body.counterpartyId;
        if (raw === null || raw === '') {
          next.counterparty = null;
          next.counterpartyId = null;
        } else {
          const counterpartyId = Number(raw);
          const counterparty = mockCounterparties.find(
            (candidate) => Number(candidate.id) === counterpartyId,
          );
          next.counterparty = {
            id: counterpartyId,
            name: String(counterparty?.name ?? `Контрагент #${counterpartyId}`),
            phone: counterparty?.phone ?? null,
            email: counterparty?.email ?? null,
          };
        }
      }
      if (Array.isArray(body.tags)) {
        next.tags = body.tags.map((tag) => {
          const tagId = typeof tag === 'number' ? tag : Number((tag as Record<string, unknown>)?.id ?? 0);
          return tagId === 1
            ? { id: 1, name: 'VIP', color: '#8f5cff' }
            : typeof tag === 'object' && tag !== null
              ? tag
              : { id: tagId, name: `Тег #${tagId}`, color: null };
        });
      }
      if (body.title !== undefined && body.title !== current.title) {
        pushDealHistory(id, 'update', { title: { old: current.title, new: body.title } }, {});
      }
      mockDeals.set(id, next);
      return ok(route, next);
    }
    if (dealById && method === 'DELETE') {
      const id = Number(dealById[1]);
      if (!mockDeals.has(id)) {
        return json(route, 404, { status: 'failed', error_message: 'Deal not found.' });
      }
      mockDeals.delete(id);
      return ok(route, { deleted: true });
    }
    if (method === 'POST' && pathname === '/deals') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const id = dealNextId++;
      const created = {
        ...defaultDealDetail,
        ...body,
        id,
        customFields: { ...((body.customFields as Record<string, unknown> | undefined) ?? {}) },
        createdAt: '2026-12-02T10:00:00+00:00',
      };
      mockDeals.set(id, created);
      dealHistoryStore.set(id, [
        {
          id: dealHistoryNextId++,
          entityType: 'deal',
          entityId: String(id),
          action: 'create',
          userId: String(ROLE_USER_ID[role]),
          userName: dealHistoryUserName,
          userRoles: [role],
          changes: {},
          labels: {},
          createdAt: new Date().toISOString().replace('T', ' ').slice(0, 19),
        },
      ]);
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'GET' && pathname === '/accounting/accounts') {
      return ok(route, [{ id: 1, code: '62.01', name: 'Расчёты с покупателями', accountType: 'asset', parentId: null, isActive: true }]);
    }
    if (method === 'GET' && pathname === '/accounting/entries') {
      return ok(route, LIST([]));
    }
    if (method === 'GET' && pathname === '/accounting/rules') {
      return ok(route, []);
    }
    if (method === 'GET' && pathname === '/accounting/periods') {
      return ok(route, []);
    }

    // Отсутствия (in-memory CRUD + календарь)
    if (method === 'GET' && pathname === '/absence-types') {
      if (options.absenceTypesError) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Сервис типов отсутствий временно недоступен.',
        });
      }
      const onlyActive = url.searchParams.get('active') === 'true';
      const items = mockAbsenceTypes
        .filter((type) => !onlyActive || type.isActive)
        .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id)
        .map((type) => ({
          ...type,
          usageCount:
            type.usageCount ?? mockAbsences.filter((absence) => absence.typeId === type.id).length,
        }));
      return ok(route, items);
    }
    if (method === 'GET' && pathname === '/absences/employees') {
      return ok(route, DEFAULT_ABSENCE_EMPLOYEES);
    }
    if (method === 'GET' && pathname === '/absences/calendar') {
      const from = url.searchParams.get('from') ?? '2026-12-01';
      const to = url.searchParams.get('to') ?? '2026-12-31';
      const days: Array<Record<string, unknown>> = [];
      for (const absence of mockAbsences) {
        const type = mockAbsenceTypes.find((item) => item.id === absence.typeId);
        const start = new Date(`${absence.startDate}T00:00:00Z`);
        const end = new Date(`${absence.endDate}T00:00:00Z`);
        const rangeStart = new Date(`${from}T00:00:00Z`);
        const rangeEnd = new Date(`${to}T00:00:00Z`);
        const first = Math.max(start.getTime(), rangeStart.getTime());
        const last = Math.min(end.getTime(), rangeEnd.getTime());
        for (let cursor = first; cursor <= last; cursor += 86_400_000) {
          const date = new Date(cursor).toISOString().slice(0, 10);
          days.push({
            date,
            employeeId: absence.employeeId,
            absenceId: absence.id,
            typeId: absence.typeId,
            color: type?.color ?? '#9E9E9E',
            isStart: date === absence.startDate,
            isEnd: date === absence.endDate,
          });
        }
      }
      return ok(route, { from, to, employees: DEFAULT_ABSENCE_EMPLOYEES, days });
    }
    if (method === 'GET' && pathname === '/absences') {
      const from = url.searchParams.get('from');
      const to = url.searchParams.get('to');
      const employeeId = Number(url.searchParams.get('employeeId') ?? 0);
      const typeId = Number(url.searchParams.get('typeId') ?? 0);
      const items = mockAbsences
        .filter((absence) => {
          if (from && absence.endDate < from) return false;
          if (to && absence.startDate > to) return false;
          if (employeeId > 0 && absence.employeeId !== employeeId) return false;
          if (typeId > 0 && absence.typeId !== typeId) return false;
          return true;
        })
        .sort((left, right) => left.startDate.localeCompare(right.startDate) || left.id - right.id)
        .map(presentMockAbsence);
      return ok(route, items);
    }
    if (method === 'POST' && pathname === '/absences') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const employeeId = Number(body.employeeId ?? 0);
      const typeId = Number(body.typeId ?? 0);
      const startDate = String(body.startDate ?? '');
      const endDate = String(body.endDate ?? '');
      if (employeeId <= 0 || typeId <= 0 || startDate === '' || endDate === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Заполните сотрудника, тип отсутствия и даты.',
        });
      }
      if (startDate > endDate) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Дата начала не может быть позже даты окончания.',
        });
      }
      const comment = body.comment === undefined || body.comment === null ? null : String(body.comment).trim() || null;
      const created: MockAbsence = {
        id: absenceNextId++,
        employeeId,
        typeId,
        startDate,
        endDate,
        comment,
        createdByUserId: ROLE_USER_ID[role],
        createdByName: null,
        createdAt: new Date().toISOString(),
        updatedAt: null,
      };
      mockAbsences.push(created);
      return json(route, 201, { status: 'success', data: presentMockAbsence(created) });
    }
    const absenceById = pathname.match(/^\/absences\/(\d+)$/);
    if (absenceById) {
      const id = Number(absenceById[1]);
      const index = mockAbsences.findIndex((absence) => absence.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Отсутствие не найдено.' });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const current = mockAbsences[index];
        const next: MockAbsence = {
          ...current,
          employeeId: body.employeeId === undefined ? current.employeeId : Number(body.employeeId),
          typeId: body.typeId === undefined ? current.typeId : Number(body.typeId),
          startDate: body.startDate === undefined ? current.startDate : String(body.startDate),
          endDate: body.endDate === undefined ? current.endDate : String(body.endDate),
          comment:
            body.comment === undefined
              ? current.comment ?? null
              : body.comment === null
                ? null
                : String(body.comment).trim() || null,
          updatedAt: new Date().toISOString(),
        };
        if (next.startDate > next.endDate) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Дата начала не может быть позже даты окончания.',
          });
        }
        mockAbsences[index] = next;
        return ok(route, presentMockAbsence(next));
      }
      if (method === 'DELETE') {
        mockAbsences.splice(index, 1);
        return ok(route, null);
      }
    }

    // Рабочие пространства задач (in-memory CRUD)
    if (method === 'GET' && pathname === '/task-workspaces') {
      const items = [...mockTaskWorkspaces]
        .sort((left, right) => (left.sortOrder ?? 0) - (right.sortOrder ?? 0) || left.id - right.id)
        .map((workspace) => ({
          ...workspace,
          description: workspace.description ?? null,
          color: workspace.color ?? null,
          sortOrder: workspace.sortOrder ?? 0,
          isDefault: workspace.isDefault === true,
          doneStageId: workspace.doneStageId ?? null,
          cancelledStageId: workspace.cancelledStageId ?? null,
          tasksCount: mockTasks.filter((task) => task.workspaceId === workspace.id).length,
          createdAt: '2026-12-01T10:00:00+00:00',
          updatedAt: null,
        }));
      return ok(route, items);
    }
    if (method === 'POST' && pathname === '/task-workspaces') {
      const body = (request.postDataJSON() ?? {}) as Partial<MockTaskWorkspace>;
      const name = String(body.name ?? '').trim();
      if (name === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'name: Value cannot be blank.',
          error_data: { name: ['Value cannot be blank.'] },
        });
      }
      if (mockTaskWorkspaces.some((workspace) => workspace.name.toLowerCase() === name.toLowerCase())) {
        return json(route, 409, {
          status: 'failed',
          error_message: `Task workspace with name "${name}" already exists.`,
        });
      }
      const created: MockTaskWorkspace = {
        id: taskWorkspaceNextId++,
        name,
        description: body.description ?? null,
        color: body.color ?? null,
        sortOrder:
          body.sortOrder ??
          Math.max(0, ...mockTaskWorkspaces.map((workspace) => workspace.sortOrder ?? 0)) + 1,
        isDefault: false,
        doneStageId: null,
        cancelledStageId: null,
      };
      mockTaskWorkspaces.push(created);
      ensureWorkspaceStages(created);
      return json(route, 201, {
        status: 'success',
        data: { ...created, tasksCount: 0, createdAt: '2026-12-01T10:00:00+00:00', updatedAt: null },
      });
    }
    const taskWorkspaceById = pathname.match(/^\/task-workspaces\/(\d+)$/);
    if (taskWorkspaceById) {
      const id = Number(taskWorkspaceById[1]);
      const index = mockTaskWorkspaces.findIndex((workspace) => workspace.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Task workspace not found.' });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Partial<MockTaskWorkspace>;
        const current = mockTaskWorkspaces[index];
        const nextName = body.name === undefined ? current.name : String(body.name).trim();
        if (nextName === '') {
          return json(route, 422, {
            status: 'failed',
            error_message: 'name: Value cannot be blank.',
            error_data: { name: ['Value cannot be blank.'] },
          });
        }
        if (
          mockTaskWorkspaces.some(
            (workspace) =>
              workspace.id !== id && workspace.name.toLowerCase() === nextName.toLowerCase(),
          )
        ) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Task workspace with name "${nextName}" already exists.`,
          });
        }
        mockTaskWorkspaces[index] = {
          ...current,
          ...body,
          id: current.id,
          name: nextName,
          isDefault: current.isDefault,
        };
        return ok(route, {
          ...mockTaskWorkspaces[index],
          doneStageId: mockTaskWorkspaces[index].doneStageId ?? null,
          cancelledStageId: mockTaskWorkspaces[index].cancelledStageId ?? null,
          tasksCount: mockTasks.filter((task) => task.workspaceId === id).length,
        });
      }
      if (method === 'DELETE') {
        const current = mockTaskWorkspaces[index];
        if (current.isDefault) {
          return json(route, 409, {
            status: 'failed',
            error_message: 'Default task workspace cannot be deleted.',
            error_data: { usageCount: 0 },
          });
        }
        const usageCount = mockTasks.filter((task) => task.workspaceId === id).length;
        if (usageCount > 0) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Task workspace ${current.id} is used by ${usageCount} tasks.`,
            error_data: { usageCount },
          });
        }
        mockTaskWorkspaces.splice(index, 1);
        for (let i = mockTaskStages.length - 1; i >= 0; i--) {
          if (mockTaskStages[i].workspaceId === id) mockTaskStages.splice(i, 1);
        }
        return ok(route, null);
      }
    }


    // Стадии задач (in-memory CRUD по пространствам)
    if (method === 'GET' && pathname === '/task-stages') {
      const workspaceId = Number(url.searchParams.get('workspaceId') ?? '0');
      if (!Number.isInteger(workspaceId) || workspaceId < 1) {
        return json(route, 422, { status: 'failed', error_message: 'workspaceId is required.' });
      }
      const items = mockTaskStages
        .filter((stage) => stage.workspaceId === workspaceId)
        .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id)
        .map((stage) => ({
          ...stage,
          tasksCount: mockTasks.filter((task) => task.stageId === stage.id).length,
          createdAt: '2026-12-01T10:00:00+00:00',
          updatedAt: null,
        }));
      return ok(route, items);
    }
    if (method === 'POST' && pathname === '/task-stages/reorder') {
      const body = (request.postDataJSON() ?? {}) as {
        workspaceId?: number;
        stageIds?: number[];
      };
      const workspaceId = Number(body.workspaceId ?? 0);
      const ids = Array.isArray(body.stageIds) ? body.stageIds.map(Number) : [];
      const workspaceStages = mockTaskStages
        .filter((stage) => stage.workspaceId === workspaceId)
        .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
      const existingIds = workspaceStages.map((stage) => stage.id);
      const sortedExisting = [...existingIds].sort((a, b) => a - b);
      const sortedRequested = [...ids].sort((a, b) => a - b);
      if (
        existingIds.length === 0 ||
        sortedExisting.length !== sortedRequested.length ||
        sortedExisting.some((id, index) => id !== sortedRequested[index])
      ) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Reorder must contain every stage of the workspace exactly once.',
        });
      }
      ids.forEach((stageId, index) => {
        const stage = mockTaskStages.find((candidate) => candidate.id === stageId);
        if (stage) stage.sortOrder = (index + 1) * 10;
      });
      return ok(route, workspaceStages.map((stage) => ({ ...stage, tasksCount: 0 })));
    }
    if (method === 'POST' && pathname === '/task-stages') {
      const body = (request.postDataJSON() ?? {}) as Partial<MockTaskStage>;
      const workspaceId = Number(body.workspaceId ?? 0);
      const workspace = mockTaskWorkspaces.find((candidate) => candidate.id === workspaceId);
      if (!workspace) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'workspaceId: Workspace not found.',
        });
      }
      const name = String(body.name ?? '').trim();
      if (name === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'name: Value cannot be blank.',
          error_data: { name: ['Value cannot be blank.'] },
        });
      }
      if (
        mockTaskStages.some(
          (stage) => stage.workspaceId === workspaceId && stage.name.toLowerCase() === name.toLowerCase(),
        )
      ) {
        return json(route, 409, {
          status: 'failed',
          error_message: `Task stage with name "${name}" already exists in workspace ${workspaceId}.`,
        });
      }
      const created: MockTaskStage = {
        id: taskStageNextId++,
        workspaceId,
        name,
        color: body.color ?? '#2563EB',
        sortOrder:
          body.sortOrder ??
          Math.max(0, ...mockTaskStages.filter((stage) => stage.workspaceId === workspaceId).map((stage) => stage.sortOrder)) + 10,
      };
      mockTaskStages.push(created);
      return json(route, 201, {
        status: 'success',
        data: { ...created, tasksCount: 0, createdAt: '2026-12-01T10:00:00+00:00', updatedAt: null },
      });
    }
    const taskStageById = pathname.match(/^\/task-stages\/(\d+)$/);
    if (taskStageById) {
      const id = Number(taskStageById[1]);
      const index = mockTaskStages.findIndex((stage) => stage.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: `Task stage ${id} not found.` });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Partial<MockTaskStage>;
        const current = mockTaskStages[index];
        const nextName = body.name === undefined ? current.name : String(body.name).trim();
        if (nextName === '') {
          return json(route, 422, {
            status: 'failed',
            error_message: 'name: Value cannot be blank.',
            error_data: { name: ['Value cannot be blank.'] },
          });
        }
        if (
          mockTaskStages.some(
            (stage) =>
              stage.id !== id &&
              stage.workspaceId === current.workspaceId &&
              stage.name.toLowerCase() === nextName.toLowerCase(),
          )
        ) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Task stage with name "${nextName}" already exists in workspace ${current.workspaceId}.`,
          });
        }
        mockTaskStages[index] = {
          ...current,
          ...body,
          id: current.id,
          workspaceId: current.workspaceId,
          name: nextName,
        };
        return ok(route, {
          ...mockTaskStages[index],
          tasksCount: mockTasks.filter((task) => task.stageId === id).length,
        });
      }
      if (method === 'DELETE') {
        const current = mockTaskStages[index];
        const workspaceStages = mockTaskStages.filter(
          (stage) => stage.workspaceId === current.workspaceId,
        );
        if (workspaceStages.length <= 1) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Cannot delete the last task stage of workspace ${current.workspaceId}.`,
          });
        }
        const usageCount = mockTasks.filter((task) => task.stageId === id).length;
        if (usageCount > 0) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Task stage ${id} is used by ${usageCount} tasks.`,
            error_data: { usageCount },
          });
        }
        const workspace = mockTaskWorkspaces.find(
          (candidate) => candidate.id === current.workspaceId,
        );
        if (workspace?.doneStageId === id) workspace.doneStageId = null;
        if (workspace?.cancelledStageId === id) workspace.cancelledStageId = null;
        mockTaskStages.splice(index, 1);
        return ok(route, null);
      }
    }

    // Типы задач (in-memory CRUD)
    if (method === 'GET' && pathname === '/task-types') {
      const onlyActive = url.searchParams.get('active') === 'true';
      const items = mockTaskTypes
        .filter((type) => !onlyActive || type.isActive)
        .sort((left, right) => left.sortOrder - right.sortOrder || left.id - right.id);
      return ok(route, items);
    }
    if (method === 'POST' && pathname === '/task-types') {
      const body = (request.postDataJSON() ?? {}) as Partial<MockTaskType>;
      const name = String(body.name ?? '').trim();
      if (name === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'name: Value cannot be blank.',
          error_data: { name: ['Value cannot be blank.'] },
        });
      }
      if (mockTaskTypes.some((type) => type.name.toLowerCase() === name.toLowerCase())) {
        return json(route, 409, {
          status: 'failed',
          error_message: `Task type with name "${name}" already exists.`,
        });
      }
      const created: MockTaskType = {
        id: taskTypeNextId++,
        name,
        color: body.color ?? null,
        sortOrder:
          body.sortOrder ?? Math.max(0, ...mockTaskTypes.map((type) => type.sortOrder)) + 1,
        isActive: body.isActive ?? true,
        usageCount: 0,
      };
      mockTaskTypes.push(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const taskTypeById = pathname.match(/^\/task-types\/(\d+)$/);
    if (taskTypeById) {
      const id = Number(taskTypeById[1]);
      const index = mockTaskTypes.findIndex((type) => type.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: 'Task type not found.' });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Partial<MockTaskType>;
        const current = mockTaskTypes[index];
        const nextName = body.name === undefined ? current.name : String(body.name).trim();
        if (nextName === '') {
          return json(route, 422, {
            status: 'failed',
            error_message: 'name: Value cannot be blank.',
            error_data: { name: ['Value cannot be blank.'] },
          });
        }
        if (
          mockTaskTypes.some(
            (type) => type.id !== id && type.name.toLowerCase() === nextName.toLowerCase(),
          )
        ) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Task type with name "${nextName}" already exists.`,
          });
        }
        mockTaskTypes[index] = {
          ...current,
          ...body,
          id: current.id,
          name: nextName,
          usageCount: current.usageCount,
        };
        return ok(route, mockTaskTypes[index]);
      }
      if (method === 'DELETE') {
        const current = mockTaskTypes[index];
        if (current.usageCount > 0) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Task type ${current.id} is used by ${current.usageCount} tasks.`,
            error_data: { usageCount: current.usageCount },
          });
        }
        mockTaskTypes.splice(index, 1);
        return ok(route, null);
      }
    }

    // Задачи / канбан
    if (method === 'GET' && pathname === '/tasks/board') {
      const filtered = filterMockTasks(url.searchParams);
      const workspaceIdParam = url.searchParams.get('workspaceId');
      const columns: Record<string, Array<Record<string, unknown>>> = {};
      const workspaceStages = workspaceIdParam
        ? mockTaskStages.filter((stage) => stage.workspaceId === Number(workspaceIdParam))
        : mockTaskStages;
      for (const stage of workspaceStages) {
        columns[String(stage.id)] = [];
      }
      for (const task of filtered) {
        const stageId = task.stageId === null || task.stageId === undefined ? 'none' : String(task.stageId);
        (columns[stageId] ??= []).push(task);
      }
      for (const column of Object.values(columns)) {
        column.sort(
          (left, right) =>
            Number(left.boardPosition ?? 0) - Number(right.boardPosition ?? 0) ||
            Number(left.id ?? 0) - Number(right.id ?? 0),
        );
      }
      return ok(route, { columns, total: filtered.length });
    }
    if (method === 'GET' && pathname === '/tasks') {
      const filtered = filterMockTasks(url.searchParams);
      const page = Number(url.searchParams.get('page') ?? '0');
      if (page > 0) {
        return ok(route, {
          items: filtered,
          total: filtered.length,
          page,
          perPage: Number(url.searchParams.get('perPage') ?? '20'),
          pages: filtered.length === 0 ? 0 : 1,
        });
      }
      return ok(route, filtered);
    }
    if (method === 'GET' && pathname === '/tasks/user-options') {
      return ok(
        route,
        DEMO_USERS.map((user) => ({
          id: Number(user.userId),
          name:
            [user.lastName, user.firstName].filter(Boolean).join(' ').trim() || user.email,
        })),
      );
    }
    const taskByIdMatch = pathname.match(/^\/tasks\/(\d+)$/);
    if (method === 'GET' && taskByIdMatch) {
      const task = mockTasks.find((candidate) => Number(candidate.id) === Number(taskByIdMatch[1]));
      return task
        ? ok(route, task)
        : json(route, 404, { status: 'failed', error_message: `Task ${taskByIdMatch[1]} not found.` });
    }
    if (method === 'POST' && pathname === '/tasks') {
      const body = (request.postDataJSON() ?? {}) as {
        title?: string;
        description?: string | null;
        priority?: string;
        due_date?: string | null;
        assignee_id?: number | null;
        assigneeIds?: number[];
        assignee_ids?: number[];
        managerId?: number | null;
        manager_id?: number | null;
        observerIds?: number[];
        observer_ids?: number[];
        project_id?: number | null;
        typeId?: number | null;
        workspaceId?: number | null;
        stageId?: number | null;
        entity_type?: string | null;
        entity_id?: number | null;
      };
      const title = String(body.title ?? '').trim();
      if (title === '') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'title: Value cannot be blank.',
          error_data: { title: ['Value cannot be blank.'] },
        });
      }
      const typeId = body.typeId ?? null;
      if (typeId !== null) {
        const type = mockTaskTypes.find((candidate) => candidate.id === typeId);
        if (!type || !type.isActive) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'typeId: Value must reference an active task type.',
            error_data: { typeId: ['Value must reference an active task type.'] },
          });
        }
      }
      const requestedAssignees = body.assigneeIds ?? body.assignee_ids;
      const createAssigneeIds =
        Array.isArray(requestedAssignees)
          ? Array.from(
              new Set(
                requestedAssignees
                  .map((value) => Number(value))
                  .filter((value) => Number.isInteger(value) && value > 0),
              ),
            )
          : body.assignee_id !== undefined && body.assignee_id !== null
            ? [Number(body.assignee_id)]
            : [];
      const rawManager = body.managerId ?? body.manager_id ?? null;
      const managerId = rawManager === null ? null : Number(rawManager);
      const requestedObservers = body.observerIds ?? body.observer_ids;
      const createObserverIds = Array.isArray(requestedObservers)
        ? Array.from(
            new Set(
              requestedObservers
                .map((value) => Number(value))
                .filter((value) => Number.isInteger(value) && value > 0),
            ),
          )
        : [];
      const created = presentMockTask({
        id: taskNextId++,
        title,
        description: body.description ?? null,
        priority: body.priority ?? 'normal',
        dueDate: body.due_date ?? null,
        assigneeId: createAssigneeIds[0] ?? null,
        assignees: createAssigneeIds.map((id) => ({ id, name: mockUserName(id) })),
        managerId: managerId !== null && Number.isInteger(managerId) && managerId > 0 ? managerId : null,
        observers: createObserverIds.map((id) => ({ id, name: mockUserName(id) })),
        projectId: body.project_id ?? null,
        entityType: body.entity_type ?? null,
        entityId: body.entity_id ?? null,
        typeId,
        workspaceId: body.workspaceId ?? defaultTaskWorkspace?.id ?? null,
        stageId: body.stageId ?? null,
      });
      mockTasks.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const taskActionMatch = pathname.match(/^\/tasks\/(\d+)\/(move|complete|reopen)$/);
    if (taskActionMatch && method === 'POST') {
      const id = Number(taskActionMatch[1]);
      const action = taskActionMatch[2];
      const index = mockTasks.findIndex((task) => Number(task.id) === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: `Task ${id} not found.` });
      }
      const current = mockTasks[index];
      const workspace = mockTaskWorkspaces.find(
        (candidate) => candidate.id === Number(current.workspaceId ?? defaultTaskWorkspace?.id ?? 0),
      );
      if (!workspace) {
        return json(route, 422, { status: 'failed', error_message: 'Task workspace not found.' });
      }
      const stages = ensureWorkspaceStages(workspace).sort(
        (left, right) => left.sortOrder - right.sortOrder || left.id - right.id,
      );
      const body = (request.postDataJSON() ?? {}) as { stageId?: number; status?: string };
      let targetStageId: number | null = current.stageId == null ? null : Number(current.stageId);
      if (action === 'move') {
        if (body.stageId !== undefined) {
          targetStageId = Number(body.stageId);
        } else if (body.status === 'done') {
          targetStageId = workspace.doneStageId ?? null;
        } else if (body.status === 'cancelled') {
          targetStageId = workspace.cancelledStageId ?? null;
        } else if (body.status === 'todo') {
          targetStageId = stages[0]?.id ?? null;
        } else {
          const legacyName: Record<string, string> = {
            in_progress: 'В работе',
            review: 'На проверке',
          };
          targetStageId =
            stages.find((stage) => stage.name === (legacyName[body.status ?? ''] ?? ''))?.id ??
            stages[0]?.id ??
            null;
        }
      } else if (action === 'complete') {
        if (workspace.doneStageId == null) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Done stage is not configured for task workspace ${workspace.id}.`,
          });
        }
        targetStageId = workspace.doneStageId;
      } else {
        targetStageId = stages[0]?.id ?? null;
      }
      if (targetStageId === null || !stages.some((stage) => stage.id === targetStageId)) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'stageId: Invalid task stage.',
          error_data: { stageId: ['Invalid task stage.'] },
        });
      }
      let status = String(current.status ?? 'todo');
      if (targetStageId === workspace.doneStageId) status = 'done';
      else if (targetStageId === workspace.cancelledStageId) status = 'cancelled';
      else if (targetStageId === stages[0]?.id) status = 'todo';
      else status = 'in_progress';
      const next = presentMockTask({
        id,
        title: String(current.title),
        description: (current.description as string | null) ?? null,
        status,
        priority: String(current.priority ?? 'normal'),
        dueDate: (current.dueDate as string | null) ?? null,
        assigneeId: (current.assigneeId as number | null) ?? null,
        assignees: Array.isArray(current.assignees)
          ? (current.assignees as Array<{ id: number; name?: string | null }>)
          : undefined,
        managerId: (current.managerId as number | null) ?? null,
        managerName: (current.managerName as string | null) ?? null,
        observers: Array.isArray(current.observers)
          ? (current.observers as Array<{ id: number; name?: string | null }>)
          : undefined,
        authorId: (current.authorId as number | null) ?? null,
        projectId: (current.projectId as number | null) ?? null,
        entityType: (current.entityType as string | null) ?? null,
        entityId: (current.entityId as number | null) ?? null,
        typeId: (current.taskTypeId as number | null) ?? null,
        workspaceId: workspace.id,
        stageId: targetStageId,
        completedAt:
          action === 'complete' || status === 'done'
            ? (current.completedAt as string | null) ?? new Date().toISOString()
            : action === 'reopen'
              ? null
              : (current.completedAt as string | null) ?? null,
      });
      if (action === 'reopen' && !['done', 'cancelled'].includes(String(current.status ?? ''))) {
        return json(route, 409, { status: 'failed', error_message: `Task ${id} is not completed.` });
      }
      mockTasks[index] = next;
      return ok(route, next);
    }
    const taskPatchMatch = pathname.match(/^\/tasks\/(\d+)$/);
    if (taskPatchMatch && method === 'PATCH') {
      const id = Number(taskPatchMatch[1]);
      const index = mockTasks.findIndex((task) => Number(task.id) === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: `Task ${id} not found.` });
      }
      const current = mockTasks[index];
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const workspaceId = body.workspaceId !== undefined ? Number(body.workspaceId) : Number(current.workspaceId ?? defaultTaskWorkspace?.id ?? 0);
      const workspace = mockTaskWorkspaces.find((candidate) => candidate.id === workspaceId);
      let stageId = body.stageId !== undefined ? Number(body.stageId) : (current.stageId as number | null | undefined);
      if (body.workspaceId !== undefined && body.stageId === undefined) {
        stageId = workspace ? ensureWorkspaceStages(workspace).sort((a, b) => a.sortOrder - b.sortOrder || a.id - b.id)[0]?.id ?? null : null;
      } else if (stageId !== undefined && stageId !== null && !mockTaskStages.some((stage) => stage.id === stageId && stage.workspaceId === workspaceId)) {
        return json(route, 422, { status: 'failed', error_message: 'stageId: Invalid task stage.', error_data: { stageId: ['Invalid task stage.'] } });
      }
      const requestedPatchAssignees = body.assigneeIds ?? body.assignee_ids;
      const currentAssignees = Array.isArray(current.assignees)
        ? (current.assignees as Array<{ id: number; name?: string | null }>)
        : current.assigneeId !== null && current.assigneeId !== undefined
          ? [{ id: Number(current.assigneeId), name: current.assigneeName as string | null }]
          : [];
      const patchAssigneeIds = Array.isArray(requestedPatchAssignees)
        ? Array.from(
            new Set(
              requestedPatchAssignees
                .map((value) => Number(value))
                .filter((value) => Number.isInteger(value) && value > 0),
            ),
          )
        : body.assignee_id !== undefined
          ? body.assignee_id === null || body.assignee_id === ''
            ? []
            : [Number(body.assignee_id)]
          : currentAssignees.map((assignee) => Number(assignee.id));
      const hasManager = body.managerId !== undefined || body.manager_id !== undefined;
      const rawManager = body.managerId !== undefined ? body.managerId : body.manager_id;
      const managerId = hasManager
        ? rawManager === null || rawManager === ''
          ? null
          : Number(rawManager)
        : ((current.managerId as number | null | undefined) ?? null);
      const hasObservers = body.observerIds !== undefined || body.observer_ids !== undefined;
      const rawObservers = body.observerIds !== undefined ? body.observerIds : body.observer_ids;
      const currentObservers = Array.isArray(current.observers)
        ? (current.observers as Array<{ id: number; name?: string | null }>)
        : [];
      const patchObserverIds = hasObservers
        ? Array.isArray(rawObservers)
          ? Array.from(
              new Set(
                rawObservers
                  .map((value) => Number(value))
                  .filter((value) => Number.isInteger(value) && value > 0),
              ),
            )
          : []
        : currentObservers.map((observer) => Number(observer.id));
      const next = presentMockTask({
        id,
        title: body.title !== undefined ? String(body.title) : String(current.title),
        description: body.description !== undefined ? (body.description as string | null) : ((current.description as string | null) ?? null),
        status: String(current.status ?? 'todo'),
        priority: body.priority !== undefined ? String(body.priority) : String(current.priority ?? 'normal'),
        dueDate: body.due_date !== undefined ? (body.due_date as string | null) : ((current.dueDate as string | null) ?? null),
        assigneeId: patchAssigneeIds[0] ?? null,
        assignees: patchAssigneeIds.map((assigneeId) => ({
          id: assigneeId,
          name:
            currentAssignees.find((assignee) => Number(assignee.id) === assigneeId)?.name ??
            mockUserName(assigneeId),
        })),
        managerId,
        managerName: managerId === null ? null : mockUserName(managerId),
        observers: patchObserverIds.map((observerId) => ({
          id: observerId,
          name:
            currentObservers.find((observer) => Number(observer.id) === observerId)?.name ??
            mockUserName(observerId),
        })),
        authorId: (current.authorId as number | null) ?? null,
        projectId: body.project_id !== undefined ? (body.project_id as number | null) : ((current.projectId as number | null) ?? null),
        typeId: body.typeId !== undefined ? (body.typeId as number | null) : ((current.taskTypeId as number | null) ?? null),
        entityType: (current.entityType as string | null) ?? null,
        entityId: (current.entityId as number | null) ?? null,
        workspaceId,
        stageId: stageId ?? null,
      });
      mockTasks[index] = next;
      return ok(route, next);
    }
    if (method === 'GET' && pathname === '/tasks/controls/overdue') {
      return ok(route, { items: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/tasks/controls/stale') {
      return ok(route, { items: [], total: 0 });
    }
    if (method === 'GET' && pathname === '/tasks/controls/due-soon') {
      return ok(route, { items: [], total: 0 });
    }

    // Налоговый календарь и профили
    if (method === 'GET' && pathname === '/tax/profiles') {
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const regime = url.searchParams.get('regime');
      const status = url.searchParams.get('status');
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.max(1, Number(url.searchParams.get('perPage') ?? 20) || 20);
      const sort = url.searchParams.get('sort') ?? 'name';
      const order = url.searchParams.get('order') === 'desc' ? -1 : 1;
      let filtered = mockTaxProfiles.filter((profile) => {
        if (search !== '' && !String(profile.name ?? '').toLowerCase().includes(search)) return false;
        if (regime && profile.regime !== regime) return false;
        if (status === 'active') return profile.isActive === true && !profile.archivedAt;
        if (status === 'inactive') return profile.isActive !== true && !profile.archivedAt;
        if (status === 'archived') return Boolean(profile.archivedAt);
        return true;
      });
      filtered = [...filtered].sort((left, right) => {
        if (sort === 'regime') return String(left.regime ?? '').localeCompare(String(right.regime ?? ''), 'ru') * order;
        if (sort === 'createdAt') return String(left.createdAt ?? '').localeCompare(String(right.createdAt ?? '')) * order;
        return String(left.name ?? '').localeCompare(String(right.name ?? ''), 'ru') * order;
      });
      const total = filtered.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      return ok(route, {
        items: filtered.slice((page - 1) * perPage, page * perPage),
        total,
        page,
        perPage,
        pages,
      });
    }
    if (method === 'POST' && pathname === '/tax/profiles') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      if (!body.name || !body.regime || body.rate === undefined || body.rate === null) {
        return json(route, 422, { status: 'failed', error_message: 'Validation failed.' });
      }
      const created = {
        id: nextTaxProfileId++,
        name: body.name,
        regime: body.regime,
        rate: Number(body.rate),
        region: body.region ?? null,
        legalEntityId: body.legalEntityId ?? null,
        isActive: body.isActive !== false,
        periodStart: body.periodStart ?? null,
        periodEnd: body.periodEnd ?? null,
        archivedAt: null,
        note: body.note ?? null,
        createdAt: '2026-01-01T00:00:00+00:00',
      };
      if (created.isActive) {
        for (const profile of mockTaxProfiles) {
          if (profile.isActive === true && !profile.archivedAt && (profile.legalEntityId ?? null) === (created.legalEntityId ?? null)) {
            profile.isActive = false;
          }
        }
      }
      mockTaxProfiles.push(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const taxProfileArchive = pathname.match(/^\/tax\/profiles\/(\d+)\/archive$/);
    if (method === 'POST' && taxProfileArchive) {
      const profile = mockTaxProfiles.find((item) => Number(item.id) === Number(taxProfileArchive[1]));
      if (!profile) return json(route, 404, { status: 'failed', error_message: 'Tax profile not found.' });
      profile.archivedAt = '2026-12-28T10:00:00+00:00';
      profile.isActive = false;
      return ok(route, profile);
    }
    const taxProfileRestore = pathname.match(/^\/tax\/profiles\/(\d+)\/restore$/);
    if (method === 'POST' && taxProfileRestore) {
      const profile = mockTaxProfiles.find((item) => Number(item.id) === Number(taxProfileRestore[1]));
      if (!profile) return json(route, 404, { status: 'failed', error_message: 'Tax profile not found.' });
      profile.archivedAt = null;
      profile.isActive = false;
      return ok(route, profile);
    }
    const taxProfileGenerate = pathname.match(/^\/tax\/profiles\/(\d+)\/generate-rules$/);
    if (method === 'POST' && taxProfileGenerate) {
      const profile = mockTaxProfiles.find((item) => Number(item.id) === Number(taxProfileGenerate[1]));
      if (!profile) return json(route, 404, { status: 'failed', error_message: 'Tax profile not found.' });
      if (profile.archivedAt) return json(route, 409, { status: 'failed', error_message: 'Archived tax profile cannot generate rules.' });
      const regime = String(profile.regime ?? 'usn_income');
      const definitions = [
        { kind: 'usn_advance', periodicity: 'quarterly', dueMonthOffset: 1, dueDay: 28, note: 'УСН: авансовые платежи' },
        { kind: 'usn_year', periodicity: 'yearly', dueMonthOffset: 3, dueDay: 28, note: 'УСН: годовой налог' },
        { kind: 'ndfl', periodicity: 'monthly', dueMonthOffset: 1, dueDay: 28, note: 'НДФЛ' },
        { kind: 'insurance', periodicity: 'monthly', dueMonthOffset: 1, dueDay: 28, note: 'Страховые взносы' },
      ];
      let created = 0;
      let activated = 0;
      let skipped = 0;
      for (const def of definitions) {
        const existing = mockTaxRules.find(
          (rule) => rule.regime === regime && rule.kind === def.kind && rule.periodicity === def.periodicity,
        );
        if (existing) {
          if (existing.isActive === false) {
            existing.isActive = true;
            activated += 1;
          } else {
            skipped += 1;
          }
          if (!existing.profileId) existing.profileId = profile.id;
        } else {
          mockTaxRules.push({ id: nextTaxRuleId++, regime, ...def, isActive: true, profileId: profile.id });
          created += 1;
        }
      }
      return ok(route, { profileId: profile.id, regime, created, activated, skipped });
    }
    const taxProfileById = pathname.match(/^\/tax\/profiles\/(\d+)$/);
    if (taxProfileById) {
      const index = mockTaxProfiles.findIndex((item) => Number(item.id) === Number(taxProfileById[1]));
      if (index === -1) return json(route, 404, { status: 'failed', error_message: 'Tax profile not found.' });
      if (method === 'GET') return ok(route, mockTaxProfiles[index]);
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        mockTaxProfiles[index] = { ...mockTaxProfiles[index], ...body, id: mockTaxProfiles[index].id };
        return ok(route, mockTaxProfiles[index]);
      }
      if (method === 'DELETE') {
        const id = Number(taxProfileById[1]);
        const used =
          mockTaxRules.some((rule) => Number(rule.profileId) === id) ||
          mockTaxObligations.some((item) => Number(item.taxProfileId) === id);
        if (used) {
          return json(route, 409, { status: 'failed', error_message: 'Tax profile is used and cannot be deleted.' });
        }
        mockTaxProfiles.splice(index, 1);
        return ok(route, { deleted: true });
      }
    }
    if (method === 'POST' && pathname === '/tax/calendar/generate') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const year = Number(body.year ?? new Date().getFullYear());
      const activeProfiles = mockTaxProfiles.filter((profile) => profile.isActive === true && !profile.archivedAt);
      if (activeProfiles.length === 0) {
        return json(route, 201, { status: 'success', data: { year, created: 0, skipped: 0, reason: 'no_active_profiles' } });
      }
      const activeRules = mockTaxRules.filter((rule) => rule.isActive !== false);
      if (activeRules.length === 0) {
        return json(route, 201, { status: 'success', data: { year, created: 0, skipped: 0, reason: 'no_active_rules' } });
      }
      let created = 0;
      let skipped = 0;
      for (const profile of activeProfiles) {
        const rules = activeRules.filter((rule) => rule.regime === profile.regime);
        for (const rule of rules) {
          const periodStart = `${year}-01-01`;
          const periodEnd = `${year}-12-31`;
          const dueDate = `${year}-12-28`;
          const exists = mockTaxObligations.some(
            (item) =>
              Number(item.taxProfileId) === Number(profile.id) &&
              item.kind === rule.kind &&
              item.periodStart === periodStart &&
              item.periodEnd === periodEnd,
          );
          if (exists) {
            skipped += 1;
            continue;
          }
          const rate = Number(profile.rate ?? 0);
          mockTaxObligations.push({
            id: nextTaxObligationId++,
            taxProfileId: profile.id,
            kind: rule.kind,
            periodStart,
            periodEnd,
            dueDate,
            amount: rate === 0 ? 0 : 100000,
            status: 'planned',
            paidAt: null,
            transactionId: null,
            note: rule.note ?? null,
          });
          created += 1;
        }
      }
      return json(route, 201, { status: 'success', data: { year, created, skipped, reason: null } });
    }
    if (method === 'GET' && pathname === '/tax/calendar') {
      const year = Number(url.searchParams.get('year') ?? new Date().getFullYear());
      const obligations = mockTaxObligations.filter((item) => String(item.dueDate ?? '').startsWith(String(year)));
      return ok(route, {
        year,
        dueDates: [...new Set(obligations.map((item) => String(item.dueDate ?? '')))],
        obligations,
        total: obligations.length,
        upcoming: [],
      });
    }
    if (method === 'GET' && pathname === '/tax/calendar/rules') {
      return ok(route, mockTaxRules);
    }
    if (method === 'GET' && pathname === '/tax/obligations') {
      return ok(route, LIST(mockTaxObligations));
    }

    // CRM Automation: meta, action-types, templates
    if (method === 'GET' && pathname === '/crm/automation/meta') {
      return ok(route, buildAutomationMeta());
    }
    if (method === 'GET' && pathname === '/crm/automation/action-types') {
      return ok(route, AUTOMATION_ACTIONS);
    }
    if (method === 'GET' && pathname === '/crm/automation/templates') {
      return ok(route, AUTOMATION_TEMPLATES);
    }

    // CRM Automation: черновик конструктора
    if (pathname === '/crm/automation/draft') {
      if (method === 'GET') {
        return ok(
          route,
          automationDraft ?? { id: null, payload: {}, legalEntityId: null, updatedAt: null },
        );
      }
      if (method === 'PUT') {
        const body = (request.postDataJSON() ?? {}) as {
          payload?: Record<string, unknown>;
          legalEntityId?: number | null;
        };
        if (!body.payload || typeof body.payload !== 'object') {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Field "payload" must be a JSON object.',
          });
        }
        automationDraft = {
          id: 1,
          payload: body.payload,
          legalEntityId: body.legalEntityId ?? null,
          updatedAt: '2026-11-30T12:00:00+00:00',
        };
        return ok(route, automationDraft);
      }
      if (method === 'DELETE') {
        automationDraft = null;
        return ok(route, { deleted: true });
      }
    }

    // CRM Automation: журнал
    if (method === 'GET' && pathname === '/crm/automation/logs') {
      const ruleId = Number(url.searchParams.get('ruleId') ?? 0);
      const entity = url.searchParams.get('entity');
      const entityId = Number(url.searchParams.get('entityId') ?? 0);
      const status = url.searchParams.get('status');
      const filtered = mockAutomationLogs
        .filter((log) => (ruleId > 0 ? log.ruleId === ruleId : true))
        .filter((log) => (entity ? log.entity === entity : true))
        .filter((log) => (entityId > 0 ? log.entityId === entityId : true))
        .filter((log) => (status ? log.status === status : true))
        .sort((a, b) => b.id - a.id);
      const page = Number(url.searchParams.get('page') ?? '1') || 1;
      const perPage = Number(url.searchParams.get('perPage') ?? '50') || 50;
      const start = (page - 1) * perPage;
      return ok(route, {
        items: filtered.slice(start, start + perPage),
        total: filtered.length,
        page,
        perPage,
        pages: Math.max(1, Math.ceil(filtered.length / perPage)),
      });
    }
    const automationLogById = pathname.match(/^\/crm\/automation\/logs\/(\d+)$/);
    if (method === 'GET' && automationLogById) {
      const log = mockAutomationLogs.find((item) => item.id === Number(automationLogById[1]));
      if (!log) return json(route, 404, { status: 'failed', error_message: 'Automation log not found.' });
      const webhookActions = log.actionsResult.filter((action) => action['type'] === 'http_request');
      return ok(route, {
        ...log,
        webhookDeliveries: webhookActions.map((action, index) => ({
          id: log.id * 100 + index,
          logId: log.id,
          url: String((action['params'] as Record<string, unknown> | undefined)?.['url'] ?? 'https://example.com/hook'),
          method: 'POST',
          requestHeaders: { 'Content-Type': 'application/json', Authorization: '***' },
          requestBody: '{"event":"deal.created"}',
          responseStatus: 200,
          responseBody: '{"ok":true}',
          attempt: 1,
          status: 'success',
          error: null,
          createdAt: log.createdAt ?? '2026-11-30T12:00:00+00:00',
        })),
      });
    }

    // CRM Automation: reorder (литеральный путь раньше /rules/{id})
    if (method === 'POST' && pathname === '/crm/automation/rules/reorder') {
      const body = (request.postDataJSON() ?? []) as Array<{ id: number; priority: number }>;
      for (const item of body) {
        const rule = mockAutomationRules.find((candidate) => candidate.id === Number(item.id));
        if (rule) {
          rule.priority = Number(item.priority);
          rule.version = (rule.version ?? 1) + 1;
        }
      }
      return ok(route, { reordered: body.length });
    }

    // CRM Automation: список и создание правил
    if (pathname === '/crm/automation/rules' && method === 'GET') {
      if (options.automationRulesError) {
        return json(route, 503, {
          status: 'failed',
          error_message: 'Automation service temporarily unavailable.',
        });
      }
      const entity = url.searchParams.get('entity');
      const event = url.searchParams.get('event');
      const active = url.searchParams.get('isActive');
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = mockAutomationRules
        .filter((rule) => (entity ? rule.entity === entity : true))
        .filter((rule) => (event ? rule.event === event : true))
        .filter((rule) => {
          if (active === null || active === '') return true;
          return String(rule.isActive ?? true) === (active === '1' || active === 'true' ? 'true' : 'false');
        })
        .filter((rule) => {
          if (search === '') return true;
          return rule.name.toLowerCase().includes(search)
            || (rule.description ?? '').toLowerCase().includes(search);
        })
        .sort((a, b) => (a.priority ?? 100) - (b.priority ?? 100) || a.id - b.id);
      const page = Number(url.searchParams.get('page') ?? '1') || 1;
      const perPage = Number(url.searchParams.get('perPage') ?? '50') || 50;
      const start = (page - 1) * perPage;
      return ok(route, {
        items: filtered.slice(start, start + perPage).map(presentAutomationRule),
        total: filtered.length,
        page,
        perPage,
        pages: Math.max(1, Math.ceil(filtered.length / perPage)),
      });
    }
    if (pathname === '/crm/automation/rules' && method === 'POST') {
      const body = (request.postDataJSON() ?? {}) as Partial<MockAutomationRule>;
      if (!body.name || !body.entity || !body.event) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: {
            name: ['Name is required.'],
            entity: ['Entity is required.'],
            event: ['Event is required.'],
          },
        });
      }
      if (body.name === 'Серверная ошибка') {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { 'conditions.0.field': ['Field "amount" is not allowed for entity "deal".'] },
        });
      }
      if (mockAutomationRules.some((rule) => rule.name.toLowerCase() === String(body.name).toLowerCase())) {
        return json(route, 409, {
          status: 'failed',
          error_message: `Automation rule with name "${body.name}" already exists.`,
        });
      }
      const created: MockAutomationRule = {
        id: automationNextRuleId++,
        name: String(body.name),
        description: body.description ?? null,
        entity: String(body.entity),
        event: String(body.event),
        conditions: (body.conditions ?? []) as AutomationConditions,
        actions: (body.actions ?? []) as AutomationAction[],
        isActive: body.isActive ?? true,
        priority: body.priority ?? 100,
        stopOnMatch: body.stopOnMatch ?? false,
        runOnce: body.runOnce ?? false,
        legalEntityId: body.legalEntityId ?? null,
        createdByUserId: ROLE_USER_ID[role],
        version: 1,
        createdAt: '2026-11-30T12:00:00+00:00',
      };
      mockAutomationRules.push(created);
      return json(route, 201, { status: 'success', data: presentAutomationRule(created) });
    }

    // CRM Automation: действия над правилом
    const automationRuleAction = pathname.match(
      /^\/crm\/automation\/rules\/(\d+)\/(activate|deactivate|duplicate|test|run)$/,
    );
    if (method === 'POST' && automationRuleAction) {
      const id = Number(automationRuleAction[1]);
      const action = automationRuleAction[2];
      const rule = mockAutomationRules.find((item) => item.id === id);
      if (!rule) return json(route, 404, { status: 'failed', error_message: 'Automation rule not found.' });

      if (action === 'activate' || action === 'deactivate') {
        rule.isActive = action === 'activate';
        rule.version = (rule.version ?? 1) + 1;
        return ok(route, presentAutomationRule(rule));
      }
      if (action === 'duplicate') {
        const copy: MockAutomationRule = {
          ...rule,
          id: automationNextRuleId++,
          name: `${rule.name} (копия)`,
          isActive: false,
          version: 1,
          createdAt: '2026-11-30T12:00:00+00:00',
        };
        mockAutomationRules.push(copy);
        return json(route, 201, { status: 'success', data: presentAutomationRule(copy) });
      }
      if (action === 'test') {
        const body = (request.postDataJSON() ?? {}) as { entityId?: number };
        if (!body.entityId || Number(body.entityId) < 1) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Field "entityId" is required and must be positive.',
            error_data: { entityId: ['Field "entityId" is required and must be positive.'] },
          });
        }
        if (options.automationDryRunError) {
          return json(route, 500, {
            status: 'failed',
            error_message: 'Dry-run failed.',
          });
        }
        if (options.automationDryRunResult) {
          return ok(route, options.automationDryRunResult);
        }
        return ok(route, {
          matched: true,
          skippedReason: null,
          matchedPaths: (Array.isArray(rule.conditions) ? rule.conditions : []).map((_, index) => `conditions.${index}`),
          conditionsValid: true,
          conditionsErrors: [],
          plannedActions: flattenAutomationActions(rule.actions),
        });
      }
      if (action === 'run') {
        const body = (request.postDataJSON() ?? {}) as { entityId?: number };
        if (!body.entityId || Number(body.entityId) < 1) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Field "entityId" is required and must be positive.',
            error_data: { entityId: ['Field "entityId" is required and must be positive.'] },
          });
        }
        const jobId = 9000 + automationNextLogId;
        mockAutomationLogs.push({
          id: automationNextLogId++,
          ruleId: rule.id,
          entity: rule.entity,
          entityId: Number(body.entityId),
          event: rule.event,
          status: 'success',
          matchedConditions: true,
          actionsResult: rule.actions.map(automationActionResult),
          causationChain: [rule.id],
          triggeredByType: 'user',
          triggeredByUserId: ROLE_USER_ID[role],
          jobId,
          createdAt: '2026-11-30T12:05:00+00:00',
        });
        return json(route, 202, {
          status: 'success',
          data: { jobId, status: 'queued', idempotencyKey: `e2e-${jobId}` },
        });
      }
    }

    const automationRuleById = pathname.match(/^\/crm\/automation\/rules\/(\d+)$/);
    if (automationRuleById) {
      const id = Number(automationRuleById[1]);
      const index = mockAutomationRules.findIndex((item) => item.id === id);
      if (index === -1) return json(route, 404, { status: 'failed', error_message: 'Automation rule not found.' });
      if (method === 'GET') return ok(route, presentAutomationRule(mockAutomationRules[index]));
      if (method === 'DELETE') {
        mockAutomationRules.splice(index, 1);
        return ok(route, { deleted: true });
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Partial<MockAutomationRule>;
        const current = mockAutomationRules[index];
        if (body.version !== undefined && Number(body.version) !== (current.version ?? 1)) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Rule version conflict: expected ${body.version}, actual ${current.version ?? 1}.`,
          });
        }
        if (body.name && mockAutomationRules.some((item) => item.id !== id && item.name.toLowerCase() === String(body.name).toLowerCase())) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Automation rule with name "${body.name}" already exists.`,
          });
        }
        mockAutomationRules[index] = {
          ...current,
          ...body,
          id: current.id,
          version: (current.version ?? 1) + 1,
          updatedAt: '2026-11-30T12:10:00+00:00',
        };
        return ok(route, presentAutomationRule(mockAutomationRules[index]));
      }
    }


    // === Payroll: сотрудники, календарь, профили, политики, удержания, НДФЛ, ФОТ ===
    if (method === 'GET' && pathname === '/employees') {
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const status = url.searchParams.get('status');
      const filtered = mockPayrollEmployees.filter((employee) => {
        if (status && employee.status !== status) return false;
        if (search && !`${employee.fullName} ${employee.position}`.toLowerCase().includes(search)) return false;
        return true;
      });
      return ok(route, LIST(filtered));
    }

    const employeeContractsMatch = pathname.match(/^\/employees\/(\d+)\/contracts$/);
    if (employeeContractsMatch) {
      const employeeId = Number(employeeContractsMatch[1]);
      if (method === 'GET') {
        return ok(route, mockEmploymentContracts[employeeId] ?? []);
      }
      if (method === 'POST') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const created = {
          ...makeMockContract(
            mockContractNextId++,
            employeeId,
            Number(body['salaryKopecks'] ?? 0),
            (body['status'] as 'draft' | 'active' | 'terminated') ?? 'draft',
          ),
          number: String(body['number'] ?? `ТД-${mockContractNextId}`),
          type: String(body['type'] ?? 'main'),
          typeLabel: body['type'] === 'part_time' ? 'Совместительство' : body['type'] === 'contractor' ? 'Договор ГПХ' : 'Основной',
          startDate: String(body['startDate'] ?? '2026-01-01'),
          position: String(body['position'] ?? 'Специалист'),
        };
        mockEmploymentContracts[employeeId] = [...(mockEmploymentContracts[employeeId] ?? []), created];
        return json(route, 201, { status: 'success', data: created });
      }
    }

    const employeeByIdMatch = pathname.match(/^\/employees\/(\d+)$/);
    if (employeeByIdMatch && (method === 'GET' || method === 'PATCH')) {
      const employeeId = Number(employeeByIdMatch[1]);
      const employee = mockPayrollEmployees.find((item) => item.id === employeeId);
      if (!employee) {
        return json(route, 404, { status: 'failed', error_message: 'Employee not found.' });
      }
      if (method === 'GET') {
        return ok(route, employee);
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      if (typeof body['salary'] === 'number') {
        employee.salary = body['salary'];
        for (const contract of mockEmploymentContracts[employeeId] ?? []) {
          if (contract['type'] === 'main' && contract['status'] === 'active') {
            contract['salaryKopecks'] = body['salary'];
          }
        }
      }
      return ok(route, employee);
    }

    // === Штатное расписание: подразделения, должности, единицы, покрытие ===
    if (method === 'GET' && pathname === '/departments') {
      const active = url.searchParams.get('isActive');
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const filtered = mockDepartments.filter((department) => {
        if (active === '1' && !department.isActive) return false;
        if (active === '0' && department.isActive) return false;
        if (search && !department.name.toLowerCase().includes(search)) return false;
        return true;
      });
      return ok(route, LIST(filtered));
    }

    if (method === 'GET' && pathname === '/staff-positions') {
      const activeOnlyRaw = url.searchParams.get('activeOnly');
      const activeOnly = activeOnlyRaw === '1' || activeOnlyRaw === 'true';
      const departmentRaw = url.searchParams.get('departmentId');
      const departmentId = departmentRaw && /^\d+$/.test(departmentRaw) ? Number(departmentRaw) : null;
      const filtered = mockStaffPositions.filter((position) => {
        if (activeOnly && position.status !== 'active') return false;
        if (departmentId !== null && position.departmentId !== departmentId) return false;
        return true;
      });
      return ok(route, filtered);
    }
    if (method === 'POST' && pathname === '/staff-positions') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const name = String(body['name'] ?? '').trim();
      const code = String(body['code'] ?? '').trim();
      const errors: Record<string, string[]> = {};
      if (name === '') errors['name'] = ['Name is required.'];
      if (code === '') errors['code'] = ['Code is required.'];
      if (Object.keys(errors).length > 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: errors,
        });
      }
      if (mockStaffPositions.some((position) => position.code === code)) {
        return json(route, 409, {
          status: 'failed',
          error_message: `Staff position code ${code} already exists.`,
        });
      }
      const departmentId =
        body['departmentId'] == null || body['departmentId'] === ''
          ? null
          : Number(body['departmentId']);
      const department =
        departmentId === null
          ? undefined
          : mockDepartments.find((item) => item.id === departmentId);
      const rateRaw = body['rate'] == null ? undefined : String(body['rate']);
      if (rateRaw !== undefined && !/^\d{1,2}(\.\d{1,2})?$/.test(rateRaw.replace(',', '.'))) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { rate: ['Rate is invalid.'] },
        });
      }
      const minRaw = Number(body['salaryMinKopecks'] ?? 0);
      const maxRaw = Number(body['salaryMaxKopecks'] ?? minRaw);
      if (!Number.isInteger(minRaw) || minRaw < 0 || !Number.isInteger(maxRaw) || (maxRaw > 0 && maxRaw < minRaw)) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { salaryMinKopecks: ['Salary is invalid.'] },
        });
      }
      const created: MockStaffPositionRecord = {
        id: staffPositionNextId++,
        name,
        code,
        departmentId,
        departmentName: department?.name ?? null,
        salaryMinKopecks: minRaw,
        salaryMaxKopecks: maxRaw,
        rate: normalizeMockRate(rateRaw),
        status: body['status'] === 'archived' ? 'archived' : 'active',
        statusLabel: body['status'] === 'archived' ? 'В архиве' : 'Активна',
        sortOrder: Number(body['sortOrder'] ?? 0),
        createdAt: new Date().toISOString(),
        updatedAt: null,
      };
      mockStaffPositions.push(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const staffPositionMatch = pathname.match(/^\/staff-positions\/(\d+)$/);
    if (staffPositionMatch) {
      const id = Number(staffPositionMatch[1]);
      const index = mockStaffPositions.findIndex((position) => position.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: `Staff position ${id} not found.` });
      }
      const current = mockStaffPositions[index];
      if (method === 'GET') return ok(route, current);
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (body['code'] !== undefined) {
          const code = String(body['code']).trim();
          if (code === '') {
            return json(route, 422, {
              status: 'failed',
              error_message: 'Validation failed.',
              error_data: { code: ['Code is required.'] },
            });
          }
          if (mockStaffPositions.some((position) => position.id !== id && position.code === code)) {
            return json(route, 409, {
              status: 'failed',
              error_message: `Staff position code ${code} already exists.`,
            });
          }
        }
        if (body['name'] !== undefined && String(body['name']).trim() === '') {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { name: ['Name is required.'] },
          });
        }
        if (body['rate'] !== undefined && !/^\d{1,2}(\.\d{1,2})?$/.test(String(body['rate']).replace(',', '.'))) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Validation failed.',
            error_data: { rate: ['Rate is invalid.'] },
          });
        }
        const next: MockStaffPositionRecord = { ...current, updatedAt: new Date().toISOString() };
        if (body['name'] !== undefined) next.name = String(body['name']).trim();
        if (body['code'] !== undefined) next.code = String(body['code']).trim();
        if (body['rate'] !== undefined) next.rate = normalizeMockRate(String(body['rate']));
        if (body['status'] !== undefined) {
          next.status = body['status'] === 'archived' ? 'archived' : 'active';
          next.statusLabel = next.status === 'archived' ? 'В архиве' : 'Активна';
        }
        if (body['sortOrder'] !== undefined) next.sortOrder = Number(body['sortOrder']);
        if (body['departmentId'] !== undefined) {
          next.departmentId = body['departmentId'] === null || body['departmentId'] === '' ? null : Number(body['departmentId']);
          next.departmentName =
            next.departmentId === null
              ? null
              : mockDepartments.find((item) => item.id === next.departmentId)?.name ?? null;
        }
        if (body['salaryMinKopecks'] !== undefined) next.salaryMinKopecks = Number(body['salaryMinKopecks']);
        if (body['salaryMaxKopecks'] !== undefined) next.salaryMaxKopecks = Number(body['salaryMaxKopecks']);
        if (next.salaryMaxKopecks > 0 && next.salaryMaxKopecks < next.salaryMinKopecks) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'salaryMaxKopecks must be greater than or equal to salaryMinKopecks.',
            error_data: { salaryMaxKopecks: ['Salary max must be >= min.'] },
          });
        }
        mockStaffPositions[index] = next;
        return ok(route, next);
      }
      if (method === 'DELETE') {
        const usage = mockStaffUnits.filter((unit) => unit.positionId === id).length;
        if (usage > 0) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Staff position is used by ${usage} unit(s).`,
            error_data: { usageCount: usage },
          });
        }
        mockStaffPositions.splice(index, 1);
        return ok(route, { deleted: true });
      }
    }

    if (method === 'GET' && pathname === '/staff-units') {
      const positionRaw = url.searchParams.get('positionId');
      const employeeRaw = url.searchParams.get('employeeId');
      const activeOnlyRaw = url.searchParams.get('activeOnly');
      const positionId = positionRaw && /^\d+$/.test(positionRaw) ? Number(positionRaw) : null;
      const employeeId = employeeRaw && /^\d+$/.test(employeeRaw) ? Number(employeeRaw) : null;
      const activeOnly = activeOnlyRaw === '1' || activeOnlyRaw === 'true';
      const filtered = mockStaffUnits.filter((unit) => {
        if (positionId !== null && unit.positionId !== positionId) return false;
        if (employeeId !== null && unit.employeeId !== employeeId) return false;
        if (activeOnly && unit.endDate !== null) return false;
        return true;
      });
      return ok(route, filtered);
    }
    if (method === 'POST' && pathname === '/staff-units') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const positionId = Number(body['positionId'] ?? 0);
      const startDate = String(body['startDate'] ?? '');
      const errors: Record<string, string[]> = {};
      if (!Number.isInteger(positionId) || positionId < 1) errors['positionId'] = ['Position is required.'];
      if (!/^\d{4}-\d{2}-\d{2}$/.test(startDate)) errors['startDate'] = ['Start date is invalid.'];
      const rateRaw = body['rate'] == null ? undefined : String(body['rate']);
      if (rateRaw !== undefined && !/^\d{1,2}(\.\d{1,2})?$/.test(rateRaw.replace(',', '.'))) {
        errors['rate'] = ['Rate is invalid.'];
      }
      if (Object.keys(errors).length > 0) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: errors,
        });
      }
      const position = mockStaffPositions.find((item) => item.id === positionId);
      if (!position) {
        return json(route, 404, { status: 'failed', error_message: 'Staff position not found.' });
      }
      const employeeRaw = body['employeeId'];
      const employeeId =
        employeeRaw === null || employeeRaw === undefined || employeeRaw === ''
          ? null
          : Number(employeeRaw);
      if (employeeId !== null) {
        const employee = mockPayrollEmployees.find((item) => item.id === employeeId);
        if (!employee) {
          return json(route, 404, { status: 'failed', error_message: `Employee ${employeeId} not found.` });
        }
        if (mockStaffUnits.some((unit) => unit.employeeId === employeeId && unit.endDate === null)) {
          return json(route, 409, {
            status: 'failed',
            error_message: `Employee ${employeeId} already has an active staff unit.`,
          });
        }
      }
      const endDateRaw = body['endDate'];
      const endDate =
        endDateRaw === null || endDateRaw === undefined || endDateRaw === ''
          ? null
          : String(endDateRaw);
      const created: MockStaffUnitRecord = {
        id: staffUnitNextId++,
        positionId,
        positionName: position.name,
        departmentId: position.departmentId,
        employeeId,
        employeeName:
          employeeId === null ? null : employeeNameById(employeeId),
        rate: normalizeMockRate(rateRaw ?? position.rate),
        salaryKopecks: Number(body['salaryKopecks'] ?? position.salaryMinKopecks),
        startDate,
        endDate,
        isActive: mockUnitIsActive(startDate, endDate),
        createdAt: new Date().toISOString(),
        updatedAt: null,
      };
      mockStaffUnits.push(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const staffUnitReleaseMatch = pathname.match(/^\/staff-units\/(\d+)\/release$/);
    if (method === 'POST' && staffUnitReleaseMatch) {
      const id = Number(staffUnitReleaseMatch[1]);
      const index = mockStaffUnits.findIndex((unit) => unit.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: `Staff unit ${id} not found.` });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const endDateRaw = body['endDate'];
      const endDate =
        endDateRaw === null || endDateRaw === undefined || endDateRaw === ''
          ? todayApiDate()
          : String(endDateRaw);
      const current = mockStaffUnits[index];
      if (!/^\d{4}-\d{2}-\d{2}$/.test(endDate) || endDate < current.startDate) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'endDate must be greater than or equal to startDate.',
          error_data: { endDate: ['End date is invalid.'] },
        });
      }
      const updated: MockStaffUnitRecord = {
        ...current,
        endDate,
        isActive: mockUnitIsActive(current.startDate, endDate),
        updatedAt: new Date().toISOString(),
      };
      mockStaffUnits[index] = updated;
      return ok(route, updated);
    }
    const staffUnitMatch = pathname.match(/^\/staff-units\/(\d+)$/);
    if (staffUnitMatch) {
      const id = Number(staffUnitMatch[1]);
      const index = mockStaffUnits.findIndex((unit) => unit.id === id);
      if (index === -1) {
        return json(route, 404, { status: 'failed', error_message: `Staff unit ${id} not found.` });
      }
      const current = mockStaffUnits[index];
      if (method === 'GET') return ok(route, current);
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const next: MockStaffUnitRecord = { ...current, updatedAt: new Date().toISOString() };
        if (body['positionId'] !== undefined) {
          const position = mockStaffPositions.find((item) => item.id === Number(body['positionId']));
          if (!position) {
            return json(route, 404, { status: 'failed', error_message: 'Staff position not found.' });
          }
          next.positionId = position.id;
          next.positionName = position.name;
          next.departmentId = position.departmentId;
        }
        if (body['employeeId'] !== undefined) {
          const employeeId =
            body['employeeId'] === null || body['employeeId'] === ''
              ? null
              : Number(body['employeeId']);
          if (employeeId !== null) {
            const employee = mockPayrollEmployees.find((item) => item.id === employeeId);
            if (!employee) {
              return json(route, 404, { status: 'failed', error_message: `Employee ${employeeId} not found.` });
            }
            if (
              current.endDate === null &&
              mockStaffUnits.some(
                (unit) => unit.id !== id && unit.employeeId === employeeId && unit.endDate === null,
              )
            ) {
              return json(route, 409, {
                status: 'failed',
                error_message: `Employee ${employeeId} already has an active staff unit.`,
              });
            }
          }
          next.employeeId = employeeId;
          next.employeeName = employeeId === null ? null : employeeNameById(employeeId);
        }
        if (body['rate'] !== undefined) next.rate = normalizeMockRate(String(body['rate']));
        if (body['salaryKopecks'] !== undefined) next.salaryKopecks = Number(body['salaryKopecks']);
        if (body['startDate'] !== undefined) next.startDate = String(body['startDate']);
        if (body['endDate'] !== undefined) {
          next.endDate =
            body['endDate'] === null || body['endDate'] === ''
              ? null
              : String(body['endDate']);
        }
        next.isActive = mockUnitIsActive(next.startDate, next.endDate);
        mockStaffUnits[index] = next;
        return ok(route, next);
      }
      if (method === 'DELETE') {
        mockStaffUnits.splice(index, 1);
        return ok(route, { deleted: true });
      }
    }
    if (method === 'GET' && pathname === '/staffing/coverage') {
      const departmentRaw = url.searchParams.get('departmentId');
      const departmentId = departmentRaw && /^\d+$/.test(departmentRaw) ? Number(departmentRaw) : null;
      return ok(route, buildMockCoverage(departmentId));
    }

    if (method === 'POST' && pathname === '/payroll/sick-leaves/calculate') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const employeeId = Number(body['employeeId'] ?? 0);
      const certificateNumber = String(body['certificateNumber'] ?? '').trim();
      const startDate = String(body['startDate'] ?? '');
      const endDate = String(body['endDate'] ?? '');
      if (!Number.isInteger(employeeId) || employeeId < 1 || certificateNumber === '' || !startDate || !endDate) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Validation failed.',
          error_data: { certificateNumber: ['Заполните обязательные поля больничного.'] },
        });
      }
      return ok(
        route,
        buildMockSickLeaveCalculation({
          employeeId,
          certificateNumber,
          issueDate: String(body['issueDate'] ?? startDate),
          startDate,
          endDate,
          cause: String(body['cause'] ?? 'general_illness'),
          manualEarningsYear1Kopecks:
            typeof body['manualEarningsYear1Kopecks'] === 'number' ? body['manualEarningsYear1Kopecks'] : null,
          manualEarningsYear2Kopecks:
            typeof body['manualEarningsYear2Kopecks'] === 'number' ? body['manualEarningsYear2Kopecks'] : null,
          insuranceExperienceMonthsOverride:
            typeof body['insuranceExperienceMonthsOverride'] === 'number'
              ? body['insuranceExperienceMonthsOverride']
              : null,
        }),
      );
    }
    if (method === 'GET' && pathname === '/payroll/sick-leaves') {
      const employeeId = Number(url.searchParams.get('employeeId') ?? 0);
      const status = url.searchParams.get('status');
      const cause = url.searchParams.get('cause');
      const filtered = [...mockSickLeaves]
        .filter((item) => {
          if (employeeId > 0 && item.employeeId !== employeeId) return false;
          if (status && item.status !== status) return false;
          if (cause && item.cause !== cause) return false;
          return true;
        })
        .sort((left, right) => left.id - right.id)
        .map(presentMockSickLeave);
      return ok(route, LIST(filtered));
    }
    if (method === 'POST' && pathname === '/payroll/sick-leaves') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const employeeId = Number(body['employeeId'] ?? 0);
      const certificateNumber = String(body['certificateNumber'] ?? '').trim();
      if (
        mockSickLeaves.some(
          (item) =>
            item.employeeId === employeeId &&
            item.certificateNumber === certificateNumber &&
            item.status !== 'cancelled',
        )
      ) {
        return json(route, 409, {
          status: 'failed',
          error_message: 'Sick leave certificate with this number already exists for this employee.',
          error_data: { code: 'sick_leave_certificate_duplicate' },
        });
      }
      const record: MockSickLeaveRecord = {
        id: nextSickLeaveId++,
        employeeId,
        certificateNumber,
        issueDate: String(body['issueDate'] ?? body['startDate'] ?? ''),
        startDate: String(body['startDate'] ?? ''),
        endDate: String(body['endDate'] ?? ''),
        cause: (body['cause'] as MockSickLeaveRecord['cause']) ?? 'general_illness',
        status: 'draft',
        manualEarningsYear1Kopecks:
          typeof body['manualEarningsYear1Kopecks'] === 'number' ? body['manualEarningsYear1Kopecks'] : null,
        manualEarningsYear2Kopecks:
          typeof body['manualEarningsYear2Kopecks'] === 'number' ? body['manualEarningsYear2Kopecks'] : null,
        insuranceExperienceMonthsOverride:
          typeof body['insuranceExperienceMonthsOverride'] === 'number'
            ? body['insuranceExperienceMonthsOverride']
            : null,
        createdAt: new Date().toISOString(),
        updatedAt: null,
      };
      mockSickLeaves.push(record);
      return json(route, 201, { status: 'success', data: presentMockSickLeave(record) });
    }
    const sickLeaveById = pathname.match(/^\/payroll\/sick-leaves\/(\d+)(?:\/(approve|cancel))?$/);
    if (sickLeaveById) {
      const id = Number(sickLeaveById[1]);
      const actionName = sickLeaveById[2] ?? '';
      const record = mockSickLeaves.find((item) => item.id === id);
      if (!record) {
        return json(route, 404, { status: 'failed', error_message: 'Sick leave not found.' });
      }
      if (actionName === 'approve' && method === 'POST') {
        if (record.status !== 'draft') {
          return json(route, 409, { status: 'failed', error_message: 'Sick leave is not a draft.' });
        }
        record.status = 'approved';
        record.updatedAt = new Date().toISOString();
        return ok(route, presentMockSickLeave(record));
      }
      if (actionName === 'cancel' && method === 'POST') {
        if (record.status === 'cancelled') {
          return json(route, 409, { status: 'failed', error_message: 'Sick leave is already cancelled.' });
        }
        record.status = 'cancelled';
        record.updatedAt = new Date().toISOString();
        return ok(route, presentMockSickLeave(record));
      }
      if (actionName === '' && method === 'GET') {
        return ok(route, presentMockSickLeave(record));
      }
      if (actionName === '' && method === 'PATCH') {
        if (record.status !== 'draft') {
          return json(route, 409, {
            status: 'failed',
            error_message: 'Only draft sick leave can be updated.',
          });
        }
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (typeof body['employeeId'] === 'number') record.employeeId = body['employeeId'];
        if (typeof body['certificateNumber'] === 'string') record.certificateNumber = body['certificateNumber'];
        if (typeof body['issueDate'] === 'string') record.issueDate = body['issueDate'];
        if (typeof body['startDate'] === 'string') record.startDate = body['startDate'];
        if (typeof body['endDate'] === 'string') record.endDate = body['endDate'];
        if (typeof body['cause'] === 'string') record.cause = body['cause'] as MockSickLeaveRecord['cause'];
        if ('manualEarningsYear1Kopecks' in body) {
          record.manualEarningsYear1Kopecks =
            typeof body['manualEarningsYear1Kopecks'] === 'number' ? body['manualEarningsYear1Kopecks'] : null;
        }
        if ('manualEarningsYear2Kopecks' in body) {
          record.manualEarningsYear2Kopecks =
            typeof body['manualEarningsYear2Kopecks'] === 'number' ? body['manualEarningsYear2Kopecks'] : null;
        }
        if ('insuranceExperienceMonthsOverride' in body) {
          record.insuranceExperienceMonthsOverride =
            typeof body['insuranceExperienceMonthsOverride'] === 'number'
              ? body['insuranceExperienceMonthsOverride']
              : null;
        }
        record.updatedAt = new Date().toISOString();
        return ok(route, presentMockSickLeave(record));
      }
      if (actionName === '' && method === 'DELETE') {
        if (record.status !== 'draft') {
          return json(route, 409, {
            status: 'failed',
            error_message: 'Only draft sick leave can be deleted.',
          });
        }
        const index = mockSickLeaves.findIndex((item) => item.id === id);
        if (index >= 0) mockSickLeaves.splice(index, 1);
        return ok(route, { deleted: true });
      }
    }
    const calendarMatch = pathname.match(/^\/payroll\/calendars\/(\d{4})(?:\/(bulk|reset|sync|source-preview))?$/);
    if (calendarMatch) {
      const year = Number(calendarMatch[1]);
      const actionName = calendarMatch[2] ?? '';
      const calendarOptions = options.payrollCalendar ?? {};
      const sourceCal = (): Map<string, MockCalendarDay> => {
        const base = ensureMockBase(year) ?? buildMockCalendarBase(year);
        const forecast = calendarOptions.forecast === true;
        const result = new Map<string, MockCalendarDay>();
        for (const [date, day] of base) {
          result.set(date, {
            ...day,
            source: forecast ? 'forecast' : 'external',
            isOverride: false,
            ...(date === `${year}-01-01`
              ? { dayType: 'holiday' as const, isWorking: false, hours: 0, note: 'Новогодние каникулы' }
              : {}),
          });
        }
        return result;
      };
      const previewResponse = () => {
        const days = [...sourceCal().values()];
        const source = calendarOptions.source ?? 'xmlcalendar.ru';
        const forecast = calendarOptions.forecast === true;
        const conflicts = calendarOptions.conflicts ?? [];
        return {
          year,
          source,
          fromCache: false,
          fetchedAt: new Date().toISOString(),
          forecast,
          totalDays: days.length,
          workingDays: days.filter((day) => day.isWorking).length,
          weekendDays: days.filter((day) => day.dayType === 'weekend').length,
          holidayDays: days.filter((day) => day.dayType === 'holiday').length,
          shortenedDays: days.filter((day) => day.dayType === 'shortened').length,
          totalHours: days.reduce((sum, day) => sum + day.hours, 0),
          conflictsCount: conflicts.length,
          conflictingDates: conflicts,
          warnings: forecast
            ? [`Официальный производственный календарь на ${year} год ещё не опубликован — сформирован прогноз по ТК РФ.`]
            : [],
        };
      };
      if (actionName === 'source-preview' && method === 'GET') {
        if (calendarOptions.previewError) {
          return json(route, 503, {
            status: 'failed',
            error_message: 'Production calendar source is unavailable.',
            error_data: { code: 'calendar_source_unavailable', year },
          });
        }
        return ok(route, previewResponse());
      }
      if (actionName === 'sync' && method === 'POST') {
        if (calendarOptions.previewError) {
          return json(route, 503, {
            status: 'failed',
            error_message: 'Production calendar source is unavailable.',
            error_data: { code: 'calendar_source_unavailable', year },
          });
        }
        const body = (request.postDataJSON() ?? {}) as { overwriteOverrides?: boolean };
        const overwrite = body.overwriteOverrides === true;
        const incoming = sourceCal();
        const days = ensureMockCalendar(year);
        let updated = 0;
        let skippedOverrides = 0;
        for (const [date, nextDay] of incoming) {
          const existing = days.get(date);
          if (existing?.isOverride && !overwrite) {
            skippedOverrides++;
            continue;
          }
          if (
            !existing
            || existing.dayType !== nextDay.dayType
            || existing.hours !== nextDay.hours
            || existing.note !== nextDay.note
            || existing.source !== nextDay.source
            || existing.isOverride === true
          ) {
            days.set(date, nextDay);
            updated++;
          }
        }
        const source = calendarOptions.source ?? 'xmlcalendar.ru';
        const forecast = calendarOptions.forecast === true;
        const fetchedAt = new Date().toISOString();
        mockCalendarMeta.set(year, { source, fetchedAt, forecast });
        return ok(route, {
          ...presentMockCalendar(year),
          source,
          fromCache: false,
          fetchedAt,
          forecast,
          updated,
          skippedOverrides,
          warnings: forecast
            ? [`Официальный производственный календарь на ${year} год ещё не опубликован — сформирован прогноз по ТК РФ.`]
            : [],
        });
      }
      if (actionName === '') {
        if (method === 'GET') return ok(route, presentMockCalendar(year));
        if (method === 'PUT') {
          const body = (request.postDataJSON() ?? {}) as { days?: Array<Record<string, unknown>> };
          const next = new Map<string, MockCalendarDay>();
          for (const item of body.days ?? []) {
            const date = String(item['date'] ?? '');
            if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) {
              return json(route, 422, { status: 'failed', error_message: 'days.date: must be a Y-m-d date.' });
            }
            const rawType = item['dayType'];
            const dayType = (rawType === 'working' || rawType === 'weekend' || rawType === 'holiday' || rawType === 'shortened')
              ? rawType
              : item['isWorking'] === false
                ? 'weekend'
                : 'working';
            const hours = typeof item['hours'] === 'number' && Number.isFinite(item['hours'])
              ? item['hours']
              : calendarTypeDefaults[dayType];
            next.set(date, {
              date,
              isWorking: calendarTypeWorking[dayType],
              note: typeof item['note'] === 'string' && item['note'].trim() !== '' ? item['note'] : null,
              dayType,
              hours,
              source: 'manual',
              isOverride: true,
            });
          }
          mockCalendarYears.set(year, next);
          return ok(route, presentMockCalendar(year));
        }
      }
      if (actionName === 'bulk' && method === 'POST') {
        const body = (request.postDataJSON() ?? {}) as { dates?: string[]; action?: string; note?: unknown };
        const actionMap: Record<string, MockCalendarDay['dayType']> = {
          make_working: 'working',
          make_weekend: 'weekend',
          make_holiday: 'holiday',
          make_shortened: 'shortened',
        };
        const dayType = actionMap[String(body.action ?? '')];
        if (!dayType || !Array.isArray(body.dates) || body.dates.length === 0) {
          return json(route, 422, { status: 'failed', error_message: 'Некорректные параметры массового изменения календаря.' });
        }
        const days = ensureMockCalendar(year);
        for (const date of body.dates) {
          days.set(date, {
            date,
            isWorking: calendarTypeWorking[dayType],
            note: typeof body.note === 'string' && body.note.trim() !== '' ? body.note : null,
            dayType,
            hours: calendarTypeDefaults[dayType],
            source: 'manual',
            isOverride: true,
          });
        }
        return ok(route, { ...presentMockCalendar(year), affectedCount: body.dates.length });
      }
      if (actionName === 'reset' && method === 'POST') {
        const base = ensureMockBase(year);
        if (!base) {
          return json(route, 422, {
            status: 'failed',
            error_message: 'Production calendar base is not configured.',
            error_data: { code: 'calendar_base_missing', year },
          });
        }
        const body = (request.postDataJSON() ?? {}) as { dates?: string[] };
        const days = ensureMockCalendar(year);
        const requested = Array.isArray(body.dates) && body.dates.length > 0 ? body.dates : [...base.keys()];
        for (const date of requested) {
          const baseDay = base.get(date);
          if (baseDay) days.set(date, { ...baseDay, source: 'base', isOverride: false });
        }
        mockCalendarMeta.set(year, { source: 'base', fetchedAt: null, forecast: false });
        return ok(route, { ...presentMockCalendar(year), affectedCount: requested.length });
      }
    }
    if (method === 'GET' && pathname === '/payroll/policies') {
      return ok(route, mockPayrollPolicies);
    }
    if (method === 'GET' && pathname === '/payroll/policies/current') {
      const policy = mockPayrollPolicies[0];
      return policy
        ? ok(route, policy)
        : json(route, 404, { status: 'failed', error_message: 'No active payroll policy.', error_data: { code: 'payroll_policy_missing' } });
    }
    if (method === 'POST' && pathname === '/payroll/policies') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const created = {
        id: Math.max(0, ...mockPayrollPolicies.map((policy) => policy.id)) + 1,
        effectiveFrom: String(body['effectiveFrom'] ?? `${payrollYearNow}-01-01`),
        name: String(body['name'] ?? 'Политика ФОТ'),
        status: String(body['status'] ?? 'active'),
        config: (body['config'] ?? mockPayrollPolicies[0].config) as Record<string, unknown>,
        createdAt: new Date().toISOString(),
        updatedAt: null,
      };
      mockPayrollPolicies.push(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const policyById = pathname.match(/^\/payroll\/policies\/(\d+)$/);
    if (policyById && method === 'PATCH') {
      const id = Number(policyById[1]);
      const index = mockPayrollPolicies.findIndex((policy) => policy.id === id);
      if (index < 0) return json(route, 404, { status: 'failed', error_message: 'Payroll policy not found.' });
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      mockPayrollPolicies[index] = {
        ...mockPayrollPolicies[index],
        ...(body as Partial<(typeof mockPayrollPolicies)[number]>),
        id,
        updatedAt: new Date().toISOString(),
      };
      return ok(route, mockPayrollPolicies[index]);
    }
    const profileMatch = pathname.match(/^\/payroll\/profiles\/(\d+)$/);
    if (profileMatch) {
      const employeeId = Number(profileMatch[1]);
      const existing = mockPayrollProfiles.get(employeeId);
      if (method === 'GET') {
        return ok(route, existing ?? defaultProfileFor(employeeId));
      }
      if (method === 'PUT') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        const base = existing ?? defaultProfileFor(employeeId);
        const saved = {
          ...base,
          ...body,
          employeeId,
          employeeName: employeeNameById(employeeId),
          isDefault: false,
          createdAt: existing ? base['createdAt'] : new Date().toISOString(),
          updatedAt: new Date().toISOString(),
        };
        mockPayrollProfiles.set(employeeId, saved);
        return ok(route, saved);
      }
    }
    if (method === 'GET' && pathname === '/payroll/enforcement-documents') {
      const employeeId = Number(url.searchParams.get('employeeId') ?? 0);
      const status = url.searchParams.get('status');
      const filtered = mockEnforcementDocuments.filter((doc) => {
        if (employeeId > 0 && Number(doc['employeeId']) !== employeeId) return false;
        if (status && doc['status'] !== status) return false;
        return true;
      });
      return ok(route, LIST(filtered));
    }
    if (method === 'POST' && pathname === '/payroll/enforcement-documents') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const employeeId = Number(body['employeeId'] ?? 1);
      const created = {
        id: nextEnforcementDocumentId++,
        employeeId,
        employeeName: employeeNameById(employeeId),
        kind: body['kind'] ?? 'alimony',
        kindLabel: body['kind'] === 'writ' ? 'Исполнительный лист' : body['kind'] === 'other' ? 'Иное удержание' : 'Алименты',
        recipient: String(body['recipient'] ?? ''),
        basisDocument: String(body['basisDocument'] ?? ''),
        percentBps: body['percentBps'] ?? null,
        fixedAmountKopecks: body['fixedAmountKopecks'] ?? null,
        periodStart: body['periodStart'] ?? `${payrollYearNow}-01-01`,
        periodEnd: body['periodEnd'] ?? null,
        maxWithholdingBps: body['maxWithholdingBps'] ?? null,
        priority: body['priority'] ?? 100,
        scanAttachmentId: null,
        status: body['status'] ?? 'active',
        statusLabel: body['status'] === 'suspended' ? 'Приостановлен' : body['status'] === 'closed' ? 'Закрыт' : body['status'] === 'cancelled' ? 'Отменён' : 'Действует',
        createdAt: new Date().toISOString(),
        updatedAt: null,
      };
      mockEnforcementDocuments.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    const enforcementDocById = pathname.match(/^\/payroll\/enforcement-documents\/(\d+)$/);
    if (enforcementDocById && method === 'DELETE') {
      const id = Number(enforcementDocById[1]);
      const index = mockEnforcementDocuments.findIndex((doc) => doc['id'] === id);
      if (index >= 0) mockEnforcementDocuments.splice(index, 1);
      return ok(route, { deleted: true });
    }
    if (method === 'GET' && pathname === '/payroll/enforcement/withholdings') {
      const status = url.searchParams.get('status');
      const filtered = mockEnforcementWithholdings.filter((row) => !status || row['status'] === status);
      return ok(route, LIST(filtered));
    }
    if (method === 'POST' && pathname.match(/^\/payroll\/enforcement\/withholdings\/\d+\/(transfer|mark-transferred)$/)) {
      const id = Number(pathname.split('/')[4]);
      const row = mockEnforcementWithholdings.find((item) => item['id'] === id);
      if (!row) return json(route, 404, { status: 'failed', error_message: 'Withholding not found.' });
      if (row['status'] !== 'withheld') {
        return json(route, 409, { status: 'failed', error_message: 'Withholding cannot be marked transferred.' });
      }
      row['status'] = 'transferred';
      row['statusLabel'] = 'Перечислено';
      row['transferredAmountKopecks'] = row['withheldAmountKopecks'];
      row['transferredAt'] = new Date().toISOString();
      return ok(route, row);
    }
    if (method === 'GET' && pathname === '/payroll/enforcement/register') {
      const format = url.searchParams.get('format') === 'json' ? 'json' : 'csv';
      const body = format === 'json'
        ? JSON.stringify({ items: mockEnforcementWithholdings, totals: { withheldAmount: 0, transferredAmount: 0, arrears: 0 } })
        : 'id;employee;withheld\n';
      return route.fulfill({
        status: 200,
        contentType: format === 'json' ? 'application/json; charset=utf-8' : 'text/csv; charset=utf-8',
        body,
        headers: {
          'Content-Disposition': `attachment; filename="enforcement_register.${format}"`,
        },
      });
    }
    if (method === 'GET' && pathname === '/payroll/tax-reports/6-ndfl') {
      const year = Number(url.searchParams.get('year') ?? payrollYearNow);
      const quarter = Number(url.searchParams.get('quarter') ?? 4);
      const quarterStartMonth = (quarter - 1) * 3;
      const fromDate = `${year}-${padCalendar(quarterStartMonth + 1)}-01`;
      const toDate = `${year}-${padCalendar(quarterStartMonth + 3)}-31`;
      return ok(route, {
        year,
        quarter,
        periodStart: fromDate,
        periodEnd: toDate,
        generatedAt: new Date().toISOString(),
        section1: [
          {
            rateBps: 1300,
            rateLabel: '13%',
            line020: 30000000,
            line030: 0,
            line040: 3900000,
            line060: 2,
            line070: 3900000,
            taxableBaseKopecks: 30000000,
          },
        ],
        section2: [],
        totals: {
          incomeKopecks: 30000000,
          deductionKopecks: 0,
          taxableBaseKopecks: 30000000,
          taxAssessedKopecks: 3900000,
          taxWithheldKopecks: 3900000,
        },
        entries: [],
        warnings: [],
      });
    }
    if (method === 'GET' && pathname === '/payroll/tax-reports/2-ndfl') {
      const year = Number(url.searchParams.get('year') ?? payrollYearNow);
      const employeeId = Number(url.searchParams.get('employeeId') ?? 0);
      const items = employeeId > 0
        ? mockReport2Items.filter((item) => item.employeeId === employeeId)
        : mockReport2Items;
      return ok(route, {
        year,
        employeeId: employeeId > 0 ? employeeId : null,
        generatedAt: new Date().toISOString(),
        items,
        warnings: ['employee_3:employee_required_data_missing:inn,birthDate,address'],
      });
    }
    if (method === 'POST' && pathname === '/payroll/tax-reports/6-ndfl/exports') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const year = Number(body['year'] ?? payrollYearNow);
      const quarter = Number(body['quarter'] ?? 4);
      const created = {
        id: nextNdflExportId++,
        reportType: '6-ndfl',
        year,
        quarter,
        employeeId: null,
        params: {},
        warnings: [],
        attachmentId: 1,
        fileName: `6-ndfl_${year}_Q${quarter}.xml`,
        mimeType: 'application/xml',
        size: 2048,
        downloadUrl: '',
        createdByUserId: 1,
        createdAt: new Date().toISOString(),
      };
      created.downloadUrl = `/payroll/tax-reports/exports/${created.id}/download`;
      mockNdflExports.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'POST' && pathname === '/payroll/tax-reports/2-ndfl/exports') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const year = Number(body['year'] ?? payrollYearNow);
      const employeeId = body['employeeId'] == null ? null : Number(body['employeeId']);
      const created = {
        id: nextNdflExportId++,
        reportType: '2-ndfl',
        year,
        quarter: null,
        employeeId,
        params: {},
        warnings: [],
        attachmentId: 1,
        fileName: `2-ndfl_${year}.xml`,
        mimeType: 'application/xml',
        size: 1024,
        downloadUrl: '',
        createdByUserId: 1,
        createdAt: new Date().toISOString(),
      };
      created.downloadUrl = `/payroll/tax-reports/exports/${created.id}/download`;
      mockNdflExports.unshift(created);
      return json(route, 201, { status: 'success', data: created });
    }
    if (method === 'GET' && pathname === '/payroll/tax-reports/exports') {
      return ok(route, LIST(mockNdflExports));
    }
    if (method === 'GET' && pathname.match(/^\/payroll\/tax-reports\/exports\/\d+\/download$/)) {
      return route.fulfill({
        status: 200,
        contentType: 'application/xml',
        body: '<?xml version="1.0" encoding="UTF-8"?><Документ/>',
      });
    }
    const payrollByIdMatch = pathname.match(/^\/payroll\/(\d+)$/);
    if (method === 'GET' && payrollByIdMatch) {
      return ok(route, {
        id: Number(payrollByIdMatch[1]),
        employeeId: 1,
        employeeName: 'Смирнова Анна Сергеевна',
        periodStart: '2026-01-01',
        periodEnd: '2026-01-31',
        grossAmount: 12000000,
        ndfl: 1560000,
        contributions: 3600000,
        netAmount: 10440000,
        deductionAmount: 0,
        payableAmount: 10440000,
        paidAmount: 4000000,
        remainingAmount: 6440000,
        payouts: [],
        currency: 'RUB',
        status: 'partially_paid',
        paidAt: null,
        walletId: null,
        walletName: null,
        transactionId: null,
        policyId: null,
        breakdown: null,
        recalculatedAt: null,
        createdAt: '2026-01-31T09:00:00+00:00',
        updatedAt: null,
      });
    }
    const payrollRecalcMatch = pathname.match(/^\/payroll\/(\d+)\/recalculate$/);
    if (method === 'POST' && payrollRecalcMatch) {
      return ok(route, {
        id: Number(payrollRecalcMatch[1]),
        employeeId: 2,
        employeeName: 'Кузнецов Дмитрий Игоревич',
        periodStart: '2026-01-01',
        periodEnd: '2026-01-31',
        grossAmount: 4022990,
        ndfl: 522990,
        contributions: 1206897,
        netAmount: 3500000,
        deductionAmount: 0,
        payableAmount: 3500000,
        paidAmount: 0,
        remainingAmount: 3500000,
        payouts: [],
        currency: 'RUB',
        status: 'calculated',
        paidAt: null,
        walletId: null,
        walletName: null,
        transactionId: null,
        policyId: 1,
        breakdown: null,
        recalculatedAt: '2026-01-31T10:00:00+00:00',
        createdAt: '2026-01-31T09:00:00+00:00',
        updatedAt: null,
      });
    }
    if (method === 'GET' && pathname === '/payroll') {
      const sample = {
        id: 101,
        employeeId: 1,
        employeeName: 'Смирнова Анна Сергеевна',
        periodStart: '2026-01-01',
        periodEnd: '2026-01-31',
        grossAmount: 12000000,
        ndfl: 1560000,
        contributions: 3600000,
        netAmount: 10440000,
        deductionAmount: 0,
        payableAmount: 10440000,
        paidAmount: 4000000,
        remainingAmount: 6440000,
        payouts: [
          {
            id: 1,
            amount: 4000000,
            paidAt: '2026-01-20',
            walletId: 1,
            transactionId: 5001,
            createdAt: '2026-01-20T10:00:00+00:00',
          },
        ],
        currency: 'RUB',
        status: 'partially_paid',
        paidAt: null,
        walletId: null,
        walletName: null,
        transactionId: null,
        policyId: null,
        breakdown: null,
        recalculatedAt: null,
        createdAt: '2026-01-31T09:00:00+00:00',
        updatedAt: null,
      };
      if (url.searchParams.get('employeeId') === '2') {
        return ok(route, LIST([{
          ...sample,
          id: 102,
          employeeId: 2,
          employeeName: 'Кузнецов Дмитрий Игоревич',
          grossAmount: 10344828,
          ndfl: 1344828,
          contributions: 3103448,
          netAmount: 9000000,
          payableAmount: 9000000,
          paidAmount: 0,
          remainingAmount: 9000000,
          payouts: [],
          status: 'calculated',
        }]));
      }
      return ok(route, LIST([sample]));
    }
    if (method === 'GET' && pathname === '/payroll/debts/employees') {
      const items = [
        {
          employeeId: 1,
          employeeName: 'Смирнова Анна Сергеевна',
          position: 'Главный бухгалтер',
          departmentId: 1,
          currency: 'RUB',
          documentsCount: 2,
          accruedAmount: 99999999,
          paidAmount: 13050000,
          remainingAmount: 86949999,
          grossAccruedAmount: 115000000,
          grossPaidAmount: 15000000,
          grossRemainingAmount: 100000000,
          lastPaidAt: '2026-01-20',
          lastPaymentAmount: 13050000,
          hasOverdue: true,
          hasPartial: true,
          status: 'overdue',
        },
        {
          employeeId: 2,
          employeeName: 'Кузнецов Дмитрий Игоревич — очень длинное имя для проверки переноса',
          position: 'Руководитель отдела продаж и развития партнёрской сети',
          departmentId: 1,
          currency: 'RUB',
          documentsCount: 1,
          accruedAmount: 50000000,
          paidAmount: 0,
          remainingAmount: 50000000,
          grossAccruedAmount: 57500000,
          grossPaidAmount: 0,
          grossRemainingAmount: 57500000,
          lastPaidAt: null,
          lastPaymentAmount: 0,
          hasOverdue: false,
          hasPartial: false,
          status: 'has_debt',
        },
        {
          employeeId: 3,
          employeeName: 'Петров Иван Алексеевич',
          position: 'Менеджер',
          departmentId: 1,
          currency: 'RUB',
          documentsCount: 1,
          accruedAmount: 12345678,
          paidAmount: 6172839,
          remainingAmount: 6172839,
          grossAccruedAmount: 14200000,
          grossPaidAmount: 7100000,
          grossRemainingAmount: 7100000,
          lastPaidAt: '2026-01-15',
          lastPaymentAmount: 6172839,
          hasOverdue: false,
          hasPartial: true,
          status: 'partially_paid',
        },
      ];
      return ok(route, {
        items,
        totalsByCurrency: [{ currency: 'RUB', accrued: 162345677, paid: 19222839, remaining: 143122838, grossAccrued: 186700000, grossPaid: 22100000, grossRemaining: 164600000, employeesCount: 3, documentsCount: 4 }],
        total: 3,
        documentsTotal: 4,
        page: 1,
        perPage: 20,
        pages: 1,
      });
    }
    const debtEmployeeMatch = pathname.match(/^\/payroll\/debts\/employees\/(\d+)$/);
    if (method === 'GET' && debtEmployeeMatch) {
      const employeeId = Number(debtEmployeeMatch[1]);
      const isFirst = employeeId === 1;
      return ok(route, {
        employee: {
          id: employeeId,
          fullName: isFirst ? 'Смирнова Анна Сергеевна' : 'Кузнецов Дмитрий Игоревич',
          position: isFirst ? 'Главный бухгалтер' : 'Руководитель отдела продаж',
          departmentId: 1,
          currency: 'RUB',
        },
        summary: {
          employeeId,
          employeeName: isFirst ? 'Смирнова Анна Сергеевна' : 'Кузнецов Дмитрий Игоревич',
          position: isFirst ? 'Главный бухгалтер' : 'Руководитель отдела продаж',
          departmentId: 1,
          currency: 'RUB',
          documentsCount: isFirst ? 2 : 1,
          accruedAmount: isFirst ? 99999999 : 5000000,
          paidAmount: isFirst ? 13050000 : 0,
          remainingAmount: isFirst ? 86949999 : 5000000,
          grossAccruedAmount: isFirst ? 115000000 : 5750000,
          grossPaidAmount: isFirst ? 15000000 : 0,
          grossRemainingAmount: isFirst ? 100000000 : 5750000,
          lastPaidAt: isFirst ? '2026-01-20' : null,
          lastPaymentAmount: isFirst ? 13050000 : 0,
          hasOverdue: isFirst,
          hasPartial: isFirst,
          status: isFirst ? 'overdue' : 'has_debt',
        },
        documents: [{
          employeeId,
          employeeName: isFirst ? 'Смирнова Анна Сергеевна' : 'Кузнецов Дмитрий Игоревич',
          position: isFirst ? 'Главный бухгалтер' : 'Руководитель отдела продаж',
          departmentId: 1,
          currency: 'RUB',
          sourceType: 'payroll',
          sourceLabel: 'Начисление',
          sourceId: 101,
          documentDate: '2026-01-31',
          periodStart: '2026-01-01',
          periodEnd: '2026-01-31',
          accruedAmount: isFirst ? 10440000 : 5000000,
          paidAmount: isFirst ? 4000000 : 0,
          remainingAmount: isFirst ? 6440000 : 5000000,
          grossAmount: isFirst ? 12000000 : 5750000,
          grossPaidAmount: isFirst ? 4500000 : 0,
          grossRemainingAmount: isFirst ? 7500000 : 5750000,
          lastPaidAt: isFirst ? '2026-01-20' : null,
          payouts: isFirst ? [{ id: 1, amount: 4000000, paidAt: '2026-01-20', walletId: 1, transactionId: 5001 }] : [],
        }],
        payments: isFirst ? [{
          id: 1,
          amount: 4000000,
          paidAt: '2026-01-20',
          sourceType: 'payroll',
          sourceLabel: 'Начисление',
          sourceId: 101,
          documentLabel: 'Начисление #101',
          walletId: 1,
          walletName: 'Основной кошелёк',
          transactionId: 5001,
          authorName: null,
        }] : [],
        totalsByCurrency: [{ currency: 'RUB', accrued: isFirst ? 10440000 : 5000000, paid: isFirst ? 4000000 : 0, remaining: isFirst ? 6440000 : 5000000, grossAccrued: isFirst ? 12000000 : 5750000, grossPaid: isFirst ? 4500000 : 0, grossRemaining: isFirst ? 7500000 : 5750000 }],
      });
    }
    if (method === 'GET' && pathname === '/payroll/debts') {
      return ok(route, {
        items: [
          {
            employeeId: 1,
            employeeName: 'Смирнова Анна Сергеевна',
            position: 'Главный бухгалтер',
            departmentId: 1,
            currency: 'RUB',
            sourceType: 'payroll',
            sourceLabel: 'Начисление',
            sourceId: 101,
            documentDate: '2026-01-31',
            periodStart: '2026-01-01',
            periodEnd: '2026-01-31',
            accruedAmount: 10440000,
            paidAmount: 4000000,
            remainingAmount: 6440000,
            lastPaidAt: '2026-01-20',
            payouts: [
              { id: 1, amount: 4000000, paidAt: '2026-01-20', walletId: 1, transactionId: 5001 },
            ],
          },
        ],
        totalsByCurrency: [{ currency: 'RUB', accrued: 10440000, paid: 4000000, remaining: 6440000 }],
        total: 1,
      });
    }
    const payrollHistoryMatch = pathname.match(/^\/payroll\/employees\/(\d+)\/history$/);
    if (method === 'GET' && payrollHistoryMatch) {
      const employeeId = Number(payrollHistoryMatch[1]);
      const page = Math.max(1, Number(url.searchParams.get('page') ?? '1'));
      const perPage = Math.max(1, Number(url.searchParams.get('perPage') ?? '20'));
      const allItems = [
        {
          id: 'accrual-payroll-101',
          date: '2026-01-31',
          type: 'accrual',
          amount: 10440000,
          currency: 'RUB',
          status: 'partially_paid',
          sourceType: 'payroll',
          sourceLabel: 'Начисление',
          sourceId: 101,
          document: 'Начисление ФОТ за 2026-01',
          periodStart: '2026-01-01',
          periodEnd: '2026-01-31',
          walletId: null,
          transactionId: null,
        },
        {
          id: 'payment-payroll-1',
          date: '2026-01-20',
          type: 'payment',
          amount: 4000000,
          currency: 'RUB',
          status: 'paid',
          sourceType: 'payroll',
          sourceLabel: 'Начисление',
          sourceId: 101,
          document: 'Выплата по документу: Начисление ФОТ за 2026-01',
          periodStart: '2026-01-01',
          periodEnd: '2026-01-31',
          walletId: 1,
          transactionId: 5001,
        },
      ];
      const start = (page - 1) * perPage;
      const items = allItems.slice(start, start + perPage);
      return ok(route, {
        employee: {
          id: employeeId,
          fullName: 'Смирнова Анна Сергеевна',
          position: 'Главный бухгалтер',
          departmentId: 1,
          currency: 'RUB',
          status: 'active',
        },
        totalsByCurrency: [{ currency: 'RUB', accrued: 10440000, paid: 4000000, remaining: 6440000 }],
        items,
        total: allItems.length,
        page,
        perPage,
        pages: Math.max(1, Math.ceil(allItems.length / perPage)),
      });
    }

    if (method === 'GET' && pathname === '/reports/payroll') {
      const from = url.searchParams.get('from') ?? `${payrollYearNow}-01-01`;
      const to = url.searchParams.get('to') ?? `${payrollYearNow}-12-31`;
      return ok(route, {
        from,
        to,
        baseCurrency: url.searchParams.get('baseCurrency') ?? 'RUB',
        paymentsCount: 2,
        paidCount: 1,
        calculatedCount: 1,
        gross: 30000000,
        ndfl: 3900000,
        contributions: 9000000,
        net: 26100000,
        deduction: 1100000,
        payable: 25000000,
        total: 39000000,
        totalCost: 39000000,
        byEmployee: [
          {
            employeeId: 1,
            employeeName: 'Смирнова Анна Сергеевна',
            gross: 20000000,
            ndfl: 2600000,
            contributions: 6000000,
            net: 17400000,
            deduction: 1000000,
            payable: 16400000,
            total: 26000000,
            payments: 1,
          },
          {
            employeeId: 2,
            employeeName: 'Кузнецов Дмитрий Игоревич',
            gross: 10000000,
            ndfl: 1300000,
            contributions: 3000000,
            net: 8700000,
            deduction: 100000,
            payable: 8600000,
            total: 13000000,
            payments: 1,
          },
        ],
        warnings: [],
      });
    }

    if (method === 'GET' && pathname === '/reports/income-statement') {
      if (options.reportIncomeStatementDelayMs) {
        await new Promise((resolve) => setTimeout(resolve, options.reportIncomeStatementDelayMs));
      }
      if (options.reportIncomeStatementError) {
        return json(route, 503, { status: 'failed', error_message: 'Отчёт временно недоступен' });
      }
      const override =
        typeof options.reportIncomeStatement === 'function'
          ? options.reportIncomeStatement(url)
          : options.reportIncomeStatement;
      if (override) {
        return ok(route, { ...(REPORT_DATA['/reports/income-statement'] as Record<string, unknown>), ...override });
      }
    }

    if (method === 'GET' && pathname === '/reports/customer-profitability') {
      if (options.reportCustomerProfitabilityError) {
        return json(route, 503, { status: 'failed', error_message: 'Отчёт временно недоступен' });
      }
      const override =
        typeof options.reportCustomerProfitability === 'function'
          ? options.reportCustomerProfitability(url)
          : options.reportCustomerProfitability;
      return ok(
        route,
        override ?? {
          from: url.searchParams.get('from') ?? '',
          to: url.searchParams.get('to') ?? '',
          baseCurrency: 'RUB',
          methodology: 'direct_costs_only',
          totals: { income: 0, expense: 0, margin: 0, marginPercent: null, customers: 0 },
          byCounterparty: [],
          warnings: [],
          page: Number(url.searchParams.get('page') ?? 1),
          perPage: Number(url.searchParams.get('perPage') ?? 50),
          total: 0,
          pages: 0,
        },
      );
    }

    if (method === 'GET' && pathname === '/reports/customer-cohorts') {
      if (options.reportCustomerCohortsError) {
        return json(route, 503, { status: 'failed', error_message: 'Отчёт временно недоступен' });
      }
      const override =
        typeof options.reportCustomerCohorts === 'function'
          ? options.reportCustomerCohorts(url)
          : options.reportCustomerCohorts;
      return ok(
        route,
        override ?? {
          from: url.searchParams.get('from') ?? '',
          to: url.searchParams.get('to') ?? '',
          baseCurrency: 'RUB',
          months: [],
          cohorts: [],
          warnings: [],
        },
      );
    }

    // Отчёты — объектная форма для дашборда
    if (method === 'GET' && pathname in REPORT_DATA) {
      return ok(route, REPORT_DATA[pathname]);
    }

    // DaData: настройки интеграции
    if (method === 'GET' && pathname === '/settings/dadata') {
      return ok(route, {
        configured: true,
        enabled: true,
        apiKeyConfigured: true,
        secretConfigured: true,
        suggestionsUrl: 'https://suggestions.dadata.ru/suggestions/api/4_1/rs',
        cleanerUrl: 'https://cleaner.dadata.ru/api/v1/clean',
      });
    }
    if (method === 'PATCH' && pathname === '/settings/dadata') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      return ok(route, {
        configured: Boolean(body.api_key) || true,
        enabled: body.enabled === undefined ? true : Boolean(body.enabled),
        apiKeyConfigured: true,
        secretConfigured: true,
        suggestionsUrl: typeof body.suggestions_url === 'string' ? body.suggestions_url : 'https://suggestions.dadata.ru/suggestions/api/4_1/rs',
        cleanerUrl: typeof body.cleaner_url === 'string' ? body.cleaner_url : 'https://cleaner.dadata.ru/api/v1/clean',
      });
    }

    // Bizon365: настройки, проверка подключения, статус и синхронизация
    if (method === 'GET' && pathname === '/bizon365/settings') {
      return ok(route, {
        enabled: true,
        projectId: 'bizon-project',
        tokenConfigured: true,
        lastSyncAt: '2026-12-28T10:00:00+00:00',
      });
    }
    if (method === 'PATCH' && pathname === '/bizon365/settings') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      return ok(route, {
        enabled: body.enabled === undefined ? true : Boolean(body.enabled),
        projectId: typeof body.projectId === 'string' ? body.projectId : 'bizon-project',
        tokenConfigured: true,
        lastSyncAt: '2026-12-28T10:00:00+00:00',
      });
    }
    if (method === 'POST' && pathname === '/bizon365/settings/test') {
      return ok(route, { ok: true, projects: [{ id: 'bizon-project', name: 'Учебный проект' }] });
    }
    if (method === 'GET' && pathname === '/bizon365/sync/status') {
      return ok(route, {
        enabled: true,
        tokenConfigured: true,
        projectId: 'bizon-project',
        lastSyncAt: '2026-12-28T10:00:00+00:00',
        counts: { webinars: 4, viewers: 12, orders: 3, unmatchedViewers: 1, unmatchedOrders: 1 },
      });
    }
    if (method === 'POST' && pathname === '/bizon365/sync/webinars') {
      return ok(route, { result: { created: 2, updated: 1 } });
    }

    // Salebot: настройки, проверка, webhook, маппинг этапов
    if (method === 'GET' && pathname === '/salebot/settings') {
      return ok(route, {
        enabled: true,
        apiKeyConfigured: true,
        defaultGroupId: null,
        webhookPath: '/salebot/webhook/demo-token',
        webhookUrl: 'https://finik.example.test/salebot/webhook/demo-token',
        lastSyncAt: '2026-12-28T10:00:00+00:00',
        notifyDealCreated: true,
        notifyDealStage: true,
        notifyTaskCreated: false,
        dealCreatedTemplate: 'Сделка «{title}» создана. Сумма: {amount} {currency}.',
        dealStageTemplate: 'Сделка «{title}» перешла на этап «{stage}».',
        taskCreatedTemplate: 'Новая задача: {title}. Срок: {dueDate}.',
      });
    }
    if (method === 'PATCH' && pathname === '/salebot/settings') {
      return ok(route, {
        enabled: true,
        apiKeyConfigured: true,
        defaultGroupId: null,
        webhookPath: '/salebot/webhook/demo-token',
        webhookUrl: 'https://finik.example.test/salebot/webhook/demo-token',
        lastSyncAt: '2026-12-28T10:00:00+00:00',
        notifyDealCreated: true,
        notifyDealStage: true,
        notifyTaskCreated: false,
        dealCreatedTemplate: 'Сделка «{title}» создана. Сумма: {amount} {currency}.',
        dealStageTemplate: 'Сделка «{title}» перешла на этап «{stage}».',
        taskCreatedTemplate: 'Новая задача: {title}. Срок: {dueDate}.',
      });
    }
    if (method === 'POST' && pathname === '/salebot/settings/test') {
      return ok(route, { connected: true, details: {} });
    }
    if (method === 'POST' && pathname === '/salebot/settings/rotate-webhook') {
      return ok(route, {
        webhookPath: '/salebot/webhook/new-token',
        webhookUrl: 'https://finik.example.test/salebot/webhook/new-token',
      });
    }
    if (method === 'GET' && pathname === '/salebot/stage-mappings') {
      return ok(route, []);
    }

    // Платёжный календарь и плановые платежи
    if (method === 'GET' && pathname === '/reports/payment-calendar') {
      if (options.paymentCalendarError) {
        return json(route, 503, { status: 'failed', error_message: 'Календарь временно недоступен' });
      }
      const from = url.searchParams.get('from') ?? '';
      const rows = options.paymentCalendar?.rows ?? [];
      const totals = options.paymentCalendar?.totals ?? {
        openingBalance: rows[0]?.openingBalance ?? 0,
        totalInflow: rows.reduce((sum, row) => sum + row.inflow, 0),
        totalOutflow: rows.reduce((sum, row) => sum + row.outflow, 0),
        closingBalance: rows[rows.length - 1]?.closingBalance ?? 0,
      };
      const meta = options.paymentCalendar?.meta ?? {
        openingBalanceDate: from,
        actualBalance: totals.openingBalance,
        actualBalanceDate: from,
        baseCurrency: 'RUB',
        wallets: [],
        warnings: [],
      };
      return ok(route, { rows, totals, meta });
    }
    if (method === 'GET' && pathname === '/scheduled-payments') {
      const walletId = url.searchParams.get('walletId');
      const from = url.searchParams.get('from');
      const to = url.searchParams.get('to');
      const status = url.searchParams.get('status');
      const direction = url.searchParams.get('direction');
      let rows = [...(options.scheduledPayments ?? [])];
      if (walletId) rows = rows.filter((item) => String(item.walletId ?? '') === walletId);
      if (from) rows = rows.filter((item) => String(item.dueDate ?? '') >= from);
      if (to) rows = rows.filter((item) => String(item.dueDate ?? '') <= to);
      if (status) rows = rows.filter((item) => item.status === status);
      if (direction) rows = rows.filter((item) => item.direction === direction);
      return ok(route, rows);
    }

    // UIS: настройки, внутренний номер, журнал звонков и click-to-call
    if (method === 'GET' && pathname === '/uis/me') {
      return ok(route, {
        userId: ROLE_USER_ID[role],
        extension: '101',
        employee: dealHistoryUserName,
        configured: true,
        ...(options.uisMe ?? {}),
      });
    }
    if (method === 'GET' && pathname === '/uis/settings') {
      return ok(route, {
        enabled: true,
        apiEndpoint: 'https://uis.example.test',
        tokenConfigured: true,
        webhookPath: null,
        webhookUrl: null,
        employeeMap: {},
      });
    }
    if (method === 'PATCH' && pathname === '/uis/settings') {
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      return ok(route, {
        enabled: body.enabled === undefined ? true : Boolean(body.enabled),
        apiEndpoint: typeof body.apiEndpoint === 'string' ? body.apiEndpoint : 'https://uis.example.test',
        tokenConfigured: true,
        webhookPath: null,
        webhookUrl: 'https://finik.example.test/uis/webhook/demo',
        webhookConfigured: true,
        employeeMap:body.employeeMap ?? {},
      });
    }
    if (method === 'POST' && pathname === '/uis/settings/test') {
      return ok(route, { ok: true, employees: [] });
    }
    if (method === 'GET' && pathname === '/uis/call-logs') {
      if (options.uisCallLogsError) {
        return json(route, 503, { status: 'failed', error_message: 'Журнал звонков временно недоступен' });
      }
      const dealId = url.searchParams.get('dealId');
      const counterpartyId = url.searchParams.get('counterpartyId');
      const direction = url.searchParams.get('direction');
      const status = url.searchParams.get('status');
      let rows = [...mockUisCallLogs];
      if (dealId) rows = rows.filter((call) => String(call.dealId ?? '') === dealId);
      if (counterpartyId) {
        rows = rows.filter((call) => String(call.counterpartyId ?? '') === counterpartyId);
      }
      if (direction) rows = rows.filter((call) => call.direction === direction);
      if (status) rows = rows.filter((call) => call.status === status);
      rows.sort((left, right) => {
        const byTime = String(right.startedAt ?? '').localeCompare(String(left.startedAt ?? ''));
        return byTime !== 0 ? byTime : Number(right.id ?? 0) - Number(left.id ?? 0);
      });
      const page = Math.max(1, Number(url.searchParams.get('page') ?? 1) || 1);
      const perPage = Math.min(200, Math.max(1, Number(url.searchParams.get('perPage') ?? 20) || 20));
      const total = rows.length;
      const pages = Math.max(1, Math.ceil(total / perPage));
      return ok(route, {
        items: rows.slice((page - 1) * perPage, page * perPage),
        total,
        page,
        perPage,
        pages,
      });
    }
    if (method === 'POST' && pathname === '/uis/callback') {
      if (options.uisCallbackError) {
        return json(route, 503, { status: 'failed', error_message: 'Не удалось инициировать звонок' });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const now = new Date().toISOString();
      const created = normalizeUisCallLog(
        {
          direction: 'out',
          status: 'completed',
          statusLabel: 'Завершён',
          toNumber: typeof body.toNumber === 'string' ? body.toNumber : null,
          dealId: body.dealId == null ? null : Number(body.dealId),
          counterpartyId: body.counterpartyId == null ? null : Number(body.counterpartyId),
          startedAt: now,
          endedAt: now,
          durationSeconds: 0,
          createdAt: now,
        },
        uisCallNextId,
      );
      uisCallNextId += 1;
      mockUisCallLogs.unshift(created);
      return ok(route, created);
    }

    // Wazzup: настройки и каналы для e2e вкладки «Wazzup»
    const wazzupSettings = {
      apiKeyConfigured: true,
      webhookRegistered: !options.wazzupWebhookError,
      webhookRegisteredAt: '2026-12-28T10:00:00+00:00',
      webhookUri: 'https://finik.example.test/wazzup/webhook/mJr8EJn5pv6ysni76NhxFw_VWWcRv1V3',
      webhookPath: '/wazzup/webhook/mJr8EJn5pv6ysni76NhxFw_VWWcRv1V3',
      webhookUrl: 'https://finik.example.test/wazzup/webhook/mJr8EJn5pv6ysni76NhxFw_VWWcRv1V3',
      webhookError: options.wazzupWebhookError ?? null,
      lastSyncAt: '2026-12-28T10:05:00+00:00',
    };
    const wazzupChannels = {
      items: [
        {
          id: 1,
          channelId: 'ch-whatsapp-01',
          transport: 'whatsapp',
          name: 'Основной WhatsApp',
          status: 'active',
          statusLabel: 'Подключён',
          reason: null,
          needsAttention: false,
          hasQr: false,
          createdAt: '2026-12-28T10:00:00+00:00',
          updatedAt: '2026-12-28T10:05:00+00:00',
        },
        {
          id: 2,
          channelId: 'ch-telegram-02',
          transport: 'telegram',
          name: 'Telegram-бот поддержки',
          status: 'qr',
          statusLabel: 'Требуется QR-код',
          reason: null,
          needsAttention: true,
          hasQr: true,
          createdAt: '2026-12-28T10:00:00+00:00',
          updatedAt: '2026-12-28T10:06:00+00:00',
        },
        {
          id: 3,
          channelId: 'ch-max-03',
          transport: 'max',
          name: 'MAX для заявок',
          status: 'unauthorized',
          statusLabel: 'Не авторизован',
          reason: 'Сессия истекла',
          needsAttention: true,
          hasQr: false,
          createdAt: '2026-12-28T10:00:00+00:00',
          updatedAt: '2026-12-28T10:07:00+00:00',
        },
      ],
      total: 3,
      lastSyncAt: '2026-12-28T10:05:00+00:00',
    };
    if (method === 'GET' && pathname === '/wazzup/settings') {
      return ok(route, wazzupSettings);
    }
    if (method === 'PUT' && pathname === '/wazzup/settings') {
      return ok(route, wazzupSettings);
    }
    if (method === 'GET' && pathname === '/wazzup/channels') {
      return ok(route, wazzupChannels);
    }
    if (method === 'POST' && pathname === '/wazzup/channels/sync') {
      return ok(route, wazzupChannels);
    }

    // Imbox: список, свойства, сообщения и привязка клиента для e2e
    if (method === 'GET' && pathname === '/imbox/conversations') {
      const search = (url.searchParams.get('search') ?? '').trim().toLowerCase();
      const dealId = url.searchParams.get('dealId');
      const counterpartyId = url.searchParams.get('counterpartyId');
      const contactId = url.searchParams.get('contactId');
      const filtered = mockImboxConversations
        .filter((conversation) =>
          search === ''
            ? true
            : [conversation.contactName, conversation.subject, conversation.counterpartyName].some(
                (value) => String(value ?? '').toLowerCase().includes(search),
              ),
        )
        .filter((conversation) =>
          dealId ? String(conversation.dealId ?? '') === dealId : true,
        )
        .filter((conversation) =>
          counterpartyId
            ? String(conversation.counterpartyId ?? '') === counterpartyId
            : true,
        )
        .filter((conversation) =>
          contactId ? String(conversation.contactId ?? '') === contactId : true,
        );
      return ok(route, LIST(filtered));
    }
    if (method === 'GET' && pathname === '/imbox/conversations/recent') {
      const dealId = url.searchParams.get('dealId');
      const counterpartyId = url.searchParams.get('counterpartyId');
      const contactId = url.searchParams.get('contactId');
      const rawLimit = Number(url.searchParams.get('limit') ?? 5);
      const limit = Number.isFinite(rawLimit) && rawLimit > 0 ? Math.min(rawLimit, 50) : 5;
      const rows = mockImboxConversations
        .filter((conversation) =>
          dealId ? String(conversation.dealId ?? '') === dealId : true,
        )
        .filter((conversation) =>
          counterpartyId
            ? String(conversation.counterpartyId ?? '') === counterpartyId
            : true,
        )
        .filter((conversation) =>
          contactId ? String(conversation.contactId ?? '') === contactId : true,
        )
        .slice()
        .sort((left, right) =>
          String(right.lastMessageAt ?? '').localeCompare(String(left.lastMessageAt ?? '')),
        )
        .slice(0, limit);
      return ok(route, rows);
    }
    const imboxMessagesMatch = pathname.match(/^\/imbox\/conversations\/(\d+)\/messages$/);
    if (method === 'GET' && imboxMessagesMatch) {
      const conversationId = Number(imboxMessagesMatch[1]);
      let items = mockImboxMessages.filter(
        (message) => Number(message.conversationId) === conversationId,
      );
      const beforeId = url.searchParams.get('beforeId');
      if (beforeId !== null) {
        items = items.filter((message) => Number(message.id) < Number(beforeId));
      }
      items.sort((left, right) => Number(left.id) - Number(right.id));
      const rawLimit = Number(url.searchParams.get('limit') ?? '50');
      const limit = Number.isFinite(rawLimit) && rawLimit > 0 ? Math.min(rawLimit, 100) : 50;
      return ok(route, items.slice(-limit));
    }
    const imboxParticipantsMatch = pathname.match(/^\/imbox\/conversations\/(\d+)\/participants$/);
    if (method === 'GET' && imboxParticipantsMatch) {
      const conversationId = Number(imboxParticipantsMatch[1]);
      return ok(
        route,
        mockImboxParticipants.filter(
          (participant) =>
            participant.conversationId == null ||
            Number(participant.conversationId) === conversationId,
        ),
      );
    }
    const imboxConversationMatch = pathname.match(/^\/imbox\/conversations\/(\d+)$/);
    if (method === 'GET' && imboxConversationMatch) {
      const conversationId = Number(imboxConversationMatch[1]);
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      return conversation
        ? ok(route, conversation)
        : json(route, 404, { status: 'failed', error_message: 'Conversation not found.' });
    }
    const imboxReadMatch = pathname.match(/^\/imbox\/conversations\/(\d+)\/read$/);
    if (method === 'POST' && imboxReadMatch) {
      const conversationId = Number(imboxReadMatch[1]);
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      if (conversation) conversation.unreadCount = 0;
      return ok(route, null);
    }
    const imboxStatusMatch = pathname.match(/^\/imbox\/conversations\/(\d+)\/status$/);
    if (method === 'PATCH' && imboxStatusMatch) {
      const conversationId = Number(imboxStatusMatch[1]);
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      if (!conversation) {
        return json(route, 404, { status: 'failed', error_message: 'Conversation not found.' });
      }
      const status = String(body.status ?? conversation.status ?? 'open');
      const labels: Record<string, string> = {
        open: 'Открыто',
        needs_reply: 'Требует ответа',
        no_reply_needed: 'Не требует ответа',
        closed: 'Закрыто',
      };
      conversation.status = status;
      conversation.statusLabel = labels[status] ?? status;
      return ok(route, conversation);
    }
    const imboxResponsibleMatch = pathname.match(
      /^\/imbox\/conversations\/(\d+)\/responsible$/,
    );
    if (method === 'PATCH' && imboxResponsibleMatch) {
      const conversationId = Number(imboxResponsibleMatch[1]);
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      if (!conversation) {
        return json(route, 404, { status: 'failed', error_message: 'Conversation not found.' });
      }
      const raw = body.responsibleUserId;
      if (raw !== null && (typeof raw !== 'number' || !Number.isInteger(raw) || raw < 1)) {
        return json(route, 422, {
          status: 'failed',
          error_message: 'Field "responsibleUserId" must be a positive integer or null.',
        });
      }
      conversation.responsibleUserId = raw;
      return ok(route, conversation);
    }
    const imboxFavoriteMatch = pathname.match(/^\/imbox\/conversations\/(\d+)\/favorite$/);
    if (method === 'PATCH' && imboxFavoriteMatch) {
      const conversationId = Number(imboxFavoriteMatch[1]);
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      if (conversation) conversation.isFavorite = Boolean(body.isFavorite);
      return conversation
        ? ok(route, conversation)
        : json(route, 404, { status: 'failed', error_message: 'Conversation not found.' });
    }
    const imboxLinkMatch = pathname.match(/^\/imbox\/conversations\/(\d+)\/link$/);
    if (method === 'POST' && imboxLinkMatch) {
      const conversationId = Number(imboxLinkMatch[1]);
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      if (!conversation) {
        return json(route, 404, { status: 'failed', error_message: 'Conversation not found.' });
      }
      const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
      const entityType = String(body.entityType ?? '');
      const entityId = Number(body.entityId ?? 0);
      if (entityType === 'contact') {
        const contact = mockContacts.find((item) => item.id === entityId);
        if (!contact) {
          return json(route, 404, { status: 'failed', error_message: 'Contact not found.' });
        }
        conversation.contactId = contact.id;
        conversation.contactName = contact.fullName;
        if (contact.counterpartyId != null) {
          conversation.counterpartyId = contact.counterpartyId;
          const counterparty = mockCounterparties.find(
            (item) => item.id === Number(contact.counterpartyId),
          );
          conversation.counterpartyName = counterparty?.name ?? null;
        }
      } else if (entityType === 'counterparty') {
        conversation.counterpartyId = entityId;
        const counterparty = mockCounterparties.find((item) => item.id === entityId);
        conversation.counterpartyName = counterparty?.name ?? null;
      } else if (entityType === 'deal') {
        conversation.dealId = entityId;
        conversation.dealTitle = `Сделка #${entityId}`;
      }
      return ok(route, conversation);
    }
    const imboxUnlinkMatch = pathname.match(
      /^\/imbox\/conversations\/(\d+)\/link\/(deal|contact|counterparty)$/,
    );
    if (method === 'DELETE' && imboxUnlinkMatch) {
      const conversationId = Number(imboxUnlinkMatch[1]);
      const entityType = imboxUnlinkMatch[2];
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      if (conversation) {
        if (entityType === 'contact') {
          conversation.contactId = null;
          conversation.contactName = null;
        } else if (entityType === 'counterparty') {
          conversation.counterpartyId = null;
          conversation.counterpartyName = null;
        } else if (entityType === 'deal') {
          conversation.dealId = null;
          conversation.dealTitle = null;
        }
      }
      return ok(route, null);
    }
    if (method === 'POST' && pathname === '/wazzup/message') {
      const body = (request.postDataJSON() ?? {}) as {
        conversationId?: number;
        text?: string;
        crmMessageId?: string;
      };
      const conversationId = Number(body.conversationId ?? 0);
      const conversation = mockImboxConversations.find(
        (item) => Number(item.id) === conversationId,
      );
      if (!conversation) {
        return json(route, 404, { status: 'failed', error_message: 'Conversation not found.' });
      }
      const createdAt = new Date().toISOString();
      const created = {
        id: imboxMessageNextId++,
        conversationId,
        externalMessageId: `local-${body.crmMessageId ?? createdAt}`,
        direction: 'out',
        directionLabel: 'Исходящее',
        senderType: 'user',
        senderTypeLabel: 'Сотрудник',
        senderName:
          role === 'admin' ? 'Абрамов Алексей' : role === 'manager' ? 'Борисов Борис' : 'Волков Виктор',
        senderAvatarUrl: null,
        text: body.text ?? '',
        mediaUrl: null,
        mediaType: null,
        mediaMetadata: null,
        attachments: [],
        deliveryStatus: 'sent',
        createdAt,
        readAt: null,
        isRead: false,
        updatedAt: null,
      };
      mockImboxMessages.push(created);
      conversation.lastMessageAt = createdAt;
      conversation.lastMessagePreview = created.text;
      return ok(route, { messageId: created.id, status: 'sent' });
    }

    // Настройки — in-memory состояние, если задано options.settings
    if (method === 'GET' && pathname === '/settings') {
      return ok(route, mockSettings);
    }
    const settingMatch = pathname.match(/^\/settings\/(.+)$/);
    if (settingMatch) {
      const key = decodeURIComponent(settingMatch[1]);
      const index = mockSettings.findIndex((setting) => setting.key === key);
      if (method === 'GET') {
        return index === -1 ? json(route, 404, { status: 'failed', error_message: 'Setting not found.' }) : ok(route, mockSettings[index]);
      }
      if (method === 'PATCH') {
        const body = (request.postDataJSON() ?? {}) as Record<string, unknown>;
        if (index !== -1) {
          mockSettings[index] = { ...mockSettings[index], value: body.value };
          return ok(route, mockSettings[index]);
        }
        return json(route, 404, { status: 'failed', error_message: 'Setting not found.' });
      }
      if (method === 'DELETE') {
        if (index !== -1) {
          mockSettings[index] = { ...mockSettings[index], value: mockSettings[index].default };
          return ok(route, mockSettings[index]);
        }
        return json(route, 404, { status: 'failed', error_message: 'Setting not found.' });
      }
    }

    // PUT/POST-мутации — без особых правил
    if (method !== 'GET') {
      return ok(route, []);
    }

    // Остальные GET — пустой постраничный список
    return ok(route, LIST());
  });
}

/** Запрос, который будет ждать и перехватывать следующий вызов. */
export interface WaitedRequest {
  fulfilled: Promise<void>;
  url: () => string;
  method: () => string;
  postData: () => string | null;
}

/** Регистрирует ожидание вызова эндпоинта по подстроке пути (для ассертов). */
export async function waitForApiCall(page: Page, pathPart: string): Promise<WaitedRequest> {
  let resolveFulfilled!: () => void;
  const fulfilled = new Promise<void>((resolve) => {
    resolveFulfilled = resolve;
  });
  const captured: WaitedRequest = {
    fulfilled,
    url: () => '',
    method: () => '',
    postData: () => null,
  };
  await page.route(
    `**/finik-api/**${pathPart}**`,
    async (route) => {
      captured.url = () => route.request().url();
      captured.method = () => route.request().method();
      captured.postData = () => route.request().postData();
      resolveFulfilled();
      // передать запрос следующему обработчику (installApiMock), не прерывая сеть
      await route.fallback();
    },
    { times: 1 },
  );
  return captured;
}