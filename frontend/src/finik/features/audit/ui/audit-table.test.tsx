/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { AuditLog } from '../../../entities/audit';
import { AuditTable } from './audit-table';

const { media } = vi.hoisted(() => ({ media: { desktop: true } }));

vi.mock('../../../shared/lib/use-media-query', () => ({
  MEDIA_DESKTOP: '(min-width: 1024px)',
  useMediaQuery: () => media.desktop,
}));

function localDay(offset: number): string {
  const date = new Date();
  date.setDate(date.getDate() + offset);
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function log(overrides: Partial<AuditLog> = {}): AuditLog {
  return {
    id: 1,
    entityType: 'employee',
    entityId: '8',
    action: 'create',
    userId: '2',
    userName: 'Абрамов Алексей Викторович',
    userEmail: 'admin@finik.local',
    changes: {},
    createdAt: `${localDay(0)} 10:00:00`,
    ...overrides,
  };
}

const LOGS: AuditLog[] = [
  log({ id: 1, createdAt: `${localDay(0)} 10:00:00` }),
  log({
    id: 2,
    entityType: 'rbac_role',
    entityId: '3',
    action: 'delete',
    userId: null,
    userName: null,
    userEmail: null,
    createdAt: `${localDay(-1)} 12:00:00`,
  }),
];

function renderTable(overrides: Partial<React.ComponentProps<typeof AuditTable>> = {}) {
  const props: React.ComponentProps<typeof AuditTable> = {
    logs: LOGS,
    sort: 'createdAt',
    order: 'desc',
    onSort: vi.fn(),
    onSelect: vi.fn(),
    selectedId: null,
    busy: false,
    ...overrides,
  };

  return { ...renderWithProviders(<AuditTable {...props} />), props };
}

describe('AuditTable', () => {
  beforeEach(() => {
    media.desktop = true;
  });

  it('groups rows by day and shows human labels', () => {
    renderTable();

    expect(screen.getByText('Сегодня')).toBeInTheDocument();
    expect(screen.getByText('Вчера')).toBeInTheDocument();
    expect(screen.getAllByText('Сотрудник').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Роль').length).toBeGreaterThan(0);
    expect(screen.getByText('Создание')).toBeInTheDocument();
    expect(screen.getByText('Удаление')).toBeInTheDocument();
    expect(screen.getByText('Абрамов Алексей Викторович')).toBeInTheDocument();
    expect(screen.getByText('admin@finik.local')).toBeInTheDocument();
    expect(screen.getByText('Система')).toBeInTheDocument();
    expect(screen.getAllByText('Сотрудник: создан').length).toBeGreaterThan(0);
  });

  it('exposes aria-sort on sortable column headers', () => {
    renderTable();

    const dateHeader = screen
      .getAllByRole('button', { name: /Дата и время: сортировка/ })[0]
      .closest('th');
    const userHeader = screen
      .getAllByRole('button', { name: /Пользователь: сортировка/ })[0]
      .closest('th');

    expect(dateHeader).toHaveAttribute('aria-sort', 'descending');
    expect(userHeader).toHaveAttribute('aria-sort', 'none');
  });

  it('requests sorting by user from the header', () => {
    const { props } = renderTable();

    fireEvent.click(
      screen.getAllByRole('button', { name: /Пользователь: сортировка/ })[0],
    );

    expect(props.onSort).toHaveBeenCalledWith('user');
  });

  it('marks the selected row and opens details from the row button', () => {
    const { props } = renderTable({ selectedId: 1 });

    const button = screen.getByRole('button', {
      name: 'Подробнее о событии: Сотрудник #8',
    });
    expect(button).toHaveAttribute('aria-expanded', 'true');
    expect(button).toHaveAttribute('aria-controls', 'audit-details-panel');

    fireEvent.click(button);
    expect(props.onSelect).toHaveBeenCalledWith(LOGS[0]);
  });

  it('renders mobile cards with the same priority data', () => {
    media.desktop = false;

    renderTable();

    expect(screen.getByRole('list', { name: 'События: Сегодня' })).toBeInTheDocument();
    expect(screen.getByRole('list', { name: 'События: Вчера' })).toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.getByText('Сегодня')).toBeInTheDocument();
    expect(screen.getByText('Сотрудник')).toBeInTheDocument();
    expect(screen.getByText('Абрамов Алексей Викторович')).toBeInTheDocument();
    expect(screen.getByText('Сотрудник: создан')).toBeInTheDocument();
  });
  it('renders sync action for production calendar without crashing', () => {
    renderTable({
      logs: [
        log({
          id: 3,
          entityType: 'production_calendar',
          entityId: '2027',
          action: 'sync',
          createdAt: `${localDay(0)} 11:00:00`,
          changes: { year: 2027 },
        }),
      ],
    });
    expect(screen.getAllByText('Синхронизация').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Производственный календарь').length).toBeGreaterThan(0);
    expect(
      screen.getAllByText('Производственный календарь: синхронизирован').length,
    ).toBeGreaterThan(0);
  });

});
