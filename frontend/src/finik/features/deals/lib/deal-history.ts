/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AuditLog } from '../../../entities/audit';
import {
  DEAL_STATUS_LABELS,
  type Deal,
  type DealPipeline,
  type DealStage,
  type DealStatus,
  type DealTag,
  type DealType,
} from '../../../entities/deal';
import { DOCUMENT_KIND_LABELS, type DocumentKind } from '../../../entities/document';
import type { CurrencyCode } from '../../../entities/currency';
import { formatDateRu } from '../../../shared/lib/date';
import type { Kopecks } from '../../../shared/lib/money';
import { formatDealAmount } from '../ui/deal-money';
import { formatHistoryDateTime } from './deal-history-time';

export type DealHistoryEventType =
  | 'create'
  | 'update'
  | 'stage'
  | 'comment'
  | 'task'
  | 'document'
  | 'invoice'
  | 'payment'
  | 'approval'
  | 'system';

export const DEAL_HISTORY_TYPE_LABELS: Record<DealHistoryEventType, string> = {
  create: 'Создание',
  update: 'Изменение',
  stage: 'Стадия',
  comment: 'Комментарий',
  task: 'Задача',
  document: 'Документ',
  invoice: 'Счёт',
  payment: 'Платёж',
  approval: 'Согласование',
  system: 'Системное',
};

export const DEAL_HISTORY_TYPE_THEMES: Record<
  DealHistoryEventType,
  'normal' | 'info' | 'success' | 'warning' | 'danger' | 'utility'
> = {
  create: 'success',
  update: 'info',
  stage: 'warning',
  comment: 'normal',
  task: 'normal',
  document: 'utility',
  invoice: 'info',
  payment: 'success',
  approval: 'success',
  system: 'normal',
};

export const DEAL_HISTORY_TYPE_ORDER: DealHistoryEventType[] = [
  'create',
  'update',
  'stage',
  'comment',
  'task',
  'document',
  'invoice',
  'payment',
  'approval',
  'system',
];

export const ROLE_LABELS: Record<string, string> = {
  admin: 'Администратор',
  manager: 'Менеджер',
  accountant: 'Бухгалтер',
};

export interface DealHistoryDetail {
  label: string;
  oldText?: string;
  newText?: string;
  value?: string;
  added?: string[];
  removed?: string[];
}

export interface DealHistoryEntry {
  id: string;
  logId: number;
  occurredAt: string;
  type: DealHistoryEventType;
  action: string;
  details: DealHistoryDetail[];
  actorId: string | null;
  actorName: string;
  actorRoles: string[];
  isSystem: boolean;
  log: AuditLog;
}

export interface DealHistoryContext {
  deal: Deal;
  pipelines: DealPipeline[];
  types: DealType[];
  tags: DealTag[];
  currencyCodes: CurrencyCode[] | undefined;
}

interface DiffPair {
  old?: unknown;
  new?: unknown;
  hasOld: boolean;
  hasNew: boolean;
}

const FIELD_LABELS: Record<string, string> = {
  title: 'Название',
  description: 'Описание',
  amount: 'Сумма',
  currency: 'Валюта',
  pipelineId: 'Воронка',
  stageId: 'Стадия',
  status: 'Статус',
  closedAt: 'Дата закрытия',
  typeId: 'Тип',
  counterpartyId: 'Контрагент',
  responsibleId: 'Ответственный',
  contactId: 'Контакт',
  projectId: 'Проект',
  contractId: 'Договор',
  dueDate: 'Срок',
  externalId: 'Внешний ID',
  automationPaused: 'Автоматизация',
  tags: 'Теги',
  paidAmount: 'Сумма оплаты',
  amountPaid: 'Сумма оплаты',
};

const FIELD_ACTIONS: Record<string, string> = {
  title: 'Изменил название сделки',
  description: 'Изменил описание сделки',
  amount: 'Изменил сумму сделки',
  currency: 'Изменил валюту сделки',
  pipelineId: 'Сменил воронку',
  typeId: 'Сменил тип сделки',
  counterpartyId: 'Сменил контрагента',
  responsibleId: 'Сменил ответственного',
  contactId: 'Сменил контакт',
  projectId: 'Сменил проект',
  contractId: 'Сменил договор',
  dueDate: 'Изменил срок сделки',
  externalId: 'Изменил внешний идентификатор',
  tags: 'Изменил теги сделки',
};

