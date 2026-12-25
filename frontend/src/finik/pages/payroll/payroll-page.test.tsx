/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.setConfig({ testTimeout: 15000 });
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import { PayrollPage } from './payroll-page';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  calculateMutate: vi.fn(),
}));

vi.mock('../../features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../../features/payroll/api/payroll-api', () => ({
  useCalculatePayrollMutation: () => ({ mutateAsync: mocks.calculateMutate, isPending: false }),
}));

vi.mock('../../features/payroll/ui/payroll-accruals-panel', () => ({
  PayrollAccrualsPanel: () => <div data-qa="panel-payments">Начисления</div>,
}));
vi.mock('../../features/payroll/ui/payroll-debts-panel', () => ({
  PayrollDebtsPanel: () => <div data-qa="panel-debts">Задолженности</div>,
}));
vi.mock('../../features/payroll/ui/payroll-calendar-panel', () => ({
  PayrollCalendarPanel: () => <div data-qa="panel-calendar">Календарь</div>,
}));
vi.mock('../../features/payroll/ui/payroll-profiles-panel', () => ({
  PayrollProfilesPanel: () => <div data-qa="panel-profiles">Профили</div>,
}));
vi.mock('../../features/payroll/ui/payroll-enforcement-panel', () => ({
  EnforcementPanel: () => <div data-qa="panel-enforcement">Удержания</div>,
}));
vi.mock('../../features/payroll/ui/payroll-ndfl-panel', () => ({
  NdflReportsPanel: () => <div data-qa="panel-tax-reports">НДФЛ</div>,
}));
vi.mock('../../features/payroll/ui/payroll-report-panel', () => ({
  PayrollReportPanel: () => <div data-qa="panel-report">ФОТ</div>,
}));
vi.mock('../../features/payroll/ui/sick-leaves-panel', () => ({
  SickLeavesPanel: () => <div data-qa="panel-sick-leaves">Больничные</div>,
}));
vi.mock('../../features/payroll/ui/stage8-panels', () => ({
  VacationsPanel: () => <div data-qa="panel-vacations">Отпускные</div>,
  BenefitsPanel: () => <div data-qa="panel-benefits">Пособия</div>,
  SeverancePanel: () => <div data-qa="panel-severance">Увольнение</div>,
}));
vi.mock('../../features/payroll/ui/payroll-settings-panels', () => ({
  PayrollAdjustmentsPanel: () => <div data-qa="panel-adjustments">Корректировки</div>,
  PayrollPoliciesPanel: () => <div data-qa="panel-policies">Политики</div>,
}));

function setHash(hash: string): void {
  window.history.replaceState(null, '', hash);
}

function getHashParams(): URLSearchParams {
  return new URLSearchParams(window.location.hash.split('?')[1] ?? '');
}

