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

export type TaxRegime = 'usn_income' | 'usn_income_expense' | 'patent' | 'osno';

export const TAX_REGIMES: TaxRegime[] = ['usn_income', 'usn_income_expense', 'patent', 'osno'];

export const TAX_REGIME_LABELS: Record<TaxRegime, string> = {
  usn_income: 'УСН «Доходы»',
  usn_income_expense: 'УСН «Доходы минус расходы»',
  patent: 'Патент',
  osno: 'ОСНО',
};

export const LEGAL_ENTITY_CURRENCIES = ['RUB', 'USD', 'EUR'] as const;

/** Юрлицо (GET/POST /legal-entities). */
export interface LegalEntity {
  id: number;
  name: string;
  inn: string | null;
  kpp: string | null;
  ogrn: string | null;
  taxRegime: TaxRegime;
  taxRegimeLabel: string;
  taxRate: number | null;
  region: string | null;
  currency: string;
  isActive: boolean;
  signature: string | null;
  stamp: string | null;
  createdAt: string | null;
  updatedAt: string | null;
}

export interface LegalEntityListFilters {
  search?: string;
  status?: 'active' | 'inactive' | null;
  page?: number;
  perPage?: number;
}

export interface CreateLegalEntityPayload {
  name: string;
  inn?: string | null;
  kpp?: string | null;
  ogrn?: string | null;
  taxRegime?: TaxRegime;
  taxRate?: number | null;
  region?: string | null;
  currency?: string;
  isActive?: boolean;
  signature?: string | null;
  stamp?: string | null;
}

export type UpdateLegalEntityPayload = Partial<CreateLegalEntityPayload>;

/** Банковские реквизиты юрлица (GET/POST /legal-entities/{id}/requisites). */
export interface LegalEntityRequisite {
  id: number;
  legalEntityId: number;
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

export interface CreateLegalEntityRequisitePayload {
  name?: string;
  bankName?: string | null;
  bankBik?: string | null;
  bankAccount?: string | null;
  bankCorrespondentAccount?: string | null;
  isDefault?: boolean;
  sortOrder?: number;
}

export type UpdateLegalEntityRequisitePayload = Partial<CreateLegalEntityRequisitePayload>;

export function legalEntityRequisiteFromApi(raw: {
  id: number;
  legalEntityId: number;
  name: string;
  bankName: string | null;
  bankBik: string | null;
  bankAccount: string | null;
  bankCorrespondentAccount: string | null;
  isDefault: boolean;
  sortOrder: number;
  createdAt?: string | null;
  updatedAt?: string | null;
}): LegalEntityRequisite {
  return {
    id: raw.id,
    legalEntityId: raw.legalEntityId,
    name: raw.name,
    bankName: raw.bankName,
    bankBik: raw.bankBik,
    bankAccount: raw.bankAccount,
    bankCorrespondentAccount: raw.bankCorrespondentAccount,
    isDefault: raw.isDefault,
    sortOrder: raw.sortOrder,
    createdAt: raw.createdAt ?? null,
    updatedAt: raw.updatedAt ?? null,
  };
}

export function legalEntityFromApi(raw: {
  id: number;
  name: string;
  inn: string | null;
  kpp: string | null;
  ogrn: string | null;
  taxRegime: TaxRegime;
  taxRegimeLabel: string;
  taxRate: number | null;
  region: string | null;
  currency: string;
  isActive: boolean;
  signature: string | null;
  stamp: string | null;
  createdAt: string | null;
  updatedAt: string | null;
}): LegalEntity {
  return {
    id: raw.id,
    name: raw.name,
    inn: raw.inn,
    kpp: raw.kpp,
    ogrn: raw.ogrn,
    taxRegime: raw.taxRegime,
    taxRegimeLabel: raw.taxRegimeLabel,
    taxRate: raw.taxRate,
    region: raw.region,
    currency: raw.currency,
    isActive: raw.isActive,
    signature: raw.signature,
    stamp: raw.stamp,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}

/** Доступ пользователя к юрлицу (GET/POST /legal-entities/{id}/access). */
export interface LegalEntityAccess {
  legalEntityId: number;
  userId: string;
  email: string | null;
  firstName: string | null;
  lastName: string | null;
  middleName: string | null;
}

/** Доступное имя пользователя для списков. */
export function legalEntityUserName(
  access: Pick<LegalEntityAccess, 'firstName' | 'lastName' | 'middleName' | 'email' | 'userId'>,
): string {
  const full = [access.lastName, access.firstName, access.middleName].filter(Boolean).join(' ');
  return full || access.email || access.userId;
}

/** Строка консолидированного отчёта по одному юрлицу. */
export interface ConsolidatedEntityRow {
  legalEntityId: number;
  name: string;
  taxRegime: TaxRegime;
  taxRate: number | null;
  income: Kopecks;
  expense: Kopecks;
  profit: Kopecks;
  netChange: Kopecks;
  assets: Kopecks;
}

/** Разбивка по налоговым режимам. */
export interface ConsolidatedByRegimeRow {
  taxRegime: TaxRegime;
  entities: number;
  income: Kopecks;
  expense: Kopecks;
  profit: Kopecks;
  netChange: Kopecks;
  assets: Kopecks;
}

/** Консолидированный отчёт (GET /legal-entities/consolidated-report). */
export interface ConsolidatedReport {
  from: string;
  to: string;
  baseCurrency: string;
  entities: ConsolidatedEntityRow[];
  byRegime: ConsolidatedByRegimeRow[];
  totals: {
    entities: number;
    income: Kopecks;
    expense: Kopecks;
    profit: Kopecks;
    netChange: Kopecks;
    assets: Kopecks;
  };
  warnings: unknown[];
}

export function consolidatedReportFromApi(raw: {
  from: string;
  to: string;
  baseCurrency: string;
  entities: Array<{
    legalEntityId: number;
    name: string;
    taxRegime: TaxRegime;
    taxRate: number | null;
    income: number;
    expense: number;
    profit: number;
    netChange: number;
    assets: number;
  }>;
  byRegime: Array<{
    taxRegime: TaxRegime;
    entities: number;
    income: number;
    expense: number;
    profit: number;
    netChange: number;
    assets: number;
  }>;
  totals: {
    entities: number;
    income: number;
    expense: number;
    profit: number;
    netChange: number;
    assets: number;
  };
  warnings: unknown[];
}): ConsolidatedReport {
  return {
    from: raw.from,
    to: raw.to,
    baseCurrency: raw.baseCurrency,
    entities: raw.entities.map((row) => ({
      legalEntityId: row.legalEntityId,
      name: row.name,
      taxRegime: row.taxRegime,
      taxRate: row.taxRate,
      income: asKopecks(row.income),
      expense: asKopecks(row.expense),
      profit: asKopecks(row.profit),
      netChange: asKopecks(row.netChange),
      assets: asKopecks(row.assets),
    })),
    byRegime: raw.byRegime.map((row) => ({
      taxRegime: row.taxRegime,
      entities: row.entities,
      income: asKopecks(row.income),
      expense: asKopecks(row.expense),
      profit: asKopecks(row.profit),
      netChange: asKopecks(row.netChange),
      assets: asKopecks(row.assets),
    })),
    totals: {
      entities: raw.totals.entities,
      income: asKopecks(raw.totals.income),
      expense: asKopecks(raw.totals.expense),
      profit: asKopecks(raw.totals.profit),
      netChange: asKopecks(raw.totals.netChange),
      assets: asKopecks(raw.totals.assets),
    },
    warnings: raw.warnings,
  };
}