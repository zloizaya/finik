/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.setConfig({ testTimeout: 15000 });
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { ApiError } from '../../../shared/api/http-client';
import type { PayrollCalendar, ProductionCalendarDay, PayrollCalendarPreview, PayrollCalendarSyncResult } from '../../../entities/payroll';
import { PayrollCalendarPanel } from './payroll-calendar-panel';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  usePayrollCalendarQuery: vi.fn(),
  updateMutate: vi.fn(),
  resetMutate: vi.fn(),
  bulkMutate: vi.fn(),
  previewMutate: vi.fn(),
  syncMutate: vi.fn(),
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
  usePreviewPayrollCalendarSourceMutation: () => ({ mutateAsync: mocks.previewMutate, isPending: false }),
  useSyncPayrollCalendarSourceMutation: () => ({ mutateAsync: mocks.syncMutate, isPending: false }),
}));

const FIXED_HOLIDAYS = new Set([
  '01-01', '01-02', '01-03', '01-04', '01-05', '01-06', '01-07', '01-08',
  '02-23', '03-08', '05-01', '05-09', '06-12', '11-04',
]);

function makeCalendar(year = 2026): PayrollCalendar {
  const days: ProductionCalendarDay[] = [];
  const cursor = new Date(year, 0, 1);
  while (cursor.getFullYear() === year) {
    const date = `${year}-${String(cursor.getMonth() + 1).padStart(2, '0')}-${String(cursor.getDate()).padStart(2, '0')}`;
    const monthDay = date.slice(5);
    const dayOfWeek = cursor.getDay();
    const isWeekendDay = dayOfWeek === 0 || dayOfWeek === 6;
    const isHoliday = FIXED_HOLIDAYS.has(monthDay);
    const isShortened = date === `${year}-01-30` || date === `${year}-04-30` || date === `${year}-06-11` || date === `${year}-11-03`;
    const dayType = isHoliday ? 'holiday' : isWeekendDay ? 'weekend' : isShortened ? 'shortened' : 'working';
    const hours = dayType === 'holiday' || dayType === 'weekend' ? 0 : dayType === 'shortened' ? 7 : 8;
    days.push({
      date,
      isWorking: dayType === 'working' || dayType === 'shortened',
      note: dayType === 'holiday' ? 'Праздник' : dayType === 'weekend' ? 'Выходной' : null,
      dayType,
      hours,
      source: 'external' as const,
      isOverride: false,
    });
    cursor.setDate(cursor.getDate() + 1);
  }
  return {
    year,
    totalDays: days.length,
    workingDays: days.filter((day) => day.isWorking).length,
    weekendDays: days.filter((day) => day.dayType === 'weekend').length,
    holidayDays: days.filter((day) => day.dayType === 'holiday').length,
    shortenedDays: days.filter((day) => day.dayType === 'shortened').length,
    totalHours: days.reduce((sum, day) => sum + day.hours, 0),
    days,
    source: 'xmlcalendar.ru',
    fetchedAt: '2026-12-20T10:30:00+03:00',
    forecast: false,
    overridesCount: 0,
  };
}

