/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.setConfig({ testTimeout: 15000 });
import { fireEvent, screen, within } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import type { PayrollReport } from '../../../entities/report';
import { PayrollReportPanel, reportRangeValues } from './payroll-report-panel';

const mocks = vi.hoisted(() => ({
  usePayrollReportQuery: vi.fn(),
  amountDisplay: 'gross' as 'gross' | 'net',
}));

vi.mock('../../settings/api/settings-api', () => ({
  useSettingsQuery: () => ({
    data: [{ key: 'payroll.amount_display', value: mocks.amountDisplay }],
    isLoading: false,
    isError: false,
    error: null,
  }),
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
  deduction: asKopecks(75000),
  payable: asKopecks(1230000),
  total: asKopecks(1950000),
  totalCost: asKopecks(1950000),
  byEmployee: [
    {
      employeeId: 7,
      employeeName: 'Иванов Иван Иванович',
      gross: asKopecks(1000000),
      ndfl: asKopecks(130000),
      contributions: asKopecks(300000),
      net: asKopecks(870000),
      deduction: asKopecks(70000),
      payable: asKopecks(800000),
      total: asKopecks(1300000),
      payments: 1,
    },
    {
      employeeId: 8,
      employeeName: 'Петрова Анна Сергеевна',
      gross: asKopecks(500000),
      ndfl: asKopecks(65000),
      contributions: asKopecks(150000),
      net: asKopecks(435000),
      deduction: asKopecks(5000),
      payable: asKopecks(430000),
      total: asKopecks(650000),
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
    mocks.amountDisplay = 'gross';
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
    const kpiGross = normalize(document.querySelector('[data-qa="payroll-report-kpi-gross"]')?.textContent);
    expect(kpiGross).toContain('15 000,00');
    expect(kpiGross).not.toContain('13 050,00');
    expect(normalize(document.querySelector('[data-qa="payroll-report-kpi-ndfl"]')?.textContent)).toContain('1 950,00');
    expect(normalize(document.querySelector('[data-qa="payroll-report-kpi-contributions"]')?.textContent)).toContain('4 500,00');
    const kpiNet = normalize(document.querySelector('[data-qa="payroll-report-kpi-net"]')?.textContent);
    expect(kpiNet).toContain('К выплате (gross)');
    expect(kpiNet).toContain('15 000,00');
    expect(kpiNet).not.toContain('12 300,00');
    const kpiTotal = normalize(document.querySelector('[data-qa="payroll-report-kpi-total-cost"]')?.textContent);
    expect(kpiTotal).toContain('19 500,00');
    expect(kpiTotal).toContain('ИТОГО');

    const table = screen.getByRole('table', { name: 'Отчёт по ФОТ по сотрудникам' });
    const headers = within(table)
      .getAllByRole('columnheader')
      .map((cell) => cell.textContent?.trim());
    expect(headers).toEqual([
      'Сотрудник',
      'Начислено',
      'НДФЛ',
      'Взносы',
      'ИТОГО',
      'К выплате (gross)',
      'Начислений',
    ]);

    const totals = normalize(document.querySelector('[data-qa="payroll-report-totals-row"]')?.textContent);
    expect(totals).toContain('Итого');
    expect(totals).toContain('15 000,00');
    expect(totals).toContain('19 500,00');
    expect(totals).not.toContain('12 300,00');

    const rows = Array.from(table.querySelectorAll('tbody tr')).map((row) =>
      normalize(row.textContent),
    );
    expect(rows[0]).toContain('Иванов Иван Иванович');
    expect(rows[0]).toContain('10 000,00');
    expect(rows[0]).toContain('13 000,00');
    expect(rows[0]).not.toContain('8 700,00');

    const cards = normalize(document.querySelector('[data-qa="payroll-report-table-cards"]')?.textContent);
    expect(cards).toContain('ИТОГО');
    expect(cards).toContain('13 000,00');
    expect(cards).not.toContain('8 700,00');
    expect(screen.getAllByText('Иванов Иван Иванович').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Петрова Анна Сергеевна').length).toBeGreaterThan(0);
  });

  it('sorts by Начислено, ИТОГО и К выплате and keeps sorting state in the hash', () => {
    mocks.usePayrollReportQuery.mockReturnValue({
      data: {
        ...REPORT,
        byEmployee: [
          {
            employeeId: 1,
            employeeName: 'Альфа',
            gross: asKopecks(100),
            ndfl: asKopecks(10),
            contributions: asKopecks(20),
            net: asKopecks(100),
            deduction: asKopecks(10),
            payable: asKopecks(90),
            total: asKopecks(130),
            payments: 1,
          },
          {
            employeeId: 2,
            employeeName: 'Бета',
            gross: asKopecks(500),
            ndfl: asKopecks(50),
            contributions: asKopecks(100),
            net: asKopecks(500),
            deduction: asKopecks(100),
            payable: asKopecks(400),
            total: asKopecks(650),
            payments: 1,
          },
        ],
      },
      isLoading: false,
      isError: false,
      isFetching: false,
      error: null,
      refetch: vi.fn(),
    });

    renderWithProviders(<PayrollReportPanel onCalculate={vi.fn()} />);
    const table = screen.getByRole('table', { name: 'Отчёт по ФОТ по сотрудникам' });
    const rowNames = (): string[] =>
      Array.from(table.querySelectorAll('tbody tr')).map(
        (row) => row.querySelector('td')?.textContent ?? '',
      );
    expect(rowNames()).toEqual(['Альфа', 'Бета']);

    fireEvent.click(screen.getByRole('button', { name: 'ИТОГО: сортировка' }));
    const hashAfterTotal = decodeURIComponent(window.location.hash);
    expect(hashAfterTotal).toContain('reportSort=total');
    expect(hashAfterTotal).toContain('reportOrder=desc');
    expect(rowNames()).toEqual(['Бета', 'Альфа']);

    fireEvent.click(screen.getByRole('button', { name: 'К выплате (gross): сортировка' }));
    const hashAfterPayable = decodeURIComponent(window.location.hash);
    expect(hashAfterPayable).toContain('reportSort=payable');
    expect(hashAfterPayable).toContain('reportOrder=desc');
    expect(rowNames()).toEqual(['Бета', 'Альфа']);

    fireEvent.click(screen.getByRole('button', { name: 'Начислено: сортировка' }));
    const hashAfterNet = decodeURIComponent(window.location.hash);
    expect(hashAfterNet).toContain('reportSort=net');
    expect(hashAfterNet).toContain('reportOrder=desc');
    expect(rowNames()).toEqual(['Бета', 'Альфа']);
  });

  it('treats legacy reportSort=gross as sorting by Начислено (gross)', () => {
    window.history.replaceState(null, '', '#/payroll?tab=report&reportSort=gross&reportOrder=desc');
    renderWithProviders(<PayrollReportPanel onCalculate={vi.fn()} />);
    expect(screen.getByRole('button', { name: 'Начислено: сортировка' }).closest('th')).toHaveAttribute(
      'aria-sort',
      'descending',
    );
  });

  it('uses the configured net display mode for payable column and KPI', () => {
    mocks.amountDisplay = 'net';
    renderWithProviders(<PayrollReportPanel onCalculate={vi.fn()} />);

    const normalize = (text: string | null | undefined): string => (text ?? '').replace(/\u00a0/g, ' ');
    const table = screen.getByRole('table', { name: 'Отчёт по ФОТ по сотрудникам' });
    const headers = within(table)
      .getAllByRole('columnheader')
      .map((cell) => cell.textContent?.trim());
    expect(headers).toContain('К выплате (net)');
    expect(headers).not.toContain('К выплате (gross)');

    const kpiNet = normalize(document.querySelector('[data-qa="payroll-report-kpi-net"]')?.textContent);
    expect(kpiNet).toContain('К выплате (net)');
    expect(kpiNet).toContain('12 300,00');
    expect(kpiNet).not.toContain('15 000,00');

    const totals = normalize(document.querySelector('[data-qa="payroll-report-totals-row"]')?.textContent);
    expect(totals).toContain('12 300,00');

    const rows = Array.from(table.querySelectorAll('tbody tr')).map((row) =>
      normalize(row.textContent),
    );
    expect(rows[0]).toContain('8 000,00');
    expect(rows[0]).not.toContain('8 700,00');
  });
});