const REASON_LABELS: Record<string, string> = {
  manual: 'вручную',
  automation: 'автоматизация',
  payment_received: 'оплата счёта',
  invoice_overdue: 'просрочка счёта',
};

const APPROVAL_ACTIONS = {
  approve: 'Согласовал изменение',
  reject: 'Отклонил изменение',
} as const;

/** Собирает человекочитаемую ленту из аудит-записей, новые сверху. */
export function buildDealHistoryEntries(
  logs: AuditLog[],
  context: DealHistoryContext,
): DealHistoryEntry[] {
  const sorted = [...logs].sort((left, right) => {
    const byTime = timestampOf(right.createdAt) - timestampOf(left.createdAt);
    return byTime !== 0 ? byTime : right.id - left.id;
  });

  const result: DealHistoryEntry[] = [];
  const stageSignatures = new Set<string>();

  for (const log of sorted) {
    const entries = buildLogEntries(log, context);
    for (const entry of entries) {
      if (entry.type === 'stage') {
        const signature = stageSignature(entry);
        if (stageSignatures.has(signature)) continue;
        stageSignatures.add(signature);
      }
      result.push(entry);
    }
  }

  return result;
}

function buildLogEntries(log: AuditLog, context: DealHistoryContext): DealHistoryEntry[] {
  const changes = log.changes;
  const event = readString(changes['event']);

  if (event !== null) {
    const eventEntry = buildEventEntry(log, event, context);
    if (eventEntry !== null) return [eventEntry];
  }

  if (log.action === 'create') {
    return [entry(log, 'create', 'Создал сделку', [], 0)];
  }

  if (log.action === 'delete') {
    return [entry(log, 'system', 'Удалил сделку', [], 0)];
  }

  if (log.action === 'restore') {
    return [entry(log, 'system', 'Восстановил сделку', [], 0)];
  }

  if (log.action === 'approve' || log.action === 'reject') {
    return [
      entry(
        log,
        'approval',
        APPROVAL_ACTIONS[log.action],
        [detail('Статус', readString(changes['status']) ?? 'Изменено')],
        0,
      ),
    ];
  }

  return buildUpdateEntries(log, context);
}

function buildEventEntry(
  log: AuditLog,
  event: string,
  context: DealHistoryContext,
): DealHistoryEntry | null {
  if (event === 'deal.stage_changed' || event === 'deal.auto_won' || event === 'deal.auto_lost') {
    return buildStageEntry(log, context);
  }

  if (event === 'deal.document_attached') {
    return buildDocumentEntry(log, context);
  }

  if (
    event === 'deal.invoice_created' ||
    event === 'deal.invoice_sent' ||
    event === 'deal.invoice_cancelled'
  ) {
    return buildInvoiceEntry(log, event, context);
  }

  if (event === 'deal.payment_registered' || event === 'deal.payment_link_sent') {
    return buildPaymentEntry(log, event, context);
  }

  if (event === 'deal.auto_won_failed') {
    const details: DealHistoryDetail[] = [];
    const error = readString(log.changes['error']);
    const invoiceId = readNumber(log.changes['invoiceId']);
    if (invoiceId !== null) details.push(detail('Счёт', `#${invoiceId}`));
    if (error !== null) details.push(detail('Ошибка', error));

    return entry(log, 'system', 'Не удалось автоматически закрыть сделку', details, 0);
  }

  if (event.startsWith('deal.comment') || log.entityType === 'deal_comment') {
    return entry(log, 'comment', 'Добавил комментарий', [], 0);
  }

  if (event.startsWith('task.') || log.entityType === 'task') {
    return entry(log, 'task', 'Изменил задачу', [], 0);
  }

  if (event.includes('approval')) {
    return entry(log, 'approval', 'Изменил согласование', [], 0);
  }

  return entry(log, 'system', 'Системное действие', [], 0);
}

