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

import { asKopecks, type Kopecks } from '../shared/lib/money';

/** Провайдер CRM-интеграции. */
export type CrmProviderCode = 'amocrm' | 'bitrix24';

/** Тип CRM-события. */
export type CrmEventType = 'deal_won' | 'deal_lost' | 'deal_stage_changed';

/** Статус обработки CRM-события в журнале. */
export type CrmEventStatus = 'received' | 'processed' | 'skipped' | 'failed';

/** Провайдер и его настройки (`GET /crm/providers` → `providers[]`). */
export interface CrmProvider {
  code: CrmProviderCode;
  displayName: string;
  enabled: boolean;
  webhookConfigured: boolean;
  /** Инструкция по настройке webhook'а в самой CRM. */
  instructions: string | null;
  /** Путь webhook'а с плейсхолдером секрета, напр. `/crm/webhook/amocrm/{secret}`. */
  path: string;
}

/** Тело `GET /crm/providers` (и ответ `PATCH /crm/settings`). */
export interface CrmSettings {
  providers: CrmProvider[];
  defaultDueDays: number;
  defaultWalletId: number | null;
  handleStageChanged: boolean;
  /** Менеджеры видят только сделки, где они ответственные (admin-only). */
  managersSeeOnlyOwnDeals: boolean;
  /** Присутствует только в ответе `PATCH` при `generateSecret: true`. */
  webhookSecret?: string;
}

/** Тело `PATCH /crm/settings`: передаются только изменяемые поля. */
export interface UpdateCrmSettingsPayload {
  provider?: CrmProviderCode;
  enabled?: boolean;
  webhookSecret?: string;
  generateSecret?: boolean;
  defaultDueDays?: number;
  defaultWalletId?: number | null;
  handleStageChanged?: boolean;
  managersSeeOnlyOwnDeals?: boolean;
}

/** Базовый URL webhook'а (`GET /crm/webhook-url/{provider}`). */
export interface CrmWebhookUrl {
  provider: CrmProviderCode;
  displayName: string;
  webhookConfigured: boolean;
  path: string;
}

/** Состояние подключения к amoCRM (`GET /crm/amocrm/connection`). */
export type AmoConnectionStatus = 'connected' | 'invalid' | 'disabled';

export interface AmoConnection {
  configured: boolean;
  status: AmoConnectionStatus;
  accountId: number | null;
  subdomain: string | null;
  tokenMask: string | null;
  lastCheckedAt: string | null;
  lastError: string | null;
  oauthClientId: string | null;
  oauthClientSecretConfigured: boolean;
}

/** Тело `PUT /crm/amocrm/connection/oauth`. */
export interface AmoOAuthAppPayload {
  clientId: string;
  /** Пусто/не передано — оставить сохранённый секрет. */
  clientSecret?: string;
}

/** Результат проверки токена (`POST /crm/amocrm/connection/test`). */
export interface AmoConnectionTestResult {
  accountId: number;
  name: string;
  subdomain: string;
}

/** Тело подключения (`PUT /crm/amocrm/connection`). */
export interface AmoConnectionPayload {
  subdomain: string;
  token: string;
}

export const AMO_CONNECTION_STATUS_LABELS: Record<AmoConnectionStatus, string> = {
  connected: 'Подключено',
  invalid: 'Ошибка',
  disabled: 'Не подключено',
};

export const AMO_CONNECTION_STATUS_THEME: Record<
  AmoConnectionStatus,
  'success' | 'danger' | 'normal'
> = {
  connected: 'success',
  invalid: 'danger',
  disabled: 'normal',
};

/** Запуск extract/load-миграции amoCRM (`GET /crm/amocrm/import/runs`). */
export interface AmoImportRun {
  id: number;
  phase: 'extract' | 'load' | 'verify';
  entityType: string;
  status: 'pending' | 'running' | 'completed' | 'failed' | 'paused';
  cursor: string | null;
  extractedCount: number;
  loadedCount: number;
  skippedCount: number;
  failedCount: number;
  lastError: string | null;
  startedAt: string | null;
  finishedAt: string | null;
  createdAt: string;
}

/** Итог запуска миграции (`POST /crm/amocrm/import/extract|load`). */
export interface AmoImportSummary {
  phase: AmoImportRun['phase'];
  startedAt: string;
  finishedAt: string;
  totals: {
    extractedCount: number;
    loadedCount: number;
    skippedCount: number;
    failedCount: number;
  };
  runs: AmoImportRun[];
}

