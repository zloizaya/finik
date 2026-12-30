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

export type AuditAction = 'create' | 'update' | 'delete' | 'restore' | 'approve' | 'reject' | 'sync';

export type AuditActionTheme = 'normal' | 'info' | 'warning' | 'danger' | 'success' | 'utility';

/** Поле сортировки списка `GET /audit`. */
export type AuditSort = 'createdAt' | 'user';
export type AuditOrder = 'asc' | 'desc';

/** Diff of a single field: `{field: {old, new}}` from GET /audit. */
export interface AuditChange {
  old: unknown;
  new: unknown;
}

/** Human-readable labels for reference ids in a diff. */
export interface AuditLabels {
  [field: string]: {
    old?: string | string[] | null;
    new?: string | string[] | null;
  };
}

/** Запись журнала аудита (GET /audit, GET /audit/{id}). */
export interface AuditLog {
  id: number;
  entityType: string;
  entityId: string;
  action: AuditAction;
  userId: string | null;
  changes: Record<string, unknown>;
  /** 'Y-m-d H:i:s' (как отдаёт бэкенд). */
  createdAt: string;
  /** ФИО автора (из `GET /audit`; null для системных записей/удалённых пользователей). */
  userName?: string | null;
  /** Email автора — вторичная строка в журнале. */
  userEmail?: string | null;
  /** Расширение `/deals/{id}/history`: роли автора на момент чтения. */
  userRoles?: string[];
  /** Расширение `/deals/{id}/history`: подписи справочных id в `changes`. */
  labels?: AuditLabels;
}

export interface AuditFilters {
  entityType?: string | null;
  entityId?: string | null;
  userId?: string | null;
  action?: AuditAction | null;
  from?: string | null;
  to?: string | null;
  sort?: AuditSort | null;
  order?: AuditOrder | null;
}

export const AUDIT_ACTION_LABELS: Record<AuditAction, string> = {
  create: 'Создание',
  update: 'Изменение',
  delete: 'Удаление',
  restore: 'Восстановление',
  approve: 'Согласование',
  reject: 'Отклонение',
  sync: 'Синхронизация',
};

export const AUDIT_ACTION_THEMES: Record<AuditAction, AuditActionTheme> = {
  create: 'success',
  update: 'info',
  delete: 'danger',
  restore: 'warning',
  approve: 'success',
  reject: 'danger',
  sync: 'utility',
};

/** Подпись действия с безопасным fallback для неизвестных future-actions. */
export function auditActionLabel(action: string): string {
  return (AUDIT_ACTION_LABELS as Record<string, string>)[action] ?? action;
}

/** Тема бейджа действия с безопасным fallback. */
export function auditActionTheme(action: string): AuditActionTheme {
  return (AUDIT_ACTION_THEMES as Record<string, AuditActionTheme>)[action] ?? 'normal';
}

export function auditLogFromApi(raw: {
  id: number;
  entityType: string;
  entityId: string;
  action: AuditAction;
  userId: string | null;
  changes: Record<string, unknown>;
  createdAt: string;
  userName?: string | null;
  userEmail?: string | null;
  userRoles?: string[];
  labels?: AuditLabels;
}): AuditLog {
  return {
    id: raw.id,
    entityType: raw.entityType,
    entityId: raw.entityId,
    action: raw.action,
    userId: raw.userId,
    changes: raw.changes ?? {},
    createdAt: raw.createdAt,
    userName: raw.userName ?? null,
    userEmail: raw.userEmail ?? null,
    userRoles: raw.userRoles ?? [],
    labels: raw.labels ?? {},
  };
}