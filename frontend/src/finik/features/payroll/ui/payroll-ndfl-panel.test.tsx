/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.setConfig({ testTimeout: 15000 });
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import type { Ndfl2Report, Ndfl6Report, PayrollReportExport } from '../../../entities/payroll';
import { NdflReportsPanel } from './payroll-ndfl-panel';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  useAllEmployeesQuery: vi.fn(),
  useNdfl6ReportQuery: vi.fn(),
  useNdfl2ReportQuery: vi.fn(),
  usePayrollReportExportsQuery: vi.fn(),
  export6Mutate: vi.fn(),
  export2Mutate: vi.fn(),
  recalculateMutate: vi.fn(),
  downloadExport: vi.fn(),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../api/payroll-api', () => ({
  useAllEmployeesQuery: mocks.useAllEmployeesQuery,
  useNdfl6ReportQuery: mocks.useNdfl6ReportQuery,
  useNdfl2ReportQuery: mocks.useNdfl2ReportQuery,
  usePayrollReportExportsQuery: mocks.usePayrollReportExportsQuery,
  useExport6NdflMutation: () => ({ mutateAsync: mocks.export6Mutate, isPending: false }),
  useExport2NdflMutation: () => ({ mutateAsync: mocks.export2Mutate, isPending: false }),
  useRecalculatePayrollMutation: () => ({ mutateAsync: mocks.recalculateMutate, isPending: false }),
  downloadPayrollReportExport: mocks.downloadExport,
}));

vi.mock('../../../shared/lib/download', () => ({
  triggerBlobDownload: vi.fn(),
}));

const CURRENT_YEAR = new Date().getFullYear();

const REPORT6: Ndfl6Report = {
  year: CURRENT_YEAR,
  quarter: 4,
  periodStart: `${CURRENT_YEAR}-10-01`,
  periodEnd: `${CURRENT_YEAR}-12-31`,
  generatedAt: '2026-12-20T00:00:00+00:00',
  section1: [
    {
      rateBps: 1300,
      rateLabel: '13%',
      line020: 1500000,
      line030: 140000,
      line040: 176800,
      line060: 2,
      line070: 176800,
      taxableBaseKopecks: 1360000,
    },
  ],
  section2: [],
  totals: {
    incomeKopecks: 1500000,
    deductionKopecks: 140000,
    taxableBaseKopecks: 1360000,
    taxAssessedKopecks: 176800,
    taxWithheldKopecks: 176800,
  },
  entries: [],
  warnings: [],
};

const REPORT2: Ndfl2Report = {
  year: CURRENT_YEAR,
  employeeId: null,
  generatedAt: '2026-12-20T00:00:00+00:00',
  warnings: [],
  items: [
    {
      employeeId: 7,
      employeeName: 'Иванов Иван Иванович',
      inn: null,
      birthDate: null,
      address: 'Москва, ул. Тверская, 1',
      status: 'active',
      ready: false,
      missingFields: ['inn', 'birthDate'],
      incomeCodes: [],
      totalIncomeKopecks: asKopecks(1000000),
      totalDeductionKopecks: asKopecks(0),
      totalTaxableBaseKopecks: asKopecks(1000000),
      totalTaxAssessedKopecks: asKopecks(130000),
      totalTaxWithheldKopecks: asKopecks(130000),
      entriesCount: 1,
      warnings: ['employee_required_data_missing:inn,birthDate'],
    },
    {
      employeeId: 8,
      employeeName: 'Петрова Анна Сергеевна',
      inn: '770123456789',
      birthDate: '1992-02-02',
      address: 'Москва, ул. Арбат, 5',
      status: 'active',
      ready: true,
      missingFields: [],
      incomeCodes: [],
      totalIncomeKopecks: asKopecks(500000),
      totalDeductionKopecks: asKopecks(0),
      totalTaxableBaseKopecks: asKopecks(500000),
      totalTaxAssessedKopecks: asKopecks(65000),
      totalTaxWithheldKopecks: asKopecks(65000),
      entriesCount: 1,
      warnings: [],
    },
  ],
};

const EXPORT_ITEM: PayrollReportExport = {
  id: 1,
  reportType: '6-ndfl',
  year: CURRENT_YEAR,
  quarter: 4,
  employeeId: null,
  warnings: [],
  fileName: `6-ndfl_${CURRENT_YEAR}_Q4.xml`,
  mimeType: 'application/xml',
  size: 2048,
  downloadUrl: '/payroll/tax-reports/exports/1/download',
  createdAt: '2026-12-20T12:00:00+00:00',
};

function queryResult<T>(data: T) {
  return {
    data,
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn().mockResolvedValue(undefined),
  };
}

