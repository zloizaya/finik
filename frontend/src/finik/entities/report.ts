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

export interface ReportPeriod {
  from: string;
  to: string;
}

export interface CategorySplit {
  categoryId: number | null;
  categoryName: string;
  amount: Kopecks;
}

/**
 * Непересчитанная сумма: курс пары на нужную дату в базе отсутствует, поэтому
 * сумма не вошла в итог отчёта (отчёт считается по доступным курсам).
 */
export interface ReportWarning {
  code: string;
  currency: string;
  baseCurrency: string;
  date: string;
  amount: Kopecks;
  itemsCount: number;
  truncated: boolean;
}

interface ReportWarningRaw {
  code: string;
  currency: string;
  baseCurrency: string;
  date: string;
  amount: number;
  itemsCount: number;
  truncated: boolean;
}

/**
 * Человекочитаемый текст для известных «некурсовых» предупреждений отчёта.
 * Возвращает null для предупреждений о недостающих курсах — их рендерит
 * `ReportWarnings` отдельной строкой с валютой, датой и суммой.
 */
export function reportWarningMessage(warning: Pick<ReportWarning, 'code'>): string | null {
  switch (warning.code) {
    case 'ebitda.tax_basis_cash':
      return 'EBITDA: налоги рассчитаны по кассовому методу, при методе начисления показатель может быть искажён.';
    case 'ebitda.tax_amount_missing':
      return 'EBITDA: сумма налогов за период не найдена — показатель может быть завышен.';
    default:
      return null;
  }
}

/** Бэкенд всегда отдаёт warnings, но пустой список допустим и в старых ответах. */
export function warningsFromApi(raw: ReportWarningRaw[] | undefined | null): ReportWarning[] {
  if (!Array.isArray(raw)) return [];
  return raw.map((w) => ({
    code: w.code,
    currency: w.currency,
    baseCurrency: w.baseCurrency,
    date: w.date,
    amount: asKopecks(w.amount),
    itemsCount: w.itemsCount,
    truncated: Boolean(w.truncated),
  }));
}

/**
 * Объединение предупреждений нескольких отчётов дашборда: одна строка на пару
 * валют и дату, суммы и количество позиций складываются.
 */
export function mergeReportWarnings(...lists: ReportWarning[][]): ReportWarning[] {
  const merged = new Map<string, ReportWarning>();

  for (const list of lists) {
    for (const w of list) {
      const key = `${w.currency}|${w.baseCurrency}|${w.date}`;
      const existing = merged.get(key);
      if (existing) {
        existing.amount = asKopecks(existing.amount + w.amount);
        existing.itemsCount += w.itemsCount;
        existing.truncated = existing.truncated || w.truncated;
      } else {
        merged.set(key, { ...w });
      }
    }
  }

  return [...merged.values()].sort((a, b) => a.date.localeCompare(b.date) || a.currency.localeCompare(b.currency));
}

/** GET /reports/income-statement */
export interface IncomeStatement {
  period: ReportPeriod;
  income: Kopecks;
  expense: Kopecks;
  profit: Kopecks;
  /** EBITDA = прибыль + амортизация + налоги. */
  ebitda: Kopecks;
  /** Рентабельность EBITDA, %; null при нулевой выручке. */
  ebitdaMarginPercent: number | null;
  amortization: Kopecks;
  taxes: Kopecks;
  methodology?: IncomeStatementMethodology;
  incomeByCategory: CategorySplit[];
  expenseByCategory: CategorySplit[];
  warnings: ReportWarning[];
}

/** Методология расчёта EBITDA, отдаётся бэкендом для tooltip. */
export interface IncomeStatementMethodology {
  amortizationIncluded: boolean;
  taxesIncluded: boolean;
  taxesBasis: string;
  interestsIncluded: boolean;
}

/** Метод учёта отчёта (query `method`): cash — по операциям, accrual — по документам. */
export type ReportMethod = 'cash' | 'accrual';

