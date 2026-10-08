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

export type TransactionKindFilter = 'income' | 'expense' | 'all';

/** Client-side filter state of the transactions page. */
export interface TransactionFilters {
  /** API filter: walletId */
  walletId: number | null;
  /** API filter: type (transfers are never filtered server-side) */
  type: TransactionKindFilter;
  /** API filter: from (Y-m-d), applied only together with `to` */
  from: string | null;
  /** API filter: to (Y-m-d), applied only together with `from` */
  to: string | null;
  /** API filter: projectId */
  projectId?: number | null;
  /** Client-side search over description/counterparty */
  search: string;
}

export const EMPTY_TRANSACTION_FILTERS: TransactionFilters = {
  walletId: null,
  type: 'all',
  from: null,
  to: null,
  projectId: null,
  search: '',
};

/** Translates UI filters into API.md query params. */
export function toApiParams(filters: TransactionFilters): {
  walletId?: number;
  type?: 'income' | 'expense';
  from?: string;
  to?: string;
  projectId?: number;
} {
  const params: {
    walletId?: number;
    type?: 'income' | 'expense';
    from?: string;
    to?: string;
    projectId?: number;
  } = {};
  if (filters.walletId !== null) params.walletId = filters.walletId;
  if (filters.type !== 'all') params.type = filters.type;
  // per API.md: from/to apply only when both are present
  if (filters.from && filters.to) {
    params.from = filters.from;
    params.to = filters.to;
  }
  if (filters.projectId !== undefined && filters.projectId !== null) {
    params.projectId = filters.projectId;
  }
  return params;
}