describe('PayrollPage shell', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.calculateMutate.mockReset();
    window.localStorage.clear();
    setHash('#/payroll');
  });

  it('renders accessible tabs, header and default payments panel', () => {
    renderWithProviders(<PayrollPage />);

    expect(screen.getByRole('heading', { name: 'Зарплата' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Рассчитать ФОТ/ })).toBeEnabled();
    const tablist = screen.getByRole('tablist', { name: 'Разделы зарплаты' });
    expect(tablist).toBeInTheDocument();

    const paymentsTab = screen.getByRole('tab', { name: 'Начисления' });
    expect(paymentsTab).toHaveAttribute('aria-selected', 'true');
    expect(paymentsTab).toHaveAttribute('aria-controls', 'payroll-panel-payments');
    expect(paymentsTab).toHaveAttribute('tabindex', '0');

    const panel = screen.getByRole('tabpanel');
    expect(panel).toHaveAttribute('id', 'payroll-panel-payments');
    expect(panel).toHaveAttribute('aria-labelledby', 'payroll-tab-payments');
    expect(screen.getByRole('tabpanel')).toHaveTextContent('Начисления');
    expect(screen.getAllByRole('tab')).toHaveLength(13);
  });

  it('selects tabs with arrow keys and persists active tab in localStorage', async () => {
    renderWithProviders(<PayrollPage />);

    const paymentsTab = screen.getByRole('tab', { name: 'Начисления' });
    paymentsTab.focus();
    fireEvent.keyDown(paymentsTab, { key: 'ArrowRight' });

    await waitFor(() => {
      expect(screen.getByRole('tab', { name: 'Корректировки' })).toHaveAttribute('aria-selected', 'true');
    });
    expect(window.localStorage.getItem('payroll.activeTab')).toBe('adjustments');
    expect(getHashParams().get('tab')).toBe('adjustments');

    const correctionsTab = screen.getByRole('tab', { name: 'Корректировки' });
    fireEvent.keyDown(correctionsTab, { key: 'End' });
    await waitFor(() => {
      expect(screen.getByRole('tab', { name: 'Отчёт по ФОТ' })).toHaveAttribute('aria-selected', 'true');
    });
    expect(window.localStorage.getItem('payroll.activeTab')).toBe('report');
  });

  it('persists selected tab in hash and preserves unrelated hash params', async () => {
    setHash('#/payroll?employeeId=5&foo=bar');
    renderWithProviders(<PayrollPage />);

    fireEvent.click(screen.getByRole('tab', { name: 'Календарь' }));
    await waitFor(() => {
      expect(screen.getByRole('tab', { name: 'Календарь' })).toHaveAttribute('aria-selected', 'true');
    });
    const params = getHashParams();
    expect(params.get('tab')).toBe('calendar');
    expect(params.get('employeeId')).toBe('5');
    expect(params.get('foo')).toBe('bar');
    expect(window.localStorage.getItem('payroll.activeTab')).toBe('calendar');
  });

  it('gives URL tab priority over localStorage', async () => {
    window.localStorage.setItem('payroll.activeTab', 'benefits');
    setHash('#/payroll?tab=profiles');
    renderWithProviders(<PayrollPage />);

    await waitFor(() => {
      expect(screen.getByRole('tab', { name: 'Профили' })).toHaveAttribute('aria-selected', 'true');
    });
    expect(screen.getByRole('tabpanel')).toHaveAttribute('id', 'payroll-panel-profiles');
  });

  it('falls back with a notice for invalid URL or stored tabs', async () => {
    setHash('#/payroll?tab=unknown-tab');
    renderWithProviders(<PayrollPage />);

    await waitFor(() => {
      expect(screen.getByText(/Вкладка не найдена/)).toBeInTheDocument();
    });
    expect(screen.getByRole('tab', { name: 'Начисления' })).toHaveAttribute('aria-selected', 'true');
  });

  it('falls back with a notice for unavailable stored tab and hides unauthorized tabs', async () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['payroll/index', 'payroll-calendar/view', 'report/payroll'];
    window.localStorage.setItem('payroll.activeTab', 'policies');
    renderWithProviders(<PayrollPage />);

    await waitFor(() => {
      expect(screen.getByText(/недоступна/)).toBeInTheDocument();
    });
    expect(screen.getByRole('tab', { name: 'Начисления' })).toHaveAttribute('aria-selected', 'true');
    expect(screen.queryByRole('tab', { name: 'Политики' })).toBeNull();
    expect(screen.queryByRole('tab', { name: 'Профили' })).toBeNull();
    expect(screen.getByRole('tab', { name: 'Календарь' })).toBeInTheDocument();
    expect(screen.getByRole('tab', { name: 'Отчёт по ФОТ' })).toBeInTheDocument();
  });

  it('shows access denied state with reason and back action for forbidden direct URL', async () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['payroll/index', 'payroll-calendar/view', 'report/payroll'];
    setHash('#/payroll?tab=policies');
    renderWithProviders(<PayrollPage />);

    await waitFor(() => {
      expect(screen.getByText('Доступ к разделу ограничен')).toBeInTheDocument();
    });
    expect(screen.getByText(/Недостаточно прав для раздела «Политики»/)).toBeInTheDocument();
    expect(screen.queryByRole('tab', { name: 'Политики' })).toBeNull();

    const back = screen.getByRole('button', { name: /Вернуться к разделу «Начисления»/ });
    fireEvent.click(back);
    await waitFor(() => {
      expect(screen.getByRole('tabpanel')).toHaveTextContent('Начисления');
    });
    expect(getHashParams().get('tab')).toBe('payments');
    expect(screen.getByRole('tab', { name: 'Начисления' })).toHaveAttribute('aria-selected', 'true');
  });

  it('disables calculate button without permission', () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['payroll/index'];
    renderWithProviders(<PayrollPage />);

    const button = screen.getByRole('button', { name: /Рассчитать ФОТ/ });
    expect(button).toBeDisabled();
  });

  it('shows only the calendar tab for a manager with calendar-only payroll rights', async () => {
    mocks.roles = ['manager'];
    mocks.permissions = [
      'payroll-calendar/view',
      'payroll-calendar/update',
      'payroll-calendar/bulk',
      'payroll-calendar/reset',
      'payroll-calendar/sync',
    ];
    setHash('#/payroll');
    renderWithProviders(<PayrollPage />);

    await waitFor(() => {
      expect(screen.getByRole('tab', { name: 'Календарь' })).toHaveAttribute('aria-selected', 'true');
    });
    expect(screen.getAllByRole('tab')).toHaveLength(1);
    expect(screen.queryByRole('tab', { name: 'Начисления' })).toBeNull();
    expect(screen.getByRole('tabpanel')).toHaveTextContent('Календарь');
    expect(screen.getByRole('button', { name: /Рассчитать ФОТ/ })).toBeDisabled();
  });

  it('shows access denied for a manager opening an unauthorized payroll tab directly', async () => {
    mocks.roles = ['manager'];
    mocks.permissions = ['payroll-calendar/view', 'payroll-calendar/update', 'payroll-calendar/sync'];
    setHash('#/payroll?tab=payments');
    renderWithProviders(<PayrollPage />);

    await waitFor(() => {
      expect(screen.getByText('Доступ к разделу ограничен')).toBeInTheDocument();
    });
    const back = screen.getByRole('button', { name: /Вернуться к разделу «Календарь»/ });
    fireEvent.click(back);
    await waitFor(() => {
      expect(screen.getByRole('tabpanel')).toHaveTextContent('Календарь');
    });
    expect(getHashParams().get('tab')).toBe('calendar');
  });
});
