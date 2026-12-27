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

export type EmployeeStatus = 'active' | 'on_leave' | 'terminated';
export type NdflPayer = 'company' | 'employee';
export type PayoutFrequency = 'monthly' | 'twice_monthly' | 'weekly';
export type PayrollPaymentStatus = 'calculated' | 'paid' | 'partially_paid' | 'cancelled';

export const NDFL_PAYER_LABEL: Record<NdflPayer, string> = {
  company: 'Компания (налоговый агент)',
  employee: 'Сотрудник самостоятельно',
};

export const PAYOUT_FREQUENCY_LABEL: Record<PayoutFrequency, string> = {
  monthly: 'Раз в месяц',
  twice_monthly: 'Два раза в месяц',
  weekly: 'Раз в неделю',
};

export const EMPLOYEE_STATUS_LABEL: Record<EmployeeStatus, string> = {
  active: 'Работает',
  on_leave: 'В отпуске',
  terminated: 'Уволен',
};

export const PAYROLL_STATUS_LABEL: Record<PayrollPaymentStatus, string> = {
  calculated: 'Начислено',
  paid: 'Выплачено',
  partially_paid: 'Частично выплачено',
  cancelled: 'Отменено',
};

/** Employee entity (GET /employees). */
export interface Employee {
  id: number;
  fullName: string;
  position: string;
  /** Контактный телефон в формате +7XXXXXXXXXX. */
  phone: string | null;
  email: string | null;
  /** Y-m-d */
  birthDate: string | null;
  managerId: number | null;
  managerName?: string | null;
  employmentType: string | null;
  schedule: string | null;
  /** Y-m-d */
  probationEndDate: string | null;
  address: string | null;
  /** Y-m-d */
  hireDate: string;
  /** Y-m-d, null — работает */
  terminationDate: string | null;
  salary: Kopecks;
  currency: string;
  paymentDay: number;
  ndflPayer?: NdflPayer;
  payoutFrequency?: PayoutFrequency;
  paymentDay2?: number | null;
  paymentWeekday?: number | null;
  status: EmployeeStatus;
  createdAt: string;
  updatedAt: string | null;
  departmentId?: number | null;
  departmentName?: string | null;
  /** Привязанный системный пользователь (GET /employees), null — не привязан. */
  userId: number | null;
  userName?: string | null;
  userEmail?: string | null;
}

interface RawEmployee {
  id: number;
  fullName: string;
  position: string;
  phone?: string | null;
  email?: string | null;
  birthDate?: string | null;
  managerId?: number | null;
  managerName?: string | null;
  employmentType?: string | null;
  schedule?: string | null;
  probationEndDate?: string | null;
  address?: string | null;
  hireDate: string;
  terminationDate: string | null;
  salary: number;
  currency: string;
  paymentDay: number;
  ndflPayer?: string | null;
  payoutFrequency?: string | null;
  paymentDay2?: number | null;
  paymentWeekday?: number | null;
  status: string;
  createdAt: string;
  updatedAt: string | null;
  departmentId?: number | null;
  departmentName?: string | null;
  userId?: number | null;
  userName?: string | null;
  userEmail?: string | null;
}

export function employeeFromApi(raw: RawEmployee): Employee {
  return {
    ...raw,
    phone: raw.phone ?? null,
    email: raw.email ?? null,
    birthDate: raw.birthDate ?? null,
    managerId: raw.managerId ?? null,
    managerName: raw.managerName ?? null,
    employmentType: raw.employmentType ?? null,
    schedule: raw.schedule ?? null,
    probationEndDate: raw.probationEndDate ?? null,
    address: raw.address ?? null,
    departmentName: raw.departmentName ?? null,
    salary: asKopecks(raw.salary),
    ndflPayer: raw.ndflPayer === 'employee' ? 'employee' : 'company',
    payoutFrequency:
      raw.payoutFrequency === 'twice_monthly' || raw.payoutFrequency === 'weekly'
        ? raw.payoutFrequency
        : 'monthly',
    paymentDay2: raw.paymentDay2 ?? null,
    paymentWeekday: raw.paymentWeekday ?? null,
    status: raw.status as EmployeeStatus,
    userId: raw.userId ?? null,
  };
}