describe('NdflReportsPanel', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.useAllEmployeesQuery.mockReset();
    mocks.useNdfl6ReportQuery.mockReset();
    mocks.useNdfl2ReportQuery.mockReset();
    mocks.usePayrollReportExportsQuery.mockReset();
    mocks.export6Mutate.mockReset();
    mocks.export2Mutate.mockReset();
    mocks.recalculateMutate.mockReset();
    mocks.useAllEmployeesQuery.mockReturnValue(
      queryResult([
        { id: 7, fullName: 'Иванов Иван Иванович', position: 'Менеджер' },
        { id: 8, fullName: 'Петрова Анна Сергеевна', position: 'Бухгалтер' },
      ]),
    );
    mocks.useNdfl6ReportQuery.mockReturnValue(queryResult(REPORT6));
    mocks.useNdfl2ReportQuery.mockReturnValue(queryResult(REPORT2));
    mocks.usePayrollReportExportsQuery.mockReturnValue(
      queryResult({ items: [EXPORT_ITEM], total: 1, page: 1, perPage: 100, pages: 1 }),
    );
    mocks.export6Mutate.mockResolvedValue(EXPORT_ITEM);
    mocks.export2Mutate.mockResolvedValue({ ...EXPORT_ITEM, reportType: '2-ndfl', quarter: null });
  });

  it('shows local-only callout, issue summary, grouped concrete issues and 6-NDFL KPIs/table', () => {
    renderWithProviders(<NdflReportsPanel />);

    expect(screen.getByText(/Только локальный предпросмотр и выгрузка XML\/CSV\/JSON/)).toBeInTheDocument();
    expect(
      screen.getByText('Готово к выгрузке: 1 сотрудников · Требуют внимания: 1'),
    ).toBeInTheDocument();
    expect(screen.getAllByText('Не заполнен ИНН').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Не указана дата рождения').length).toBeGreaterThan(0);
    expect(document.body.textContent).not.toContain('employee_required_data_missing');
    expect(document.body.textContent).not.toContain('legacy_payroll_payment_derived');

    expect(screen.getAllByText('Доход').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Вычеты').length).toBeGreaterThan(0);
    expect(screen.getAllByText('База').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Налог исчислен').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Налог удержан').length).toBeGreaterThan(0);
    expect(screen.getByText('Итого')).toBeInTheDocument();
    expect(screen.getByText('13%')).toBeInTheDocument();
    expect(screen.getByText(/Только локальный/)).toBeInTheDocument();
  });

  it('generates XML and shows result file name, size and download action', async () => {
    renderWithProviders(<NdflReportsPanel />);

    fireEvent.click(screen.getByRole('button', { name: 'Сформировать XML' }));
    await waitFor(() => {
      expect(mocks.export6Mutate).toHaveBeenCalledWith({ year: CURRENT_YEAR, quarter: 4 });
    });
    expect(await screen.findByText(new RegExp(`Файл сформирован: 6-ndfl_${CURRENT_YEAR}_Q4\\.xml`))).toBeInTheDocument();
    expect(screen.getByText(/Размер: 2,0 КБ/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Скачать/ })).toBeInTheDocument();
  });

  it('renders 2-NDFL cards with concrete missing fields and filters only problem employees', () => {
    renderWithProviders(<NdflReportsPanel />);

    fireEvent.click(screen.getByRole('tab', { name: '2-НДФЛ' }));
    expect(screen.getByText(/Не заполнен ИНН — укажите в документе вида «ИНН» карточки сотрудника/)).toBeInTheDocument();
    expect(screen.getByText(/Не указана дата рождения — заполните в карточке сотрудника/)).toBeInTheDocument();
    expect(screen.getAllByText('Петрова Анна Сергеевна').length).toBeGreaterThan(0);
    expect(document.body.textContent).not.toContain('Не хватает данных');

    fireEvent.click(screen.getByLabelText('Показать только проблемных'));
    expect(screen.queryByText('Петрова Анна Сергеевна')).toBeNull();
    expect(screen.getAllByText('Иванов Иван Иванович').length).toBeGreaterThan(0);
  });

  it('lists saved exports with human type labels and re-download button', () => {
    renderWithProviders(<NdflReportsPanel />);
    fireEvent.click(screen.getByRole('tab', { name: 'Выгрузки' }));

    expect(screen.getAllByText('6-НДФЛ').length).toBeGreaterThan(0);
    expect(screen.getAllByText(`6-ndfl_${CURRENT_YEAR}_Q4.xml`).length).toBeGreaterThan(0);
    expect(screen.getAllByRole('button', { name: /Скачать XML/ }).length).toBeGreaterThan(0);
  });
});
