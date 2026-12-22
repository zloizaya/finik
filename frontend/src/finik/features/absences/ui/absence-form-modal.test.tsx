/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { ApiError } from '../../../shared/api/http-client';
import type { Absence, AbsenceEmployee, AbsenceType } from '../../../entities/absence';
import {
  AbsenceFormModal,
  type AbsenceFormModalProps,
} from './absence-form-modal';

const mocks = vi.hoisted(() => ({
  createMutateAsync: vi.fn(),
  updateMutateAsync: vi.fn(),
  createPending: false,
  updatePending: false,
}));

vi.mock('../api/absences-api', () => ({
  useCreateAbsenceMutation: () => ({
    mutateAsync: mocks.createMutateAsync,
    isPending: mocks.createPending,
  }),
  useUpdateAbsenceMutation: () => ({
    mutateAsync: mocks.updateMutateAsync,
    isPending: mocks.updatePending,
  }),
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

const EMPLOYEES: AbsenceEmployee[] = [
  { employeeId: 1, fullName: 'Иванов Иван', position: 'Менеджер', status: 'active' },
  { employeeId: 2, fullName: 'Петров Пётр', position: 'Бухгалтер', status: 'active' },
  { employeeId: 3, fullName: 'Сидорова Анна', position: 'Кладовщик', status: 'active' },
];

const TYPES: AbsenceType[] = [
  {
    id: 10,
    name: 'Отпуск',
    code: 'vacation',
    color: '#4CAF50',
    isActive: true,
    sortOrder: 1,
    usageCount: 2,
  },
  {
    id: 11,
    name: 'Больничный',
    code: 'sick_leave',
    color: '#F44336',
    isActive: true,
    sortOrder: 2,
    usageCount: 1,
  },
  {
    id: 12,
    name: 'Иное',
    code: 'other',
    color: '#9E9E9E',
    isActive: true,
    sortOrder: 3,
    usageCount: 0,
  },
  {
    id: 13,
    name: 'Архивный',
    code: 'archived',
    color: '#000000',
    isActive: false,
    sortOrder: 4,
    usageCount: 0,
  },
];

const ABSENCE: Absence = {
  id: 7,
  employeeId: 2,
  employeeName: 'Петров Пётр',
  typeId: 11,
  typeName: 'Больничный',
  color: '#F44336',
  startDate: '2026-03-02',
  endDate: '2026-03-05',
  comment: 'Болел',
  createdByUserId: null,
  createdByName: null,
  createdAt: '2026-03-01T10:00:00+00:00',
  updatedAt: null,
  deletedAt: null,
};

function renderModal(overrides: Partial<AbsenceFormModalProps> = {}) {
  const props: AbsenceFormModalProps = {
    open: true,
    absence: null,
    defaults: { employeeId: 1, date: '2026-03-10' },
    employees: EMPLOYEES,
    types: TYPES,
    canEdit: true,
    canDelete: false,
    onClose: vi.fn(),
    ...overrides,
  };
  return { ...renderWithProviders(<AbsenceFormModal {...props} />), props };
}

function combo(name: string): HTMLElement {
  return screen.getByRole('combobox', { name });
}

async function choose(name: string, optionName: string): Promise<void> {
  fireEvent.click(combo(name));
  const option = await screen.findByRole('option', { name: optionName });
  fireEvent.click(option);
  await waitFor(() => expect(screen.queryByRole('listbox')).not.toBeInTheDocument());
}

describe('AbsenceFormModal', () => {
  beforeEach(() => {
    mocks.createMutateAsync.mockReset();
    mocks.updateMutateAsync.mockReset();
    mocks.createPending = false;
    mocks.updatePending = false;
    mocks.createMutateAsync.mockResolvedValue(undefined);
    mocks.updateMutateAsync.mockResolvedValue(undefined);
  });

  it('shows active types with color marker, selects by mouse and saves a new absence', async () => {
    const { props } = renderModal();

    expect(combo('Тип отсутствия')).toHaveTextContent('Выберите тип отсутствия');
    fireEvent.click(combo('Тип отсутствия'));
    const listbox = await screen.findByRole('listbox');
    expect(listbox).toBeInTheDocument();
    expect(combo('Тип отсутствия')).toHaveAttribute('aria-expanded', 'true');
    expect(combo('Тип отсутствия')).toHaveAttribute('aria-controls', listbox.id);
    expect(screen.getByRole('option', { name: 'Отпуск' })).toBeInTheDocument();
    expect(screen.getByRole('option', { name: 'Больничный' })).toBeInTheDocument();
    expect(screen.getByRole('option', { name: 'Иное' })).toBeInTheDocument();
    expect(screen.queryByRole('option', { name: 'Архивный' })).not.toBeInTheDocument();

    const vacationOption = screen.getByRole('option', { name: 'Отпуск' });
    const colorDot = vacationOption.querySelector('[aria-hidden="true"]');
    expect(colorDot).not.toBeNull();
    expect(colorDot?.getAttribute('style') ?? '').toMatch(/background-color/i);

    // Поиск по типам доступен внутри выпадающего списка.
    const filter = screen.getByPlaceholderText('Поиск типа…');
    fireEvent.change(filter, { target: { value: 'Больн' } });
    await waitFor(() =>
      expect(screen.queryByRole('option', { name: 'Отпуск' })).not.toBeInTheDocument(),
    );
    expect(screen.getByRole('option', { name: 'Больничный' })).toBeInTheDocument();

    fireEvent.click(screen.getByRole('option', { name: 'Больничный' }));
    await waitFor(() =>
      expect(screen.queryByRole('listbox')).not.toBeInTheDocument(),
    );
    expect(combo('Тип отсутствия')).toHaveTextContent('Больничный');

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() => expect(mocks.createMutateAsync).toHaveBeenCalledTimes(1));
    expect(mocks.createMutateAsync).toHaveBeenCalledWith({
      employeeId: 1,
      typeId: 11,
      startDate: '2026-03-10',
      endDate: '2026-03-10',
      comment: null,
    });
    await waitFor(() => expect(props.onClose).toHaveBeenCalledTimes(1));
  });

  it('opens and selects a type with keyboard', async () => {
    renderModal();
    const control = combo('Тип отсутствия');
    control.focus();

    fireEvent.keyDown(control, { key: 'ArrowDown' });
    await screen.findByRole('listbox');
    expect(control).toHaveAttribute('aria-expanded', 'true');

    fireEvent.keyDown(control, { key: 'ArrowDown' });
    fireEvent.keyDown(control, { key: 'Enter' });
    await waitFor(() =>
      expect(screen.queryByRole('listbox')).not.toBeInTheDocument(),
    );
    expect(combo('Тип отсутствия')).not.toHaveTextContent('Выберите тип отсутствия');
  });

  it('requires a type on submit and highlights the field without calling the API', async () => {
    renderModal();
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));

    expect(await screen.findByText('Выберите тип отсутствия.')).toBeInTheDocument();
    expect(combo('Тип отсутствия')).toHaveAttribute('aria-invalid', 'true');
    expect(mocks.createMutateAsync).not.toHaveBeenCalled();

    await choose('Тип отсутствия', 'Отпуск');
    expect(screen.queryByText('Выберите тип отсутствия.')).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() => expect(mocks.createMutateAsync).toHaveBeenCalledTimes(1));
  });

  it('keeps employee search/selection working and persists employee in payload', async () => {
    renderModal();
    fireEvent.click(combo('Сотрудник'));
    await screen.findByRole('listbox');
    expect(screen.getByPlaceholderText('Поиск сотрудника…')).toBeInTheDocument();
    fireEvent.change(screen.getByPlaceholderText('Поиск сотрудника…'), {
      target: { value: 'Петров' },
    });
    await waitFor(() =>
      expect(screen.queryByRole('option', { name: 'Иванов Иван' })).not.toBeInTheDocument(),
    );
    fireEvent.click(screen.getByRole('option', { name: 'Петров Пётр' }));
    await waitFor(() =>
      expect(combo('Сотрудник')).toHaveTextContent('Петров Пётр'),
    );

    await choose('Тип отсутствия', 'Отпуск');
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() => expect(mocks.createMutateAsync).toHaveBeenCalledTimes(1));
    expect(mocks.createMutateAsync).toHaveBeenCalledWith(
      expect.objectContaining({ employeeId: 2, typeId: 10 }),
    );
  });

  it('prefills the current type when editing and allows changing it, including an inactive current type', async () => {
    const editAbsence = { ...ABSENCE, typeId: 13, typeName: 'Архивный', color: '#000000' };
    renderModal({ absence: editAbsence });

    expect(combo('Сотрудник')).toHaveTextContent('Петров Пётр');
    expect(combo('Тип отсутствия')).toHaveTextContent('Архивный');
    fireEvent.click(combo('Тип отсутствия'));
    await screen.findByRole('listbox');
    expect(screen.getByRole('option', { name: 'Архивный' })).toBeInTheDocument();
    fireEvent.click(screen.getByRole('option', { name: 'Отпуск' }));
    await waitFor(() =>
      expect(screen.queryByRole('listbox')).not.toBeInTheDocument(),
    );

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    await waitFor(() => expect(mocks.updateMutateAsync).toHaveBeenCalledTimes(1));
    expect(mocks.updateMutateAsync).toHaveBeenCalledWith({
      id: 7,
      payload: {
        employeeId: 2,
        typeId: 10,
        startDate: '2026-03-02',
        endDate: '2026-03-05',
        comment: 'Болел',
      },
    });
  });

  it('shows an empty state and configure action only when allowed', async () => {
    const onConfigureTypes = vi.fn();
    const first = renderWithProviders(
      <AbsenceFormModal
        open
        absence={null}
        defaults={{ employeeId: 1, date: '2026-03-10' }}
        employees={EMPLOYEES}
        types={[]}
        canEdit
        canDelete={false}
        onClose={vi.fn()}
        canConfigureTypes
        onConfigureTypes={onConfigureTypes}
      />,
    );
    expect(screen.getByText('Нет доступных типов отсутствия')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Настроить типы' }));
    expect(onConfigureTypes).toHaveBeenCalledTimes(1);
    expect(combo('Тип отсутствия')).toBeDisabled();
    first.unmount();

    renderWithProviders(
      <AbsenceFormModal
        open
        absence={null}
        defaults={{ employeeId: 1, date: '2026-03-10' }}
        employees={EMPLOYEES}
        types={[]}
        canEdit
        canDelete={false}
        onClose={vi.fn()}
        canConfigureTypes={false}
      />,
    );
    expect(screen.getByText('Нет доступных типов отсутствия')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Настроить типы' })).not.toBeInTheDocument();
  });

  it('shows loading and error states with retry', async () => {
    const onRetryTypes = vi.fn();
    const first = renderWithProviders(
      <AbsenceFormModal
        open
        absence={null}
        defaults={{ employeeId: 1, date: '2026-03-10' }}
        employees={EMPLOYEES}
        types={[]}
        typesLoading
        canEdit
        canDelete={false}
        onClose={vi.fn()}
      />,
    );
    expect(combo('Тип отсутствия')).toHaveTextContent('Загрузка типов…');
    expect(screen.queryByText('Нет доступных типов отсутствия')).not.toBeInTheDocument();
    first.unmount();

    renderWithProviders(
      <AbsenceFormModal
        open
        absence={null}
        defaults={{ employeeId: 1, date: '2026-03-10' }}
        employees={EMPLOYEES}
        types={[]}
        typesError="Сеть недоступна"
        onRetryTypes={onRetryTypes}
        canEdit
        canDelete={false}
        onClose={vi.fn()}
      />,
    );
    const alert = screen.getByRole('alert');
    expect(alert).toHaveTextContent('Не удалось загрузить типы отсутствия: Сеть недоступна');
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(onRetryTypes).toHaveBeenCalledTimes(1);
  });

  it('disables controls with an explanatory tooltip when editing is not allowed', async () => {
    renderModal({ canEdit: false });
    expect(combo('Тип отсутствия')).toBeDisabled();
    expect(combo('Сотрудник')).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Сохранить' })).toBeDisabled();

    const hint = document.querySelector('[data-qa="absence-type-disabled-hint"]') as HTMLElement;
    expect(hint).not.toBeNull();
    fireEvent.focus(hint);
    expect(
      await screen.findByText('Недостаточно прав для изменения отсутствий'),
    ).toBeInTheDocument();
  });

  it('keeps entered values and shows an error when the API fails', async () => {
    mocks.createMutateAsync.mockRejectedValueOnce(new Error('Сервер недоступен'));
    const { props } = renderModal();
    await choose('Тип отсутствия', 'Отпуск');

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    expect(await screen.findByText('Сервер недоступен')).toBeInTheDocument();
    expect(combo('Тип отсутствия')).toHaveTextContent('Отпуск');
    expect(combo('Сотрудник')).toHaveTextContent('Иванов Иван');
    expect(props.onClose).not.toHaveBeenCalled();
  });

  it('shows overlap conflict from a 409 API error', async () => {
    mocks.createMutateAsync.mockRejectedValueOnce(
      new ApiError(409, 'Период пересекается', {}, {
        code: 'ABSENCE_OVERLAP',
        conflict: {
          id: 3,
          employeeId: 1,
          employeeName: 'Иванов Иван',
          typeId: 10,
          typeName: 'Отпуск',
          startDate: '2026-03-09',
          endDate: '2026-03-11',
        },
      }),
    );
    renderModal();
    await choose('Тип отсутствия', 'Отпуск');
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }));
    const overlap = await screen.findByRole('alert');
    expect(overlap).toHaveAttribute('data-qa', 'absence-overlap');
    expect(overlap).toHaveTextContent('Иванов Иван: Отпуск');
    expect(combo('Тип отсутствия')).toHaveTextContent('Отпуск');
  });
});
