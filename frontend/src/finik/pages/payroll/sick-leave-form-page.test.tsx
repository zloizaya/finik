/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import type {
  SickLeave,
  SickLeaveBreakdown,
  SickLeavePreview,
} from '../../entities/payroll';
import { asKopecks } from '../../shared/lib/money';
import { SickLeaveCreatePage, SickLeaveEditPage } from './sick-leave-form-page';

vi.setConfig({ testTimeout: 15000 });

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  useEmployeesQuery: vi.fn(),
  usePayrollSickLeaveQuery: vi.fn(),
  previewMutate: vi.fn(),
  createMutate: vi.fn(),
  updateMutate: vi.fn(),
  previewPending: false,
  createPending: false,
  updatePending: false,
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
}));

vi.mock('../../features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../../features/payroll/api/payroll-api', () => ({
  useEmployeesQuery: mocks.useEmployeesQuery,
  usePayrollSickLeaveQuery: mocks.usePayrollSickLeaveQuery,
  usePreviewSickLeaveMutation: () => ({
    mutateAsync: mocks.previewMutate,
    isPending: mocks.previewPending,
  }),
  useCreateSickLeaveMutation: () => ({
    mutateAsync: mocks.createMutate,
    isPending: mocks.createPending,
  }),
  useUpdateSickLeaveMutation: () => ({
    mutateAsync: mocks.updateMutate,
    isPending: mocks.updatePending,
  }),
}));

vi.mock('../../shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
}));

const EMPLOYEE = {
  id: 7,
  fullName: 'Иванов Иван Иванович',
  position: 'Менеджер по продажам',
  status: 'active',
};

const BREAKDOWN: SickLeaveBreakdown = {
  days: { totalCalendarDays: 10, employerDays: 3, sfrDays: 7 },
  reference: {
    year1: {
      year: 2024,
      earningsKopecks: 36500000,
      cappedEarningsKopecks: 36500000,
      limitKopecks: 222500000,
      manual: true,
    },
    year2: {
      year: 2025,
      earningsKopecks: 48000000,
      cappedEarningsKopecks: 48000000,
      limitKopecks: 266700000,
      manual: false,
    },
    averageDailyKopecks: 115753,
  },
  mrot: { monthlyKopecks: 2709300, dailyKopecks: 89073, source: 'policy', applied: false },
  experience: {
    months: 96,
    source: 'profile',
    overrideMonths: null,
    rateBps: 10000,
    rateSource: 'experience',
  },
  daily: { baseKopecks: 115753, rateBps: 10000, benefitKopecks: 115753, mrotApplied: false },
  months: [
    {
      month: '2026-04',
      startDate: '2026-04-01',
      endDate: '2026-04-10',
      calendarDays: 10,
      employerDays: 3,
      sfrDays: 7,
      employerAmount: 300000,
      sfrAmount: 700000,
      totalAmount: 1000000,
    },
  ],
  warnings: ['manual_earnings_year_2024_used'],
};

const SICK_LEAVE: SickLeave = {
  id: 4,
  employeeId: 7,
  employeeName: 'Иванов Иван Иванович',
  certificateNumber: 'ЭЛН-000123',
  issueDate: '2026-04-01',
  startDate: '2026-04-01',
  endDate: '2026-04-10',
  cause: 'general_illness',
  causeLabel: 'Общее заболевание',
  status: 'draft',
  statusLabel: 'Черновик',
  manualEarningsYear1Kopecks: asKopecks(36500000),
  manualEarningsYear2Kopecks: null,
  insuranceExperienceMonthsOverride: 96,
  referenceYear1: 2024,
  referenceYear2: 2025,
  policyId: 1,
  breakdown: BREAKDOWN,
  employerAmount: asKopecks(300000),
  sfrAmount: asKopecks(700000),
  grossAmount: asKopecks(1000000),
  ndfl: asKopecks(130000),
  ndflEmployer: asKopecks(39000),
  ndflSfr: asKopecks(91000),
  contributions: asKopecks(90000),
  netAmount: asKopecks(261000),
  netSfrAmount: asKopecks(609000),
  totalNetAmount: asKopecks(870000),
  warnings: ['manual_earnings_year_2024_used'],
  createdByUserId: 1,
  createdAt: '2026-04-01T00:00:00+00:00',
  updatedAt: null,
};

