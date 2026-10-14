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

/** Статус заявки на оплату (PaymentRequestStatus). */
export type PaymentRequestStatus =
  | 'draft'
  | 'pending'
  | 'approved'
  | 'rejected'
  | 'paid'
  | 'cancelled';

export type PaymentRequestCurrency = 'RUB' | 'USD' | 'EUR';

export const PAYMENT_REQUEST_STATUS_LABELS: Record<PaymentRequestStatus, string> = {
  draft: 'Черновик',
  pending: 'На согласовании',
  approved: 'Согласована',
  rejected: 'Отклонена',
  paid: 'Оплачена',
  cancelled: 'Отменена',
};

export const PAYMENT_REQUEST_STATUS_THEMES: Record<
  PaymentRequestStatus,
  'normal' | 'info' | 'warning' | 'danger' | 'success' | 'utility' | 'clear'
> = {
  draft: 'normal',
  pending: 'warning',
  approved: 'success',
  rejected: 'danger',
  paid: 'utility',
  cancelled: 'clear',
};

/** Способ оплаты заявки. */
export const PAYMENT_MODES: Record<PaymentMode, string> = {
  immediate: 'Оплатить сейчас (создать операцию)',
  schedule: 'Запланировать (создать платёж в календаре)',
};

/** Уровень «бюджетного светофора». */
export type TrafficLightLevel = 'green' | 'yellow' | 'red';

/** Расчёт состояния бюджета для заявки. Все суммы — в копейках. */
export interface BudgetTrafficLight {
  level: TrafficLightLevel;
  budgetAmount: Kopecks;
  spent: Kopecks;
  committed: Kopecks;
  available: Kopecks;
  requestedAmount: Kopecks;
  availableAfter: Kopecks;
}

export function trafficLightFromApi(raw: {
  level: string;
  budgetAmount: number;
  spent: number;
  committed: number;
  available: number;
  requestedAmount: number;
  availableAfter: number;
}): BudgetTrafficLight {
  return {
    level: raw.level as TrafficLightLevel,
    budgetAmount: asKopecks(raw.budgetAmount),
    spent: asKopecks(raw.spent),
    committed: asKopecks(raw.committed),
    available: asKopecks(raw.available),
    requestedAmount: asKopecks(raw.requestedAmount),
    availableAfter: asKopecks(raw.availableAfter),
  };
}

/** PaymentRequest entity (GET /payment-requests). Сумма — в копейках. */
export interface PaymentRequest {
  id: number;
  number: string;
  status: PaymentRequestStatus;
  statusLabel: string;
  amount: Kopecks;
  currency: PaymentRequestCurrency;
  /** Y-m-d */
  dueDate: string;
  description: string | null;
  projectId: number | null;
  projectName: string | null;
  budgetId: number | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  walletId: number | null;
  walletName: string | null;
  categoryId: number | null;
  categoryName: string | null;
  createdBy: number;
  /** ISO 8601 */
  createdAt: string;
  updatedAt: string | null;
  decidedAt: string | null;
  paidAt: string | null;
  scheduledPaymentId: number | null;
  trafficLight: BudgetTrafficLight | null;
}

export interface PaymentRequestApproval {
  id: number;
  /** Строка (совместимость с RBAC userId). */
  approverId: string;
  approverName: string | null;
  approverEmail: string | null;
  order: number;
  mode: 'all' | 'any';
  status: 'pending' | 'approved' | 'rejected';
  comment: string | null;
  decidedVia: string;
  decidedAt: string | null;
  /**
   * Публичная ссылка-токен для согласования: видна только самому
   * согласующему (шаг pending), чужим пользователям — null.
   */
  approvalUrl?: string | null;
}

/** Детальная карточка: базовые поля + шаги согласования. */
export type PaymentRequestDetail = PaymentRequest & {
  approvals: PaymentRequestApproval[];
};

export function paymentRequestFromApi(raw: {
  id: number;
  number: string;
  status: string;
  statusLabel: string;
  amount: number;
  currency: string;
  dueDate: string;
  description: string | null;
  projectId: number | null;
  projectName: string | null;
  budgetId: number | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  walletId: number | null;
  walletName: string | null;
  categoryId: number | null;
  categoryName: string | null;
  createdBy: number;
  createdAt: string;
  updatedAt: string | null;
  decidedAt: string | null;
  paidAt: string | null;
  scheduledPaymentId: number | null;
  trafficLight: {
    level: string;
    budgetAmount: number;
    spent: number;
    committed: number;
    available: number;
    requestedAmount: number;
    availableAfter: number;
  } | null;
}): PaymentRequest {
  return {
    id: raw.id,
    number: raw.number,
    status: raw.status as PaymentRequestStatus,
    statusLabel: raw.statusLabel,
    amount: asKopecks(raw.amount),
    currency: raw.currency as PaymentRequestCurrency,
    dueDate: raw.dueDate,
    description: raw.description,
    projectId: raw.projectId,
    projectName: raw.projectName,
    budgetId: raw.budgetId,
    counterpartyId: raw.counterpartyId,
    counterpartyName: raw.counterpartyName,
    walletId: raw.walletId,
    walletName: raw.walletName,
    categoryId: raw.categoryId,
    categoryName: raw.categoryName,
    createdBy: raw.createdBy,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
    decidedAt: raw.decidedAt,
    paidAt: raw.paidAt,
    scheduledPaymentId: raw.scheduledPaymentId,
    trafficLight: raw.trafficLight === null ? null : trafficLightFromApi(raw.trafficLight),
  };
}

