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
}

/** Базовый URL webhook'а (`GET /crm/webhook-url/{provider}`). */
export interface CrmWebhookUrl {
  provider: CrmProviderCode;
  displayName: string;
  webhookConfigured: boolean;
  path: string;
}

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
