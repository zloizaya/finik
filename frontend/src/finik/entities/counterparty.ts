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
}

export interface CounterpartyListFilters {
  search?: string;
  /** Фильтр по флагам карточки (GET /counterparties?role=). */
  role?: 'customer' | 'supplier' | null;
  page?: number;
  perPage?: number;
}