function buildUpdateEntries(log: AuditLog, context: DealHistoryContext): DealHistoryEntry[] {
  const changes = log.changes;
  const stageChange = readDiff(changes['stageId']);
  const stageChanged = stageChange !== null;

  const entries: DealHistoryEntry[] = [];
  const stageEntry = stageChanged ? buildStageEntry(log, context) : null;

  const ignored = new Set(['event', 'reason', 'stageId']);
  if (stageChanged) {
    // Статус и дата закрытия меняются вместе со стадией — их показывает
    // отдельная запись стадии, иначе в ленте будет дубль.
    ignored.add('status');
    ignored.add('closedAt');
  }

  const fields = Object.keys(changes).filter((field) => !ignored.has(field));
  if (fields.length > 0) {
    const details: DealHistoryDetail[] = [];

    for (const field of fields) {
      if (field === 'tags') {
        const tagDetail = buildTagsDetail(log, context);
        if (tagDetail !== null) details.push(tagDetail);
        continue;
      }

      const pair = readDiff(changes[field]);
      const oldText = pair?.hasOld
        ? formatValue(field, pair.old, log, context, 'old')
        : undefined;
      const newText = pair?.hasNew
        ? formatValue(field, pair.new, log, context, 'new')
        : formatValue(field, changes[field], log, context, 'new');
      details.push({
        label: FIELD_LABELS[field] ?? 'Значение',
        oldText,
        newText,
      });
    }

    const primaryField = fields.find((field) => field !== 'tags') ?? fields[0];
    const action = updateAction(primaryField, fields.length, log, context);
    entries.push(entry(log, 'update', action, details, entries.length));
  }

  if (stageEntry !== null) {
    entries.push({ ...stageEntry, id: `${stageEntry.logId}-${entries.length}` });
  }

  return entries;
}

function buildStageEntry(log: AuditLog, context: DealHistoryContext): DealHistoryEntry {
  const pair = readDiff(log.changes['stageId']);
  const stageId = pair?.hasNew ? pair.new : log.changes['stageId'];
  const newStage = referenceLabel('stageId', stageId, log, context, 'new');
  const oldStage = pair?.hasOld
    ? referenceLabel('stageId', pair.old, log, context, 'old')
    : undefined;
  const reason = readString(log.changes['reason']);
  const automatic = log.userId === null || (reason !== null && reason !== 'manual');
  const action = newStage
    ? `${automatic ? 'Автоматически сменил' : 'Сменил'} стадию на «${newStage}»`
    : 'Сменил стадию сделки';

  const details: DealHistoryDetail[] = [];
  if (newStage !== null) {
    details.push({ label: 'Стадия', oldText: oldStage ?? undefined, newText: newStage });
  } else {
    details.push(detail('Стадия', 'Изменена'));
  }

  const statusPair = readDiff(log.changes['status']);
  if (statusPair?.hasNew || log.changes['status'] !== undefined) {
    const oldStatus = statusPair?.hasOld
      ? formatStatus(statusPair.old)
      : undefined;
    const newStatus = formatStatus(statusPair?.hasNew ? statusPair.new : log.changes['status']);
    if (newStatus !== null && newStatus !== oldStatus) {
      details.push({ label: 'Статус', oldText: oldStatus ?? undefined, newText: newStatus });
    }
  }

  if (reason !== null && reason !== 'manual') {
    details.push(detail('Причина', REASON_LABELS[reason] ?? 'автоматическое действие'));
  }

  return entry(log, 'stage', action, details, 0);
}

function buildDocumentEntry(log: AuditLog, _context: DealHistoryContext): DealHistoryEntry {
  const title =
    readString(log.changes['documentTitle']) ??
    readString(log.changes['documentName']) ??
    readString(log.changes['fileName']) ??
    'Документ';
  const kind = readString(log.changes['documentKind']);
  const generated = readString(log.changes['documentSource']) === 'generate';

  const details: DealHistoryDetail[] = [detail('Документ', title)];
  if (kind !== null) {
    details.push(detail('Вид', DOCUMENT_KIND_LABELS[kind as DocumentKind] ?? kind));
  }

  return entry(
    log,
    'document',
    generated ? 'Сгенерировал документ' : 'Прикрепил документ',
    details,
    0,
  );
}

