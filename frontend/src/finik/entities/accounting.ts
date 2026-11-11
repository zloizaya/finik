/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type AccountType = 'asset' | 'liability' | 'equity' | 'income' | 'expense';
export type EntryStatus = 'draft' | 'posted' | 'reversed' | 'failed';
export type PeriodStatus = 'open' | 'closed';

export interface Account {
  id: number;
  code: string;
  name: string;
  accountType: AccountType;
  parentId: number | null;
  isActive: boolean;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface AccountingEntryLine {
  id: number;
  entryId: number;
  accountId: number;
  accountCode: string | null;
  accountName: string | null;
  debit: Kopecks;
  credit: Kopecks;
  amount: Kopecks;
  currency: string;
  memo: string | null;
  counterpartyId: number | null;
  dealId: number | null;
  createdAt: string;
}

export interface AccountingEntry {
  id: number;
  entryDate: string;
  description: string | null;
  sourceEntityType: string | null;
  sourceEntityId: number | null;
  eventType: string;
  dealId: number | null;
  status: EntryStatus;
  errorMessage: string | null;
  postedAt: string | null;
  reversalOfId: number | null;
  createdBy: number | null;
  createdAt: string;
  updatedAt: string | null;
  lines: AccountingEntryLine[];
}

export interface AccountingPeriod {
  id: number;
  period: string;
  status: PeriodStatus;
  closedAt: string | null;
  closedBy: number | null;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface AccountingAccountRef {
  id: number;
  code: string;
  name: string;
}

export interface AccountingRule {
  id: number;
  eventType: string;
  debitAccountId: number;
  debitAccount: AccountingAccountRef | null;
  creditAccountId: number;
  creditAccount: AccountingAccountRef | null;
  vatAccountId: number | null;
  vatAccount: AccountingAccountRef | null;
  vatRateBp: number | null;
  applyVat: boolean;
  isActive: boolean;
  createdAt?: string;
  updatedAt?: string | null;
}

export interface TrialBalanceRow {
  accountId: number;
  code: string;
  name: string;
  accountType: AccountType;
  currency: string;
  openingDebit: Kopecks;
  openingCredit: Kopecks;
  turnoverDebit: Kopecks;
  turnoverCredit: Kopecks;
  closingDebit: Kopecks;
  closingCredit: Kopecks;
}

export interface TrialBalanceTotals {
  openingDebit: Kopecks;
  openingCredit: Kopecks;
  turnoverDebit: Kopecks;
  turnoverCredit: Kopecks;
  closingDebit: Kopecks;
  closingCredit: Kopecks;
}

export interface TrialBalance {
  from: string;
  to: string;
  currency: string | null;
  items: TrialBalanceRow[];
  totals: TrialBalanceTotals;
}

export interface CreateAccountPayload {
  code: string;
  name: string;
  accountType: AccountType;
  parentId?: number | null;
  isActive?: boolean;
}

export type UpdateAccountPayload = Partial<CreateAccountPayload>;

export interface EntryLinePayload {
  accountId: number;
  debit: Kopecks;
  credit: Kopecks;
  currency: string;
  memo?: string | null;
}

export interface CreateEntryPayload {
  entryDate: string;
  description: string;
  dealId?: number | null;
  lines: EntryLinePayload[];
}

export interface UpdateAccountingRulePayload {
  debitAccountId?: number;
  creditAccountId?: number;
  vatAccountId?: number | null;
  vatRateBp?: number | null;
  applyVat?: boolean;
  isActive?: boolean;
}

export interface AccountingEntryFilters {
  from?: string | null;
  to?: string | null;
  status?: EntryStatus | null;
  dealId?: number | null;
  sourceEntityType?: string | null;
  page?: number;
  perPage?: number;
}

function asNumber(value: unknown): number {
  return typeof value === 'number' ? value : Number(value);
}

function asNullableNumber(value: unknown): number | null {
  return value === null || value === undefined || value === '' ? null : asNumber(value);
}

function asNullableString(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null;
}

export function accountFromApi(raw: Record<string, unknown>): Account {
  return {
    id: asNumber(raw.id),
    code: String(raw.code ?? ''),
    name: String(raw.name ?? ''),
    accountType: (raw.accountType as AccountType) ?? 'asset',
    parentId: asNullableNumber(raw.parentId),
    isActive: Boolean(raw.isActive),
    createdAt: raw.createdAt as string | undefined,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

export function accountingEntryFromApi(raw: Record<string, unknown>): AccountingEntry {
  return {
    id: asNumber(raw.id),
    entryDate: String(raw.entryDate ?? ''),
    description: asNullableString(raw.description),
    sourceEntityType: asNullableString(raw.sourceEntityType),
    sourceEntityId: asNullableNumber(raw.sourceEntityId),
    eventType: String(raw.eventType ?? ''),
    dealId: asNullableNumber(raw.dealId),
    status: (raw.status as EntryStatus) ?? 'draft',
    errorMessage: asNullableString(raw.errorMessage),
    postedAt: asNullableString(raw.postedAt),
    reversalOfId: asNullableNumber(raw.reversalOfId),
    createdBy: asNullableNumber(raw.createdBy),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: asNullableString(raw.updatedAt),
    lines: Array.isArray(raw.lines)
      ? raw.lines.map((line) => {
          const data = line as Record<string, unknown>;
          return {
            id: asNumber(data.id),
            entryId: asNumber(data.entryId),
            accountId: asNumber(data.accountId),
            accountCode: asNullableString(data.accountCode),
            accountName: asNullableString(data.accountName),
            debit: asKopecks(asNumber(data.debit ?? 0)),
            credit: asKopecks(asNumber(data.credit ?? 0)),
            amount: asKopecks(asNumber(data.amount ?? 0)),
            currency: String(data.currency ?? 'RUB'),
            memo: asNullableString(data.memo),
            counterpartyId: asNullableNumber(data.counterpartyId),
            dealId: asNullableNumber(data.dealId),
            createdAt: String(data.createdAt ?? ''),
          };
        })
      : [],
  };
}

export function accountingPeriodFromApi(raw: Record<string, unknown>): AccountingPeriod {
  return {
    id: asNumber(raw.id),
    period: String(raw.period ?? ''),
    status: (raw.status as PeriodStatus) ?? 'open',
    closedAt: asNullableString(raw.closedAt),
    closedBy: asNullableNumber(raw.closedBy),
    createdAt: raw.createdAt as string | undefined,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

function accountRefFromApi(value: unknown): AccountingAccountRef | null {
  if (!value || typeof value !== 'object') return null;
  const raw = value as Record<string, unknown>;
  return { id: asNumber(raw.id), code: String(raw.code ?? ''), name: String(raw.name ?? '') };
}

export function accountingRuleFromApi(raw: Record<string, unknown>): AccountingRule {
  return {
    id: asNumber(raw.id),
    eventType: String(raw.eventType ?? ''),
    debitAccountId: asNumber(raw.debitAccountId),
    debitAccount: accountRefFromApi(raw.debitAccount),
    creditAccountId: asNumber(raw.creditAccountId),
    creditAccount: accountRefFromApi(raw.creditAccount),
    vatAccountId: asNullableNumber(raw.vatAccountId),
    vatAccount: accountRefFromApi(raw.vatAccount),
    vatRateBp: asNullableNumber(raw.vatRateBp),
    applyVat: Boolean(raw.applyVat),
    isActive: Boolean(raw.isActive),
    createdAt: raw.createdAt as string | undefined,
    updatedAt: (raw.updatedAt as string | null | undefined) ?? null,
  };
}

export function trialBalanceFromApi(raw: Record<string, unknown>): TrialBalance {
  const totals = (raw.totals as Record<string, unknown> | undefined) ?? {};
  return {
    from: String(raw.from ?? ''),
    to: String(raw.to ?? ''),
    currency: asNullableString(raw.currency),
    items: Array.isArray(raw.items)
      ? raw.items.map((row) => {
          const data = row as Record<string, unknown>;
          return {
            accountId: asNumber(data.accountId),
            code: String(data.code ?? ''),
            name: String(data.name ?? ''),
            accountType: (data.accountType as AccountType) ?? 'asset',
            currency: String(data.currency ?? 'RUB'),
            openingDebit: asKopecks(asNumber(data.openingDebit ?? 0)),
            openingCredit: asKopecks(asNumber(data.openingCredit ?? 0)),
            turnoverDebit: asKopecks(asNumber(data.turnoverDebit ?? 0)),
            turnoverCredit: asKopecks(asNumber(data.turnoverCredit ?? 0)),
            closingDebit: asKopecks(asNumber(data.closingDebit ?? 0)),
            closingCredit: asKopecks(asNumber(data.closingCredit ?? 0)),
          };
        })
      : [],
    totals: {
      openingDebit: asKopecks(asNumber(totals.openingDebit ?? 0)),
      openingCredit: asKopecks(asNumber(totals.openingCredit ?? 0)),
      turnoverDebit: asKopecks(asNumber(totals.turnoverDebit ?? 0)),
      turnoverCredit: asKopecks(asNumber(totals.turnoverCredit ?? 0)),
      closingDebit: asKopecks(asNumber(totals.closingDebit ?? 0)),
      closingCredit: asKopecks(asNumber(totals.closingCredit ?? 0)),
    },
  };
}

export const ACCOUNT_TYPE_LABELS: Record<AccountType, string> = {
  asset: 'Актив',
  liability: 'Пассив',
  equity: 'Капитал',
  income: 'Доход',
  expense: 'Расход',
};

export const ENTRY_STATUS_LABELS: Record<EntryStatus, string> = {
  draft: 'Черновик',
  posted: 'Проведена',
  reversed: 'Сторнирована',
  failed: 'Ошибка',
};

export const ENTRY_STATUS_THEMES: Record<EntryStatus, 'normal' | 'success' | 'warning' | 'danger' | 'info'> = {
  draft: 'normal',
  posted: 'success',
  reversed: 'warning',
  failed: 'danger',
};

export const ACCOUNTING_EVENT_TYPE_LABELS: Record<string, string> = {
  'invoice.created': 'Создание счёта',
  'invoice.payment_registered': 'Оплата счёта',
  'deal.won': 'Сделка выиграна',
  'deal.lost': 'Сделка проиграна',
  manual: 'Ручная проводка',
};
