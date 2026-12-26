/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PayrollPayment } from '../../../entities/employee';
import { asKopecks, type Kopecks } from '../../../shared/lib/money';
import { useSettingsQuery } from '../../settings/api/settings-api';

export const PAYROLL_AMOUNT_DISPLAY_KEY = 'payroll.amount_display';

export type PayrollAmountDisplayMode = 'gross' | 'net';

/** Режим отображения «К выплате»: по умолчанию gross, если настройка не задана. */
export function resolvePayrollAmountDisplayMode(value: unknown): PayrollAmountDisplayMode {
  return value === 'net' ? 'net' : 'gross';
}

export function usePayrollAmountDisplayMode(): PayrollAmountDisplayMode {
  const settingsQuery = useSettingsQuery();
  const value = settingsQuery.data?.find((item) => item.key === PAYROLL_AMOUNT_DISPLAY_KEY)?.value;
  return resolvePayrollAmountDisplayMode(value);
}

/** Фактическая сумма к выплате после НДФЛ и удержаний (основа для выплат и остатка). */
export function payrollPayableAmount(payment: PayrollPayment): Kopecks {
  return payment.payableAmount ?? payment.netAmount;
}

export function payrollRemainingAmount(payment: PayrollPayment): Kopecks {
  return (
    payment.remainingAmount ??
    asKopecks(Math.max(0, payrollPayableAmount(payment) - (payment.paidAmount ?? 0)))
  );
}

export function payrollDisplayPayableAmount(
  payment: PayrollPayment,
  mode: PayrollAmountDisplayMode,
): Kopecks {
  return mode === 'gross' ? payment.grossAmount : payrollPayableAmount(payment);
}
