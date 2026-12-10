/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { User } from '../../../entities/user';
import { DEFAULT_AUDIT_FILTERS } from '../model/audit-filters';
import { AuditFilters } from './audit-filters';

const { useUsersQueryMock } = vi.hoisted(() => ({
  useUsersQueryMock: vi.fn(),
}));

vi.mock('../../auth/api/auth-api', () => ({
  useUsersQuery: useUsersQueryMock,
}));

const USERS: User[] = [
  {
    userId: '1',
    email: 'admin@finik.local',
    firstName: 'Алексей',
    lastName: 'Абрамов',
    middleName: 'Викторович',
    phone: null,
    roles: ['admin'],
  },
  {
    userId: '2',
    email: 'manager@finik.local',
    firstName: 'Борис',
    lastName: 'Борисов',
    middleName: null,
    phone: null,
    roles: ['manager'],
  },
];

async function chooseSelectOption(qa: string, optionName: string): Promise<void> {
  const root = document.querySelector<HTMLElement>(`[data-qa="${qa}"]`);
  expect(root).not.toBeNull();
  fireEvent.click(root?.querySelector('button') ?? (root as HTMLElement));

  let option: HTMLElement | undefined;
  await waitFor(() => {
    const listboxes = Array.from(document.querySelectorAll<HTMLElement>('[role="listbox"]'));
    const listbox = listboxes[listboxes.length - 1];
    option = Array.from(listbox?.querySelectorAll<HTMLElement>('[role="option"]') ?? []).find((node) =>
      node.textContent?.includes(optionName),
    );
    expect(option).toBeDefined();
  });

  fireEvent.click(option as HTMLElement);
}

describe('AuditFilters', () => {
  beforeEach(() => {
    useUsersQueryMock.mockReset();
    useUsersQueryMock.mockReturnValue({ data: USERS, isLoading: false });
  });

  it('renders the compact filter panel with a live counter', () => {
    renderWithProviders(
      <AuditFilters
        value={DEFAULT_AUDIT_FILTERS}
        onChange={vi.fn()}
        onReset={vi.fn()}
        total={12}
        loading={false}
      />,
    );

    expect(screen.getByText('Сущность')).toBeInTheDocument();
    expect(screen.getByText('ID сущности')).toBeInTheDocument();
    expect(screen.getByText('Пользователь')).toBeInTheDocument();
    expect(screen.getByText('Действие')).toBeInTheDocument();
    expect(screen.getByText('Период')).toBeInTheDocument();
    expect(screen.getByText('Найдено: 12')).toBeInTheDocument();
    expect(screen.getByText('Найдено: 12')).toHaveAttribute('aria-live', 'polite');
  });

  it('groups entity options by module', async () => {
    renderWithProviders(
      <AuditFilters
        value={DEFAULT_AUDIT_FILTERS}
        onChange={vi.fn()}
        onReset={vi.fn()}
        total={0}
        loading={false}
      />,
    );

    const root = document.querySelector<HTMLElement>('[data-qa="audit-entity-type-filter"]');
    fireEvent.click(root?.querySelector('button') ?? (root as HTMLElement));

    await waitFor(() => {
      expect(screen.getByText('Роли и права')).toBeInTheDocument();
    });
    expect(screen.getByText('Сотрудники')).toBeInTheDocument();
    expect(screen.getByText('Отсутствия')).toBeInTheDocument();
    expect(screen.getByText('Счета и финансы')).toBeInTheDocument();
    expect(screen.getByText('Настройки')).toBeInTheDocument();
  });

  it('selects a human-labeled entity from grouped options', async () => {
    const onChange = vi.fn();

    renderWithProviders(
      <AuditFilters
        value={DEFAULT_AUDIT_FILTERS}
        onChange={onChange}
        onReset={vi.fn()}
        total={0}
        loading={false}
      />,
    );

    await chooseSelectOption('audit-entity-type-filter', 'Операция');

    expect(onChange).toHaveBeenCalledWith({ entityType: 'transaction', page: 1 });
  });

  it('emits preset changes and enables the custom range', async () => {
    const onChange = vi.fn();

    renderWithProviders(
      <AuditFilters
        value={DEFAULT_AUDIT_FILTERS}
        onChange={onChange}
        onReset={vi.fn()}
        total={0}
        loading={false}
      />,
    );

    await chooseSelectOption('audit-period-filter', 'Свой период');

    expect(onChange).toHaveBeenCalledWith(
      expect.objectContaining({
        period: 'custom',
        page: 1,
        from: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/),
        to: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/),
      }),
    );
  });

  it('shows full user name and email in the user search options', async () => {
    const onChange = vi.fn();

    renderWithProviders(
      <AuditFilters
        value={DEFAULT_AUDIT_FILTERS}
        onChange={onChange}
        onReset={vi.fn()}
        total={0}
        loading={false}
      />,
    );

    await chooseSelectOption('audit-user-filter', 'Борисов Борис');

    expect(onChange).toHaveBeenCalledWith({ userId: '2', page: 1 });
  });

  it('resets filters when active', () => {
    const onReset = vi.fn();

    renderWithProviders(
      <AuditFilters
        value={{ ...DEFAULT_AUDIT_FILTERS, entityType: 'wallet' }}
        onChange={vi.fn()}
        onReset={onReset}
        total={1}
        loading={false}
      />,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Сбросить' }));
    expect(onReset).toHaveBeenCalledTimes(1);
  });
});
