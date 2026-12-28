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

import type { ImboxMessage } from '@/finik/entities/imbox';

export type MessageGroupPosition = 'single' | 'first' | 'middle' | 'last';

export interface MessageFeedDateRow {
  type: 'date';
  key: string;
  dateKey: string;
  label: string;
}

export interface MessageFeedMessageRow {
  type: 'message';
  key: string;
  dateKey: string;
  message: ImboxMessage;
  groupPosition: MessageGroupPosition;
  showAuthor: boolean;
}

export type MessageFeedRow = MessageFeedDateRow | MessageFeedMessageRow;

const DATE_FORMATTER = new Intl.DateTimeFormat('ru-RU', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
});

function pad2(value: number): string {
  return String(value).padStart(2, '0');
}

function parseDate(value: string | null | undefined): Date | null {
  if (!value) return null;
  const normalized = value.includes('T') ? value : `${value.replace(' ', 'T')}`;
  const date = new Date(normalized);
  return Number.isNaN(date.getTime()) ? null : date;
}

/** Локальный календарный ключ даты сообщения (YYYY-MM-DD). */
export function messageDateKey(message: Pick<ImboxMessage, 'createdAt'>): string {
  const date = parseDate(message.createdAt);
  if (!date) return message.createdAt.slice(0, 10);
  return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

/** Человекочитаемая подпись разделителя дат: Сегодня / Вчера / ДД.ММ.ГГГГ. */
export function formatMessageDateLabel(dateKey: string, now: Date = new Date()): string {
  const todayKey = `${now.getFullYear()}-${pad2(now.getMonth() + 1)}-${pad2(now.getDate())}`;
  const yesterday = new Date(now);
  yesterday.setDate(now.getDate() - 1);
  const yesterdayKey = `${yesterday.getFullYear()}-${pad2(
    yesterday.getMonth() + 1,
  )}-${pad2(yesterday.getDate())}`;

  if (dateKey === todayKey) return 'Сегодня';
  if (dateKey === yesterdayKey) return 'Вчера';

  const date = parseDate(`${dateKey}T00:00:00`);
  return date ? DATE_FORMATTER.format(date) : dateKey;
}

/** Отображаемое имя автора без обрезания. */
export function messageAuthorName(message: ImboxMessage): string {
  const sender = message.senderName?.trim();
  if (sender) return sender;
  return message.direction === 'in' ? 'Клиент' : 'Сотрудник';
}

function authorGroupKey(message: ImboxMessage): string {
  return `${message.direction}:${messageAuthorName(message).toLocaleLowerCase('ru-RU')}`;
}

function dateTimestamp(value: string | null | undefined): number {
  const parsed = parseDate(value);
  return parsed ? parsed.getTime() : 0;
}

function deliveryRank(message: ImboxMessage): number {
  const status = (message.deliveryStatus ?? '').toLowerCase();
  if (status === 'read' || message.isRead) return 4;
  if (status === 'delivered') return 3;
  if (status === 'sent') return 2;
  if (status === 'failed' || status === 'error') return 1;
  return 0;
}

function preferMessage(candidate: ImboxMessage, existing: ImboxMessage): boolean {
  const candidateUpdated = dateTimestamp(candidate.updatedAt ?? candidate.createdAt);
  const existingUpdated = dateTimestamp(existing.updatedAt ?? existing.createdAt);
  if (candidateUpdated !== existingUpdated) return candidateUpdated > existingUpdated;

  const candidateDelivery = deliveryRank(candidate);
  const existingDelivery = deliveryRank(existing);
  if (candidateDelivery !== existingDelivery) return candidateDelivery > existingDelivery;

  if (candidate.isRead !== existing.isRead) return candidate.isRead;

  return (candidate.text ?? '').length > (existing.text ?? '').length;
}

function dedupeKey(message: ImboxMessage): string {
  if (message.id > 0) return `id:${message.id}`;
  const external = message.externalMessageId.trim();
  if (external !== '') return `ext:${external}`;
  return `raw:${message.createdAt}:${message.direction}:${message.text ?? ''}`;
}

/**
 * Удаляет дубли по id (а для записей без id — по externalMessageId) и
 * возвращает стабильную последовательность сообщений по возрастанию id.
 * createdAt используется только для отображения времени и разделителей дат.
 */
export function normalizeImboxMessages(messages: readonly ImboxMessage[]): ImboxMessage[] {
  const byKey = new Map<string, ImboxMessage>();
  for (const message of messages) {
    const key = dedupeKey(message);
    const existing = byKey.get(key);
    if (!existing || preferMessage(message, existing)) {
      byKey.set(key, message);
    }
  }

  return [...byKey.values()].sort((left, right) => {
    if (left.id !== right.id) return left.id - right.id;
    const byCreated = dateTimestamp(left.createdAt) - dateTimestamp(right.createdAt);
    if (byCreated !== 0) return byCreated;
    return left.externalMessageId.localeCompare(right.externalMessageId);
  });
}

/** Объединяет несколько страниц/ответов API без дублей и сортирует по id ASC. */
export function mergeImboxMessages(...collections: readonly ImboxMessage[][]): ImboxMessage[] {
  return normalizeImboxMessages(collections.flat());
}

/**
 * Строит плоский список строк ленты: разделители дат + сообщения с разметкой
 * группировки последовательных сообщений одного автора в пределах одного дня.
 */
export function buildMessageFeed(
  messages: readonly ImboxMessage[],
  now: Date = new Date(),
): MessageFeedRow[] {
  const normalized = normalizeImboxMessages(messages);
  const rows: MessageFeedRow[] = [];
  let previousDateKey: string | null = null;

  for (let index = 0; index < normalized.length; index += 1) {
    const message = normalized[index];
    if (!message) continue;
    const dateKey = messageDateKey(message);

    if (dateKey !== previousDateKey) {
      rows.push({
        type: 'date',
        key: `date:${dateKey}`,
        dateKey,
        label: formatMessageDateLabel(dateKey, now),
      });
      previousDateKey = dateKey;
    }

    const previous = normalized[index - 1];
    const next = normalized[index + 1];
    const sameAsPrevious =
      previous !== undefined &&
      messageDateKey(previous) === dateKey &&
      authorGroupKey(previous) === authorGroupKey(message);
    const sameAsNext =
      next !== undefined &&
      messageDateKey(next) === dateKey &&
      authorGroupKey(next) === authorGroupKey(message);

    let groupPosition: MessageGroupPosition;
    if (sameAsPrevious && sameAsNext) groupPosition = 'middle';
    else if (sameAsPrevious) groupPosition = 'last';
    else if (sameAsNext) groupPosition = 'first';
    else groupPosition = 'single';

    rows.push({
      type: 'message',
      key: `message:${message.id}`,
      dateKey,
      message,
      groupPosition,
      showAuthor: groupPosition === 'first' || groupPosition === 'single',
    });
  }

  return rows;
}

/** Ошибка доставки исходящего сообщения (для показа статуса и кнопки повтора). */
export function isOutgoingMessageError(message: ImboxMessage): boolean {
  if (message.direction !== 'out') return false;
  const status = (message.deliveryStatus ?? '').toLowerCase();
  return status === 'failed' || status === 'error';
}

export function deliveryStatusLabel(message: ImboxMessage): string | null {
  if (message.direction !== 'out') return null;
  if (message.isRead) return 'Прочитано';

  switch ((message.deliveryStatus ?? '').toLowerCase()) {
    case 'sent':
      return 'Отправлено';
    case 'delivered':
      return 'Доставлено';
    case 'read':
      return 'Прочитано';
    case 'failed':
    case 'error':
      return 'Ошибка';
    default:
      return message.deliveryStatus;
  }
}
