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

export type TemplateTransactionType = 'income' | 'expense';

export type RecurrenceFrequency = 'daily' | 'weekly' | 'monthly' | 'quarterly' | 'yearly';

/** Шаблон транзакции (вложенный объект правила повтора). Сумма — в копейках. */
export interface RecurringTemplate {
  type: TemplateTransactionType;
  amount: Kopecks;
  walletId: number;
  categoryId: number | null;
  counterpartyId: number | null;
  description: string | null;
  vatRate: number | null;
}

/** RecurringRule entity (GET /recurring-rules). */
export interface RecurringRule {
  id: number;
  name: string;
  frequency: RecurrenceFrequency;
  interval: number;
  /** 1..7 (Пн..Вс) для weekly, null для остальных. */
  dayOfWeek: number | null;
  /** 1..31 для monthly/quarterly/yearly, null для остальных. */
  dayOfMonth: number | null;
  /** Y-m-d */
  startDate: string;
  /** Y-m-d, null — без ограничения срока. */
  endDate: string | null;
  /** Y-m-d — дата планового создания следующей транзакции. */
  nextRunAt: string;
  template: RecurringTemplate;
  autoCreate: boolean;
  isActive: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export function recurringRuleFromApi(raw: {
  id: number;
  name: string;
  frequency: string;
  interval: number;
  dayOfWeek: number | null;
  dayOfMonth: number | null;
  startDate: string;
  endDate: string | null;
  nextRunAt: string;
  template: {
    type: string;
    amount: number;
    walletId: number;
    categoryId: number | null;
    counterpartyId: number | null;
    description: string | null;
    vatRate: number | null;
  };
  autoCreate: boolean;
  isActive: boolean;
  createdAt: string;
  updatedAt: string | null;
}): RecurringRule {
  return {
    id: raw.id,
    name: raw.name,
    frequency: raw.frequency as RecurrenceFrequency,
    interval: raw.interval,
    dayOfWeek: raw.dayOfWeek,
    dayOfMonth: raw.dayOfMonth,
    startDate: raw.startDate,
    endDate: raw.endDate,
    nextRunAt: raw.nextRunAt,
    template: {
      type: raw.template.type as TemplateTransactionType,
      amount: asKopecks(raw.template.amount),
      walletId: raw.template.walletId,
      categoryId: raw.template.categoryId,
      counterpartyId: raw.template.counterpartyId,
      description: raw.template.description,
      vatRate: raw.template.vatRate,
    },
    autoCreate: raw.autoCreate,
    isActive: raw.isActive,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}

export interface RecurringRuleFilters {
  isActive?: boolean | null;
  frequency?: string | null;
}

/** Тело POST /recurring-rules. Сумма — в копейках. */
export interface RecurringTemplatePayload {
  type: TemplateTransactionType;
  amount: number;
  walletId: number;
  categoryId?: number | null;
  counterpartyId?: number | null;
  description?: string | null;
  vatRate?: number | null;
}

export interface CreateRecurringRulePayload {
  name: string;
  frequency: RecurrenceFrequency;
  interval?: number;
  dayOfWeek?: number | null;
  dayOfMonth?: number | null;
  /** Y-m-d */
  startDate: string;
  /** Y-m-d; null — без ограничения срока. */
  endDate?: string | null;
  template: RecurringTemplatePayload;
  autoCreate?: boolean;
  isActive?: boolean;
}

export interface RunNowPayload {
  /** Y-m-d; по умолчанию — сегодня. */
  date?: string | null;
}