/** GET /reports/cash-flow */
export interface CashFlow {
  period: ReportPeriod;
  operating: Kopecks;
  investing: Kopecks;
  financing: Kopecks;
  netChange: Kopecks;
  warnings: ReportWarning[];
}

/** GET /reports/balance-sheet */
export interface BalanceSheet {
  asOf: string;
  assets: Kopecks;
  liabilities: Kopecks;
  equity: Kopecks;
  /** Дебиторская задолженность (0 в кассовом методе). */
  receivables: Kopecks;
  /** Кредиторская задолженность (0 в кассовом методе). */
  payables: Kopecks;
  wallets: BalanceSheetWallet[];
  warnings: ReportWarning[];
}

export interface BalanceSheetWallet {
  id: number;
  name: string;
  currency: string;
  balance: Kopecks;
}

/** IBAN-бакеты просрочки: дни 0-30 / 31-60 / 61-90 / 90+. */
export interface ArApBuckets {
  d0_30: Kopecks;
  d31_60: Kopecks;
  d61_90: Kopecks;
  d90plus: Kopecks;
}

export type ArApKind = 'receivable' | 'payable';

/** Строка разбивки Дебиторки/Кредиторки по контрагенту. */
export interface ArApCounterpartyRow {
  counterpartyId: number;
  counterpartyName: string;
  amount: Kopecks;
  overdueAmount: Kopecks;
  buckets: ArApBuckets;
}

/** GET /reports/receivables и GET /reports/payables. */
export interface ArApReport {
  asOf: string;
  kind: ArApKind;
  total: Kopecks;
  byCounterparty: ArApCounterpartyRow[];
  warnings: ReportWarning[];
}

export function arApFromApi(raw: {
  asOf: string;
  kind: ArApKind;
  total: number;
  byCounterparty: {
    counterpartyId: number;
    counterpartyName: string;
    amount: number;
    overdueAmount: number;
    buckets: { d0_30: number; d31_60: number; d61_90: number; d90plus: number };
  }[];
  warnings?: ReportWarningRaw[];
}): ArApReport {
  return {
    asOf: raw.asOf,
    kind: raw.kind,
    total: asKopecks(raw.total),
    byCounterparty: raw.byCounterparty.map((row) => ({
      counterpartyId: row.counterpartyId,
      counterpartyName: row.counterpartyName,
      amount: asKopecks(row.amount),
      overdueAmount: asKopecks(row.overdueAmount),
      buckets: {
        d0_30: asKopecks(row.buckets.d0_30),
        d31_60: asKopecks(row.buckets.d31_60),
        d61_90: asKopecks(row.buckets.d61_90),
        d90plus: asKopecks(row.buckets.d90plus),
      },
    })),
    warnings: warningsFromApi(raw.warnings),
  };
}

function splitFromApi(raw: { categoryId: number | null; categoryName: string; amount: number }): CategorySplit {
  return { categoryId: raw.categoryId, categoryName: raw.categoryName, amount: asKopecks(raw.amount) };
}

export function incomeStatementFromApi(raw: {
  period: ReportPeriod;
  income: number;
  expense: number;
  profit: number;
  ebitda?: number;
  ebitdaMarginPercent?: number | null;
  amortization?: number;
  taxes?: number;
  methodology?: IncomeStatementMethodology;
  incomeByCategory: { categoryId: number | null; categoryName: string; amount: number }[];
  expenseByCategory: { categoryId: number | null; categoryName: string; amount: number }[];
  warnings?: ReportWarningRaw[];
}): IncomeStatement {
  return {
    period: raw.period,
    income: asKopecks(raw.income),
    expense: asKopecks(raw.expense),
    profit: asKopecks(raw.profit),
    ebitda: asKopecks(raw.ebitda ?? 0),
    ebitdaMarginPercent: raw.ebitdaMarginPercent ?? null,
    amortization: asKopecks(raw.amortization ?? 0),
    taxes: asKopecks(raw.taxes ?? 0),
    methodology: raw.methodology,
    incomeByCategory: raw.incomeByCategory.map(splitFromApi),
    expenseByCategory: raw.expenseByCategory.map(splitFromApi),
    warnings: warningsFromApi(raw.warnings),
  };
}

