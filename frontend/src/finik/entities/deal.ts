/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';
import type { TaskStageRef } from './task-stage';
import { taskTypeRefFromApi, type TaskTypeRef } from './task-type';

export type DealStatus = 'open' | 'won' | 'lost';
export type DealStageGroup = DealStatus;

export interface DealStage {
  id: number;
  pipelineId: number;
  name: string;
  sortOrder: number;
  color: string | null;
  group: DealStageGroup;
  dealsCount?: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface DealPipeline {
  id: number;
  name: string;
  isDefault: boolean;
  sortOrder: number;
  autoWonStageId: number | null;
  autoLostStageId: number | null;
  dealsCount: number;
  stages: DealStage[];
  createdAt?: string;
  updatedAt?: string | null;
}

export interface DealType {
  id: number;
  name: string;
  color: string | null;
  sortOrder: number;
  isActive: boolean;
  usageCount: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface DealTag {
  id: number;
  name: string;
  color: string | null;
  sortOrder: number;
  isActive: boolean;
  usageCount: number;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface DealCounterpartyRef {
  id: number;
  name: string;
  phone: string | null;
  email: string | null;
}

export interface DealUserRef {
  id: number;
  name: string;
}

export interface DealProjectRef {
  id: number;
  name: string;
  code: string | null;
}

export interface DealContractRef {
  id: number;
  number: string;
  signedAt: string;
  amount: number;
  currency: string;
  subject: string | null;
  status: string;
}

export interface Deal {
  id: number;
  externalId: string | null;
  title: string;
  description: string | null;
  amount: Kopecks;
  currency: string;
  pipelineId: number;
  stageId: number;
  typeId: number | null;
  counterpartyId: number | null;
  responsibleId: number | null;
  projectId: number | null;
  contractId: number | null;
  contactId: number | null;
  legalEntityId: number | null;
  warehouseId?: number | null;
  stockWrittenOffAt?: string | null;
  status: DealStatus;
  closedAt: string | null;
  automationPaused: boolean;
  dueDate: string | null;
  createdAt: string;
  updatedAt: string | null;
  deletedAt: string | null;
  pipeline: DealPipeline | null;
  stage: DealStage | null;
  type: DealType | null;
  tags: DealTag[];
  counterparty: DealCounterpartyRef | null;
  responsible: DealUserRef | null;
  project: DealProjectRef | null;
  contract: DealContractRef | null;
  /** Карта `{code: value}`; приходит только из `GET /deals/{id}`. */
  customFields: Record<string, unknown>;
}

export interface DealStageTotal {
  stageId: number;
  currency: string;
  amount: Kopecks;
  count: number;
}

export interface DealKanbanColumn {
  stage: DealStage;
  totals: DealStageTotal[];
  convertedTotal: Kopecks;
  conversionComplete: boolean;
  missingRates: string[];
  /** Всего сделок в стадии (не только загруженная страница). */
  total: number;
  deals: Deal[];
}

export interface DealKanban {
  pipeline: DealPipeline;
  stages: DealKanbanColumn[];
  totals: DealStageTotal[];
  convertedTotal: Kopecks;
  conversionComplete: boolean;
  missingRates: string[];
}

export interface DealListFilters {
  pipelineId?: number | null;
  stageId?: number | null;
  typeId?: number | null;
  tagId?: number | null;
  responsibleId?: number | null;
  /** Alias of responsibleId, accepted by the API. */
  responsibleUserId?: number | null;
  counterpartyId?: number | null;
  /** Основной контакт сделки (`deals.contact_id`). */
  contactId?: number | null;
  legalEntityId?: number | null;
  status?: DealStatus | null;
  search?: string;
  /** Only deals updated within the last 30 days. */
  fresh?: boolean;
  /** Only deals where the current user is responsible. */
  mine?: boolean;
  /** Explicit lower bound for updated_at (Y-m-d). */
  updatedFrom?: string | null;
  includeDeleted?: boolean;
  page?: number;
  perPage?: number;
  sort?: string | null;
}

export interface DealCreatePayload {
  title: string;
  pipelineId: number;
  stageId?: number | null;
  amount?: Kopecks;
  currency?: string;
  description?: string | null;
  typeId?: number | null;
  counterpartyId?: number | null;
  contactId?: number | null;
  responsibleId?: number | null;
  projectId?: number | null;
  contractId?: number | null;
  legalEntityId?: number | null;
  warehouseId?: number | null;
  dueDate?: string | null;
  externalId?: string | null;
  tags?: number[];
  customFields?: Record<string, unknown>;
}

export interface DealUpdatePayload extends Partial<Omit<DealCreatePayload, 'title'>> {
  title?: string;
  automationPaused?: boolean;
}

export type DealBulkAction =
  | 'move_stage'
  | 'move_pipeline'
  | 'assign'
  | 'change_type'
  | 'add_tags'
  | 'remove_tags'
  | 'delete'
  | 'restore';

export interface DealBulkPayload {
  action: DealBulkAction;
  ids: number[];
  stageId?: number;
  fromStageId?: number;
  pipelineId?: number;
  responsibleId?: number | null;
  typeId?: number | null;
  tagIds?: number[];
}

export interface DealBulkResult {
  applied: number;
  skipped: number;
  errors: Array<{ id: number; message: string }>;
  updated: Deal[];
}

export interface DealComment {
  id: number;
  dealId: number;
  content: string;
  authorId: number | null;
  createdAt: string;
}

export interface DealFeedTask {
  type: 'task';
  id: number;
  title: string;
  description: string | null;
  status: string;
  stageId?: number | null;
  stage?: TaskStageRef | null;
  priority: string;
  dueDate: string | null;
  completedAt: string | null;
  assigneeId: number | null;
  authorId: number | null;
  entityType: string | null;
  entityId: number | null;
  /** Тип задачи: аддитивные поля ленты (`type` — признак элемента). */
  taskTypeId?: number | null;
  taskType?: TaskTypeRef | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface DealPostingLine {
  id: number;
  entryId: number;
  accountId: number;
  accountCode: string | null;
  accountName: string | null;
  debit: Kopecks;
  credit: Kopecks;
  amount: Kopecks;
  currency: string;
  memo: string | null;
  counterpartyId: number | null;
  dealId: number | null;
  createdAt: string;
}

export interface DealPosting {
  id: number;
  entryDate: string;
  description: string | null;
  sourceEntityType: string | null;
  sourceEntityId: number | null;
  eventType: string;
  dealId: number | null;
  status: string;
  errorMessage: string | null;
  postedAt: string | null;
  reversalOfId: number | null;
  createdBy: number | null;
  createdAt: string;
  updatedAt: string | null;
  lines: DealPostingLine[];
}

export interface DealFeedCounts {
  tasks: number;
  documents: number;
  invoices: number;
  comments: number;
  postings: number;
}

export interface DealFeed {
  tasks: DealFeedTask[];
  documents: Array<Record<string, unknown> & { type: 'document'; id: number; number?: string; kind?: string; status?: string }>;
  invoices: Array<Record<string, unknown> & { type: 'invoice'; id: number; number?: string }>;
  comments: Array<DealComment & { type: 'comment' }>;
  postings: Array<DealPosting & { type: 'posting' }>;
  counts: DealFeedCounts;
}

export interface DealAutomationPreviewItem {
  dealId: number;
  title: string;
  invoiceId: number;
  invoiceNumber: string;
  daysOverdue: number;
  remainingAmount: Kopecks;
  currency: string;
}

export interface DealAutomationPreview {
  items: DealAutomationPreviewItem[];
  total: number;
}

export interface DealImportResult {
  imported: number;
  skipped: number;
  errors: string[];
}

/** Ответ импорта сделок из 1С. */
export interface DealOneCImportResult extends DealImportResult {
  updated: number;
}

export interface DealExportFilters {
  pipelineId?: number | null;
  stageId?: number | null;
  typeId?: number | null;
  tagId?: number | null;
  responsibleId?: number | null;
  counterpartyId?: number | null;
  status?: DealStatus | null;
  search?: string;
}

export const DEAL_STATUS_LABELS: Record<DealStatus, string> = {
  open: 'В работе',
  won: 'Успех',
  lost: 'Провал',
};

export const DEAL_STATUS_THEMES: Record<DealStatus, 'info' | 'success' | 'danger'> = {
  open: 'info',
  won: 'success',
  lost: 'danger',
};

export const DEAL_STAGE_GROUP_LABELS: Record<DealStageGroup, string> = {
  open: 'В работе',
  won: 'Успех',
  lost: 'Провал',
};

export const DEAL_STAGE_GROUPS: DealStageGroup[] = ['open', 'won', 'lost'];

export const DEAL_BULK_ACTION_LABELS: Record<DealBulkAction, string> = {
  move_stage: 'Сменить стадию',
  move_pipeline: 'Перенести в воронку',
  assign: 'Назначить ответственного',
  change_type: 'Сменить тип',
  add_tags: 'Добавить теги',
  remove_tags: 'Убрать теги',
  delete: 'Удалить',
  restore: 'Восстановить',
};

function asNumber(value: unknown): number {
  return typeof value === 'number' ? value : Number(value);
}

function asNullableNumber(value: unknown): number | null {
  return value === null || value === undefined || value === '' ? null : asNumber(value);
}

function asNullableString(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null;
}

export function dealStageFromApi(raw: Record<string, unknown>): DealStage {
  return {
    id: asNumber(raw.id),
    pipelineId: asNumber(raw.pipelineId),
    name: String(raw.name ?? ''),
    sortOrder: asNumber(raw.sortOrder ?? 0),
    color: asNullableString(raw.color),
    group: (raw.group as DealStageGroup) ?? 'open',
    dealsCount: raw.dealsCount === undefined ? undefined : asNumber(raw.dealsCount),
    createdAt: raw.createdAt as string | undefined,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

export function dealPipelineFromApi(raw: Record<string, unknown>): DealPipeline {
  return {
    id: asNumber(raw.id),
    name: String(raw.name ?? ''),
    isDefault: Boolean(raw.isDefault),
    sortOrder: asNumber(raw.sortOrder ?? 0),
    autoWonStageId: asNullableNumber(raw.autoWonStageId),
    autoLostStageId: asNullableNumber(raw.autoLostStageId),
    dealsCount: asNumber(raw.dealsCount ?? 0),
    stages: Array.isArray(raw.stages)
      ? raw.stages.map((stage) => dealStageFromApi(stage as Record<string, unknown>))
      : [],
    createdAt: raw.createdAt as string | undefined,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

export function dealTypeFromApi(raw: Record<string, unknown>): DealType {
  return {
    id: asNumber(raw.id),
    name: String(raw.name ?? ''),
    color: asNullableString(raw.color),
    sortOrder: asNumber(raw.sortOrder ?? 0),
    isActive: Boolean(raw.isActive),
    usageCount: asNumber(raw.usageCount ?? 0),
    createdAt: raw.createdAt as string | undefined,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

export function dealTagFromApi(raw: Record<string, unknown>): DealTag {
  return {
    id: asNumber(raw.id),
    name: String(raw.name ?? ''),
    color: asNullableString(raw.color),
    sortOrder: asNumber(raw.sortOrder ?? 0),
    isActive: Boolean(raw.isActive),
    usageCount: asNumber(raw.usageCount ?? 0),
    createdAt: raw.createdAt as string | undefined,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

export function dealFromApi(raw: Record<string, unknown>): Deal {
  const pipeline = raw.pipeline ? dealPipelineFromApi(raw.pipeline as Record<string, unknown>) : null;
  return {
    id: asNumber(raw.id),
    externalId: asNullableString(raw.externalId),
    title: String(raw.title ?? ''),
    description: asNullableString(raw.description),
    amount: asKopecks(asNumber(raw.amount ?? 0)),
    currency: String(raw.currency ?? 'RUB'),
    pipelineId: asNumber(raw.pipelineId),
    stageId: asNumber(raw.stageId),
    typeId: asNullableNumber(raw.typeId),
    counterpartyId: asNullableNumber(raw.counterpartyId),
    contactId: asNullableNumber(raw.contactId),
    responsibleId: asNullableNumber(raw.responsibleId),
    projectId: asNullableNumber(raw.projectId),
    contractId: asNullableNumber(raw.contractId),
    legalEntityId: asNullableNumber(raw.legalEntityId),
    warehouseId: asNullableNumber(raw.warehouseId),
    stockWrittenOffAt: asNullableString(raw.stockWrittenOffAt),
    status: (raw.status as DealStatus) ?? 'open',
    closedAt: asNullableString(raw.closedAt),
    automationPaused: Boolean(raw.automationPaused),
    dueDate: asNullableString(raw.dueDate),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: asNullableString(raw.updatedAt),
    deletedAt: asNullableString(raw.deletedAt),
    pipeline,
    stage: raw.stage ? dealStageFromApi(raw.stage as Record<string, unknown>) : null,
    type: raw.type ? dealTypeFromApi(raw.type as Record<string, unknown>) : null,
    tags: Array.isArray(raw.tags)
      ? raw.tags.map((tag) => dealTagFromApi(tag as Record<string, unknown>))
      : [],
    counterparty: raw.counterparty
      ? {
          id: asNumber((raw.counterparty as Record<string, unknown>).id),
          name: String((raw.counterparty as Record<string, unknown>).name ?? ''),
          phone: asNullableString((raw.counterparty as Record<string, unknown>).phone),
          email: asNullableString((raw.counterparty as Record<string, unknown>).email),
        }
      : null,
    responsible: raw.responsible
      ? {
          id: asNumber((raw.responsible as Record<string, unknown>).id),
          name: String((raw.responsible as Record<string, unknown>).name ?? ''),
        }
      : null,
    project: raw.project
      ? {
          id: asNumber((raw.project as Record<string, unknown>).id),
          name: String((raw.project as Record<string, unknown>).name ?? ''),
          code: asNullableString((raw.project as Record<string, unknown>).code),
        }
      : null,
    contract: raw.contract
      ? {
          id: asNumber((raw.contract as Record<string, unknown>).id),
          number: String((raw.contract as Record<string, unknown>).number ?? ''),
          signedAt: String((raw.contract as Record<string, unknown>).signedAt ?? ''),
          amount: asNumber((raw.contract as Record<string, unknown>).amount ?? 0),
          currency: String((raw.contract as Record<string, unknown>).currency ?? 'RUB'),
          subject: asNullableString((raw.contract as Record<string, unknown>).subject),
          status: String((raw.contract as Record<string, unknown>).status ?? ''),
        }
      : null,
    customFields:
      raw.customFields !== null &&
      typeof raw.customFields === 'object' &&
      !Array.isArray(raw.customFields)
        ? (raw.customFields as Record<string, unknown>)
        : {},
  };
}

export function dealStageTotalFromApi(raw: Record<string, unknown>): DealStageTotal {
  return {
    stageId: asNumber(raw.stageId),
    currency: String(raw.currency ?? 'RUB'),
    amount: asKopecks(asNumber(raw.amount ?? 0)),
    count: asNumber(raw.count ?? 0),
  };
}

export function dealKanbanFromApi(raw: Record<string, unknown>): DealKanban {
  return {
    pipeline: dealPipelineFromApi(raw.pipeline as Record<string, unknown>),
    stages: Array.isArray(raw.stages)
      ? raw.stages.map((column) => {
          const data = column as Record<string, unknown>;
          const totals = Array.isArray(data.totals)
            ? data.totals.map((total) => dealStageTotalFromApi(total as Record<string, unknown>))
            : [];
          const deals = Array.isArray(data.deals)
            ? data.deals.map((deal) => dealFromApi(deal as Record<string, unknown>))
            : [];
          return {
            stage: dealStageFromApi(data.stage as Record<string, unknown>),
            totals,
            convertedTotal: asKopecks(asNumber(data.convertedTotal ?? 0)),
            conversionComplete: Boolean(data.conversionComplete),
            missingRates: Array.isArray(data.missingRates) ? data.missingRates.map(String) : [],
            // Старый бэкенд не присылал total: считаем по totals/загруженным сделкам.
            total: data.total === undefined
              ? (totals.length > 0 ? totals.reduce((sum, total) => sum + total.count, 0) : deals.length)
              : asNumber(data.total),
            deals,
          };
        })
      : [],
    totals: Array.isArray(raw.totals)
      ? raw.totals.map((total) => dealStageTotalFromApi(total as Record<string, unknown>))
      : [],
    convertedTotal: asKopecks(asNumber(raw.convertedTotal ?? 0)),
    conversionComplete: Boolean(raw.conversionComplete),
    missingRates: Array.isArray(raw.missingRates) ? raw.missingRates.map(String) : [],
  };
}

export function dealCommentFromApi(raw: Record<string, unknown>): DealComment {
  return {
    id: asNumber(raw.id),
    dealId: asNumber(raw.dealId),
    content: String(raw.content ?? ''),
    authorId: asNullableNumber(raw.authorId),
    createdAt: String(raw.createdAt ?? ''),
  };
}

export function dealPostingFromApi(raw: Record<string, unknown>): DealPosting {
  return {
    id: asNumber(raw.id),
    entryDate: String(raw.entryDate ?? ''),
    description: asNullableString(raw.description),
    sourceEntityType: asNullableString(raw.sourceEntityType),
    sourceEntityId: asNullableNumber(raw.sourceEntityId),
    eventType: String(raw.eventType ?? ''),
    dealId: asNullableNumber(raw.dealId),
    status: String(raw.status ?? ''),
    errorMessage: asNullableString(raw.errorMessage),
    postedAt: asNullableString(raw.postedAt),
    reversalOfId: asNullableNumber(raw.reversalOfId),
    createdBy: asNullableNumber(raw.createdBy),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: asNullableString(raw.updatedAt),
    lines: Array.isArray(raw.lines)
      ? raw.lines.map((line) => {
          const data = line as Record<string, unknown>;
          return {
            id: asNumber(data.id),
            entryId: asNumber(data.entryId),
            accountId: asNumber(data.accountId),
            accountCode: asNullableString(data.accountCode),
            accountName: asNullableString(data.accountName),
            debit: asKopecks(asNumber(data.debit ?? 0)),
            credit: asKopecks(asNumber(data.credit ?? 0)),
            amount: asKopecks(asNumber(data.amount ?? 0)),
            currency: String(data.currency ?? 'RUB'),
            memo: asNullableString(data.memo),
            counterpartyId: asNullableNumber(data.counterpartyId),
            dealId: asNullableNumber(data.dealId),
            createdAt: String(data.createdAt ?? ''),
          };
        })
      : [],
  };
}

export function dealFeedTaskFromApi(raw: Record<string, unknown>): DealFeedTask {
  return {
    type: 'task',
    id: asNumber(raw.id),
    title: String(raw.title ?? ''),
    description: asNullableString(raw.description),
    status: String(raw.status ?? 'todo'),
    priority: String(raw.priority ?? 'normal'),
    dueDate: asNullableString(raw.dueDate),
    completedAt: asNullableString(raw.completedAt),
    assigneeId: asNullableNumber(raw.assigneeId),
    authorId: asNullableNumber(raw.authorId),
    entityType: asNullableString(raw.entityType),
    entityId: asNullableNumber(raw.entityId),
    taskTypeId: asNullableNumber(raw.taskTypeId),
    taskType: taskTypeRefFromApi(raw.taskType),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: asNullableString(raw.updatedAt),
  };
}

export function dealFeedFromApi(raw: Record<string, unknown>): DealFeed {
  return {
    tasks: Array.isArray(raw.tasks) ? raw.tasks.map((task) => dealFeedTaskFromApi(task as Record<string, unknown>)) : [],
    documents: Array.isArray(raw.documents) ? (raw.documents as DealFeed['documents']) : [],
    invoices: Array.isArray(raw.invoices) ? (raw.invoices as DealFeed['invoices']) : [],
    comments: Array.isArray(raw.comments)
      ? raw.comments.map((comment) => {
          const data = comment as Record<string, unknown>;
          return { ...dealCommentFromApi(data), type: 'comment' as const };
        })
      : [],
    postings: Array.isArray(raw.postings)
      ? raw.postings.map((posting) => {
          const data = posting as Record<string, unknown>;
          return { ...dealPostingFromApi(data), type: 'posting' as const };
        })
      : [],
    counts: {
      tasks: Number((raw.counts as Record<string, unknown> | undefined)?.tasks ?? 0),
      documents: Number((raw.counts as Record<string, unknown> | undefined)?.documents ?? 0),
      invoices: Number((raw.counts as Record<string, unknown> | undefined)?.invoices ?? 0),
      comments: Number((raw.counts as Record<string, unknown> | undefined)?.comments ?? 0),
      postings: Number((raw.counts as Record<string, unknown> | undefined)?.postings ?? 0),
    },
  };
}


export interface DealItem {
  id: number;
  dealId: number;
  productId: number | null;
  name: string;
  unit: string;
  quantity: string;
  price: Kopecks;
  /** База строки (quantity × price), копейки; аддитивное поле ответа. */
  subtotal?: Kopecks;
  /** Скидка по позиции, % (0..100); аддитивное поле, по умолчанию 0. */
  discountPercent: number;
  /** Скидка по позиции в копейках; аддитивное поле. */
  discountAmount?: Kopecks;
  /** Итоговая сумма строки после скидки (НДС включён), копейки. */
  amount: Kopecks;
  /** Алиас итоговой суммы строки (аддитивное поле ответа). */
  totalAmount?: Kopecks;
  vatRate: number | null;
  vatAmount: Kopecks;
  sortOrder: number;
  source: 'manual' | 'amocrm';
  externalId: string | null;
  createdAt: string;
  updatedAt: string | null;
}

/** Тело позиции для POST/PATCH/PUT /deals/{id}/items. */
export interface DealItemPayload {
  name: string;
  quantity: string;
  price: Kopecks;
  unit?: string;
  productId?: number | null;
  vatRate?: number | null;
  sortOrder?: number;
  /** Скидка по позиции, % (0..100). Аддитивное поле. */
  discountPercent?: number;
}

function normalizeDealItemPercent(value: unknown): number {
  const parsed = typeof value === 'number' ? value : Number(value);
  if (!Number.isFinite(parsed)) return 0;
  return Math.min(100, Math.max(0, Math.trunc(parsed)));
}

export function dealItemFromApi(raw: Record<string, unknown>): DealItem {
  const amount = asKopecks(asNumber(raw.amount ?? 0));
  const subtotal =
    raw.subtotal == null ? amount : asKopecks(asNumber(raw.subtotal ?? amount));
  const discountPercent = normalizeDealItemPercent(raw.discountPercent);
  const discountAmount =
    raw.discountAmount == null ? asKopecks(0) : asKopecks(asNumber(raw.discountAmount ?? 0));
  const totalAmount =
    raw.totalAmount == null ? amount : asKopecks(asNumber(raw.totalAmount ?? amount));

  return {
    id: asNumber(raw.id),
    dealId: asNumber(raw.dealId),
    productId: raw.productId == null ? null : asNumber(raw.productId),
    name: String(raw.name ?? ''),
    unit: String(raw.unit ?? 'шт'),
    quantity: String(raw.quantity ?? '0'),
    price: asKopecks(asNumber(raw.price ?? 0)),
    subtotal,
    discountPercent,
    discountAmount,
    amount,
    totalAmount,
    vatRate: raw.vatRate == null ? null : asNumber(raw.vatRate),
    vatAmount: asKopecks(asNumber(raw.vatAmount ?? 0)),
    sortOrder: asNumber(raw.sortOrder ?? 0),
    source: raw.source === 'amocrm' ? 'amocrm' : 'manual',
    externalId: raw.externalId == null ? null : String(raw.externalId),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: raw.updatedAt == null ? null : String(raw.updatedAt),
  };
}

export function dealAutomationPreviewFromApi(raw: Record<string, unknown>): DealAutomationPreview {
  return {
    items: Array.isArray(raw.items)
      ? raw.items.map((item) => {
          const data = item as Record<string, unknown>;
          return {
            dealId: asNumber(data.dealId),
            title: String(data.title ?? ''),
            invoiceId: asNumber(data.invoiceId),
            invoiceNumber: String(data.invoiceNumber ?? ''),
            daysOverdue: asNumber(data.daysOverdue ?? 0),
            remainingAmount: asKopecks(asNumber(data.remainingAmount ?? 0)),
            currency: String(data.currency ?? 'RUB'),
          };
        })
      : [],
    total: asNumber(raw.total ?? 0),
  };
}

/** Идентификатор шаблона DOCX из `document.extra`. */
export function dealDocumentTemplateId(extra: Record<string, unknown> | null | undefined): number | null {
  if (!extra) return null;
  const raw = extra['template_id'] ?? extra['templateId'];
  const value = typeof raw === 'number' ? raw : Number(raw);
  return Number.isInteger(value) && value > 0 ? value : null;
}
