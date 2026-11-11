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

export type TransactionKindFilter = 'income' | 'expense' | 'transfer' | 'all';

/** Client-side filter state of the transactions page. */
export interface TransactionFilters {
  /** API filter: walletId */
  walletId: number | null;
  /** API filter: type */
  type: TransactionKindFilter;
  /** API filter: from (Y-m-d), applied only together with `to` */
  from: string | null;
  /** API filter: to (Y-m-d), applied only together with `from` */
  to: string | null;
  /** API filter: amountFrom (kopecks, inclusive) */
  amountFrom: number | null;
  /** API filter: amountTo (kopecks, inclusive) */
  amountTo: number | null;
  /** API filter: categoryId */
  categoryId: number | null;
  /** API filter: counterpartyId */
  counterpartyId: number | null;
  /** API filter: employeeId */
  employeeId: number | null;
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
  amountFrom: null,
  amountTo: null,
  categoryId: null,
  counterpartyId: null,
  employeeId: null,
  projectId: null,
  search: '',
};

/** Translates UI filters into API.md query params. */
export function toApiParams(filters: TransactionFilters): {
  walletId?: number;
  type?: 'income' | 'expense' | 'transfer';
  from?: string;
  to?: string;
  amountFrom?: number;
  amountTo?: number;
  categoryId?: number;
  counterpartyId?: number;
  employeeId?: number;
  projectId?: number;
} {
  const params: {
    walletId?: number;
    type?: 'income' | 'expense' | 'transfer';
    from?: string;
    to?: string;
    amountFrom?: number;
    amountTo?: number;
    categoryId?: number;
    counterpartyId?: number;
    employeeId?: number;
    projectId?: number;
  } = {};
  if (filters.walletId !== null) params.walletId = filters.walletId;
  if (filters.type !== 'all') params.type = filters.type;
  // per API.md: from/to apply only when both are present
  if (filters.from && filters.to) {
    params.from = filters.from;
    params.to = filters.to;
  }
  if (filters.amountFrom !== null) params.amountFrom = filters.amountFrom;
  if (filters.amountTo !== null) params.amountTo = filters.amountTo;
  if (filters.categoryId !== null) params.categoryId = filters.categoryId;
  if (filters.counterpartyId !== null) params.counterpartyId = filters.counterpartyId;
  if (filters.employeeId !== null) params.employeeId = filters.employeeId;
  if (filters.projectId !== undefined && filters.projectId !== null) {
    params.projectId = filters.projectId;
  }
  return params;
}