export interface EmployeeFilters {
  search?: string;
  status?: EmployeeStatus | null;
  sort?: string | null;
  order?: 'asc' | 'desc' | null;
}

/** Тело POST /employees. Оклад (гросс, до удержания НДФЛ) — в копейках. */
export interface CreateEmployeePayload {
  fullName: string;
  position: string;
  /** Y-m-d */
  hireDate: string;
  salary: number;
  currency?: string;
  paymentDay?: number;
  ndflPayer?: NdflPayer;
  payoutFrequency?: PayoutFrequency;
  paymentDay2?: number | null;
  paymentWeekday?: number | null;
  status?: 'active' | 'on_leave';
  departmentId?: number | null;
  phone?: string | null;
  email?: string | null;
  /** Y-m-d */
  birthDate?: string | null;
  managerId?: number | null;
  employmentType?: string | null;
  schedule?: string | null;
  /** Y-m-d */
  probationEndDate?: string | null;
  address?: string | null;
}

export interface PayrollBreakdownLine {
  code: string;
  title: string;
  amount: number;
  taxable?: boolean;
  contributionBase?: boolean;
  adjustmentId?: number | null;
  kind?: string;
  comment?: string | null;
}

export interface PayrollBreakdownBracket {
  upToKopecks: number | null;
  rateBps: number;
  taxableInBracket: number;
  tax: number;
}

/** Детальный снимок статутного расчёта начисления (GET /payroll). */
export interface PayrollBreakdown {
  version?: number;
  /** Семантика оклада: 'gross' — оклад задан суммой до удержания НДФЛ. */
  salarySemantics?: string;
  /** Учитывались ли отсутствия/больничные при расчёте оклада. */
  absenceAccounting?: 'consider' | 'ignore' | string;
  legacy?: boolean;
  calculatedAt?: string;
  policy?: { id: number | null; name: string; effectiveFrom: string } | null;
  days?: {
    totalWorkingDaysInMonth?: number;
    employmentStart?: string;
    employmentEnd?: string;
    workingDaysInEmploymentPeriod?: number;
    absentWorkingDays?: number;
    sickLeaveWorkingDays?: number;
    sickLeaveDedupedWorkingDays?: number;
    workedWorkingDays?: number;
  };
  salarySource?: {
    type?: string;
    baseMonthlyKopecks?: number;
    contracts?: {
      number: string;
      type: string;
      salaryKopecks: number;
      startDate: string;
      endDate: string | null;
    }[];
  };
  districtCoefficient?: {
    bps?: number;
    source?: string;
    adjustedMonthlyKopecks?: number;
    adjustedMonthlyNetKopecks?: number;
    adjustedMonthlyGrossKopecks?: number;
  };
  dealKpi?: {
    rateBps?: number;
    userId?: number | null;
    available?: boolean;
    unavailable?: boolean;
    noUserLink?: boolean;
    deals?: {
      dealId: number;
      title: string;
      amountKopecks: number;
      currency: string;
      convertedAmountKopecks: number | null;
      closedAt: string;
    }[];
    dealsCount?: number;
    dealsTotalKopecks?: number;
    amountKopecks?: number;
  };
  salary?: {
    baseMonthlyKopecks?: number;
    adjustedMonthlyKopecks?: number;
    proratedKopecks?: number;
    totalWorkingDays?: number;
    workedWorkingDays?: number;
    baseMonthlyNetKopecks?: number;
    adjustedMonthlyNetKopecks?: number;
    adjustedMonthlyGrossKopecks?: number;
    proratedNetKopecks?: number;
    proratedGrossKopecks?: number;
  };
  absences?: {
    typeCode?: string;
    typeName?: string;
    startDate?: string;
    endDate?: string;
    calendarDays?: number;
    workingDays?: number;
  }[];
  adjustments?: {
    id?: number | null;
    period?: string;
    kind?: string;
    amount?: number;
    signedAmount?: number;
    taxable?: boolean;
    contributionBase?: boolean;
    comment?: string | null;
  }[];
  sickLeaves?: {
    sickLeaveId?: number;
    certificateNumber?: string;
    startDate?: string;
    endDate?: string;
    cause?: string;
    employerDays?: number;
    sfrDays?: number;
    workingDays?: number;
    dedupedWithAbsencesWorkingDays?: number;
    employerAmount?: number;
    sfrAmount?: number;
  }[];
  sfrInformational?: {
    amount?: number;
    includedInGross?: boolean;
    note?: string;
  };
  lines?: PayrollBreakdownLine[];
  bases?: {
    gross?: number;
    taxableIncome?: number;
    contributionBase?: number;
    sickLeaveEmployer?: number;
    sfrInformational?: number;
  };
  ndfl?: {
    mode?: string;
    taxResidency?: string;
    monthlyDeductionKopecks?: number;
    taxableIncome?: number;
    monthlyTaxableIncome?: number;
    priorTaxableBase?: number;
    cumulativeTaxableBase?: number;
    taxCumulative?: number;
    priorWithheld?: number;
    withheld?: number;
    brackets?: PayrollBreakdownBracket[];
  };
  contributions?: {
    tariffCode?: string;
    withinLimitBps?: number;
    aboveLimitBps?: number;
    limitKopecks?: number | null;
    withinLimitBase?: number;
    aboveLimitBase?: number;
    base?: number;
    baseYtd?: number;
    cumulativeContributions?: number;
    priorContributions?: number;
    withheld?: number;
  };
  totals?: { gross?: number; ndfl?: number; contributions?: number; net?: number };
  warnings?: string[];
  [key: string]: unknown;
}