function buildInvoiceEntry(
  log: AuditLog,
  event: string,
  context: DealHistoryContext,
): DealHistoryEntry {
  const number = readString(log.changes['invoiceNumber']);
  const amount = log.changes['amount'];
  const currency = readString(log.changes['currency']) ?? context.deal.currency;

  const action =
    event === 'deal.invoice_cancelled'
      ? 'Отменил счёт'
      : event === 'deal.invoice_sent'
        ? 'Выставил счёт'
        : 'Создал счёт';

  const details: DealHistoryDetail[] = [];
  if (number !== null) details.push(detail('Счёт', `№ ${number}`));
  if (amount !== undefined) details.push(detail('Сумма', formatMoney(amount, currency, context)));

  return entry(log, 'invoice', action, details, 0);
}

function buildPaymentEntry(
  log: AuditLog,
  event: string,
  context: DealHistoryContext,
): DealHistoryEntry {
  const number = readString(log.changes['invoiceNumber']);
  const channel = readString(log.changes['channel']);
  const recipient = readString(log.changes['recipient']);
  const amount = log.changes['paidAmount'] ?? log.changes['amount'];
  const currency = readString(log.changes['currency']) ?? context.deal.currency;

  const details: DealHistoryDetail[] = [];
  if (number !== null) details.push(detail('Счёт', `№ ${number}`));

  if (event === 'deal.payment_link_sent') {
    if (channel !== null) details.push(detail('Канал', formatChannel(channel)));
    if (recipient !== null) details.push(detail('Получатель', recipient));

    return entry(log, 'payment', 'Отправил платёжную ссылку', details, 0);
  }

  if (amount !== undefined) details.push(detail('Сумма', formatMoney(amount, currency, context)));

  return entry(log, 'payment', 'Принял оплату по счёту', details, 0);
}

function updateAction(
  field: string | undefined,
  fieldCount: number,
  log: AuditLog,
  context: DealHistoryContext,
): string {
  if (field !== undefined && fieldCount === 1) {
    if (field === 'status') {
      const pair = readDiff(log.changes['status']);
      const next = formatStatus(pair?.hasNew ? pair.new : log.changes['status']);
      return next ? `Сменил статус на «${next}»` : 'Сменил статус сделки';
    }
    if (field === 'closedAt') {
      const pair = readDiff(log.changes['closedAt']);
      return pair?.hasNew && pair.new !== null ? 'Закрыл сделку' : 'Снова открыл сделку';
    }
    if (field === 'automationPaused') {
      return log.changes['automationPaused'] === true || readDiff(log.changes['automationPaused'])?.new === true
        ? 'Приостановил автоматизацию'
        : 'Возобновил автоматизацию';
    }
    return FIELD_ACTIONS[field] ?? 'Изменил сделку';
  }

  if (fieldCount > 1) return 'Изменил сделку';

  const status = formatStatus(log.changes['status']);
  if (status !== null) return `Сменил статус на «${status}»`;

  if (readString(log.changes['documentTitle']) !== null) return 'Изменил документ';
  if (readString(log.changes['invoiceNumber']) !== null) return 'Изменил счёт';

  return `Изменил сделку${context.deal.title ? ` «${context.deal.title}»` : ''}`;
}

function buildTagsDetail(log: AuditLog, context: DealHistoryContext): DealHistoryDetail | null {
  const pair = readDiff(log.changes['tags']);
  const oldNames = tagNames(log, 'old', context);
  const newNames = tagNames(log, 'new', context);

  if (!pair || (!pair.hasOld && !pair.hasNew)) {
    const names = newNames.length > 0 ? newNames : oldNames;
    return names.length > 0 ? { label: 'Теги', value: names.join(', ') } : null;
  }

  const added = newNames.filter((name) => !oldNames.includes(name));
  const removed = oldNames.filter((name) => !newNames.includes(name));

  if (added.length > 0 || removed.length > 0) {
    return { label: 'Теги', added, removed };
  }

  return newNames.length > 0 ? { label: 'Теги', value: newNames.join(', ') } : null;
}

