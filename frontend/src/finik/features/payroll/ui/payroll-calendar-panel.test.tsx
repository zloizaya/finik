/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.setConfig({ testTimeout: 15000 });
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { PayrollCalendar } from '../../../entities/payroll';
import { PayrollCalendarPanel } from './payroll-calendar-panel';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  usePayrollCalendarQuery: vi.fn(),
  updateMutate: vi.fn(),
  resetMutate: vi.fn(),
  bulkMutate: vi.fn(),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../api/payroll-api', () => ({
  usePayrollCalendarQuery: mocks.usePayrollCalendarQuery,
  useUpdatePayrollCalendarMutation: () => ({ mutateAsync: mocks.updateMutate, isPending: false }),
  useResetPayrollCalendarMutation: () => ({ mutateAsync: mocks.resetMutate, isPending: false }),
  useBulkUpdatePayrollCalendarMutation: () => ({ mutateAsync: mocks.bulkMutate, isPending: false }),
}));

function makeCalendar(): PayrollCalendar {
  const days = Array.from({ length: 31 }, (_, index) => {
    const day = index + 1;
    const date = `2026-01-${String(day).padStart(2, '0')}`;
    const isWeekend = day === 3 || day === 4 || day === 10 || day === 11;
    const isHoliday = day === 1 || day === 7;
    const isShortened = day === 30;
    return {
      date,
      isWorking: !isWeekend && !isHoliday,
      note: isWeekend ? 'Выходной' : isHoliday ? 'Новый год' : isShortened ? 'Короткий день' : null,
      dayType: isHoliday ? 'holiday' : isWeekend ? 'weekend' : isShortened ? 'shortened' : 'working',
      hours: isHoliday || isWeekend ? 0 : isShortened ? 7 : 8,
    } as const;
  });
  return {
    year: 2026,
    totalDays: days.length,
    workingDays: days.filter((day) => day.isWorking).length,
    weekendDays: days.filter((day) => day.dayType === 'weekend').length,
    holidayDays: days.filter((day) => day.dayType === 'holiday').length,
    shortenedDays: days.filter((day) => day.dayType === 'shortened').length,
    totalHours: days.reduce((sum, day) => sum + day.hours, 0),
    days: days.map((day) => ({ ...day })),
  };
}

function queryResult() {
  return {
    data: makeCalendar(),
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('PayrollCalendarPanel', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    window.localStorage.clear();
    window.localStorage.setItem('payroll.calendar.month', '0');
    window.localStorage.setItem('payroll.calendar.year', '2026');
    mocks.usePayrollCalendarQuery.mockReset();
    mocks.updateMutate.mockReset();
    mocks.resetMutate.mockReset();
    mocks.bulkMutate.mockReset();
    mocks.usePayrollCalendarQuery.mockReturnValue(queryResult());
    mocks.updateMutate.mockResolvedValue({ ...makeCalendar(), affectedCount: 31 });
    mocks.resetMutate.mockResolvedValue({ ...makeCalendar(), affectedCount: 31 });
  });

  it('renders month summary, legend and non-duplicated weekend notes', () => {
    renderWithProviders(<PayrollCalendarPanel />);

    expect(screen.getByText(/Дней:/)).toBeInTheDocument();
    expect(screen.getAllByText(/Рабочих:/).length).toBeGreaterThan(0);
    expect(screen.getByText('Рабочий · 8 ч')).toBeInTheDocument();
    expect(screen.getByText('Выходной · 0 ч')).toBeInTheDocument();
    expect(screen.getByText('Праздничный · 0 ч')).toBeInTheDocument();
    expect(screen.getByText('Сокращённый · 7 ч')).toBeInTheDocument();

    const weekendCell = document.querySelector('[data-qa="payroll-calendar-day-2026-01-03"]');
    expect(weekendCell?.textContent).toContain('Выходной');
    expect(weekendCell?.textContent).not.toContain('ВыходнойВыходной');
    expect(weekendCell?.textContent).not.toContain('Выходной · Выходной');
  });

  it('switches to year view, expands month dates and persists preference', () => {
    renderWithProviders(<PayrollCalendarPanel />);

    fireEvent.click(screen.getByRole('button', { name: 'Год' }));
    expect(window.localStorage.getItem('payroll.calendar.view')).toBe('year');
    expect(screen.getAllByText('Показать даты').length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Рабочих:/).length).toBeGreaterThan(0);

    fireEvent.click(screen.getAllByText('Показать даты')[0]);
    expect(screen.getAllByText('Свернуть').length).toBeGreaterThan(0);
  });

  it('edits days in bulk with confirmation showing affected count and saves through API', async () => {
    renderWithProviders(<PayrollCalendarPanel />);

    fireEvent.click(screen.getByRole('button', { name: /Редактировать календарь/ }));
    expect(screen.getByText('Выбрано дней: 0')).toBeInTheDocument();

    const dayButton = screen.getByRole('button', {
      name: /01\.01\.2026, Праздничный, 0 ч/,
    });
    fireEvent.click(dayButton);
    expect(screen.getByText('Выбрано дней: 1')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Сделать рабочим' }));
    expect(screen.getByText(/Будет изменено дней: 1/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Применить' }));

    expect(screen.getByRole('button', { name: /01\.01\.2026, Рабочий, 8 ч/ })).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() => {
      expect(mocks.updateMutate).toHaveBeenCalledTimes(1);
    });
    const variable = mocks.updateMutate.mock.calls[0][0] as {
      year: number;
      days: Array<{ date: string; dayType: string; hours: number }>;
    };
    expect(variable.year).toBe(2026);
    expect(variable.days.find((day) => day.date === '2026-01-01')).toMatchObject({
      dayType: 'working',
      hours: 8,
    });
  }, 15000);

  it('resets to base with affected count confirmation', async () => {
    renderWithProviders(<PayrollCalendarPanel />);
    fireEvent.click(screen.getByRole('button', { name: /Редактировать календарь/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Выбрать месяц' }));
    expect(screen.getByText('Выбрано дней: 31')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Сбросить к базе' }));
    expect(screen.getByText(/Будет восстановлено дней: 31/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Сбросить' }));
    await waitFor(() => {
      expect(mocks.resetMutate).toHaveBeenCalledWith({ year: 2026, dates: expect.any(Array) });
    });
  });

  it('disables editing with a reason for read-only users', () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['payroll-calendar/view'];
    renderWithProviders(<PayrollCalendarPanel />);

    const editButton = screen.getByRole('button', { name: /Редактировать календарь/ });
    expect(editButton).toBeDisabled();
  });
});