/** PayrollPayment entity (GET /payroll). */
export interface PayrollPayout {
  id: number;
  amount: Kopecks;
  paidAt: string;
  walletId: number | null;
  transactionId: number | null;
  createdAt: string | null;
}

export interface PayrollPayment {
  id: number;
  employeeId: number;
  employeeName: string;
  /** Y-m-d */
  periodStart: string;
  /** Y-m-d */
  periodEnd: string;
  grossAmount: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  netAmount: Kopecks;
  deductionAmount?: Kopecks;
  payableAmount?: Kopecks;
  paidAmount?: Kopecks;
  remainingAmount?: Kopecks;
  payouts?: PayrollPayout[];
  currency: string;
  status: PayrollPaymentStatus;
  /** Y-m-d, null — не выплачено */
  paidAt: string | null;
  walletId: number | null;
  walletName: string | null;
  transactionId: number | null;
  policyId: number | null;
  breakdown: PayrollBreakdown | null;
  recalculatedAt: string | null;
  createdAt: string;
  updatedAt: string | null;
  salaryStale?: boolean;
  usedSalaryBaseMonthlyKopecks?: number | null;
  currentSalaryBaseMonthlyKopecks?: number | null;
  salaryStaleReason?: string | null;

}

interface RawPayrollPayment {
  id: number;
  employeeId: number;
  employeeName: string;
  periodStart: string;
  periodEnd: string;
  grossAmount: number;
  ndfl: number;
  contributions: number;
  netAmount: number;
  deductionAmount?: number;
  payableAmount?: number;
  paidAmount?: number;
  remainingAmount?: number;
  payouts?: Array<{
    id: number;
    amount: number;
    paidAt: string;
    walletId?: number | null;
    transactionId?: number | null;
    createdAt?: string | null;
  }>;
  currency: string;
  status: string;
  paidAt: string | null;
  walletId: number | null;
  walletName: string | null;
  transactionId: number | null;
  policyId?: number | null;
  breakdown?: PayrollBreakdown | null;
  recalculatedAt?: string | null;
  createdAt: string;
  updatedAt: string | null;
  salaryStale?: boolean;
  usedSalaryBaseMonthlyKopecks?: number | null;
  currentSalaryBaseMonthlyKopecks?: number | null;
  salaryStaleReason?: string | null;

}

