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

/** Канал доставки уведомления. */
export type NotificationChannel = 'in_app' | 'email' | 'telegram' | 'webhook';

/** Статус доставки. */
export type NotificationStatus = 'pending' | 'sent' | 'failed';

/** Бизнес-событие, порождающее уведомление. */
export type NotificationEvent =
  | 'budget.threshold'
  | 'invoice.overdue'
  | 'balance.low'
  | 'scheduled.due'
  | 'contract.expiring'
  | 'employee.document_expiring'
  | 'employee.contract_expiring'
  | 'employee.probation_ending'
  | 'employee.birthday';

/** Скалярное значение условия правила. */
export type NotificationConditionValue = string | number | boolean | null;

/** Notification entity (GET /notifications). */
export interface Notification {
  id: number;
  /** null — broadcast-уведомление (доступно всем аутентифицированным). */
  userId: number | null;
  channel: NotificationChannel;
  event: NotificationEvent;
  subject: string | null;
  body: string;
  status: NotificationStatus;
  /** Адрес доставки внешнего канала; null для in_app. */
  recipient: string | null;
  /** Текст ошибки доставки для статуса failed. */
  error: string | null;
  read: boolean;
  /** Y-m-d H:i:s */
  readAt: string | null;
  /** Y-m-d H:i:s */
  sentAt: string | null;
  /** Y-m-d H:i:s */
  createdAt: string;
  /** Контекст события (идентификаторы объектов, значения порогов). */
  payload: Record<string, unknown>;
}

/** NotificationRule entity (GET /notification-rules). */
export interface NotificationRule {
  id: number;
  name: string;
  event: NotificationEvent;
  channel: NotificationChannel;
  /**
   * Условия отбора: обычные ключи сравниваются точно, служебные —
   * `percentAtLeast` / `balanceBelow` (в копейках) / `daysLeftBelow` /
   * `throttleHours` (0 — без троттлинга).
   */
  conditions: Record<string, NotificationConditionValue>;
  /** Адресаты внешних каналов; пусто для in_app (тогда правило — broadcast). */
  recipients: string[];
  /** Шаблон темы; null — тема из сообщения по умолчанию. */
  subject: string | null;
  isActive: boolean;
  /** Y-m-d H:i:s */
  createdAt: string;
  /** Y-m-d H:i:s */
  updatedAt: string | null;
}

export interface NotificationFilters {
  /** Список статусов; API принимает и одиночное значение, и перечисление через запятую. */
  status?: NotificationStatus[];
  channel?: NotificationChannel[];
  event?: NotificationEvent | null;
  unread?: boolean | null;
  page?: number;
  perPage?: number;
}

export interface NotificationRuleFilters {
  event?: NotificationEvent[];
  channel?: NotificationChannel[];
  isActive?: boolean | null;
  page?: number;
  perPage?: number;
}

export interface CreateNotificationRulePayload {
  name: string;
  event: NotificationEvent;
  channel: NotificationChannel;
  conditions?: Record<string, NotificationConditionValue>;
  recipients?: string[];
  subject?: string | null;
  isActive?: boolean;
}

/** PATCH: передаются только изменяемые поля. */
export type UpdateNotificationRulePayload = Partial<CreateNotificationRulePayload>;

export const NOTIFICATION_CHANNELS: NotificationChannel[] = [
  'in_app',
  'email',
  'telegram',
  'webhook',
];

export const NOTIFICATION_STATUSES: NotificationStatus[] = ['pending', 'sent', 'failed'];

export const NOTIFICATION_EVENTS: NotificationEvent[] = [
  'budget.threshold',
  'invoice.overdue',
  'balance.low',
  'scheduled.due',
  'contract.expiring',
  'employee.document_expiring',
  'employee.contract_expiring',
  'employee.probation_ending',
  'employee.birthday',
];

/**
 * Пороги, которые правило трактует как числа, а не как точное совпадение:
 * в форме они редактируются отдельными полями и не попадают в «точные» условия.
 */
export const CONDITION_THRESHOLD_KEYS = [
  'percentAtLeast',
  'balanceBelow',
  'daysLeftBelow',
] as const;

/** Служебные условия, которые не участвуют в точном сопоставлении. */
export const RESERVED_CONDITION_KEYS: string[] = [
  ...CONDITION_THRESHOLD_KEYS,
  'throttleHours',
];

export function notificationFromApi(raw: {
  id: number;
  userId: number | null;
  channel: string;
  event: string;
  subject: string | null;
  body: string;
  status: string;
  recipient: string | null;
  error: string | null;
  read: boolean;
  readAt: string | null;
  sentAt: string | null;
  createdAt: string;
  payload: Record<string, unknown> | null;
}): Notification {
  return {
    id: raw.id,
    userId: raw.userId,
    channel: raw.channel as NotificationChannel,
    event: raw.event as NotificationEvent,
    subject: raw.subject,
    body: raw.body,
    status: raw.status as NotificationStatus,
    recipient: raw.recipient,
    error: raw.error,
    read: raw.read,
    readAt: raw.readAt,
    sentAt: raw.sentAt,
    createdAt: raw.createdAt,
    payload: raw.payload ?? {},
  };
}

export function notificationRuleFromApi(raw: {
  id: number;
  name: string;
  event: string;
  channel: string;
  conditions: Record<string, NotificationConditionValue> | null;
  recipients: string[] | null;
  subject: string | null;
  isActive: boolean;
  createdAt: string;
  updatedAt: string | null;
}): NotificationRule {
  return {
    id: raw.id,
    name: raw.name,
    event: raw.event as NotificationEvent,
    channel: raw.channel as NotificationChannel,
    conditions: raw.conditions ?? {},
    recipients: raw.recipients ?? [],
    subject: raw.subject,
    isActive: raw.isActive,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}

/** «Точные» условия правила: всё, кроме служебных порогов. */
export function exactConditions(
  conditions: Record<string, NotificationConditionValue>,
): Record<string, NotificationConditionValue> {
  return Object.fromEntries(
    Object.entries(conditions).filter(([key]) => !RESERVED_CONDITION_KEYS.includes(key)),
  );
}
