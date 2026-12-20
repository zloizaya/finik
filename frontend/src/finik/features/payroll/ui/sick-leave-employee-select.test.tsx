/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { SickLeaveEmployeeSelect } from './sick-leave-employee-select';

const mocks = vi.hoisted(() => ({
  useEmployeesQuery: vi.fn(),
}));

vi.mock('../api/payroll-api', () => ({
  useEmployeesQuery: mocks.useEmployeesQuery,
}));

const EMPLOYEE = {
  id: 7,
  fullName: 'Иванов Иван Иванович',
  position: 'Менеджер по продажам',
  status: 'active',
};

function queryResult(overrides: Record<string, unknown> = {}) {
  return {
    data: { items: [EMPLOYEE], total: 1, page: 1, perPage: 50, pages: 1 },
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
    ...overrides,
  };
}

function openSelect(): void {
  const root = document.querySelector<HTMLElement>('[data-qa="sick-leave-employee"]');
  expect(root).not.toBeNull();
  const trigger = root?.querySelector('button') ?? root;
  fireEvent.click(trigger as Element);
}

describe('SickLeaveEmployeeSelect', () => {
  beforeEach(() => {
    mocks.useEmployeesQuery.mockReset();
    mocks.useEmployeesQuery.mockReturnValue(queryResult());
  });

  it('shows ФИО · должность options and restores selected employee by id', async () => {
    const onChange = vi.fn();
    renderWithProviders(
      <SickLeaveEmployeeSelect
        id="sick-leave-employee"
        value="7"
        selectedLabel="Иванов Иван Иванович"
        onChange={onChange}
      />,
    );

    const root = document.querySelector('[data-qa="sick-leave-employee"]');
    expect(root?.textContent).toContain('Иванов Иван Иванович');

    openSelect();
    await waitFor(() => {
      expect(document.querySelector('[role="listbox"]')?.textContent).toContain(
        'Иванов Иван Иванович · Менеджер по продажам',
      );
    });
  });

  it('restores an employee option not present in the current search results', () => {
    mocks.useEmployeesQuery.mockReturnValue(queryResult({
      data: { items: [], total: 0, page: 1, perPage: 50, pages: 1 },
    }));

    renderWithProviders(
      <SickLeaveEmployeeSelect
        id="sick-leave-employee"
        value="42"
        selectedLabel="Петров Пётр Петрович"
        onChange={vi.fn()}
      />,
    );

    const root = document.querySelector('[data-qa="sick-leave-employee"]');
    expect(root?.textContent).toContain('Петров Пётр Петрович');
  });

  it('debounces server search by 300ms and shows empty state', async () => {
    vi.useFakeTimers();
    try {
      mocks.useEmployeesQuery.mockReturnValue(queryResult({
        data: { items: [], total: 0, page: 1, perPage: 50, pages: 1 },
      }));
      renderWithProviders(
        <SickLeaveEmployeeSelect
          id="sick-leave-employee"
          value=""
          onChange={vi.fn()}
        />,
      );

      expect(mocks.useEmployeesQuery).toHaveBeenLastCalledWith({}, 1, 50);

      openSelect();
      const filterInput = screen.getByPlaceholderText('Поиск по ФИО или должности');
      fireEvent.change(filterInput, { target: { value: 'Иван' } });

      // До истечения debounce запрос не меняется.
      expect(mocks.useEmployeesQuery).toHaveBeenLastCalledWith({}, 1, 50);

      await act(async () => {
        vi.advanceTimersByTime(300);
      });

      expect(mocks.useEmployeesQuery).toHaveBeenLastCalledWith({ search: 'Иван' }, 1, 50);
      expect(screen.getByText('Сотрудники не найдены — измените запрос')).toBeInTheDocument();
    } finally {
      vi.useRealTimers();
    }
  });

  it('shows loading and error states with retry', () => {
    const refetch = vi.fn();
    mocks.useEmployeesQuery.mockReturnValueOnce(queryResult({
      data: undefined,
      isLoading: true,
    }));
    const { rerender } = renderWithProviders(
      <SickLeaveEmployeeSelect
        id="sick-leave-employee"
        value=""
        onChange={vi.fn()}
      />,
    );
    expect(document.querySelector('[data-qa="sick-leave-employee-loading"]')).not.toBeNull();

    mocks.useEmployeesQuery.mockReturnValue(queryResult({
      data: undefined,
      isError: true,
      error: new Error('boom'),
      refetch,
    }));
    rerender(
      <SickLeaveEmployeeSelect
        id="sick-leave-employee"
        value=""
        onChange={vi.fn()}
      />,
    );
    expect(screen.getByRole('alert')).toHaveTextContent('Не удалось загрузить список сотрудников.');
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(refetch).toHaveBeenCalledTimes(1);
  });
});