export function payrollPaymentFromApi(raw: RawPayrollPayment): PayrollPayment {
  const payableAmount = asKopecks(
    raw.payableAmount ?? Math.max(0, raw.netAmount - (raw.deductionAmount ?? 0)),
  );
  const paidAmount = asKopecks(
    raw.paidAmount ?? (raw.status === 'paid' ? payableAmount : 0),
  );
  return {
    ...raw,
    grossAmount: asKopecks(raw.grossAmount),
    ndfl: asKopecks(raw.ndfl),
    contributions: asKopecks(raw.contributions),
    netAmount: asKopecks(raw.netAmount),
    deductionAmount: asKopecks(raw.deductionAmount ?? 0),
    payableAmount,
    paidAmount,
    remainingAmount: asKopecks(raw.remainingAmount ?? Math.max(0, payableAmount - paidAmount)),
    payouts: (raw.payouts ?? []).map((payout) => ({
      id: payout.id,
      amount: asKopecks(payout.amount),
      paidAt: payout.paidAt,
      walletId: payout.walletId ?? null,
      transactionId: payout.transactionId ?? null,
      createdAt: payout.createdAt ?? null,
    })),
    status: raw.status as PayrollPaymentStatus,
    policyId: raw.policyId ?? null,
    breakdown: raw.breakdown ?? null,
    recalculatedAt: raw.recalculatedAt ?? null,
    salaryStale: raw.salaryStale ?? false,
    usedSalaryBaseMonthlyKopecks: raw.usedSalaryBaseMonthlyKopecks ?? null,
    currentSalaryBaseMonthlyKopecks: raw.currentSalaryBaseMonthlyKopecks ?? null,
    salaryStaleReason: raw.salaryStaleReason ?? null,
  };
}

export interface PayrollFilters {
  employeeId?: number | null;
  status?: PayrollPaymentStatus | null;
  /** Y-m-d */
  from?: string | null;
  to?: string | null;
  sort?: string | null;
  order?: 'asc' | 'desc' | null;
}

/** Тело POST /payroll. Суммы — в копейках. */
export interface CreatePayrollPayload {
  employeeId: number;
  /** Y-m-d */
  periodStart: string;
  /** Y-m-d */
  periodEnd: string;
  /** Учитывать отсутствия и больничные при расчёте оклада (по умолчанию true). */
  considerAbsences?: boolean;
}

/** Созданное начисление в ответе POST /payroll/calculate. */
export interface PayrollRunPayment {
  paymentId: number;
  employeeId: number;
  employeeName: string;
  currency: string;
  gross: Kopecks;
  ndfl: Kopecks;
  contributions: Kopecks;
  net: Kopecks;
  months: number;
}

/** Ответ POST /payroll/calculate. */
export interface PayrollRunResult {
  employeesProcessed: number;
  created: number;
  skipped: number;
  periodStart: string;
  periodEnd: string;
  totalGross: Kopecks;
  totalNet: Kopecks;
  payments: PayrollRunPayment[];
  skippedReasons: string[];
}

interface RawPayrollRunResult {
  employeesProcessed: number;
  created: number;
  skipped: number;
  periodStart: string;
  periodEnd: string;
  totalGross: number;
  totalNet: number;
  payments: {
    paymentId: number;
    employeeId: number;
    employeeName: string;
    currency: string;
    gross: number;
    ndfl: number;
    contributions: number;
    net: number;
    months: number;
  }[];
  skippedReasons: string[];
}

export function payrollRunFromApi(raw: RawPayrollRunResult): PayrollRunResult {
  return {
    ...raw,
    totalGross: asKopecks(raw.totalGross),
    totalNet: asKopecks(raw.totalNet),
    payments: raw.payments.map((payment) => ({
      ...payment,
      gross: asKopecks(payment.gross),
      ndfl: asKopecks(payment.ndfl),
      contributions: asKopecks(payment.contributions),
      net: asKopecks(payment.net),
    })),
  };
}
