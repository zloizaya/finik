/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type TransactionTemplateType = 'income' | 'expense' | 'transfer';

export interface TransactionTemplate {
  id: number;
  name: string;
  type: TransactionTemplateType;
  walletId: number | null;
  walletName: string | null;
  toWalletId: number | null;
  toWalletName: string | null;
  categoryId: number | null;
  categoryName: string | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  projectId: number | null;
  projectName: string | null;
  amount: Kopecks | null;
  description: string | null;
  vatRate: number | null;
  vatIncluded: boolean;
  createdBy: number;
  legalEntityId: number | null;
  isShared: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export interface TransactionTemplateRaw {
  id: number;
  name: string;
  type: string;
  walletId: number | null;
  walletName: string | null;
  toWalletId: number | null;
  toWalletName: string | null;
  categoryId: number | null;
  categoryName: string | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  projectId: number | null;
  projectName: string | null;
  amount: number | null;
  description: string | null;
  vatRate: number | null;
  vatIncluded: boolean;
  createdBy: number;
  legalEntityId: number | null;
  isShared: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export function transactionTemplateFromApi(raw: TransactionTemplateRaw): TransactionTemplate {
  return {
    ...raw,
    type: raw.type === 'transfer' ? 'transfer' : raw.type === 'income' ? 'income' : 'expense',
    amount: raw.amount === null ? null : asKopecks(raw.amount),
  };
}

export const TRANSACTION_TEMPLATE_TYPE_LABELS: Record<TransactionTemplateType, string> = {
  income: 'Доход',
  expense: 'Расход',
  transfer: 'Перевод',
};
