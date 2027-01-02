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

import { customFieldValuesFromApi } from './custom-field';

/** Контрагент (GET /counterparties). */
export interface Counterparty {
  id: number;
  name: string;
  inn: string | null;
  kpp: string | null;
  ogrn: string | null;
  accountNumber: string | null;
  bankName: string | null;
  bik: string | null;
  correspondentAccount: string | null;
  /** Внешний идентификатор из синхронизации (Sber), null для ручных карточек. */
  externalId: string | null;
  /** ISO-8601 дата последней синхронизации, null для ручных карточек. */
  syncedAt: string | null;
  /** Юрлицо группы компаний (N4). */
  legalEntityId: number | null;
  /** Ответственный пользователь. */
  responsibleUserId: number | null;
  /** ФИО ответственного, как отдаёт GET /counterparties/{id}. */
  responsibleUserName: string | null;
  /** true — карточка доступна всем пользователям. */
  isAvailableForAll: boolean;
  /** ISO-8601 дата последнего обогащения через DaData. */
  dadataSyncedAt: string | null;
  /** Статус организации по DaData. */
  status: 'active' | 'liquidating' | 'liquidated' | 'bankrupt';
  okved: string | null;
  legalAddress: string | null;
  actualAddress: string | null;
  directorName: string | null;
  /** Должность руководителя. */
  directorStatus?: string | null;
  /** Основание полномочий руководителя. */
  directorBasis?: string | null;
  /** ID канонического контрагента, если карточка объединена. */
  mergedIntoId: number | null;
  /** Телефон (справочно). */
  phone?: string | null;
  /** E-mail. */
  email?: string | null;
  /** Покупатель. */
  isCustomer?: boolean;
  /** Поставщик. */
  isSupplier?: boolean;
  /** Кредитный лимит в копейках. */
  creditLimit?: number | null;
  /** Срок оплаты в днях. */
  paymentTermDays?: number | null;
  /** Заметки. */
  notes?: string | null;
  /** Значения пользовательских полей `{code: value}`; приходят только из GET /counterparties/{id}. */
  customFields?: Record<string, unknown>;
}

/** Банковский реквизит контрагента. */
export interface CounterpartyRequisite {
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
}

export interface CreateCounterpartyRequisitePayload {
  name?: string;
  bankName: string;
  bankBik: string;
  bankAccount: string;
  bankCorrespondentAccount: string;
  isDefault?: boolean;
}

export type UpdateCounterpartyRequisitePayload = Partial<CreateCounterpartyRequisitePayload>;

export function counterpartyRequisiteFromApi(raw: Record<string, unknown>): CounterpartyRequisite {
  return raw as unknown as CounterpartyRequisite;
}

export interface CounterpartyEnrichResult {
  enriched: boolean;
  reason?: string;
  changes: Array<{ field: string; from: string | null; to: string | null }>;
}

export interface DaDataSettings {
  configured: boolean;
  enabled: boolean;
  apiKeyConfigured: boolean;
  secretConfigured: boolean;
  suggestionsUrl: string;
  cleanerUrl: string;
}

export interface CounterpartyDuplicateGroup {
  matchType: string;
  key: string;
  suggestedCanonicalId: number;
  counterparties: Array<{ id: number; name: string; inn: string | null; ogrn: string | null; email: string | null; phone: string | null }>;
}

/** Тело POST /counterparties (новая ручная карточка). */
export interface CreateCounterpartyPayload {
  name: string;
  inn?: string | null;
  kpp?: string | null;
  ogrn?: string | null;
  accountNumber?: string | null;
  bankName?: string | null;
  bik?: string | null;
  correspondentAccount?: string | null;
  legalEntityId?: number | null;
  directorStatus?: string | null;
  directorBasis?: string | null;
  responsibleUserId?: number | null;
  /** true — карточка доступна всем пользователям (по умолчанию на бэкенде true). */
  isAvailableForAll?: boolean;
  /** Значения пользовательских полей `{code: value}`. */
  customFields?: Record<string, unknown>;
}

/** Контрагент из API: нормализует значения пользовательских полей. */
export function counterpartyFromApi(raw: Record<string, unknown>): Counterparty {
  return {
    ...(raw as unknown as Counterparty),
    customFields: customFieldValuesFromApi(raw.customFields),
  };
}

/** Тело PATCH /counterparties/{id}: все поля создания опциональны. */
export type UpdateCounterpartyPayload = Partial<CreateCounterpartyPayload>;

export interface CounterpartyListFilters {
  search?: string;
  /** Фильтр по флагам карточки (GET /counterparties?role=). */
  role?: 'customer' | 'supplier' | null;
  legalEntityId?: number | null;
  page?: number;
  perPage?: number;
}