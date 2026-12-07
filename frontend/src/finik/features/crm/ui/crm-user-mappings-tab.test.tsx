/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { CrmUserMappingFinikUser, CrmUserMappingItem } from '../../../entities/crm';
import { CrmUserMappingsTab } from './crm-user-mappings-tab';

const { useCrmUserMappingsQueryMock, saveMappingMock, deleteMappingMock, notifySuccessMock, notifyErrorMock } =
  vi.hoisted(() => ({
    useCrmUserMappingsQueryMock: vi.fn(),
    saveMappingMock: vi.fn(),
    deleteMappingMock: vi.fn(),
    notifySuccessMock: vi.fn(),
    notifyErrorMock: vi.fn(),
  }));

vi.mock('../api/crm-api', () => ({
  useCrmUserMappingsQuery: useCrmUserMappingsQueryMock,
  useSaveCrmUserMappingMutation: () => ({
    mutateAsync: saveMappingMock,
    isPending: false,
  }),
  useDeleteCrmUserMappingMutation: () => ({
    mutateAsync: deleteMappingMock,
    isPending: false,
  }),
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifySuccess: notifySuccessMock,
  notifyError: notifyErrorMock,
}));

const USERS: CrmUserMappingFinikUser[] = [
  { id: 1, email: 'admin@finik.local', name: 'Демин Сергей', roles: ['admin'] },
  { id: 2, email: 'manager@finik.local', name: 'Петров Иван Сергеевич', roles: ['manager'] },
];

const ITEMS: CrmUserMappingItem[] = [
  {
    amoUserId: 101,
    amoName: 'Мария Иванова',
    amoEmail: 'maria@example.com',
    finikUserId: 2,
    finikUserName: 'Петров Иван Сергеевич',
    finikUserEmail: 'manager@finik.local',
    updatedAt: '2026-12-07T10:00:00+00:00',
  },
  {
    amoUserId: 102,
    amoName: 'Алексей Смирнов',
    amoEmail: 'alexey@example.com',
    finikUserId: null,
    finikUserName: null,
    finikUserEmail: null,
    updatedAt: null,
  },
];

function queryResult(overrides: Record<string, unknown> = {}) {
  return {
    data: { items: ITEMS, users: USERS },
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
    ...overrides,
  };
}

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

describe('CrmUserMappingsTab', () => {
  beforeEach(() => {
    useCrmUserMappingsQueryMock.mockReset();
    saveMappingMock.mockReset();
    deleteMappingMock.mockReset();
    notifySuccessMock.mockReset();
    notifyErrorMock.mockReset();
  });

  it('shows a loader while mappings are loading', () => {
    useCrmUserMappingsQueryMock.mockReturnValue(
      queryResult({ data: undefined, isLoading: true }),
    );

    renderWithProviders(<CrmUserMappingsTab />);

    expect(
      screen.getByRole('status', { name: 'Загрузка сопоставлений пользователей' }),
    ).toBeInTheDocument();
  });

  it('shows an empty state when raw amoCRM users are absent', () => {
    useCrmUserMappingsQueryMock.mockReturnValue(
      queryResult({ data: { items: [], users: USERS } }),
    );

    renderWithProviders(<CrmUserMappingsTab />);

    expect(screen.getByText('Пользователи amoCRM ещё не выгружены')).toBeInTheDocument();
  });

  it('renders mapped and unmapped users with a counter', () => {
    useCrmUserMappingsQueryMock.mockReturnValue(queryResult());

    renderWithProviders(<CrmUserMappingsTab />);

    expect(screen.getAllByText('Мария Иванова').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Алексей Смирнов').length).toBeGreaterThan(0);
    expect(screen.getByText('Сопоставлено 1 из 2')).toBeInTheDocument();
    expect(screen.getAllByText('Не сопоставлен').length).toBeGreaterThan(0);
  });

  it('saves a newly selected Finik user', async () => {
    useCrmUserMappingsQueryMock.mockReturnValue(queryResult());
    saveMappingMock.mockResolvedValue({ ...ITEMS[1], finikUserId: 2 });

    renderWithProviders(<CrmUserMappingsTab />);

    await chooseSelectOption('crm-user-mapping-select-102', 'Петров Иван Сергеевич');
    fireEvent.click(document.querySelector('[data-qa="crm-user-mapping-save-102"]') as HTMLElement);

    await waitFor(() => {
      expect(saveMappingMock).toHaveBeenCalledWith({ amoUserId: 102, finikUserId: 2 });
    });
    expect(notifySuccessMock).toHaveBeenCalledWith(
      'Сопоставление сохранено',
      'Алексей Смирнов',
    );
  });

  it('clears a mapping through «Не сопоставлен»', async () => {
    useCrmUserMappingsQueryMock.mockReturnValue(queryResult());
    saveMappingMock.mockResolvedValue({ ...ITEMS[0], finikUserId: null });

    renderWithProviders(<CrmUserMappingsTab />);

    await chooseSelectOption('crm-user-mapping-select-101', 'Не сопоставлен');
    fireEvent.click(document.querySelector('[data-qa="crm-user-mapping-save-101"]') as HTMLElement);

    await waitFor(() => {
      expect(saveMappingMock).toHaveBeenCalledWith({ amoUserId: 101, finikUserId: null });
    });
  });

  it('shows an error state and retries', () => {
    const refetch = vi.fn();
    useCrmUserMappingsQueryMock.mockReturnValue(
      queryResult({ isError: true, error: new Error('Backend unavailable'), refetch }),
    );

    renderWithProviders(<CrmUserMappingsTab />);

    expect(screen.getByText('Backend unavailable')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Повторить/ }));
    expect(refetch).toHaveBeenCalled();
  });
});
