/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { SettingEditModal } from './setting-edit-modal';

const mocks = vi.hoisted(() => ({
  update: vi.fn(),
}));

vi.mock('../api/settings-api', () => ({
  useUpdateSettingMutation: () => ({ mutateAsync: mocks.update, isPending: false }),
}));

vi.mock('../../currency/api/currencies-api', () => ({
  useCurrencyCodesQuery: () => ({
    data: [
      {
        code: 'RUB',
        name: 'Российский рубль',
        symbol: '₽',
        minorUnits: 2,
        isDefault: true,
      },
    ],
  }),
}));

describe('SettingEditModal', () => {
  it('shows friendly NDFL payer selector without raw setting key', () => {
    renderWithProviders(
      <SettingEditModal
        open
        setting={{
          key: 'payroll.default_ndfl_payer',
          label: 'ФОТ: плательщик НДФЛ по умолчанию',
          type: 'string',
          value: 'company',
          default: 'company',
        }}
        onClose={vi.fn()}
      />,
    );

    expect(screen.getByText('Кто платит НДФЛ')).toBeInTheDocument();
    expect(
      screen.getByText(/Если НДФЛ удерживает компания, она рассчитывает и перечисляет налог/),
    ).toBeInTheDocument();
    expect(screen.getByText('Компания удерживает НДФЛ (налоговый агент)')).toBeInTheDocument();
    expect(screen.queryByText('payroll.default_ndfl_payer')).not.toBeInTheDocument();
    expect(screen.queryByText('company')).not.toBeInTheDocument();
  });

  it('edits money setting in rubles and sends kopecks', async () => {
    mocks.update.mockResolvedValue(undefined);
    const onClose = vi.fn();
    renderWithProviders(
      <SettingEditModal
        open
        setting={{
          key: 'purchase.approval_threshold',
          label: 'Порог двухшагового согласования закупки',
          type: 'int',
          value: 100000000,
          default: 100000000,
        }}
        onClose={onClose}
      />,
    );

    const input = screen.getByRole('textbox') as HTMLInputElement;
    expect(input.value.replace(/\u00a0/g, ' ')).toContain('1 000 000');
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));

    await waitFor(() => {
      expect(mocks.update).toHaveBeenCalledWith({
        key: 'purchase.approval_threshold',
        value: 100000000,
      });
    });
    expect(onClose).toHaveBeenCalled();
  });
});
