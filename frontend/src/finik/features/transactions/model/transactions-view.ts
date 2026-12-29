/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Transaction, TransactionType } from '../../../entities/transaction';
import type { TransactionKindFilter } from '../../../entities/transaction-filters';
import { formatDateRu } from '../../../shared/lib/date';

export interface TransactionFilterState {
  walletId: number | null;
  kind: TransactionKindFilter;
  from: string | null;
  to: string | null;
  search: string;
}

export type TransactionFilterChipKey = 'wallet' | 'type' | 'period' | 'search';

export interface TransactionFilterChip {
  key: TransactionFilterChipKey;
  label: string;
  patch: Partial<TransactionFilterState>;
}

const KIND_LABELS: Record<Exclude<TransactionKindFilter, 'all'>, string> = {
  income: 'Доходы',
  expense: 'Расходы',
  transfer: 'Переводы',
};

const TYPE_LABELS: Record<TransactionType, string> = {
  income: 'Доход',
  expense: 'Расход',
  transfer: 'Перевод',
};

export function transactionTypeLabel(type: TransactionType): string {
  return TYPE_LABELS[type];
}

/** Активные фильтры транзакций в виде чипов со сбросом соответствующего поля. */
export function buildTransactionFilterChips(
  filters: TransactionFilterState,
  walletName?: string | null,
): TransactionFilterChip[] {
  const chips: TransactionFilterChip[] = [];
  if (filters.walletId !== null) {
    chips.push({
      key: 'wallet',
      label: `Кошелёк: ${walletName ?? `#${filters.walletId}`}`,
      patch: { walletId: null },
    });
  }
  if (filters.kind !== 'all') {
    chips.push({
      key: 'type',
      label: `Тип: ${KIND_LABELS[filters.kind]}`,
      patch: { kind: 'all' },
    });
  }
  if (filters.from !== null || filters.to !== null) {
    const periodLabel =
      filters.from && filters.to
        ? `${formatDateRu(filters.from)} — ${formatDateRu(filters.to)}`
        : filters.from
          ? `с ${formatDateRu(filters.from)}`
          : `по ${formatDateRu(filters.to ?? '')}`;
    chips.push({
      key: 'period',
      label: `Период: ${periodLabel}`,
      patch: { from: null, to: null },
    });
  }
  if (filters.search.trim() !== '') {
    chips.push({
      key: 'search',
      label: `Поиск: «${filters.search.trim()}»`,
      patch: { search: '' },
    });
  }
  return chips;
}

export function transactionCategoryLabel(categoryName: string | null): {
  text: string;
  isUncategorized: boolean;
} {
  if (categoryName === null || categoryName.trim() === '') {
    return { text: 'Без категории', isUncategorized: true };
  }
  return { text: categoryName, isUncategorized: false };
}

export interface TransactionSecondaryField {
  key: string;
  label: string;
  value: string;
}

/** Дополнительные колонки: на планшете/мобильном показываются в карточке/второй строке. */
export function transactionSecondaryFields(
  transaction: Transaction,
  projectName: string | null | undefined,
  options: { projectEnabled: boolean },
): TransactionSecondaryField[] {
  const fields: TransactionSecondaryField[] = [];
  if (options.projectEnabled && transaction.projectId !== null) {
    fields.push({
      key: 'project',
      label: 'Проект',
      value: projectName ?? `#${transaction.projectId}`,
    });
  }
  if (transaction.productName) {
    fields.push({ key: 'product', label: 'Товар', value: transaction.productName });
  }
  if (transaction.employeeName) {
    fields.push({ key: 'employee', label: 'Сотрудник', value: transaction.employeeName });
  }
  if (transaction.departmentName) {
    fields.push({
      key: 'department',
      label: 'Подразделение',
      value: transaction.departmentName,
    });
  }
  if (transaction.vatRate !== null) {
    fields.push({ key: 'vat', label: 'НДС', value: `${transaction.vatRate}%` });
  }
  if (transaction.transferGroupId !== null) {
    fields.push({
      key: 'transferGroup',
      label: 'Группа перевода',
      value: `#${transaction.transferGroupId}`,
    });
  }
  return fields;
}

/** Подпись видимого диапазона строк для компактной пагинации. */
export function formatPaginationRange(
  page: number,
  perPage: number,
  total: number,
  shownCount: number,
): string {
  if (total <= 0 || shownCount <= 0) return 'Показано 0 из 0';
  const safePage = Math.max(1, page);
  const safePerPage = Math.max(1, perPage);
  const start = (safePage - 1) * safePerPage + 1;
  const end = Math.min(total, start + shownCount - 1);
  return `Показано ${start}–${end} из ${total}`;
}

export function isLongTransactionText(text: string, limit = 48): boolean {
  return text.trim().length > limit;
}