export function cashFlowFromApi(raw: {
  period: ReportPeriod;
  operating: number;
  investing: number;
  financing: number;
  netChange: number;
  warnings?: ReportWarningRaw[];
}): CashFlow {
  return {
    period: raw.period,
    operating: asKopecks(raw.operating),
    investing: asKopecks(raw.investing),
    financing: asKopecks(raw.financing),
    netChange: asKopecks(raw.netChange),
    warnings: warningsFromApi(raw.warnings),
  };
}

export function balanceSheetFromApi(raw: {
  asOf: string;
  assets: number;
  liabilities: number;
  equity: number;
  receivables?: number;
  payables?: number;
  wallets: { id: number; name: string; currency: string; balance: number }[];
  warnings?: ReportWarningRaw[];
}): BalanceSheet {
  return {
    asOf: raw.asOf,
    assets: asKopecks(raw.assets),
    liabilities: asKopecks(raw.liabilities),
    equity: asKopecks(raw.equity),
    receivables: asKopecks(raw.receivables ?? 0),
    payables: asKopecks(raw.payables ?? 0),
    wallets: raw.wallets.map((w) => ({
      id: w.id,
      name: w.name,
      currency: w.currency,
      balance: asKopecks(w.balance),
    })),
    warnings: warningsFromApi(raw.warnings),
  };
}

/** Раздел «по сотрудникам» отчёта по ФОТ (GET /reports/payroll). */
export interface PayrollReportRow {
  employeeId: number;
  employeeName: string;
  gross: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  /** Начислено после НДФЛ (на руки, до исполнительных удержаний). */
  net: Kopecks;
  /** Удержания после НДФЛ (исполнительные документы). */
  deduction: Kopecks;
  /** Итоговая сумма к выплате сотруднику. */
  payable: Kopecks;
  /** ИТОГО = начислено (гросс) + взносы. */
  total: Kopecks;
  payments: number;
}

export interface PayrollReport {
  /** Y-m-d */
  from: string;
  /** Y-m-d */
  to: string;
  baseCurrency: string;
  paymentsCount: number;
  paidCount: number;
  calculatedCount: number;
  gross: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  net: Kopecks;
  deduction: Kopecks;
  payable: Kopecks;
  total: Kopecks;
  totalCost: Kopecks;
  byEmployee: PayrollReportRow[];
  warnings: ReportWarning[];
}

export function payrollReportFromApi(raw: {
  from: string;
  to: string;
  baseCurrency: string;
  paymentsCount: number;
  paidCount: number;
  calculatedCount: number;
  gross: number;
  ndfl: number;
  contributions: number;
  net: number;
  deduction?: number;
  payable?: number;
  total?: number;
  totalCost: number;
  byEmployee: {
    employeeId: number;
    employeeName: string;
    gross: number;
    ndfl: number;
    contributions: number;
    net: number;
    deduction?: number;
    payable?: number;
    total?: number;
    payments: number;
  }[];
  warnings?: ReportWarningRaw[];
}): PayrollReport {
  const deduction = raw.deduction ?? 0;
  return {
    ...raw,
    gross: asKopecks(raw.gross),
    ndfl: asKopecks(raw.ndfl),
    contributions: asKopecks(raw.contributions),
    net: asKopecks(raw.net),
    deduction: asKopecks(deduction),
    payable: asKopecks(raw.payable ?? Math.max(0, raw.net - deduction)),
    total: asKopecks(raw.total ?? raw.net + raw.ndfl + raw.contributions),
    totalCost: asKopecks(raw.totalCost),
    byEmployee: raw.byEmployee.map((row) => {
      const rowDeduction = row.deduction ?? 0;
      return {
        ...row,
        gross: asKopecks(row.gross),
        ndfl: asKopecks(row.ndfl),
        contributions: asKopecks(row.contributions),
        net: asKopecks(row.net),
        deduction: asKopecks(rowDeduction),
        payable: asKopecks(row.payable ?? Math.max(0, row.net - rowDeduction)),
        total: asKopecks(row.total ?? row.net + row.ndfl + row.contributions),
      };
    }),
    warnings: warningsFromApi(raw.warnings),
  };
}

