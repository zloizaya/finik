/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CurrencyCode } from '../../../entities/currency';
import type {
  Deal,
  DealComment,
  DealFeed,
  DealFeedTask,
} from '../../../entities/deal';
import {
  DEAL_PAYMENT_SOURCE_LABELS,
  DEAL_PAYMENT_STATUS_LABELS,
  dealPaymentMethodLabel,
  type DealPayment,
} from '../../../entities/deal-payment';
import { DOCUMENT_KIND_LABELS, type DocumentKind } from '../../../entities/document';
import { INVOICE_STATUS_LABELS, type Invoice } from '../../../entities/invoice';
import { formatDateRu } from '../../../shared/lib/date';
import { formatDealAmount } from '../ui/deal-money';
import type { DealActivitySegment } from './deal-tabs';
import type {
  DealHistoryDetail,
  DealHistoryEntry,
  DealHistoryEventType,
} from './deal-history';
import { parseHistoryDate } from './deal-history-time';

export type DealActivityKind = 'task' | 'comment' | 'event';

export interface DealActivityEventView {
  type: DealHistoryEventType;
  action: string;
  details: DealHistoryDetail[];
  actorId: string | null;
  actorName: string;
  actorRoles: string[];
  isSystem: boolean;
  synthetic?: boolean;
}

export interface DealActivityItem {
  id: string;
  kind: DealActivityKind;
  occurredAt: string;
  searchText: string;
  task?: DealFeedTask;
  comment?: DealComment;
  event?: DealActivityEventView;
}

export interface DealActivityBuildInput {
  deal: Deal;
  feed: DealFeed | undefined;
  historyEntries: readonly DealHistoryEntry[];
  documents?: ReadonlyArray<{
    id: number;
    number?: string;
    title?: string | null;
    kind?: string;
    createdAt?: string;
    issuedAt?: string;
  }>;
  invoices?: readonly Invoice[];
  payments?: readonly DealPayment[];
  currencyCodes?: CurrencyCode[];
}

export interface DealActivityFilters {
  segment: DealActivitySegment;
  search: string;
  openTasksOnly: boolean;
}

export function isDealTaskDone(task: Pick<DealFeedTask, 'status'>): boolean {
  return task.status === 'done' || task.status === 'cancelled';
}

function timestampOf(value: string): number {
  const parsed = parseHistoryDate(value);
  return parsed ? parsed.getTime() : 0;
}

function normalizeSearch(value: string): string {
  return value.trim().toLocaleLowerCase('ru-RU');
}

function eventItem(
  id: string,
  occurredAt: string,
  event: DealActivityEventView,
  extraSearch = '',
): DealActivityItem {
  return {
    id,
    kind: 'event',
    occurredAt,
    searchText: normalizeSearch(
      [event.action, event.actorName, extraSearch, ...event.details.flatMap((detail) => [
        detail.label,
        detail.oldText ?? '',
        detail.newText ?? '',
        detail.value ?? '',
      ])].join(' '),
    ),
    event,
  };
}

function historyEventView(entry: DealHistoryEntry): DealActivityEventView {
  return {
    type: entry.type,
    action: entry.action,
    details: entry.details,
    actorId: entry.actorId,
    actorName: entry.actorName,
    actorRoles: entry.actorRoles,
    isSystem: entry.isSystem,
  };
}

function buildSyntheticCreate(input: DealActivityBuildInput): DealActivityItem {
  return eventItem(
    'event-create-fallback',
    input.deal.createdAt,
    {
      type: 'create',
      action: 'Создал сделку',
      details: [],
      actorId: null,
      actorName: 'Система',
      actorRoles: [],
      isSystem: true,
      synthetic: true,
    },
    input.deal.title,
  );
}

function buildDocumentFallbacks(input: DealActivityBuildInput): DealActivityItem[] {
  if (!input.documents?.length) return [];
  return input.documents.map((document) => {
    const kindLabel =
      DOCUMENT_KIND_LABELS[document.kind as DocumentKind] ?? document.kind ?? 'Документ';
    const title = document.title?.trim() || document.number || `Документ #${document.id}`;
    return eventItem(
      `event-doc-${document.id}`,
      document.createdAt || document.issuedAt || '',
      {
        type: 'document',
        action: 'Добавил документ',
        details: [
          { label: 'Документ', value: title },
          { label: 'Вид', value: kindLabel },
        ],
        actorId: null,
        actorName: 'Система',
        actorRoles: [],
        isSystem: true,
        synthetic: true,
      },
      `${title} ${kindLabel}`,
    );
  });
}

