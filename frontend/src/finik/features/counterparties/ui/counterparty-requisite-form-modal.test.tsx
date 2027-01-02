/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { CounterpartyRequisiteFormModal } from './counterparty-requisite-form-modal';

const mocks = vi.hoisted(() => ({
  createMutateAsync: vi.fn(),
  updateMutateAsync: vi.fn(),
}));

vi.mock('../api/counterparties-api', () => ({
  useCreateCounterpartyRequisiteMutation: () => ({
    mutateAsync: mocks.createMutateAsync,
    isPending: false,
  }),
  useUpdateCounterpartyRequisiteMutation: () => ({
    mutateAsync: mocks.updateMutateAsync,
    isPending: false,
  }),
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

function renderModal(onClose = vi.fn()) {
  return renderWithProviders(
    <CounterpartyRequisiteFormModal open counterpartyId={7} onClose={onClose} />,
  );
}

describe('CounterpartyRequisiteFormModal', () => {
  beforeEach(() => {
    mocks.createMutateAsync.mockReset();
    mocks.updateMutateAsync.mockReset();
    mocks.createMutateAsync.mockResolvedValue({
      id: 1,
      counterpartyId: 7,
      name: 'Основные реквизиты',
    });
  });

  it('validates BIK and account lengths and submits strict bank details', async () => {
    const onClose = vi.fn();
    renderModal(onClose);

    fireEvent.click(screen.getByRole('button', { name: 'Добавить' }));
    await waitFor(() => expect(screen.getByText('Укажите банк')).toBeInTheDocument());
    expect(screen.getByText('БИК должен состоять из 9 цифр')).toBeInTheDocument();
    expect(screen.getByText('Расчётный счёт должен состоять из 20 цифр')).toBeInTheDocument();
    expect(screen.getByText('Корреспондентский счёт должен состоять из 20 цифр')).toBeInTheDocument();
    expect(mocks.createMutateAsync).not.toHaveBeenCalled();

    fireEvent.change(screen.getByPlaceholderText('ПАО «Сбербанк»'), {
      target: { value: 'ПАО «Сбербанк»' },
    });
    fireEvent.change(screen.getByPlaceholderText('044525225'), {
      target: { value: '044525225' },
    });
    fireEvent.change(screen.getByPlaceholderText('40702810000000000000'), {
      target: { value: '40702810000000000001' },
    });
    fireEvent.change(screen.getByPlaceholderText('30101810400000000225'), {
      target: { value: '30101810400000000225' },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Добавить' }));
    await waitFor(() => expect(mocks.createMutateAsync).toHaveBeenCalledTimes(1));
    expect(mocks.createMutateAsync).toHaveBeenCalledWith({
      counterpartyId: 7,
      payload: {
        name: 'Основные реквизиты',
        bankName: 'ПАО «Сбербанк»',
        bankBik: '044525225',
        bankAccount: '40702810000000000001',
        bankCorrespondentAccount: '30101810400000000225',
        isDefault: true,
      },
    });
    await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
  });
});