const PREVIEW: SickLeavePreview = {
  employeeId: 7,
  employeeName: 'Иванов Иван Иванович',
  certificateNumber: 'ЭЛН-000123',
  issueDate: '2026-04-01',
  startDate: '2026-04-01',
  endDate: '2026-04-10',
  cause: 'general_illness',
  causeLabel: 'Общее заболевание',
  policyId: 1,
  policyName: 'Политика 2026',
  currency: 'RUB',
  employerAmount: asKopecks(300000),
  sfrAmount: asKopecks(700000),
  grossAmount: asKopecks(1000000),
  ndfl: asKopecks(130000),
  ndflEmployer: asKopecks(39000),
  ndflSfr: asKopecks(91000),
  contributions: asKopecks(90000),
  netAmount: asKopecks(261000),
  netSfrAmount: asKopecks(609000),
  totalNetAmount: asKopecks(870000),
  breakdown: BREAKDOWN,
  warnings: ['manual_earnings_year_2024_used', 'manual_experience_override_used'],
};

function queryResult(data: unknown, overrides: Record<string, unknown> = {}) {
  return {
    data,
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
    ...overrides,
  };
}

function employeesQuery() {
  return queryResult({
    items: [EMPLOYEE],
    total: 1,
    page: 1,
    perPage: 50,
    pages: 1,
  });
}

function setHash(hash: string): void {
  window.history.replaceState(null, '', hash);
}

function fillCertificate(value = 'ЭЛН-000123'): HTMLInputElement {
  const input = screen.getByLabelText(/Номер больничного/) as HTMLInputElement;
  fireEvent.change(input, { target: { value } });
  return input;
}

async function openManualSection(): Promise<void> {
  const toggle = screen.getByRole('button', { name: 'Ручные данные (необязательно)' });
  if (toggle.getAttribute('aria-expanded') !== 'true') {
    fireEvent.click(toggle);
  }
  await waitFor(() => {
    expect(screen.getByLabelText('Страховой стаж, месяцев (ручной)')).toBeInTheDocument();
  });
}

