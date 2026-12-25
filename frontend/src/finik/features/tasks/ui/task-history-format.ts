/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LabelProps } from '@gravity-ui/uikit';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
  type AuditLog,
} from '../../../entities/audit';
import {
  TASK_PRIORITY_LABELS,
  TASK_STATUS_LABELS,
} from '../../../entities/task';
import type { User } from '../../../entities/user';

export type TaskActionTheme = NonNullable<LabelProps['theme']>;

export interface TaskActionDisplay {
  label: string;
  theme: TaskActionTheme;
}

const TASK_ACTION_DISPLAY: Record<string, TaskActionDisplay> = {
  'task.create': { label: 'Создание', theme: 'success' },
  'task.move': { label: 'Изменение статуса', theme: 'warning' },
  'task.update': { label: 'Обновление', theme: 'info' },
  'task.delete': { label: 'Удаление', theme: 'danger' },
  'task.assign': { label: 'Назначение', theme: 'warning' },
  'task.complete': { label: 'Завершение', theme: 'success' },
  'task.reopen': { label: 'Возврат в работу', theme: 'warning' },
  'task.restore': { label: 'Восстановление', theme: 'success' },
  'task.bulk-status': { label: 'Массовое изменение статуса', theme: 'info' },
};

const FIELD_LABELS: Record<string, string> = {
  status: 'Статус',
  oldStatus: 'Старый статус',
  newStatus: 'Новый статус',
  old_status: 'Старый статус',
  new_status: 'Новый статус',
  priority: 'Приоритет',
  title: 'Название',
  description: 'Описание',
  assigneeId: 'Исполнитель',
  assignee_id: 'Исполнитель',
  assigneeIds: 'Исполнители',
  assignee_ids: 'Исполнители',
  managerId: 'Руководитель',
  manager_id: 'Руководитель',
  observerIds: 'Наблюдатели',
  observer_ids: 'Наблюдатели',
  authorId: 'Автор',
  author_id: 'Автор',
  dueDate: 'Срок',
  due_date: 'Срок',
  projectId: 'Проект',
  project_id: 'Проект',
  counterpartyId: 'Контрагент',
  counterparty_id: 'Контрагент',
  documentId: 'Документ',
  document_id: 'Документ',
  legalEntityId: 'Юрлицо',
  legal_entity_id: 'Юрлицо',
  completedAt: 'Завершено',
  completed_at: 'Завершено',
  boardPosition: 'Позиция',
  board_position: 'Позиция',
  updated: 'Обновлено',
};

const STATUS_LABELS: Record<string, string> = TASK_STATUS_LABELS;
const PRIORITY_LABELS: Record<string, string> = TASK_PRIORITY_LABELS;

const STATUS_FIELDS = new Set(['status', 'oldStatus', 'newStatus', 'old_status', 'new_status']);
const PRIORITY_FIELDS = new Set(['priority']);

const STATUS_PAIR_KEYS: Array<[string, string]> = [
  ['oldStatus', 'newStatus'],
  ['old_status', 'new_status'],
];

export function normalizeTaskActionCode(value: unknown): string | null {
  if (typeof value !== 'string') return null;
  const code = value.trim().replace(/^action:/, '');
  return code === '' ? null : code;
}

export function resolveTaskAction(log: AuditLog): TaskActionDisplay {
  const code = normalizeTaskActionCode(log.changes.action);
  if (code !== null) {
    return TASK_ACTION_DISPLAY[code] ?? { label: code, theme: 'normal' };
  }

  return {
    label: AUDIT_ACTION_LABELS[log.action] ?? log.action,
    theme: AUDIT_ACTION_THEMES[log.action] ?? 'normal',
  };
}

export function formatUserName(user: User | undefined, userId: string | null): string {
  if (!userId) return '—';
  if (!user) return `User #${userId}`;

  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();

  if (name !== '') return name;
  return user.email.trim() !== '' ? user.email : `User #${userId}`;
}

function formatScalar(value: unknown): string {
  if (value === null || value === undefined || value === '') return '—';
  if (typeof value === 'boolean') return value ? 'да' : 'нет';
  if (typeof value === 'string') return value;
  if (typeof value === 'number' || typeof value === 'bigint') return String(value);
  if (typeof value === 'object') {
    try {
      const json = JSON.stringify(value);
      return json ?? String(value);
    } catch {
      return String(value);
    }
  }
  return String(value);
}

function isDiff(value: unknown): value is { old: unknown; new: unknown } {
  return typeof value === 'object' && value !== null && ('old' in value || 'new' in value);
}

function formatFieldValue(field: string, value: unknown): string {
  const text = formatScalar(value);
  if (STATUS_FIELDS.has(field)) return STATUS_LABELS[text] ?? text;
  if (PRIORITY_FIELDS.has(field)) return PRIORITY_LABELS[text] ?? text;
  return text;
}

function collectChanges(log: AuditLog): string[] {
  const changes = log.changes ?? {};
  const parts: string[] = [];
  const consumed = new Set<string>(['action']);

  for (const [oldKey, newKey] of STATUS_PAIR_KEYS) {
    if (oldKey in changes && newKey in changes) {
      const from = formatFieldValue('status', changes[oldKey]);
      const to = formatFieldValue('status', changes[newKey]);
      parts.push(`Статус: ${from} → ${to}`);
      consumed.add(oldKey);
      consumed.add(newKey);
      break;
    }
  }

  for (const [field, value] of Object.entries(changes)) {
    if (consumed.has(field)) continue;

    const label = FIELD_LABELS[field] ?? field;
    const formatted = isDiff(value)
      ? `${formatFieldValue(field, value.old)} → ${formatFieldValue(field, value.new)}`
      : formatFieldValue(field, value);
    parts.push(`${label}: ${formatted}`);
  }

  return parts;
}

/** Short summary for the «Изменения» table column. */
export function formatTaskChanges(log: AuditLog): string {
  const parts = collectChanges(log);
  if (parts.length === 0) return resolveTaskAction(log).label;

  const head = parts.slice(0, 2);
  const rest = parts.length > 2 ? ` +${parts.length - 2}` : '';
  return `${head.join('; ')}${rest}`;
}

/** Full list of human-readable changes for the detail dialog. */
export function formatTaskChangeList(log: AuditLog): string[] {
  return collectChanges(log);
}
