/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { AuditLog } from '../../../entities/audit';
import {
  auditEntityDescriptor,
  auditEntityGroupLabel,
  auditEntityLabel,
  auditEntityOptionGroups,
  auditFieldLabel,
  buildAuditDiff,
  formatAuditValue,
  summarizeChanges,
} from './audit-descriptions';

function log(overrides: Partial<AuditLog> = {}): AuditLog {
  return {
    id: 1,
    entityType: 'employee',
    entityId: '8',
    action: 'update',
    userId: '2',
    changes: {},
    createdAt: '2026-12-09 10:00:00',
    ...overrides,
  };
}

describe('audit descriptions', () => {
  it('maps technical entity types to human labels and groups', () => {
    expect(auditEntityLabel('rbac_role')).toBe('Роль');
    expect(auditEntityGroupLabel('rbac_role')).toBe('Роли и права');
    expect(auditEntityLabel('absence_type')).toBe('Тип отсутствия');
    expect(auditEntityGroupLabel('absence_type')).toBe('Отсутствия');
    expect(auditEntityLabel('wallet')).toBe('Счёт');
    expect(auditEntityGroupLabel('wallet')).toBe('Счета и финансы');
    expect(auditEntityLabel('setting')).toBe('Настройка');
  });

  it('falls back to a humanized name for unknown entity types', () => {
    expect(auditEntityLabel('new_module')).toBe('New module');
    expect(auditEntityDescriptor('new_module').group).toBe('other');
  });

  it('builds grouped options covering the current entity catalogue', () => {
    const groups = auditEntityOptionGroups();
    const values = groups.flatMap((group) => group.options.map((option) => option.value));

    expect(groups.map((group) => group.label)).toContain('Роли и права');
    expect(groups.map((group) => group.label)).toContain('Сотрудники');
    expect(groups.map((group) => group.label)).toContain('Отсутствия');
    expect(groups.map((group) => group.label)).toContain('Настройки');
    expect(values).toEqual(
      expect.arrayContaining([
        'rbac_role',
        'employee',
        'absence_type',
        'wallet',
        'setting',
        'deal',
        'purchase_batch',
      ]),
    );
  });

  it('maps field names and values', () => {
    expect(auditFieldLabel('sortOrder')).toBe('Порядок');
    expect(auditFieldLabel('employeeName')).toBe('Сотрудник');
    expect(auditFieldLabel('unknownField')).toBe('Unknown Field');
    expect(formatAuditValue('isActive', true)).toBe('активен');
    expect(formatAuditValue('startDate', '2026-12-09')).toBe('09.12.2026');
    expect(formatAuditValue('type', 'income')).toBe('Доход');
    expect(formatAuditValue('description', null)).toBe('—');
  });

  it('summarizes creation/deletion/restoration with entity gender', () => {
    expect(summarizeChanges(log({ action: 'create' }))).toBe('Сотрудник: создан');
    expect(
      summarizeChanges(log({ entityType: 'absence_type', action: 'delete' })),
    ).toBe('Тип отсутствия: удалён');
    expect(
      summarizeChanges(log({ entityType: 'rbac_role', action: 'restore' })),
    ).toBe('Роль: восстановлена');
    expect(
      summarizeChanges(log({ entityType: 'payment_request', action: 'approve' })),
    ).toBe('Заявка на оплату: согласована');
  });

  it('supports sync action and does not crash on unknown actions', () => {
    expect(
      summarizeChanges(log({ entityType: 'production_calendar', action: 'sync' })),
    ).toBe('Производственный календарь: синхронизирован');
    expect(
      summarizeChanges(log({ entityType: 'new_module', action: 'sync' })),
    ).toBe('New module: синхронизировано');
    expect(
      summarizeChanges(log({ action: 'custom_action' as AuditLog['action'] })),
    ).toBe('Сотрудник: custom_action');
  });

  it('summarizes the role user diff without raw JSON', () => {
    const summary = summarizeChanges(
      log({
        entityType: 'rbac_role',
        changes: { user: { old: 8, new: null } },
      }),
    );

    expect(summary).toBe('Пользователь: 8 → —');
    expect(summary).not.toContain('{');
  });

  it('summarizes added and removed permissions', () => {
    expect(
      summarizeChanges(
        log({
          entityType: 'rbac_role',
          changes: {
            permissions: {
              old: ['wallet/read'],
              new: ['wallet/read', 'absence-type/create', 'absence-type/update'],
            },
          },
        }),
      ),
    ).toBe('Добавлены права: absence-type/create, absence-type/update');

    expect(
      summarizeChanges(
        log({
          entityType: 'rbac_role',
          changes: { permissions: { old: ['wallet/read', 'wallet/write'], new: [] } },
        }),
      ),
    ).toBe('Удалены права: wallet/read, wallet/write');
  });

  it('summarizes a single changed field and multiple fields', () => {
    expect(
      summarizeChanges(
        log({ changes: { position: { old: 'Менеджер', new: 'Директор' } } }),
      ),
    ).toBe('Поле «Должность»: Менеджер → Директор');

    expect(
      summarizeChanges(
        log({
          changes: {
            position: { old: 'Менеджер', new: 'Директор' },
            salary: { old: 100, new: 200 },
          },
        }),
      ),
    ).toBe('Изменены поля: «Должность», «Оклад»');

    expect(
      summarizeChanges(
        log({
          changes: {
            position: { old: 'Менеджер', new: 'Директор' },
            salary: { old: 100, new: 200 },
            phone: { old: '1', new: '2' },
          },
        }),
      ),
    ).toBe('Изменено полей: 3 — Должность, Оклад, Телефон');
  });

  it('keeps complex values out of the row summary', () => {
    const summary = summarizeChanges(
      log({
        changes: {
          conditions: {
            old: { field: 'amount', op: 'gt' },
            new: { field: 'amount', op: 'lt' },
          },
        },
      }),
    );

    expect(summary).toBe('Поле «Условия» изменено');
    expect(summary).not.toContain('{');
  });

  it('returns no summary for an update without changes', () => {
    expect(summarizeChanges(log())).toBe('—');
  });

  it('humanizes system events without raw technical values', () => {
    expect(
      summarizeChanges(
        log({
          entityType: 'invoice',
          changes: { event: 'invoice.payment_link_sent', recipient: 'client@example.com' },
        }),
      ),
    ).toBe('Счёт на оплату: отправлена платёжная ссылка');
  });

  it('builds a structured diff with added/removed arrays and complexity flags', () => {
    const [permissions] = buildAuditDiff({
      permissions: {
        old: ['wallet/read', 'wallet/write'],
        new: ['wallet/read', 'absence-type/create'],
      },
    });

    expect(permissions?.label).toBe('Права');
    expect(permissions?.added).toEqual(['absence-type/create']);
    expect(permissions?.removed).toEqual(['wallet/write']);
    expect(permissions?.isComplex).toBe(false);

    const [conditions] = buildAuditDiff({
      conditions: { old: { a: 1 }, new: { a: 2 } },
    });

    expect(conditions?.isComplex).toBe(true);
    expect(conditions?.newText).toBe('объект из 1 пол.');
  });

  it('does not treat scalar changes as array diffs', () => {
    const [entry] = buildAuditDiff({ name: { old: 'Было', new: 'Стало' } });

    expect(entry?.added).toEqual([]);
    expect(entry?.removed).toEqual([]);
    expect(entry?.kind).toBe('changed');
  });

  it('keeps object array items out of row text', () => {
    const summary = summarizeChanges(
      log({
        changes: {
          fields: {
            old: [{ id: 1 }],
            new: [{ id: 1 }, { id: 2 }],
          },
        },
      }),
    );

    expect(summary).not.toContain('{');
    expect(summary).toContain('Добавлены поля');
  });
});
