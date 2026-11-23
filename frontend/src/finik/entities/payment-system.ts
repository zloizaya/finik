/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Возможности подключённой платёжной системы (GET /invoices/payment-systems). */
export type PaymentSystemCapability = 'qr' | 'payment_link' | 'messenger' | 'email';

/** Подключённая платёжная система — банковское подключение с кошельком. */
export interface PaymentSystem {
  id: number;
  name: string;
  providerCode: string;
  providerName: string;
  walletId: number;
  walletName: string;
  accountLast4: string;
  isActive: boolean;
  capabilities: PaymentSystemCapability[];
}

export const PAYMENT_SYSTEM_CAPABILITY_LABELS: Record<PaymentSystemCapability, string> = {
  qr: 'QR',
  payment_link: 'Платёжная ссылка',
  messenger: 'Мессенджер',
  email: 'Email',
};

/** Система умеет отдавать ссылку на оплату (QR или платёжная ссылка). */
export function hasPaymentLink(system: PaymentSystem): boolean {
  return system.capabilities.includes('payment_link') || system.capabilities.includes('qr');
}
