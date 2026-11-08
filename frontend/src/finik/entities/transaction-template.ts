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

/** Поля формы операции, которые заполняет выбранный шаблон. */
export interface TransactionTemplateFormPatch {
  walletId: string;
  amount: string;
  categoryId: string;
  description: string;
  counterpartyId: string;
  projectId: string;
  vatRate: number | null;
}

/**
 * Преобразует шаблон в значения формы. Дата всегда «сегодня» и в шаблон не
 * входит: шаблон хранит состав операции, а не дату.
 */
export function transactionTemplateToFormPatch(
  template: TransactionTemplate,
  date: string,
): TransactionTemplateFormPatch & { date: string } {
  return {
    walletId: template.walletId === null ? '' : String(template.walletId),
    amount: template.amount === null ? '' : (template.amount / 100).toFixed(2).replace('.', ','),
    categoryId: template.categoryId === null ? '' : String(template.categoryId),
    description: template.description ?? '',
    counterpartyId: template.counterpartyId === null ? '' : String(template.counterpartyId),
    projectId: template.projectId === null ? '' : String(template.projectId),
    vatRate: template.vatRate,
    date,
  };
}

/** У перевода нет категории — поле скрыто, а значение не сохраняется. */
export function templateTypeHasCategory(type: TransactionTemplateType): boolean {
  return type !== 'transfer';
}

export function templateCategoryIdForType(
  type: TransactionTemplateType,
  categoryId: number | null,
): number | null {
  return templateTypeHasCategory(type) ? categoryId : null;
}

export const TRANSACTION_TEMPLATE_TYPE_LABELS: Record<TransactionTemplateType, string> = {
  income: 'Доход',
  expense: 'Расход',
  transfer: 'Перевод',
};