/** Пользователь amoCRM и его сопоставление с сотрудником Finik. */
export interface CrmUserMappingItem {
  amoUserId: number;
  amoName: string | null;
  amoEmail: string | null;
  finikUserId: number | null;
  finikUserName: string | null;
  finikUserEmail: string | null;
  /** ISO 8601; null — строки маппинга ещё нет. */
  updatedAt: string | null;
}

/** Сотрудник Finik для выбора в маппинге. */
export interface CrmUserMappingFinikUser {
  id: number;
  email: string;
  name: string;
  roles: string[];
}

/** Тело `GET /crm/amocrm/user-mappings`. */
export interface CrmUserMappingsResponse {
  items: CrmUserMappingItem[];
  users: CrmUserMappingFinikUser[];
}

/** Тело `PUT /crm/amocrm/user-mappings/{amoUserId}`. */
export interface SaveCrmUserMappingPayload {
  finikUserId: number | null;
}

export const AMO_IMPORT_STATUS_LABELS: Record<AmoImportRun['status'], string> = {
  pending: 'Ожидает',
  running: 'Выполняется',
  completed: 'Завершён',
  failed: 'Ошибка',
  paused: 'Пауза',
};

export const AMO_IMPORT_STATUS_THEME: Record<
  AmoImportRun['status'],
  'success' | 'danger' | 'warning' | 'normal'
> = {
  pending: 'normal',
  running: 'warning',
  completed: 'success',
  failed: 'danger',
  paused: 'normal',
};

export const AMO_IMPORT_PHASE_LABELS: Record<AmoImportRun['phase'], string> = {
  extract: 'Выгрузка',
  load: 'Загрузка',
  verify: 'Проверка',
};

export const AMO_IMPORT_ENTITY_LABELS: Record<string, string> = {
  users: 'Пользователи',
  pipelines: 'Воронки',
  custom_fields: 'Дополнительные поля',
  tags: 'Теги',
  companies: 'Компании',
  contacts: 'Контакты',
  leads: 'Сделки',
  lead_contacts: 'Связи сделок с контактами',
  tasks: 'Задачи',
  notes: 'Примечания',
  calls: 'Звонки',
  events: 'События',
  unsorted: 'Неразобранное',
  customers: 'Покупатели',
  catalogs: 'Каталоги',
  catalog_elements: 'Элементы каталогов',
};

/** Запись журнала CRM-событий (`GET /crm/events`, `GET /counterparties/{id}/crm-events`). */
export interface CrmEvent {
  id: number;
  provider: CrmProviderCode;
  externalId: string;
  eventType: CrmEventType;
  status: CrmEventStatus;
  amount: Kopecks | null;
  currency: string | null;
  counterpartyName: string | null;
  counterpartyEmail: string | null;
  counterpartyPhone: string | null;
  counterpartyInn: string | null;
  counterpartyId: number | null;
  scheduledPaymentId: number | null;
  dealName: string | null;
  /** Y-m-d */
  closesAt: string | null;
  /** Пояснение обработки (успех/причина пропуска/ошибка). */
  message: string | null;
  createdAt: string;
}

/** Фильтры журнала `GET /crm/events`. */
export interface CrmEventFilters {
  provider?: CrmProviderCode | null;
  eventType?: CrmEventType | null;
  status?: CrmEventStatus | null;
}

/** Приводит запись журнала с бэкенда, брендируя сумму как копейки. */
export function crmEventFromApi(raw: CrmEvent): CrmEvent {
  return { ...raw, amount: raw.amount === null ? null : asKopecks(raw.amount) };
}

export const CRM_PROVIDER_LABELS: Record<CrmProviderCode, string> = {
  amocrm: 'amoCRM',
  bitrix24: 'Битрикс24',
};

export const CRM_EVENT_TYPE_LABELS: Record<CrmEventType, string> = {
  deal_won: 'Сделка выиграна',
  deal_lost: 'Сделка проиграна',
  deal_stage_changed: 'Смена стадии',
};

export const CRM_EVENT_STATUS_LABELS: Record<CrmEventStatus, string> = {
  received: 'Получено',
  processed: 'Обработано',
  skipped: 'Пропущено',
  failed: 'Ошибка',
};

export const CRM_EVENT_STATUS_THEME: Record<CrmEventStatus, 'success' | 'info' | 'warning' | 'danger'> = {
  received: 'info',
  processed: 'success',
  skipped: 'warning',
  failed: 'danger',
};

/** Тип транзакции планового платежа по CRM-событию — всегда поступление. */
export const CRM_DEFAULT_DIRECTION = 'in';

/** Верхняя граница срока оплаты по умолчанию (совпадает с бэкендом). */
export const CRM_MAX_DUE_DAYS = 3650;
