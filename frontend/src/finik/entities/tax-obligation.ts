/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type TaxObligationStatus = 'planned' | 'paid' | 'overdue' | 'cancelled';

export interface TaxObligation {
  id: number;
  taxProfileId: number | null;
  kind: string;
  periodStart: string;
  periodEnd: string;
  dueDate: string;
  amount: number | null;
  status: TaxObligationStatus;
  paidAt: string | null;
  transactionId: number | null;
  note: string | null;
}

export interface TaxCalendar {
  year: number;
  dueDates: string[];
  obligations: TaxObligation[];
  total: number;
  upcoming: TaxObligation[];
}

export interface TaxCalendarRule {
  id: number;
  regime: string;
  kind: string;
  periodicity: string;
  dueMonthOffset: number;
  dueDay: number;
  isActive: boolean;
  note: string | null;
}

export const TAX_STATUS_LABELS: Record<TaxObligationStatus, string> = {
  planned: 'Запланирован',
  paid: 'Оплачен',
  overdue: 'Просрочен',
  cancelled: 'Отменён',
};