function tagNames(log: AuditLog, side: 'old' | 'new', context: DealHistoryContext): string[] {
  const labelled = labelValue(log, 'tags', side);
  if (Array.isArray(labelled) && labelled.length > 0) return labelled.map(String);

  const pair = readDiff(log.changes['tags']);
  const raw = pair
    ? side === 'old'
      ? pair.hasOld
        ? pair.old
        : undefined
      : pair.hasNew
        ? pair.new
        : undefined
    : side === 'new'
      ? log.changes['tags']
      : undefined;

  if (!Array.isArray(raw)) return [];

  return raw.map((item) => {
    const id = readNumber(item);
    if (id === null) return String(item);
    return context.tags.find((tag) => tag.id === id)?.name ?? `#${id}`;
  });
}

function formatValue(
  field: string,
  value: unknown,
  log: AuditLog,
  context: DealHistoryContext,
  side: 'old' | 'new',
): string {
  if (value === null || value === undefined || value === '') return '—';

  if (field === 'amount' || field === 'paidAmount' || field === 'amountPaid') {
    return formatMoney(value, currencyForSide(log, context, side), context);
  }

  if (field === 'dueDate') return formatDateRu(String(value));
  if (field === 'closedAt') return formatHistoryDateTime(String(value));
  if (field === 'status') return formatStatus(value) ?? '—';
  if (field === 'currency') return String(value).toUpperCase();
  if (field === 'automationPaused') return value === true ? 'приостановлена' : 'включена';
  if (field === 'documentKind') {
    return DOCUMENT_KIND_LABELS[String(value) as DocumentKind] ?? String(value);
  }
  if (field === 'channel') return formatChannel(String(value));

  if (
    field === 'pipelineId' ||
    field === 'stageId' ||
    field === 'typeId' ||
    field === 'counterpartyId' ||
    field === 'responsibleId' ||
    field === 'contactId' ||
    field === 'projectId' ||
    field === 'contractId'
  ) {
    return referenceLabel(field, value, log, context, side) ?? '—';
  }

  return formatScalar(value);
}

function currencyForSide(
  log: AuditLog,
  context: DealHistoryContext,
  side: 'old' | 'new',
): string {
  const currency = readDiff(log.changes['currency']);
  if (currency) {
    const value = side === 'old' ? (currency.hasOld ? currency.old : undefined) : currency.hasNew ? currency.new : undefined;
    if (typeof value === 'string' && value !== '') return value;
  }

  const scalar = readString(log.changes['currency']);
  return scalar ?? context.deal.currency;
}

function formatMoney(value: unknown, currency: string, context: DealHistoryContext): string {
  const amount = readNumber(value);
  if (amount === null) return '—';

  return formatDealAmount(amount as Kopecks, currency, context.currencyCodes);
}

function referenceLabel(
  field: string,
  value: unknown,
  log: AuditLog,
  context: DealHistoryContext,
  side: 'old' | 'new',
): string | null {
  const labelled = labelValue(log, field, side);
  if (typeof labelled === 'string' && labelled !== '') return labelled;

  const id = readNumber(value);
  if (id === null) return null;

  if (field === 'pipelineId') {
    return findPipeline(context, id)?.name ?? `Воронка #${id}`;
  }
  if (field === 'stageId') {
    return findStage(context, id)?.name ?? `Стадия #${id}`;
  }
  if (field === 'typeId') {
    return context.types.find((item) => item.id === id)?.name ?? context.deal.type?.name ?? `Тип #${id}`;
  }
  if (field === 'counterpartyId') {
    return context.deal.counterparty?.id === id
      ? context.deal.counterparty.name
      : `Контрагент #${id}`;
  }
  if (field === 'responsibleId') {
    return context.deal.responsible?.id === id
      ? context.deal.responsible.name
      : `Пользователь #${id}`;
  }
  if (field === 'contactId') {
    return context.deal.contactId === id ? 'Текущий контакт' : `Контакт #${id}`;
  }
  if (field === 'projectId') {
    return context.deal.project?.id === id ? context.deal.project.name : `Проект #${id}`;
  }
  if (field === 'contractId') {
    return context.deal.contract?.id === id
      ? `№ ${context.deal.contract.number}`
      : `Договор #${id}`;
  }

  return null;
}

