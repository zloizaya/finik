/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { resolveAuditEntityLink } from './audit-entity-links';

describe('resolveAuditEntityLink', () => {
  it('resolves known entity routes for admin', () => {
    expect(
      resolveAuditEntityLink({
        entityType: 'deal',
        entityId: '42',
        roles: ['admin'],
        permissions: [],
      }),
    ).toEqual({ available: true, href: '#/deals/42', reason: null });

    expect(
      resolveAuditEntityLink({
        entityType: 'invoice',
        entityId: '7',
        roles: ['accountant'],
        permissions: ['invoice/view'],
      }),
    ).toEqual({ available: true, href: '#/invoices/7', reason: null });
  });

  it('disables navigation without permission or route', () => {
    expect(
      resolveAuditEntityLink({
        entityType: 'deal',
        entityId: '42',
        roles: ['manager'],
        permissions: [],
      }),
    ).toEqual({
      available: false,
      href: null,
      reason: 'Недостаточно прав для открытия карточки',
    });

    expect(
      resolveAuditEntityLink({
        entityType: 'production_calendar',
        entityId: '2027',
        roles: ['admin'],
        permissions: [],
      }),
    ).toEqual({
      available: false,
      href: null,
      reason: 'Карточка для этого типа сущности недоступна',
    });

    expect(
      resolveAuditEntityLink({
        entityType: 'deal',
        entityId: 'abc',
        roles: ['admin'],
        permissions: [],
      }),
    ).toEqual({
      available: false,
      href: null,
      reason: 'Некорректный идентификатор сущности',
    });
  });
});