/* --- N5. Прогноз кассовых разрывов --- */

export type ForecastRiskLevel = 'ok' | 'warning' | 'critical';

export interface ForecastDay {
  date: string;
  openingBalance: Kopecks;
  inflow: Kopecks;
  outflow: Kopecks;
  closingBalance: Kopecks;
  riskLevel: ForecastRiskLevel;
}

export interface ForecastCulprit {
  date: string;
  source: string;
  entityType: string;
  entityId: number;
  amount: Kopecks;
}

export interface CashFlowForecast {
  from: string;
  to: string;
  walletId: number | null;
  horizon: number;
  days: ForecastDay[];
  firstNegativeDate: string | null;
  minBalance: Kopecks;
  culprits: ForecastCulprit[];
  baseCurrency: string;
  warnings: ReportWarning[];
}

export function forecastFromApi(raw: {
  from: string;
  to: string;
  walletId: number | null;
  horizon: number;
  days: {
    date: string;
    openingBalance: number;
    inflow: number;
    outflow: number;
    closingBalance: number;
    riskLevel: ForecastRiskLevel;
  }[];
  firstNegativeDate: string | null;
  minBalance: number;
  culprits: {
    date: string;
    source: string;
    entityType: string;
    entityId: number;
    amount: number;
  }[];
  baseCurrency: string;
  warnings?: ReportWarningRaw[];
}): CashFlowForecast {
  return {
    ...raw,
    days: raw.days.map((day) => ({
      ...day,
      openingBalance: asKopecks(day.openingBalance),
      inflow: asKopecks(day.inflow),
      outflow: asKopecks(day.outflow),
      closingBalance: asKopecks(day.closingBalance),
    })),
    minBalance: asKopecks(raw.minBalance),
    culprits: raw.culprits.map((culprit) => ({ ...culprit, amount: asKopecks(culprit.amount) })),
    warnings: warningsFromApi(raw.warnings),
  };
}

/* --- N5. Детектор аномалий расходов --- */

export interface AnomalyItem {
  transactionId: number;
  date: string;
  scope: 'category' | 'counterparty';
  categoryId: number | null;
  categoryName: string | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  amount: Kopecks;
  currency: string;
  mean: Kopecks;
  stddev: Kopecks;
  /** null — σ = 0 (любое отклонение от среднего считается аномалией). */
  deviation: number | null;
  sampleSize: number;
  reason: string;
  description: string | null;
}

export interface FrequencyAnomaly {
  date: string;
  scope: 'category' | 'counterparty';
  groupId: number;
  groupName: string;
  count: number;
  meanCount: number;
  stddevCount: number;
  sampleSize: number;
  reason: string;
}

export interface AnomalyReport {
  from: string;
  to: string;
  k: number;
  baseline: { from: string; to: string };
  items: AnomalyItem[];
  frequency: FrequencyAnomaly[];
  summary: { checkedTransactions: number; anomalies: number; frequencyAnomalies: number };
}

export function anomalyReportFromApi(raw: {
  from: string;
  to: string;
  k: number;
  baseline: { from: string; to: string };
  items: {
    transactionId: number;
    date: string;
    scope: 'category' | 'counterparty';
    categoryId: number | null;
    categoryName: string | null;
    counterpartyId: number | null;
    counterpartyName: string | null;
    amount: number;
    currency: string;
    mean: number;
    stddev: number;
    deviation: number | null;
    sampleSize: number;
    reason: string;
    description: string | null;
  }[];
  frequency: FrequencyAnomaly[];
  summary: { checkedTransactions: number; anomalies: number; frequencyAnomalies: number };
}): AnomalyReport {
  return {
    ...raw,
    items: raw.items.map((item) => ({
      ...item,
      amount: asKopecks(item.amount),
      mean: asKopecks(item.mean),
      stddev: asKopecks(item.stddev),
    })),
  };
}
