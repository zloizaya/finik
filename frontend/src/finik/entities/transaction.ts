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

export type TransactionType = 'income' | 'expense' | 'transfer';

/** Transaction entity (GET /transactions). Amounts are kopecks, always positive. */
export interface Transaction {
  id: number;
  type: TransactionType;
  amount: Kopecks;
  /** Y-m-d */
  date: string;
  walletId: number;
  walletName: string;
  categoryId: number | null;
  categoryName: string | null;
  categoryType: string | null;
  description: string | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId?: number | null;
  contactName?: string | null;
  vatRate: number | null;
  transferGroupId: number | null;
  projectId: number | null;
  departmentId: number | null;
  departmentName: string | null;
  productId: number | null;
  productName: string | null;
  employeeId: number | null;
  employeeName: string | null;
  /** Кто создал операцию: пользователь, банковская выгрузка или система. */
  createdByType: 'user' | 'bank' | 'system' | null;
  createdByUserId: number | null;
  createdByName: string | null;
  bankConnectionId: number | null;
}

export function transactionFromApi(raw: {
  id: number;
  type: string;
  amount: number;
  date: string;
  walletId: number;
  walletName: string;
  categoryId: number | null;
  categoryName: string | null;
  categoryType: string | null;
  description: string | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId?: number | null;
  contactName?: string | null;
  vatRate: number | null;
  transferGroupId: number | null;
  projectId: number | null;
  productId?: number | null;
  productName?: string | null;
  employeeId?: number | null;
  employeeName?: string | null;
  departmentId?: number | null;
  departmentName?: string | null;
  createdByType?: string | null;
  createdByUserId?: number | null;
  createdByName?: string | null;
  bankConnectionId?: number | null;
}): Transaction {
  return {
    id: raw.id,
    type: raw.type as TransactionType,
    amount: asKopecks(raw.amount),
    date: raw.date,
    walletId: raw.walletId,
    walletName: raw.walletName,
    categoryId: raw.categoryId,
    categoryName: raw.categoryName,
    categoryType: raw.categoryType,
    description: raw.description,
    counterpartyId: raw.counterpartyId,
    counterpartyName: raw.counterpartyName,
    contactId: raw.contactId ?? null,
    contactName: raw.contactName ?? null,
    vatRate: raw.vatRate,
    transferGroupId: raw.transferGroupId,
    projectId: raw.projectId,
    departmentId: raw.departmentId ?? null,
    departmentName: raw.departmentName ?? null,
    productId: raw.productId ?? null,
    productName: raw.productName ?? null,
    employeeId: raw.employeeId ?? null,
    employeeName: raw.employeeName ?? null,
    createdByType: (raw.createdByType as Transaction['createdByType']) ?? null,
    createdByUserId: raw.createdByUserId ?? null,
    createdByName: raw.createdByName ?? null,
    bankConnectionId: raw.bankConnectionId ?? null,
  };
}

/** Transfer pair shown as one logical row: [outgoing, incoming] share transferGroupId. */
export interface TransferPair {
  groupId: number;
  from: Transaction;
  to: Transaction;
  amount: Kopecks;
  date: string;
  description: string | null;
}
