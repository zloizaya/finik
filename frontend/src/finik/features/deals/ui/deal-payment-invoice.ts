/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Contact } from '../../../entities/contact';
import type { Deal } from '../../../entities/deal';

/**
 * Контакт для автоматически создаваемого счёта по сделке.
 *
 * Контакт сделки — необязательная связь и может не относиться к выбранному
 * контрагенту. В этом случае его нельзя передавать в счёт: бэкенд отклонит
 * создание, хотя для приёма оплаты контакт не нужен. Если контрагента нет,
 * контакт остаётся единственным получателем счёта.
 */
export function autoInvoiceContactId(
  deal: Pick<Deal, 'counterpartyId' | 'contactId'>,
  contact: Pick<Contact, 'counterpartyId'> | null,
): number | null {
  if (deal.contactId === null) return null;
  if (deal.counterpartyId === null) return deal.contactId;

  return contact?.counterpartyId === deal.counterpartyId ? deal.contactId : null;
}