function queryResult(year = 2026, data?: PayrollCalendar) {
  return {
    data: data ?? makeCalendar(year),
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

function makePreview(overrides: Partial<PayrollCalendarPreview> = {}): PayrollCalendarPreview {
  const calendar = makeCalendar(2026);
  return {
    year: 2026,
    source: 'xmlcalendar.ru',
    fromCache: false,
    fetchedAt: '2026-12-20T10:30:00+03:00',
    forecast: false,
    totalDays: calendar.totalDays,
    workingDays: calendar.workingDays,
    weekendDays: calendar.weekendDays,
    holidayDays: calendar.holidayDays,
    shortenedDays: calendar.shortenedDays,
    totalHours: calendar.totalHours,
    conflictsCount: 0,
    conflictingDates: [],
    warnings: [],
    ...overrides,
  };
}

function makeSyncResult(overrides: Partial<PayrollCalendarSyncResult> = {}): PayrollCalendarSyncResult {
  const calendar = makeCalendar(2026);
  return {
    ...calendar,
    source: 'xmlcalendar.ru',
    fromCache: false,
    updated: 365,
    skippedOverrides: 0,
    warnings: [],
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
    option = Array.from(listbox?.querySelectorAll<HTMLElement>('[role="option"]') ?? []).find(
      (node) => node.textContent?.includes(optionName),
    );
    expect(option).toBeDefined();
  });

  fireEvent.click(option as HTMLElement);
}

function setHash(hash: string): void {
  window.history.replaceState(null, '', hash);
}

function getHashParams(): URLSearchParams {
  return new URLSearchParams(window.location.hash.split('?')[1] ?? '');
}

describe('PayrollCalendarPanel', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    window.localStorage.clear();
    window.localStorage.setItem('payroll.calendar.year', '2026');
    window.localStorage.setItem('payroll.calendar.month', '0');
    setHash('#/payroll?tab=calendar&year=2026&month=1');
    mocks.usePayrollCalendarQuery.mockReset();
    mocks.updateMutate.mockReset();
    mocks.resetMutate.mockReset();
    mocks.bulkMutate.mockReset();
    mocks.previewMutate.mockReset();
    mocks.syncMutate.mockReset();
    mocks.usePayrollCalendarQuery.mockImplementation((year: number) => queryResult(year));
    mocks.updateMutate.mockResolvedValue({ ...makeCalendar(2026), affectedCount: 365 });
    mocks.resetMutate.mockResolvedValue({ ...makeCalendar(2026), affectedCount: 31 });
    mocks.previewMutate.mockResolvedValue(makePreview());
    mocks.syncMutate.mockResolvedValue(makeSyncResult());
  });

  it('renders month summary, legend, source metadata and non-duplicated weekend notes', () => {
    renderWithProviders(<PayrollCalendarPanel />);

    expect(screen.getByText(/Дней:/)).toBeInTheDocument();
    expect(screen.getAllByText(/Рабочих:/).length).toBeGreaterThan(0);
    expect(screen.getByText('Рабочий · 8 ч')).toBeInTheDocument();
    expect(screen.getByText('Выходной · 0 ч')).toBeInTheDocument();
    expect(screen.getByText('Праздничный · 0 ч')).toBeInTheDocument();
    expect(screen.getByText('Сокращённый · 7 ч')).toBeInTheDocument();
    expect(screen.getByText('xmlcalendar.ru')).toBeInTheDocument();
    expect(screen.getByText(/получено 20\.12\.2026 10:30/)).toBeInTheDocument();

    const weekendCell = document.querySelector('[data-qa="payroll-calendar-day-2026-01-10"]');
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

  it('defaults to current month for the current year even with stale localStorage', () => {
    const now = new Date();
    setHash('#/payroll?tab=calendar');
    window.localStorage.setItem('payroll.calendar.year', String(now.getFullYear()));
    window.localStorage.setItem('payroll.calendar.month', '0');
    renderWithProviders(<PayrollCalendarPanel />);

    const params = getHashParams();
    expect(params.get('year')).toBe(String(now.getFullYear()));
    expect(params.get('month')).toBe(String(now.getMonth() + 1));
    expect(params.get('tab')).toBe('calendar');
    expect(mocks.usePayrollCalendarQuery).toHaveBeenLastCalledWith(now.getFullYear());
  });

  it('gives URL year/month priority and preserves unrelated hash params', () => {
    setHash('#/payroll?tab=calendar&year=2025&month=3&employeeId=5&foo=bar');
    renderWithProviders(<PayrollCalendarPanel />);

    expect(mocks.usePayrollCalendarQuery).toHaveBeenLastCalledWith(2025);
    expect(document.querySelector('[data-qa="payroll-calendar-day-2025-03-01"]')).not.toBeNull();
    const params = getHashParams();
    expect(params.get('tab')).toBe('calendar');
    expect(params.get('year')).toBe('2025');
    expect(params.get('month')).toBe('3');
    expect(params.get('employeeId')).toBe('5');
    expect(params.get('foo')).toBe('bar');
  });

  it('syncs selectors/arrows with URL, persists month change and restores after reload', async () => {
    setHash('#/payroll?tab=calendar&year=2025&month=3&employeeId=5');
    const first = renderWithProviders(<PayrollCalendarPanel />);

    fireEvent.click(screen.getByRole('button', { name: 'Следующий месяц' }));
    await waitFor(() => {
      const params = getHashParams();
      expect(params.get('year')).toBe('2025');
      expect(params.get('month')).toBe('4');
      expect(params.get('employeeId')).toBe('5');
    });
    expect(document.querySelector('[data-qa="payroll-calendar-day-2025-04-01"]')).not.toBeNull();

    first.unmount();
    renderWithProviders(<PayrollCalendarPanel />);
    expect(mocks.usePayrollCalendarQuery).toHaveBeenLastCalledWith(2025);
    expect(document.querySelector('[data-qa="payroll-calendar-day-2025-04-01"]')).not.toBeNull();
    expect(getHashParams().get('month')).toBe('4');
  });

  it('keeps selected month when changing year', async () => {
    setHash('#/payroll?tab=calendar&year=2026&month=3');
    renderWithProviders(<PayrollCalendarPanel />);

    await chooseSelectOption('payroll-calendar-year', '2027');
    await waitFor(() => {
      const params = getHashParams();
      expect(params.get('year')).toBe('2027');
      expect(params.get('month')).toBe('3');
    });
    expect(mocks.usePayrollCalendarQuery).toHaveBeenLastCalledWith(2027);
  });

  it('renders exactly one day-edit dialog and keeps it open when changing day type', async () => {
    renderWithProviders(<PayrollCalendarPanel />);
    fireEvent.click(screen.getByRole('button', { name: /Редактировать календарь/ }));
    fireEvent.click(document.querySelector('[data-qa="payroll-calendar-edit-day-2026-01-01"]') as Element);

    await waitFor(() => {
      expect(screen.getByText('Редактировать день')).toBeInTheDocument();
    });
    expect(screen.getAllByRole('dialog')).toHaveLength(1);
    const dialog = screen.getByRole('dialog');
    expect(dialog).toHaveAttribute('aria-modal', 'true');
    expect(within(dialog).getByText('01.01.2026')).toBeInTheDocument();

    await chooseSelectOption('payroll-calendar-day-type', 'Рабочий');
    expect(screen.getAllByRole('dialog')).toHaveLength(1);
    expect(screen.getByText('Редактировать день')).toBeInTheDocument();
    const hours = document.querySelector<HTMLInputElement>('[data-qa="payroll-calendar-day-hours"] input');
    expect(hours?.value).toBe('8');
    const apply = screen.getByRole('button', { name: 'Применить' });
    expect(apply).toBeEnabled();

    fireEvent.click(apply);
    await waitFor(() => {
      expect(mocks.updateMutate).toHaveBeenCalledTimes(1);
      expect(screen.queryByRole('dialog')).toBeNull();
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
    expect(document.querySelector('[data-qa="payroll-calendar-day-2026-01-01"]')?.textContent).toContain('Рабочий');
  });

  it('validates day hours on change/blur with aria-describedby and disables apply until changed/valid', async () => {
    renderWithProviders(<PayrollCalendarPanel />);
    fireEvent.click(screen.getByRole('button', { name: /Редактировать календарь/ }));
    fireEvent.click(document.querySelector('[data-qa="payroll-calendar-edit-day-2026-01-01"]') as Element);
    await waitFor(() => expect(screen.getByText('Редактировать день')).toBeInTheDocument());

    const apply = screen.getByRole('button', { name: 'Применить' });
    expect(apply).toBeDisabled();

    await chooseSelectOption('payroll-calendar-day-type', 'Рабочий');
    const hoursInput = document.querySelector<HTMLInputElement>('[data-qa="payroll-calendar-day-hours"] input') as HTMLInputElement;
    expect(hoursInput.value).toBe('8');
    expect(apply).toBeEnabled();

    fireEvent.change(hoursInput, { target: { value: '0' } });
    fireEvent.blur(hoursInput);
    expect(screen.getByText('Для рабочего дня часы должны быть от 1 до 24')).toBeInTheDocument();
    expect(hoursInput).toHaveAttribute('aria-invalid', 'true');
    expect(hoursInput.getAttribute('aria-describedby')).toContain('calendar-day-hours-2026-01-01-error');
    expect(apply).toBeDisabled();

    fireEvent.change(hoursInput, { target: { value: '6.5' } });
    expect(screen.queryByText('Для рабочего дня часы должны быть от 1 до 24')).toBeNull();
    expect(apply).toBeEnabled();

    await chooseSelectOption('payroll-calendar-day-type', 'Сокращённый');
    expect(hoursInput.value).toBe('7');
    fireEvent.change(hoursInput, { target: { value: '8' } });
    expect(screen.getByText('Для сокращённого дня часы должны быть от 1 до 7')).toBeInTheDocument();
    expect(apply).toBeDisabled();

    await chooseSelectOption('payroll-calendar-day-type', 'Выходной');
    expect(hoursInput.value).toBe('0');
    expect(hoursInput).toBeDisabled();
    expect(screen.queryByText(/часы должны быть/)).toBeNull();
    expect(apply).toBeEnabled();
  });

  it('shows note length counter and confirms closing a dirty day dialog on Escape', async () => {
    renderWithProviders(<PayrollCalendarPanel />);
    fireEvent.click(screen.getByRole('button', { name: /Редактировать календарь/ }));
    fireEvent.click(document.querySelector('[data-qa="payroll-calendar-edit-day-2026-01-01"]') as Element);
    await waitFor(() => expect(screen.getByText('Редактировать день')).toBeInTheDocument());

    const noteInput = document.querySelector<HTMLInputElement>('[data-qa="payroll-calendar-day-note"] input') as HTMLInputElement;
    expect(screen.getByText(/\d+ \/ 255/)).toBeInTheDocument();
    fireEvent.change(noteInput, { target: { value: 'Новогодняя заметка' } });
    expect(screen.getByText(`${'Новогодняя заметка'.length} / 255`)).toBeInTheDocument();

    await chooseSelectOption('payroll-calendar-day-type', 'Рабочий');
    const dialog = screen.getByRole('dialog');
    fireEvent.keyDown(dialog, { key: 'Escape' });
    await waitFor(() => {
      expect(screen.getByText('Закрыть без сохранения?')).toBeInTheDocument();
    });
    expect(screen.getAllByRole('dialog')).toHaveLength(1);

    fireEvent.click(screen.getByRole('button', { name: 'Отмена' }));
    expect(screen.getByText('Редактировать день')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Закрыть' }));
    await waitFor(() => {
      expect(screen.getByText('Закрыть без сохранения?')).toBeInTheDocument();
    });
    fireEvent.click(screen.getByRole('button', { name: 'Закрыть без сохранения' }));
    await waitFor(() => {
      expect(screen.queryByRole('dialog')).toBeNull();
    });
    expect(mocks.updateMutate).not.toHaveBeenCalled();
  });

  it('returns focus to the source edit cell after closing the day dialog', async () => {
    renderWithProviders(<PayrollCalendarPanel />);
    fireEvent.click(screen.getByRole('button', { name: /Редактировать календарь/ }));
    const editButton = document.querySelector('[data-qa="payroll-calendar-edit-day-2026-01-02"]') as HTMLButtonElement;
    editButton.focus();
    fireEvent.click(editButton);
    await waitFor(() => expect(screen.getByText('Редактировать день')).toBeInTheDocument());
    fireEvent.click(screen.getByRole('button', { name: 'Закрыть' }));
    await waitFor(() => {
      expect(screen.queryByRole('dialog')).toBeNull();
    });
    expect(editButton).toHaveFocus();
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

  it('loads the source calendar through preview and sync and updates the grid', async () => {
    const synced = makeSyncResult({
      source: 'isdayoff.ru',
      updated: 12,
      days: makeCalendar(2026).days.map((day) =>
        day.date === '2026-01-01' ? { ...day, dayType: 'working', isWorking: true, hours: 8 } : day,
      ),
    });
    mocks.syncMutate.mockResolvedValue(synced);
    renderWithProviders(<PayrollCalendarPanel />);

    fireEvent.click(screen.getByRole('button', { name: /Обновить из открытых источников/ }));
    await waitFor(() => {
      expect(mocks.previewMutate).toHaveBeenCalledWith({ year: 2026, force: false });
      expect(mocks.syncMutate).toHaveBeenCalledWith({ year: 2026, force: false, overwriteOverrides: false });
    });
    await waitFor(() => {
      expect(screen.getByText('isdayoff.ru')).toBeInTheDocument();
    });
  });

  it('force refresh passes force flag to preview and sync', async () => {
    renderWithProviders(<PayrollCalendarPanel />);
    fireEvent.click(screen.getByRole('button', { name: 'Обновить принудительно' }));
    await waitFor(() => {
      expect(mocks.previewMutate).toHaveBeenCalledWith({ year: 2026, force: true });
      expect(mocks.syncMutate).toHaveBeenCalledWith({ year: 2026, force: true, overwriteOverrides: false });
    });
  });

  it('shows a load button in the header when the calendar is empty', () => {
    mocks.usePayrollCalendarQuery.mockImplementation((year: number) =>
      queryResult(year, { ...makeCalendar(year), days: [], totalDays: 0, source: 'base', fetchedAt: null }),
    );
    renderWithProviders(<PayrollCalendarPanel />);
    expect(screen.getByRole('button', { name: /Загрузить производственный календарь/ })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Обновить принудительно' })).toBeNull();
  });

  it('handles manual override conflicts with keep/overwrite/cancel choices', async () => {
    mocks.previewMutate.mockResolvedValue(
      makePreview({ conflictsCount: 1, conflictingDates: ['2026-01-01'] }),
    );
    renderWithProviders(<PayrollCalendarPanel />);

    fireEvent.click(screen.getByRole('button', { name: /Обновить из открытых источников/ }));
    await waitFor(() => {
      expect(screen.getByRole('dialog')).toBeInTheDocument();
    });
    expect(screen.getByText('Обнаружены ручные правки')).toBeInTheDocument();
    expect(within(screen.getByRole('dialog')).getByText(/01\.01\.2026/)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить ручные правки' }));
    await waitFor(() => {
      expect(mocks.syncMutate).toHaveBeenCalledWith({ year: 2026, force: false, overwriteOverrides: false });
    });

    mocks.syncMutate.mockClear();
    mocks.syncMutate.mockResolvedValue(makeSyncResult());
    fireEvent.click(screen.getByRole('button', { name: /Обновить из открытых источников/ }));
    await waitFor(() => expect(screen.getByRole('dialog')).toBeInTheDocument());
    fireEvent.click(screen.getByRole('button', { name: 'Перезаписать все' }));
    await waitFor(() => {
      expect(mocks.syncMutate).toHaveBeenCalledWith({ year: 2026, force: false, overwriteOverrides: true });
    });

    mocks.syncMutate.mockClear();
    fireEvent.click(screen.getByRole('button', { name: /Обновить из открытых источников/ }));
    await waitFor(() => expect(screen.getByRole('dialog')).toBeInTheDocument());
    fireEvent.click(screen.getByRole('button', { name: 'Отмена' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
    expect(mocks.syncMutate).not.toHaveBeenCalled();
  });

  it('warns before loading a forecast calendar and shows forecast/overrides indicators', async () => {
    mocks.previewMutate.mockResolvedValue(
      makePreview({
        source: 'forecast',
        forecast: true,
        warnings: ['Официальный производственный календарь ещё не опубликован — сформирован прогноз.'],
      }),
    );
    renderWithProviders(<PayrollCalendarPanel />);

    fireEvent.click(screen.getByRole('button', { name: /Обновить из открытых источников/ }));
    await waitFor(() => {
      expect(screen.getByRole('dialog')).toBeInTheDocument();
    });
    expect(within(screen.getByRole('dialog')).getAllByText(/прогноз/i).length).toBeGreaterThan(0);
    expect(mocks.syncMutate).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Продолжить' }));
    await waitFor(() => {
      expect(mocks.syncMutate).toHaveBeenCalledWith({ year: 2026, force: false, overwriteOverrides: false });
    });
  });

  it('shows forecast badge and overrides indicator from API metadata', () => {
    const base = makeCalendar(2026);
    base.forecast = true;
    base.source = 'forecast';
    base.overridesCount = 2;
    base.days[0] = { ...base.days[0], isOverride: true, source: 'manual' };
    mocks.usePayrollCalendarQuery.mockImplementation((year: number) => queryResult(year, base));
    renderWithProviders(<PayrollCalendarPanel />);

    expect(screen.getByText(/Прогноз/)).toBeInTheDocument();
    expect(screen.getByText(/Ручных правок: 2/)).toBeInTheDocument();
    expect(document.querySelector('[data-qa="payroll-calendar-day-2026-01-01"]')?.getAttribute('data-override')).toBe('true');
  });

  it('shows a human sync error with retry and keeps manual editing available', async () => {
    mocks.previewMutate.mockRejectedValue(
      new ApiError(503, 'Production calendar source is unavailable.', {}, {
        code: 'calendar_source_unavailable',
        year: 2026,
      }),
    );
    renderWithProviders(<PayrollCalendarPanel />);

    fireEvent.click(screen.getByRole('button', { name: /Обновить из открытых источников/ }));
    await waitFor(() => {
      expect(screen.getByText(/Не удалось загрузить производственный календарь из открытых источников/)).toBeInTheDocument();
    });
    expect(document.body.textContent).not.toContain('calendar_source_unavailable');
    expect(screen.getByRole('button', { name: 'Повторить' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Редактировать календарь/ })).toBeEnabled();

    mocks.previewMutate.mockResolvedValue(makePreview());
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    await waitFor(() => {
      expect(mocks.previewMutate).toHaveBeenCalledTimes(2);
      expect(screen.queryByText(/Не удалось загрузить производственный календарь из открытых источников/)).toBeNull();
    });
  });

  it('disables editing and sync with a reason for read-only users', () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['payroll-calendar/view'];
    renderWithProviders(<PayrollCalendarPanel />);

    expect(screen.getByRole('button', { name: /Редактировать календарь/ })).toBeDisabled();
    expect(screen.getByRole('button', { name: /Обновить из открытых источников/ })).toBeDisabled();
  });

  it('allows manager calendar-only permissions to edit and sync', () => {
    mocks.roles = ['manager'];
    mocks.permissions = [
      'payroll-calendar/view',
      'payroll-calendar/update',
      'payroll-calendar/bulk',
      'payroll-calendar/reset',
      'payroll-calendar/sync',
    ];
    renderWithProviders(<PayrollCalendarPanel />);

    expect(screen.getByRole('button', { name: /Редактировать календарь/ })).toBeEnabled();
    expect(screen.getByRole('button', { name: /Обновить из открытых источников/ })).toBeEnabled();
  });
});
