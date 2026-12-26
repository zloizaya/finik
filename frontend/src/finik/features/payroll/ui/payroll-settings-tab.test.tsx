/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { Setting } from '../../../entities/setting';
import { PayrollSettingsTab } from './payroll-settings-tab';

const mocks = vi.hoisted(() => ({
  update: vi.fn(),
  settings: [] as Setting[],
}));

vi.mock('../../settings/api/settings-api', () => ({
  useSettingsQuery: () => ({
    isLoading: false,
    isError: false,
    data: mocks.settings,
    error: null,
    refetch: vi.fn(),
  }),
  useUpdateSettingMutation: () => ({ mutateAsync: mocks.update, isPending: false }),
}));

function payrollSettings(overrides: Record<string, string | number> = {}): Setting[] {
  const values: Record<string, string | number> = {
    'payroll.amount_display': 'gross',
    'payroll.default_ndfl_payer': 'company',
    'payroll.default_payout_frequency': 'monthly',
    'payroll.default_payment_day': 10,
    'payroll.default_payment_day_2': 25,
    'payroll.default_payment_weekday': 5,
    ...overrides,
  };
  return Object.entries(values).map(([key, value]) => ({
    key,
    label: key,
    type: typeof value === 'number' ? 'int' : 'string',
    value,
    default: value,
  }));
}

describe('PayrollSettingsTab', () => {
  it('shows weekly weekday selector instead of day of month', () => {
    mocks.settings = payrollSettings({
      'payroll.default_payout_frequency': 'weekly',
      'payroll.default_payment_weekday': 3,
    });
    renderWithProviders(<PayrollSettingsTab />);

    expect(screen.getByText('День недели выплаты')).toBeInTheDocument();
    expect(screen.queryByText('День выплаты (число месяца)')).not.toBeInTheDocument();
    expect(screen.getByText('Среда')).toBeInTheDocument();
  });

  it('shows two day inputs for twice-monthly payouts', () => {
    mocks.settings = payrollSettings({
      'payroll.default_payout_frequency': 'twice_monthly',
    });
    renderWithProviders(<PayrollSettingsTab />);

    expect(screen.getByText('Первый день месяца')).toBeInTheDocument();
    expect(screen.getByText('Второй день месяца')).toBeInTheDocument();
  });

  it('saves all payroll defaults as typed values', async () => {
    mocks.update.mockResolvedValue(undefined);
    mocks.settings = payrollSettings();
    renderWithProviders(<PayrollSettingsTab />);

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить настройки' }));
    await waitFor(() => {
      expect(mocks.update).toHaveBeenCalledTimes(6);
    });
    expect(mocks.update).toHaveBeenCalledWith({
      key: 'payroll.amount_display',
      value: 'gross',
    });
    expect(mocks.update).toHaveBeenCalledWith({
      key: 'payroll.default_ndfl_payer',
      value: 'company',
    });
    expect(mocks.update).toHaveBeenCalledWith({
      key: 'payroll.default_payout_frequency',
      value: 'monthly',
    });
    expect(mocks.update).toHaveBeenCalledWith({
      key: 'payroll.default_payment_day',
      value: 10,
    });
    expect(mocks.update).toHaveBeenCalledWith({
      key: 'payroll.default_payment_day_2',
      value: 25,
    });
    expect(mocks.update).toHaveBeenCalledWith({
      key: 'payroll.default_payment_weekday',
      value: 5,
    });
  });
});
