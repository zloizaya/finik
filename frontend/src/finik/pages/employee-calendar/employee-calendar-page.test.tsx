/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import { EMPLOYEE_CALENDAR_EVENT_TYPES } from '../../entities/employee-calendar';
import { EmployeeCalendarPage } from './employee-calendar-page';

const mocks = vi.hoisted(() => ({
  useEmployeeCalendarQuery: vi.fn(),
}));

vi.mock('../../features/employee/api/employee-calendar-api', () => ({
  useEmployeeCalendarQuery: mocks.useEmployeeCalendarQuery,
}));

function queryResult() {
  return {
    data: [
      {
        date: '2026-12-20',
        type: 'birthday',
        employeeId: 7,
        employeeName: 'Иванов Иван Иванович',
        title: 'День рождения: Иванов Иван Иванович',
        meta: { age: 36 },
      },
      {
        date: '2026-12-21',
        type: 'absence',
        employeeId: 7,
        employeeName: 'Иванов Иван Иванович',
        title: 'Отсутствие: Отпуск',
        meta: { startDate: '2026-12-21', endDate: '2026-12-25' },
      },
    ],
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('EmployeeCalendarPage', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-12-15T10:00:00'));
    mocks.useEmployeeCalendarQuery.mockReset();
    mocks.useEmployeeCalendarQuery.mockReturnValue(queryResult());
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('renders events for the month and switches to week', () => {
    renderWithProviders(<EmployeeCalendarPage />);

    expect(screen.getByRole('heading', { name: 'Календарь кадров' })).toBeInTheDocument();
    expect(screen.getAllByText('День рождения: Иванов Иван Иванович').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Отсутствие: Отпуск').length).toBeGreaterThan(0);
    expect(mocks.useEmployeeCalendarQuery).toHaveBeenCalledWith(
      '2026-12-01',
      '2026-12-31',
      EMPLOYEE_CALENDAR_EVENT_TYPES,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Неделя' }));

    expect(mocks.useEmployeeCalendarQuery).toHaveBeenLastCalledWith(
      '2026-12-14',
      '2026-12-20',
      EMPLOYEE_CALENDAR_EVENT_TYPES,
    );
  });

  it('shows empty state when no events are returned', () => {
    mocks.useEmployeeCalendarQuery.mockReturnValue({
      ...queryResult(),
      data: [],
    });

    renderWithProviders(<EmployeeCalendarPage />);

    expect(screen.getByText('Событий не найдено')).toBeInTheDocument();
  });
});
