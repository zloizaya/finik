/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { autoInvoiceContactId } from './deal-payment-invoice';

describe('autoInvoiceContactId', () => {
  it('сохраняет контакт, если он принадлежит контрагенту сделки', () => {
    expect(
      autoInvoiceContactId(
        { counterpartyId: 10, contactId: 20 },
        { counterpartyId: 10 },
      ),
    ).toBe(20);
  });

  it('не передаёт контакт другого контрагента', () => {
    expect(
      autoInvoiceContactId(
        { counterpartyId: 10, contactId: 20 },
        { counterpartyId: 99 },
      ),
    ).toBeNull();
  });

  it('не передаёт контакт, пока его принадлежность не подтверждена', () => {
    expect(autoInvoiceContactId({ counterpartyId: 10, contactId: 20 }, null)).toBeNull();
  });

  it('использует контакт как получателя, если контрагента нет', () => {
    expect(autoInvoiceContactId({ counterpartyId: null, contactId: 20 }, null)).toBe(20);
  });

  it('возвращает null без контакта', () => {
    expect(autoInvoiceContactId({ counterpartyId: 10, contactId: null }, null)).toBeNull();
  });
});
