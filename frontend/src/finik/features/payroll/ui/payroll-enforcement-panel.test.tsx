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
import type { EnforcementDocument, EnforcementWithholding } from '../../../entities/payroll';
import { EnforcementPanel } from './payroll-enforcement-panel';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  useAllEmployeesQuery: vi.fn(),
  useEnforcementDocumentsQuery: vi.fn(),
  useEnforcementWithholdingsQuery: vi.fn(),
  transferMutate: vi.fn(),
  deleteMutate: vi.fn(),
  createMutate: vi.fn(),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../api/payroll-api', () => ({
  useAllEmployeesQuery: mocks.useAllEmployeesQuery,
  useEnforcementDocumentsQuery: mocks.useEnforcementDocumentsQuery,
  useEnforcementWithholdingsQuery: mocks.useEnforcementWithholdingsQuery,
  useTransferWithholdingMutation: () => ({ mutateAsync: mocks.transferMutate, isPending: false }),
  useDeleteEnforcementDocumentMutation: () => ({ mutateAsync: mocks.deleteMutate, isPending: false }),
  useCreateEnforcementDocumentMutation: () => ({ mutateAsync: mocks.createMutate, isPending: false }),
  downloadEnforcementRegister: vi.fn(),
}));

const EMPLOYEE = { id: 7, fullName: 'Иванов Иван Иванович', position: 'Менеджер' };

const DOCUMENT: EnforcementDocument = {
  id: 3,
  employeeId: 7,
  employeeName: EMPLOYEE.fullName,
  kind: 'alimony',
  kindLabel: 'Алименты',
  recipient: 'Отдел судебных приставов',
  basisDocument: 'Исполнительный лист № 12',
  percentBps: 2500,
  fixedAmountKopecks: null,
  periodStart: '2026-01-01',
  periodEnd: null,
  maxWithholdingBps: null,
  priority: 1,
  scanAttachmentId: null,
  status: 'active',
  statusLabel: 'Действует',
  createdAt: '2026-01-01T00:00:00+00:00',
  updatedAt: null,
};

const WITHHOLDING: EnforcementWithholding = {
  id: 11,
  documentId: 3,
  employeeId: 7,
  sourceType: 'payroll',
  sourceId: 5,
  accrualDate: '2026-03-31',
  baseAmountKopecks: asKopecks(870000),
  claimedAmountKopecks: asKopecks(217500),
  withheldAmountKopecks: asKopecks(217500),
  transferredAmountKopecks: asKopecks(0),
  arrearsBeforeKopecks: asKopecks(0),
  arrearsAfterKopecks: asKopecks(0),
  priority: 1,
  status: 'withheld',
  statusLabel: 'Удержано',
  transferredAt: null,
  createdAt: '2026-03-31T00:00:00+00:00',
};

function page<T>(items: T[]) {
  return { items, total: items.length, page: 1, perPage: 20, pages: 1 };
}

function queryResult<T>(data: T) {
  return {
    data,
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('EnforcementPanel', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.useAllEmployeesQuery.mockReset();
    mocks.useEnforcementDocumentsQuery.mockReset();
    mocks.useEnforcementWithholdingsQuery.mockReset();
    mocks.transferMutate.mockReset();
    mocks.deleteMutate.mockReset();
    mocks.createMutate.mockReset();
    mocks.useAllEmployeesQuery.mockReturnValue(queryResult([EMPLOYEE]));
    mocks.useEnforcementDocumentsQuery.mockReturnValue(queryResult(page<EnforcementDocument>([])));
    mocks.useEnforcementWithholdingsQuery.mockReturnValue(queryResult(page<EnforcementWithholding>([])));
    mocks.transferMutate.mockResolvedValue({ ...WITHHOLDING, status: 'transferred' });
  });

  it('renders neutral empty states with CTAs, filters, presets and export hint', () => {
    renderWithProviders(<EnforcementPanel />);

    expect(screen.getByText('Исполнительных документов пока нет')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Добавить исполнительный лист/ })).toBeInTheDocument();
    expect(screen.getByText('Удержаний пока нет')).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /Создать удержание/ }).length).toBeGreaterThan(0);

    expect(screen.getByRole('button', { name: 'Месяц' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Квартал' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Год' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Сбросить фильтры/ })).toBeInTheDocument();
    expect(screen.getByText(/В реестр CSV\/JSON будут включены удержания за период/)).toBeInTheDocument();
    expect(screen.getByText(/с учётом фильтров: сотрудник/)).toBeInTheDocument();
    expect(screen.getAllByText(/Сотрудник/).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Статус/).length).toBeGreaterThan(0);
    expect(screen.getByText(/Исполнительные документы/)).toBeInTheDocument();
    expect(screen.getByText(/Журнал удержаний/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Скачать/ })).toBeInTheDocument();
  });

  it('shows journal columns, sorting and confirms mark transferred', async () => {
    mocks.useEnforcementDocumentsQuery.mockReturnValue(queryResult(page([DOCUMENT])));
    mocks.useEnforcementWithholdingsQuery.mockReturnValue(queryResult(page([WITHHOLDING])));
    renderWithProviders(<EnforcementPanel />);

    for (const header of ['Сотрудник', 'Документ', 'Период', 'Сумма', 'Статус', 'Действия']) {
      expect(screen.getAllByText(header).length).toBeGreaterThan(0);
    }
    expect(screen.getAllByText('Иванов Иван Иванович').length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Алименты · Отдел судебных приставов/).length).toBeGreaterThan(0);
    expect(screen.getAllByRole('button', { name: /Отметить перечисленным/ }).length).toBeGreaterThan(0);

    const transferButtons = screen.getAllByRole('button', { name: 'Отметить перечисленным' });
    fireEvent.click(transferButtons[0]);
    expect(await screen.findByText('Отметить удержание перечисленным?')).toBeInTheDocument();
    const dialogButtons = screen.getAllByRole('button', { name: 'Отметить перечисленным' });
    fireEvent.click(dialogButtons[dialogButtons.length - 1]);
    await waitFor(() => {
      expect(mocks.transferMutate).toHaveBeenCalledWith(11);
    });
  });

  it('explains that withholdings are created automatically', () => {
    renderWithProviders(<EnforcementPanel />);
    fireEvent.click(document.querySelector('[data-qa="enforcement-create-withholding"]') as Element);
    expect(screen.getByText(/Удержания формируются автоматически/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Перейти к начислениям' })).toBeInTheDocument();
  });
});