function findPipeline(context: DealHistoryContext, id: number): DealPipeline | null {
  const dealPipeline = context.deal.pipeline;
  if (dealPipeline?.id === id) return dealPipeline;

  return context.pipelines.find((pipeline) => pipeline.id === id) ?? null;
}

function findStage(context: DealHistoryContext, id: number): DealStage | null {
  for (const pipeline of context.pipelines) {
    const stage = pipeline.stages.find((item) => item.id === id);
    if (stage) return stage;
  }

  return context.deal.stage?.id === id ? context.deal.stage : null;
}

function labelValue(
  log: AuditLog,
  field: string,
  side: 'old' | 'new',
): string | string[] | null {
  const labels = log.labels?.[field];
  if (!labels) return null;

  const value = side === 'old' ? labels.old : labels.new;
  if (typeof value === 'string' || Array.isArray(value)) return value;

  return null;
}

function readDiff(value: unknown): DiffPair | null {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) return null;

  const record = value as Record<string, unknown>;
  const hasOld = 'old' in record || 'from' in record;
  const hasNew = 'new' in record || 'to' in record;
  if (!hasOld && !hasNew) return null;

  return {
    old: record['old'] ?? record['from'],
    new: record['new'] ?? record['to'],
    hasOld,
    hasNew,
  };
}

function formatStatus(value: unknown): string | null {
  const status = readString(value);
  if (status === null) return null;

  return DEAL_STATUS_LABELS[status as DealStatus] ?? status;
}

function formatChannel(value: string): string {
  if (value === 'email') return 'Email';
  if (value === 'messenger') return 'Мессенджер';
  if (value === 'sms') return 'SMS';
  return value;
}

function formatScalar(value: unknown): string {
  if (typeof value === 'boolean') return value ? 'да' : 'нет';
  if (typeof value === 'number') return String(value);
  if (typeof value === 'string') return value;
  if (Array.isArray(value)) return value.map(formatScalar).join(', ');
  if (typeof value === 'object' && value !== null) return '—';

  return '—';
}

function readString(value: unknown): string | null {
  if (typeof value === 'string') return value.trim() !== '' ? value : null;
  if (typeof value === 'number') return String(value);

  return null;
}

function readNumber(value: unknown): number | null {
  if (typeof value === 'number' && Number.isFinite(value)) return value;
  if (typeof value === 'string' && value.trim() !== '') {
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : null;
  }

  return null;
}

function detail(label: string, value: string): DealHistoryDetail {
  return { label, value };
}

function entry(
  log: AuditLog,
  type: DealHistoryEventType,
  action: string,
  details: DealHistoryDetail[],
  index: number,
): DealHistoryEntry {
  const roles = (log.userRoles ?? []).map((role) => ROLE_LABELS[role] ?? role);
  const isSystem = log.userId === null;
  const actorName =
    log.userName?.trim() ||
    (isSystem ? 'Система' : `Пользователь #${log.userId ?? ''}`);

  return {
    id: `${log.id}-${index}`,
    logId: log.id,
    occurredAt: log.createdAt,
    type,
    action,
    details,
    actorId: log.userId,
    actorName,
    actorRoles: isSystem ? [] : roles,
    isSystem,
    log,
  };
}

function stageSignature(entryValue: DealHistoryEntry): string {
  const stage = entryValue.details.find((item) => item.label === 'Стадия');
  const oldText = stage?.oldText ?? '';
  const newText = stage?.newText ?? stage?.value ?? '';

  return `${oldText}→${newText}@${entryValue.occurredAt.slice(0, 16)}`;
}

function timestampOf(value: string): number {
  const parsed = new Date(value.replace(' ', 'T'));

  return Number.isNaN(parsed.getTime()) ? 0 : parsed.getTime();
}
