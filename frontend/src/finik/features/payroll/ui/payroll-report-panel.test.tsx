/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.setConfig({ testTimeout: 15000 });
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import type { PayrollReport } from '../../../entities/report';
import { PayrollReportPanel, reportRangeValues } from './payroll-report-panel';

const mocks = vi.hoisted(() => ({
  usePayrollReportQuery: vi.fn(),
}));

vi.mock('../../reports/api/report-api', () => ({
  usePayrollReportQuery: mocks.usePayrollReportQuery,
}));

vi.mock('../../legal-entity/ui/legal-entity-select', () => ({
  LegalEntitySelect: ({ value, emptyLabel }: { value: number | null; emptyLabel?: string | null }) => (
    <div data-qa="report-legal-entity-mock">{value === null ? emptyLabel : String(value)}</div>
  ),
}));

vi.mock('../../departments/ui/department-select', () => ({
  DepartmentSelect: ({ placeholder }: { placeholder?: string }) => (
    <div data-qa="report-department-mock">{placeholder}</div>
  ),
}));

vi.mock('../../currency/api/currencies-api', () => ({
  useCurrencyCodesQuery: () => ({
    data: [{ code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isDefault: true }],
  }),
}));

const REPORT: PayrollReport = {
  from: '2026-12-01',
  to: '2026-12-31',
  baseCurrency: 'RUB',
  paymentsCount: 2,
  paidCount: 1,
  calculatedCount: 1,
  gross: asKopecks(1500000),
  ndfl: asKopecks(195000),
  contributions: asKopecks(450000),
  net: asKopecks(1305000),
  totalCost: asKopecks(1950000),
  byEmployee: [
    {
      employeeId: 7,
      employeeName: 'Иванов Иван Иванович',
      gross: asKopecks(1000000),
      ndfl: asKopecks(130000),
      contributions: asKopecks(300000),
      net: asKopecks(870000),
      payments: 1,
    },
    {
      employeeId: 8,
      employeeName: 'Петрова Анна Сергеевна',
      gross: asKopecks(500000),
      ndfl: asKopecks(65000),
      contributions: asKopecks(150000),
      net: asKopecks(435000),
      payments: 1,
    },
  ],
  warnings: [],
};

describe('PayrollReportPanel', () => {
  beforeEach(() => {
    window.localStorage.clear();
    window.history.replaceState(null, '', '#/payroll?tab=report');
    mocks.usePayrollReportQuery.mockReset();
    mocks.usePayrollReportQuery.mockReturnValue({
      data: REPORT,
      isLoading: false,
      isError: false,
      isFetching: false,
      error: null,
      refetch: vi.fn(),
    });
  });

  it('defaults to the current month, renders filters, KPI cards, totals and rows', () => {
    renderWithProviders(<PayrollReportPanel onCalculate={vi.fn()} />);

    const month = reportRangeValues('current');
    expect(mocks.usePayrollReportQuery).toHaveBeenCalledWith(
      month.from,
      month.to,
      true,
      { legalEntityId: null, departmentId: null, baseCurrency: null },
    );

    expect(screen.getByRole('button', { name: 'Текущий месяц' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: 'Прошлый месяц' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Квартал' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Год' })).toBeInTheDocument();
    expect(screen.getByText('Юридическое лицо')).toBeInTheDocument();
    expect(screen.getByText('Подразделение')).toBeInTheDocument();
    expect(screen.getByText('Базовая валюта')).toBeInTheDocument();

    const normalize = (text: string | null | undefined): string => (text ?? '').replace(/\u00a0/g, ' ');
    expect(normalize(document.querySelector('[data-qa="payroll-report-kpi-gross"]')?.textContent)).toContain('15 000,00');
    expect(normalize(document.querySelector('[data-qa="payroll-report-kpi-ndfl"]')?.textContent)).toContain('1 950,00');
    expect(normalize(document.querySelector('[data-qa="payroll-report-kpi-contributions"]')?.textContent)).toContain('4 500,00');
    expect(normalize(document.querySelector('[data-qa="payroll-report-kpi-net"]')?.textContent)).toContain('13 050,00');
    expect(normalize(document.querySelector('[data-qa="payroll-report-kpi-total-cost"]')?.textContent)).toContain('19 500,00');
    expect(document.querySelector('[data-qa="payroll-report-totals-row"]')?.textContent).toContain('Итого');
    expect(screen.getAllByText('Иванов Иван Иванович').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Петрова Анна Сергеевна').length).toBeGreaterThan(0);
  });
});
