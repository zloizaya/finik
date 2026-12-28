/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import type { IncomeStatement } from '../../../entities/report';
import { PnlSection } from './pnl-section';

const { queryState, download, toast } = vi.hoisted(() => ({
  queryState: {
    isLoading: false,
    isError: false,
    isFetching: false,
    data: undefined as IncomeStatement | undefined,
    error: null as Error | null,
    refetch: vi.fn(),
  },
  download: vi.fn(),
  toast: vi.fn(),
}));

vi.mock('../api/report-api', () => ({
  useIncomeStatementQuery: () => queryState,
}));
vi.mock('../model/report-method-store', () => ({
  useReportMethodStore: (selector: (state: { method: 'cash' | 'accrual' }) => unknown) =>
    selector({ method: 'cash' }),
}));
vi.mock('../../../shared/lib/download', () => ({
  triggerBlobDownload: download,
}));
vi.mock('../../../shared/lib/toasts', () => ({
  notifySuccess: toast,
  notifyError: vi.fn(),
}));

function makeStatement(overrides: Partial<IncomeStatement> = {}): IncomeStatement {
  return {
    period: { from: '2026-03-01', to: '2026-03-31' },
    income: asKopecks(700000),
    expense: asKopecks(1000000),
    profit: asKopecks(-300000),
    ebitda: asKopecks(-200000),
    ebitdaMarginPercent: -28.6,
    amortization: asKopecks(50000),
    taxes: asKopecks(50000),
    methodology: {
      amortizationIncluded: true,
      taxesIncluded: true,
      taxesBasis: 'cash',
      interestsIncluded: false,
    },
    incomeByCategory: [
      { categoryId: 1, categoryName: 'Продажи', amount: asKopecks(500000) },
      { categoryId: 2, categoryName: 'Услуги', amount: asKopecks(200000) },
      { categoryId: null, categoryName: 'Без категории', amount: asKopecks(100000) },
    ],
    expenseByCategory: [
      { categoryId: 3, categoryName: 'Аренда', amount: asKopecks(300000) },
      { categoryId: 4, categoryName: 'Зарплата', amount: asKopecks(600000) },
      { categoryId: null, categoryName: 'Без категории', amount: asKopecks(100000) },
    ],
    warnings: [],
    ...overrides,
  };
}

function resetQuery(overrides: Partial<typeof queryState> = {}) {
  Object.assign(queryState, {
    isLoading: false,
    isError: false,
    isFetching: false,
    data: makeStatement(),
    error: null,
    refetch: vi.fn(),
    ...overrides,
  });
}

describe('PnlSection', () => {
  beforeEach(() => {
    download.mockReset();
    toast.mockReset();
    resetQuery();
  });

  it('renders loading skeleton and error retry', () => {
    resetQuery({ isLoading: true, data: undefined });
    const { unmount } = renderWithProviders(
      <PnlSection from="2026-03-01" to="2026-03-31" projectId={null} />,
    );
    expect(screen.getByRole('status', { name: /Загрузка отчёта/ })).toBeInTheDocument();
    unmount();

    const retry = vi.fn();
    resetQuery({ isError: true, data: undefined, error: new Error('boom'), refetch: retry });
    renderWithProviders(
      <PnlSection from="2026-03-01" to="2026-03-31" projectId={null} />,
    );
    expect(screen.getByText('Не удалось загрузить данные')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(retry).toHaveBeenCalled();
  });

  it('shows negative KPI labels, methodology and category totals', () => {
    renderWithProviders(
      <PnlSection from="2026-03-01" to="2026-03-31" projectId={null} />,
    );

    expect(screen.getAllByText('Убыток').length).toBeGreaterThan(0);
    expect(screen.getByText('Отрицательная EBITDA')).toBeInTheDocument();
    expect(screen.getByText('Отрицательная маржа')).toBeInTheDocument();
    expect(screen.getByText(/EBITDA margin = EBITDA \/ доходы/)).toBeInTheDocument();
    expect(screen.getAllByText('Итого').length).toBeGreaterThanOrEqual(2);
    expect(screen.getAllByText('Без категории').length).toBeGreaterThan(0);
    expect(screen.getAllByTitle('Операции без категории').length).toBeGreaterThan(0);
  });

  it('sorts category rows and exports CSV with a notification', () => {
    renderWithProviders(
      <PnlSection from="2026-03-01" to="2026-03-31" projectId={null} />,
    );

    const categorySort = screen.getAllByRole('button', {
      name: /Категория: сортировка/,
    })[0];
    fireEvent.click(categorySort);
    expect(categorySort.closest('th')).toHaveAttribute('aria-sort', 'ascending');

    const rows = Array.from(document.querySelectorAll('tbody tr')).slice(0, 3);
    expect(rows[0]?.textContent).toContain('Без категории');

    fireEvent.click(screen.getAllByRole('button', { name: 'Экспорт CSV' })[0]);
    expect(download).toHaveBeenCalledTimes(1);
    expect(toast).toHaveBeenCalledWith('Экспорт CSV', expect.stringContaining('pnl-income'));
  });

  it('shows empty state with reset action and zero-data explanation', () => {
    resetQuery({
      data: makeStatement({
        income: asKopecks(0),
        expense: asKopecks(0),
        profit: asKopecks(0),
        ebitda: asKopecks(0),
        ebitdaMarginPercent: null,
        incomeByCategory: [],
        expenseByCategory: [],
      }),
    });
    renderWithProviders(
      <PnlSection
        from="2026-03-01"
        to="2026-03-31"
        projectId={null}
        resetAction={<button type="button">Сбросить фильтры</button>}
      />,
    );

    expect(screen.getAllByText('Нет данных за период').length).toBeGreaterThan(0);
    expect(screen.getAllByRole('button', { name: 'Сбросить фильтры' }).length).toBeGreaterThan(0);
  });

  it('shows an updating indicator while fetching with previous data', () => {
    resetQuery({ isFetching: true });
    renderWithProviders(
      <PnlSection from="2026-03-01" to="2026-03-31" projectId={null} />,
    );
    expect(screen.getByText('Обновление…')).toBeInTheDocument();
  });
});