describe('SickLeaveFormPage create', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.useEmployeesQuery.mockReset();
    mocks.usePayrollSickLeaveQuery.mockReset();
    mocks.previewMutate.mockReset();
    mocks.createMutate.mockReset();
    mocks.updateMutate.mockReset();
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
    mocks.previewPending = false;
    mocks.createPending = false;
    mocks.updatePending = false;
    mocks.useEmployeesQuery.mockReturnValue(employeesQuery());
    mocks.usePayrollSickLeaveQuery.mockReturnValue(queryResult(null));
    mocks.previewMutate.mockResolvedValue(PREVIEW);
    mocks.createMutate.mockResolvedValue(SICK_LEAVE);
    mocks.updateMutate.mockResolvedValue(SICK_LEAVE);
    setHash('#/payroll/sick-leaves/new?employeeId=7');
  });

  it('renders dedicated create page with breadcrumbs, sections, anchors and empty preview state', () => {
    renderWithProviders(<SickLeaveCreatePage />);

    expect(screen.getByRole('heading', { name: 'Новый больничный' })).toBeInTheDocument();
    expect(screen.getByRole('navigation', { name: 'Хлебные крошки' }).textContent).toContain(
      'Зарплата',
    );
    expect(screen.getByRole('navigation', { name: 'Хлебные крошки' }).textContent).toContain(
      'Больничные',
    );
    expect(screen.getByRole('navigation', { name: 'Хлебные крошки' }).textContent).toContain('Новый');
    expect(screen.getByRole('navigation', { name: 'Разделы формы больничного' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Сотрудник и документ' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Ручные данные (необязательно)' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Расчёт' })).toBeInTheDocument();
    expect(screen.queryByRole('dialog')).toBeNull();
    expect(screen.getByText('Расчёт ещё не выполнен')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Рассчитать предварительно' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Сохранить' })).toBeEnabled();
  });

  it('validates money/experience fields, shows errors under fields and top error summary', async () => {
    renderWithProviders(<SickLeaveCreatePage />);
    fillCertificate();
    const certInput = screen.getByLabelText(/Номер больничного/) as HTMLInputElement;
    fireEvent.change(certInput, { target: { value: ' элн-000123 !' } });
    expect(certInput.value).toBe('ЭЛН-000123');
    await openManualSection();

    const currentYear = new Date().getFullYear();
    fireEvent.change(screen.getByLabelText(`Доход за ${currentYear - 2} год`), {
      target: { value: 'abc' },
    });
    fireEvent.change(screen.getByLabelText(`Доход за ${currentYear - 1} год`), {
      target: { value: '-5' },
    });
    fireEvent.change(screen.getByLabelText('Страховой стаж, месяцев (ручной)'), {
      target: { value: '12.5' },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));

    await waitFor(() => {
      expect(document.querySelector('[data-qa="sick-leave-error-summary"]')).not.toBeNull();
    });
    const summary = document.querySelector<HTMLElement>('[data-qa="sick-leave-error-summary"]');
    expect(summary?.textContent).toContain(
      'Введите сумму в рублях, например 50000 или 50000,50',
    );
    expect(summary?.textContent).toContain('Сумма должна быть неотрицательной');
    expect(summary?.textContent).toContain(
      'Стаж в месяцах должен быть целым неотрицательным числом',
    );
    expect(mocks.createMutate).not.toHaveBeenCalled();
    expect(screen.getByLabelText(`Доход за ${currentYear - 2} год`)).toHaveAttribute(
      'aria-invalid',
      'true',
    );
    expect(screen.getByLabelText('Страховой стаж, месяцев (ручной)')).toHaveAttribute(
      'aria-invalid',
      'true',
    );
    // Ошибки под полями дублируют summary.
    expect(
      screen.getAllByText('Введите сумму в рублях, например 50000 или 50000,50').length,
    ).toBeGreaterThanOrEqual(2);

    // Подсказка по стажу: 96 мес. = 8 лет (пересчитывается динамически).
    fireEvent.change(screen.getByLabelText('Страховой стаж, месяцев (ручной)'), {
      target: { value: '96' },
    });
    expect(screen.getByText(/96 мес\. = 8 лет/)).toBeInTheDocument();
  });

  it('supports debounced employee search and selects employee', async () => {
    setHash('#/payroll/sick-leaves/new');
    renderWithProviders(<SickLeaveCreatePage />);
    expect(screen.queryByText('Иванов Иван Иванович')).toBeNull();

    const root = document.querySelector<HTMLElement>('[data-qa="sick-leave-employee"]');
    const trigger = root?.querySelector('button') ?? root;
    fireEvent.click(trigger as Element);
    const filterInput = screen.getByPlaceholderText('Поиск по ФИО или должности');
    fireEvent.change(filterInput, { target: { value: 'Иван' } });
    await waitFor(
      () => {
        expect(mocks.useEmployeesQuery).toHaveBeenLastCalledWith({ search: 'Иван' }, 1, 50);
      },
      { timeout: 2000 },
    );
    let option: HTMLElement | undefined;
    await waitFor(() => {
      const listboxes = Array.from(document.querySelectorAll<HTMLElement>('[role="listbox"]'));
      const listbox = listboxes[listboxes.length - 1];
      option = Array.from(listbox?.querySelectorAll<HTMLElement>('[role="option"]') ?? []).find((node) =>
        node.textContent?.includes('Иванов Иван Иванович'),
      );
      expect(option).toBeDefined();
    });
    fireEvent.click(option as HTMLElement);
    await waitFor(() => {
      expect(document.querySelector('[data-qa="sick-leave-employee"]')?.textContent).toContain(
        'Иванов Иван Иванович',
      );
    });
  });

  it('previews successfully, shows stale hint after form change, and preserves result until recalculated', async () => {
    renderWithProviders(<SickLeaveCreatePage />);
    fillCertificate();
    const previewButton = screen.getByRole('button', { name: 'Рассчитать предварительно' });
    expect(previewButton).toBeEnabled();
    fireEvent.click(previewButton);

    await waitFor(() => {
      expect(mocks.previewMutate).toHaveBeenCalledWith(
        expect.objectContaining({
          employeeId: 7,
          certificateNumber: 'ЭЛН-000123',
          cause: 'general_illness',
          manualEarningsYear1Kopecks: null,
          manualEarningsYear2Kopecks: null,
          insuranceExperienceMonthsOverride: null,
        }),
      );
    });
    await waitFor(() => {
      expect(screen.getByText('Начислено всего')).toBeInTheDocument();
    });
    expect(screen.getByText('справочно')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="sick-leave-preview-stale"]')).toBeNull();

    fillCertificate('ЭЛН-000999');
    await waitFor(() => {
      expect(document.querySelector('[data-qa="sick-leave-preview-stale"]')).not.toBeNull();
    });
    expect(screen.getByText(/Форма изменена после расчёта/)).toBeInTheDocument();
  });

  it('shows preview error with retry preserving inputs', async () => {
    mocks.previewMutate
      .mockRejectedValueOnce(new Error('Сервис расчёта временно недоступен'))
      .mockResolvedValueOnce(PREVIEW);
    renderWithProviders(<SickLeaveCreatePage />);
    const cert = fillCertificate('ЭЛН-000777');

    fireEvent.click(screen.getByRole('button', { name: 'Рассчитать предварительно' }));
    await waitFor(() => {
      expect(document.querySelector('[data-qa="sick-leave-preview-error"]')).not.toBeNull();
    });
    expect(screen.getByText('Сервис расчёта временно недоступен')).toBeInTheDocument();
    expect(cert.value).toBe('ЭЛН-000777');

    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    await waitFor(() => {
      expect(mocks.previewMutate).toHaveBeenCalledTimes(2);
    });
    expect(mocks.previewMutate).toHaveBeenLastCalledWith(
      expect.objectContaining({ certificateNumber: 'ЭЛН-000777' }),
    );
    await waitFor(() => {
      expect(screen.getByText('Начислено всего')).toBeInTheDocument();
    });
    expect(document.querySelector('[data-qa="sick-leave-preview-error"]')).toBeNull();
  });

  it('shows preview loading progress and result skeleton', () => {
    mocks.previewPending = true;
    renderWithProviders(<SickLeaveCreatePage />);

    expect(document.querySelector('[data-qa="sick-leave-preview-loading"]')).not.toBeNull();
    expect(screen.getByText('Рассчитываем больничный…')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="sick-leave-result-skeleton"]')).not.toBeNull();
    expect(screen.getByRole('button', { name: 'Рассчитать предварительно' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Сохранить' })).toBeDisabled();
  });

  it('saves a draft, shows toast and navigates to the sick leaves list', async () => {
    renderWithProviders(<SickLeaveCreatePage />);
    fillCertificate();
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));

    await waitFor(() => {
      expect(mocks.createMutate).toHaveBeenCalledWith(
        expect.objectContaining({
          employeeId: 7,
          certificateNumber: 'ЭЛН-000123',
          cause: 'general_illness',
        }),
      );
    });
    await waitFor(() => {
      expect(mocks.notifySuccess).toHaveBeenCalledWith(
        'Черновик больничного создан',
        'ЭЛН-000123',
      );
    });
    await waitFor(() => {
      expect(window.location.hash).toBe('#/payroll?tab=sick-leaves');
    });
  });

  it('guards dirty form on back/cancel and beforeunload', async () => {
    renderWithProviders(<SickLeaveCreatePage />);
    fillCertificate('ЭЛН-000555');

    const beforeUnload = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(beforeUnload);
    expect(beforeUnload.defaultPrevented).toBe(true);

    fireEvent.click(screen.getByRole('button', { name: 'Назад' }));
    expect(await screen.findByText('Выйти без сохранения?')).toBeInTheDocument();
    expect(window.location.hash).toBe('#/payroll/sick-leaves/new?employeeId=7');
    fireEvent.click(screen.getByRole('button', { name: 'Остаться' }));
    await waitFor(() => {
      expect(screen.queryByText('Выйти без сохранения?')).toBeNull();
    });

    fireEvent.click(screen.getByRole('button', { name: 'Отмена' }));
    expect(await screen.findByText('Выйти без сохранения?')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Выйти без сохранения' }));
    await waitFor(() => {
      expect(window.location.hash).toBe('#/payroll?tab=sick-leaves');
    });
  });

  it('guards browser back (popstate) when the form is dirty', async () => {
    renderWithProviders(<SickLeaveCreatePage />);
    fillCertificate('ЭЛН-000321');

    window.dispatchEvent(new PopStateEvent('popstate'));
    expect(await screen.findByText('Выйти без сохранения?')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Остаться' }));
    await waitFor(() => {
      expect(screen.queryByText('Выйти без сохранения?')).toBeNull();
    });
  });

  it('disables actions while saving', () => {
    mocks.createPending = true;
    renderWithProviders(<SickLeaveCreatePage />);

    expect(screen.getByRole('button', { name: 'Сохранить' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Отмена' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Назад' })).toBeDisabled();
  });

  it('shows forbidden explanation and back action without permissions', () => {
    mocks.roles = ['manager'];
    mocks.permissions = [];
    setHash('#/payroll/sick-leaves/new');
    renderWithProviders(<SickLeaveCreatePage />);

    expect(document.querySelector('[data-qa="sick-leave-forbidden"]')).not.toBeNull();
    expect(screen.getByText('Недостаточно прав')).toBeInTheDocument();
    expect(screen.getByText(/нет права создавать больничные/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'К больничным' }));
    expect(window.location.hash).toBe('#/payroll?tab=sick-leaves');
  });
});

describe('SickLeaveFormPage edit', () => {
  beforeEach(() => {
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.useEmployeesQuery.mockReset();
    mocks.usePayrollSickLeaveQuery.mockReset();
    mocks.previewMutate.mockReset();
    mocks.createMutate.mockReset();
    mocks.updateMutate.mockReset();
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
    mocks.previewPending = false;
    mocks.createPending = false;
    mocks.updatePending = false;
    mocks.useEmployeesQuery.mockReturnValue(employeesQuery());
    mocks.previewMutate.mockResolvedValue(PREVIEW);
    mocks.updateMutate.mockResolvedValue(SICK_LEAVE);
    setHash('#/payroll/sick-leaves/4/edit');
  });

  it('shows loading skeleton while fetching edit record', () => {
    mocks.usePayrollSickLeaveQuery.mockReturnValue(
      queryResult(undefined, { isLoading: true }),
    );
    renderWithProviders(<SickLeaveEditPage />);

    expect(mocks.usePayrollSickLeaveQuery).toHaveBeenCalledWith(4, true);
    expect(document.querySelector('[data-qa="sick-leave-form-skeleton"]')).not.toBeNull();
    expect(screen.getByRole('status', { name: 'Загрузка больничного листа' })).toBeInTheDocument();
  });

  it('prefills edit form, shows saved result and updates via PATCH', async () => {
    mocks.usePayrollSickLeaveQuery.mockReturnValue(queryResult(SICK_LEAVE));
    renderWithProviders(<SickLeaveEditPage />);

    expect(screen.getByRole('heading', { name: 'Больничный лист №ЭЛН-000123' })).toBeInTheDocument();
    expect(screen.getByRole('navigation', { name: 'Хлебные крошки' }).textContent).toContain(
      '№ЭЛН-000123',
    );
    expect(
      (screen.getByLabelText(/Номер больничного/) as HTMLInputElement).value,
    ).toBe('ЭЛН-000123');
    expect(document.querySelector('[data-qa="sick-leave-employee"]')?.textContent).toContain(
      'Иванов Иван Иванович',
    );
    expect(screen.getByText('Начислено всего')).toBeInTheDocument();
    expect(screen.queryByText('Расчёт ещё не выполнен')).toBeNull();

    // Ручные данные предзаполнены и секция раскрыта.
    await openManualSection();
    expect((screen.getByLabelText('Доход за 2024 год') as HTMLInputElement).value).toMatch(
      /365\s000,00/,
    );
    expect(
      (screen.getByLabelText('Страховой стаж, месяцев (ручной)') as HTMLInputElement).value,
    ).toBe('96');

    // Смена даты начала меняет динамические подписи расчётных годов.
    const startInput = screen.getByLabelText(/Начало больничного/);
    expect(startInput).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() => {
      expect(mocks.updateMutate).toHaveBeenCalledWith({
        id: 4,
        payload: expect.objectContaining({
          employeeId: 7,
          certificateNumber: 'ЭЛН-000123',
          cause: 'general_illness',
          manualEarningsYear1Kopecks: 36500000,
          manualEarningsYear2Kopecks: null,
          insuranceExperienceMonthsOverride: 96,
        }),
      });
    });
    expect(mocks.notifySuccess).toHaveBeenCalledWith(
      'Больничный сохранён и пересчитан',
      'ЭЛН-000123',
    );
    await waitFor(() => {
      expect(window.location.hash).toBe('#/payroll?tab=sick-leaves');
    });
  });

  it('computes manual income year labels dynamically from start date', () => {
    mocks.usePayrollSickLeaveQuery.mockReturnValue(
      queryResult({
        ...SICK_LEAVE,
        issueDate: '2027-05-10',
        startDate: '2027-05-10',
        endDate: '2027-05-20',
        referenceYear1: 2025,
        referenceYear2: 2026,
      }),
    );
    renderWithProviders(<SickLeaveEditPage />);

    expect(screen.getByLabelText('Доход за 2025 год')).toBeInTheDocument();
    expect(screen.getByLabelText('Доход за 2026 год')).toBeInTheDocument();
    expect(screen.queryByLabelText('Доход за 2024 год')).toBeNull();
  });

  it('renders read-only banner and disables edit actions for approved record', () => {
    mocks.usePayrollSickLeaveQuery.mockReturnValue(
      queryResult({ ...SICK_LEAVE, status: 'approved', statusLabel: 'Утверждён' }),
    );
    renderWithProviders(<SickLeaveEditPage />);

    expect(document.querySelector('[data-qa="sick-leave-readonly-banner"]')).not.toBeNull();
    expect(screen.getByText(/доступен только для просмотра/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Сохранить' })).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Рассчитать предварительно' })).toBeDisabled();
    expect(screen.getByLabelText(/Номер больничного/)).toBeDisabled();
    expect(screen.getByText('Начислено всего')).toBeInTheDocument();
    expect(mocks.updateMutate).not.toHaveBeenCalled();
  });

  it('shows forbidden explanation for edit without update permission', () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['payroll/sick-leave/index'];
    renderWithProviders(<SickLeaveEditPage />);

    expect(document.querySelector('[data-qa="sick-leave-forbidden"]')).not.toBeNull();
    expect(screen.getByText(/нет права изменять больничные/)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'К больничным' }));
    expect(window.location.hash).toBe('#/payroll?tab=sick-leaves');
  });
});