function buildInvoiceFallbacks(input: DealActivityBuildInput): DealActivityItem[] {
  if (!input.invoices?.length) return [];
  return input.invoices.map((invoice) => {
    const time = invoice.createdAt || invoice.issuedAt;
    return eventItem(
      `event-invoice-${invoice.id}`,
      time,
      {
        type: 'invoice',
        action: 'Создал счёт',
        details: [
          { label: 'Счёт', value: `№ ${invoice.number}` },
          {
            label: 'Сумма',
            value: formatDealAmount(
              invoice.totalAmount ?? invoice.amount,
              invoice.currency,
              input.currencyCodes,
            ),
          },
          {
            label: 'Статус',
            value: INVOICE_STATUS_LABELS[invoice.status] ?? invoice.status,
          },
        ],
        actorId: null,
        actorName: 'Система',
        actorRoles: [],
        isSystem: true,
        synthetic: true,
      },
      `${invoice.number} ${invoice.status}`,
    );
  });
}

function buildPaymentFallbacks(input: DealActivityBuildInput): DealActivityItem[] {
  if (!input.payments?.length) return [];
  return input.payments.map((payment) => {
    const details: DealHistoryDetail[] = [];
    if (payment.invoiceNumber) details.push({ label: 'Счёт', value: `№ ${payment.invoiceNumber}` });
    details.push({
      label: 'Сумма',
      value: formatDealAmount(payment.amount, payment.currency, input.currencyCodes),
    });
    details.push({
      label: 'Способ',
      value: `${DEAL_PAYMENT_SOURCE_LABELS[payment.source] ?? payment.source} · ${dealPaymentMethodLabel(payment.method)}`,
    });
    details.push({
      label: 'Статус',
      value: DEAL_PAYMENT_STATUS_LABELS[payment.status] ?? payment.status,
    });

    return eventItem(
      `event-payment-${payment.id}`,
      payment.paidAt,
      {
        type: 'payment',
        action: 'Принял оплату',
        details,
        actorId: null,
        actorName: payment.createdByName ?? 'Система',
        actorRoles: [],
        isSystem: payment.createdByName === null,
        synthetic: true,
      },
      `${payment.invoiceNumber} ${payment.amount} ${payment.status}`,
    );
  });
}

/**
 * Собирает единую ленту активностей сделки newest-first:
 * задачи и комментарии из ленты + события аудита. Если по документам,
 * счетам или платежам событий аудита нет (legacy-данные), добавляет
 * синтетические события из связанных сущностей.
 */
export function buildDealActivityFeed(input: DealActivityBuildInput): DealActivityItem[] {
  const items: DealActivityItem[] = [];

  for (const task of input.feed?.tasks ?? []) {
    const title = task.title;
    items.push({
      id: `task-${task.id}`,
      kind: 'task',
      occurredAt: task.createdAt || task.dueDate || '',
      searchText: normalizeSearch(
        [
          title,
          task.description ?? '',
          task.taskType?.name ?? '',
          task.stage?.name ?? '',
          task.dueDate ?? '',
        ].join(' '),
      ),
      task,
    });
  }

  for (const comment of input.feed?.comments ?? []) {
    items.push({
      id: `comment-${comment.id}`,
      kind: 'comment',
      occurredAt: comment.createdAt,
      searchText: normalizeSearch(comment.content),
      comment,
    });
  }

  const historyItems: DealActivityItem[] = [];
  const eventTypes = new Set<DealHistoryEventType>();
  for (const entry of input.historyEntries) {
    if (entry.type === 'task' || entry.type === 'comment') continue;
    eventTypes.add(entry.type);
    historyItems.push(
      eventItem(`event-${entry.id}`, entry.occurredAt, historyEventView(entry)),
    );
  }
  items.push(...historyItems);

  if (!eventTypes.has('create')) {
    items.push(buildSyntheticCreate(input));
  }
  if (!eventTypes.has('document')) {
    items.push(...buildDocumentFallbacks(input));
  }
  if (!eventTypes.has('invoice')) {
    items.push(...buildInvoiceFallbacks(input));
  }
  if (!eventTypes.has('payment')) {
    items.push(...buildPaymentFallbacks(input));
  }

  return items.sort((left, right) => {
    const byTime = timestampOf(right.occurredAt) - timestampOf(left.occurredAt);
    if (byTime !== 0) return byTime;
    return right.id.localeCompare(left.id, 'ru');
  });
}

export function filterDealActivityItems(
  items: readonly DealActivityItem[],
  filters: DealActivityFilters,
): DealActivityItem[] {
  const query = normalizeSearch(filters.search);

  return items.filter((item) => {
    if (filters.segment === 'tasks' && item.kind !== 'task') return false;
    if (filters.segment === 'comments' && item.kind !== 'comment') return false;
    if (filters.segment === 'events' && item.kind !== 'event') return false;
    if (
      filters.openTasksOnly &&
      item.kind === 'task' &&
      item.task !== undefined &&
      isDealTaskDone(item.task)
    ) {
      return false;
    }
    if (query !== '' && !item.searchText.includes(query)) return false;
    return true;
  });
}

/** Подпись времени задачи/комментария для компактной ленты (только дата). */
export function formatActivityDate(value: string): string {
  if (!value) return '—';
  const date = value.includes('T') ? value.slice(0, 10) : value.split(' ')[0] ?? '';
  return formatDateRu(date);
}