/** POST /payment-requests. `amount` — копейки, `dueDate` — Y-m-d. */
export interface CreatePaymentRequestPayload {
  amount: Kopecks;
  currency: PaymentRequestCurrency;
  dueDate: string;
  projectId?: number | null;
  budgetId?: number | null;
  counterpartyId?: number | null;
  walletId?: number | null;
  categoryId?: number | null;
  description?: string | null;
}

export interface PaymentRequestFilters {
  status?: PaymentRequestStatus | null;
  projectId?: number | null;
  page?: number;
  perPage?: number;
}

/** Оплата согласованной заявки (POST /payment-requests/{id}/pay). */
export type PaymentMode = 'immediate' | 'schedule';

export interface PayPaymentRequestPayload {
  mode: PaymentMode;
  /** Не требуется, если кошелёк уже задан у заявки (immediate). */
  walletId?: number | null;
  /** Y-m-d; по умолчанию — сегодня. */
  paidAt?: string | null;
}

/** Режим шага маршрута согласования. */
export type StepMode = 'all' | 'any';

/** Один шаг маршрута согласования. */
export interface ApprovalRouteStep {
  order: number;
  mode: StepMode;
  role?: string;
  userId?: number;
}

/** Условие срабатывания маршрута (все ключи опциональны, совпадение = AND). */
export interface RouteCondition {
  amount?: { from?: Kopecks | null; to?: Kopecks | null };
  projectId?: number | null;
  categoryId?: number | null;
}

/** ApprovalRoute entity (GET /approval-routes). */
export interface ApprovalRoute {
  id: number;
  name: string;
  condition: RouteCondition;
  steps: ApprovalRouteStep[];
  isActive: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export function approvalRouteFromApi(raw: {
  id: number;
  name: string;
  condition: {
    amount?: { from?: number | null; to?: number | null };
    projectId?: number | null;
    categoryId?: number | null;
  };
  steps: ApprovalRouteStep[];
  isActive: boolean;
  createdAt: string;
  updatedAt: string | null;
}): ApprovalRoute {
  const condition: RouteCondition = {};
  if (raw.condition.amount !== undefined) {
    const amount: NonNullable<RouteCondition['amount']> = {};
    if (raw.condition.amount.from !== undefined && raw.condition.amount.from !== null) {
      amount.from = asKopecks(raw.condition.amount.from);
    }
    if (raw.condition.amount.to !== undefined && raw.condition.amount.to !== null) {
      amount.to = asKopecks(raw.condition.amount.to);
    }
    condition.amount = amount;
  }
  if (raw.condition.projectId !== undefined) condition.projectId = raw.condition.projectId;
  if (raw.condition.categoryId !== undefined) condition.categoryId = raw.condition.categoryId;

  return {
    id: raw.id,
    name: raw.name,
    condition,
    steps: raw.steps,
    isActive: raw.isActive,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}

export interface CreateApprovalRoutePayload {
  name: string;
  condition?: RouteCondition | null;
  steps: ApprovalRouteStep[];
}

export interface ApprovalRouteFilters {
  isActive?: boolean | null;
  page?: number;
  perPage?: number;
}

/** Статус передачи платежа в банк (PaymentStatus). */
export type PaymentSubmissionStatus =
  | 'pending_signature'
  | 'sent'
  | 'signed'
  | 'executed'
  | 'rejected'
  | 'failed';

export const PAYMENT_SUBMISSION_STATUS_LABELS: Record<PaymentSubmissionStatus, string> = {
  pending_signature: 'Ожидает подписи',
  sent: 'Передан',
  signed: 'Подписан',
  executed: 'Исполнен',
  rejected: 'Отклонён банком',
  failed: 'Ошибка',
};

export const PAYMENT_SUBMISSION_STATUS_THEMES: Record<
  PaymentSubmissionStatus,
  'normal' | 'info' | 'warning' | 'danger' | 'success' | 'utility' | 'clear'
> = {
  pending_signature: 'warning',
  sent: 'info',
  signed: 'info',
  executed: 'success',
  rejected: 'danger',
  failed: 'danger',
};

/** Канал передачи платежа в банк. */
export type PaymentSubmissionChannel = 'file_1c' | 'bank_api' | 'webhook';

export const PAYMENT_SUBMISSION_CHANNEL_LABELS: Record<PaymentSubmissionChannel, string> = {
  file_1c: 'Файл 1С (Клиент-Банк)',
  bank_api: 'API банка',
  webhook: 'Webhook',
};

/** POST /payment-requests/{id}/bank/submit (PaymentSubmission). */
export interface PaymentSubmission {
  /** Строка (id передачи). */
  id: string;
  paymentRequestId: number;
  channel: PaymentSubmissionChannel;
  status: PaymentSubmissionStatus;
  statusLabel: string;
  externalId: string | null;
  exportId: number | null;
  message: string | null;
  payload: Record<string, unknown> | null;
  createdBy: string;
  createdAt: string | null;
  updatedAt: string | null;
}

export function paymentSubmissionFromApi(raw: {
  id: string;
  paymentRequestId: number;
  channel: string;
  status: string;
  statusLabel: string;
  externalId: string | null;
  exportId: number | null;
  message: string | null;
  payload: Record<string, unknown> | null;
  createdBy: string;
  createdAt: string | null;
  updatedAt: string | null;
}): PaymentSubmission {
  return {
    id: raw.id,
    paymentRequestId: raw.paymentRequestId,
    channel: raw.channel as PaymentSubmissionChannel,
    status: raw.status as PaymentSubmissionStatus,
    statusLabel: raw.statusLabel,
    externalId: raw.externalId,
    exportId: raw.exportId,
    message: raw.message,
    payload: raw.payload,
    createdBy: raw.createdBy,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}