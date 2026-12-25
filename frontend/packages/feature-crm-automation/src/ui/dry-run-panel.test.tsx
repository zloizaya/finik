/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type { AutomationMeta, AutomationRule } from '@/finik/entities/crm-automation';
import { DryRunPanel } from './dry-run-panel';

const mocks = vi.hoisted(() => ({
  testMutation: {
    mutate: vi.fn(),
    isPending: false,
  },
  runMutation: {
    mutate: vi.fn(),
    isPending: false,
  },
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
}));

vi.mock('../api/crm-automation-api', () => ({
  useTestAutomationRuleMutation: () => mocks.testMutation,
  useRunAutomationRuleMutation: () => mocks.runMutation,
}));

vi.mock('@/finik/shared/lib/toasts', () => ({
  notifySuccess: mocks.notifySuccess,
  notifyError: mocks.notifyError,
}));

const META: AutomationMeta = {
  entities: [
    { code: 'deal', label: 'Сделка', events: [{ code: 'deal.created', label: 'Сделка создана' }] },
  ],
  scheduleEvents: [],
  operators: [],
  operatorLabels: {},
  fieldTypes: [],
  fields: {},
  customFields: {},
  supportsCustomFields: false,
  actions: [{ code: 'create_task', label: 'Создать задачу', paramsSchema: {}, isEnabled: true }],
};

const RULE: AutomationRule = {
  id: 1,
  name: 'Крупная сделка',
  description: null,
  entity: 'deal',
  event: 'deal.created',
  conditions: [{ field: 'amount', operator: 'gt', value: 1000 }],
  actions: [{ type: 'create_task', params: { title: 'Позвонить' } }],
  isActive: true,
  priority: 10,
  stopOnMatch: false,
  runOnce: false,
  legalEntityId: null,
  createdByUserId: 1,
  version: 1,
  targetFilter: null,
  createdAt: '2026-11-30T10:00:00+00:00',
  updatedAt: null,
  deletedAt: null,
};

function input(): HTMLInputElement {
  const wrapper = document.querySelector<HTMLElement>('[data-qa="automation-dry-run-entity-id"]');
  const field = wrapper?.querySelector<HTMLInputElement>('input');
  if (!field) throw new Error('entity id input not found');
  return field;
}

describe('DryRunPanel', () => {
  beforeEach(() => {
    mocks.testMutation.mutate.mockReset();
    mocks.testMutation.isPending = false;
    mocks.runMutation.mutate.mockReset();
    mocks.runMutation.isPending = false;
    mocks.notifySuccess.mockReset();
    mocks.notifyError.mockReset();
  });

  it('shows an empty prompt and validates entity id before calling dry-run', () => {
    renderWithProviders(<DryRunPanel ruleId={1} rule={RULE} meta={META} canRun={false} />);

    expect(screen.getByText(/Укажите ID сущности и нажмите «Проверить»/)).toBeInTheDocument();
    const testButton = screen.getByRole('button', { name: 'Проверить' });
    expect(testButton).toBeDisabled();

    fireEvent.change(input(), { target: { value: '0' } });
    expect(testButton).toBeDisabled();
    expect(screen.getByText('Укажите положительный ID.')).toBeInTheDocument();

    fireEvent.change(input(), { target: { value: '42' } });
    expect(testButton).not.toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Запустить' })).not.toBeInTheDocument();

    fireEvent.click(testButton);
    expect(mocks.testMutation.mutate).toHaveBeenCalledWith(
      { id: 1, entityId: 42 },
      expect.objectContaining({ onSuccess: expect.any(Function), onError: expect.any(Function) }),
    );
  });

  it('shows loading, error with retry', () => {
    mocks.testMutation.isPending = true;
    const { rerender } = renderWithProviders(
      <DryRunPanel ruleId={1} rule={RULE} meta={META} canRun={false} />,
    );
    expect(screen.getByRole('status')).toHaveTextContent('Проверка правила…');

    mocks.testMutation.isPending = false;
    mocks.testMutation.mutate.mockImplementationOnce((_payload, options) => {
      options.onError(new Error('Backend unavailable'));
    });
    rerender(<DryRunPanel ruleId={1} rule={RULE} meta={META} canRun={false} />);
    fireEvent.change(input(), { target: { value: '42' } });
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }));

    expect(screen.getByText('Не удалось выполнить проверку')).toBeInTheDocument();
    expect(screen.getAllByText('Backend unavailable').length).toBeGreaterThan(0);
    expect(mocks.notifyError).toHaveBeenCalledWith('Не удалось выполнить проверку', 'Backend unavailable');

    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(mocks.testMutation.mutate).toHaveBeenCalledTimes(2);
  });

  it('renders passed/failed conditions and planned actions after dry-run', () => {
    mocks.testMutation.mutate.mockImplementationOnce((_payload, options) => {
      options.onSuccess({
        matched: true,
        skippedReason: null,
        matchedPaths: ['conditions.0'],
        conditionsValid: true,
        conditionsErrors: [],
        plannedActions: [
          {
            index: 0,
            type: 'create_task',
            params: { title: 'Позвонить' },
            path: 'actions.0',
            valid: true,
            errors: [],
          },
        ],
      });
    });
    renderWithProviders(<DryRunPanel ruleId={1} rule={RULE} meta={META} canRun={false} />);
    fireEvent.change(input(), { target: { value: '42' } });
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }));

    expect(screen.getByText('Пройденные условия')).toBeInTheDocument();
    expect(screen.getByText('conditions.0')).toBeInTheDocument();
    expect(screen.getByText('Запланированные действия')).toBeInTheDocument();
    expect(screen.getByText('Создать задачу')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="automation-dry-run-actions"]')).not.toBeNull();
    expect(mocks.notifySuccess).toHaveBeenCalledWith(
      'Проверка выполнена',
      expect.stringContaining('Плановых действий: 1'),
    );
  });

  it('renders failed conditions and empty planned actions', () => {
    mocks.testMutation.mutate.mockImplementationOnce((_payload, options) => {
      options.onSuccess({
        matched: false,
        skippedReason: 'conditions_not_matched',
        matchedPaths: [],
        conditionsValid: true,
        conditionsErrors: [{ path: 'conditions.0.value', message: 'bad value' }],
        plannedActions: [],
      });
    });
    renderWithProviders(<DryRunPanel ruleId={1} rule={RULE} meta={META} canRun={false} />);
    fireEvent.change(input(), { target: { value: '42' } });
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }));

    expect(screen.getByText('Не пройденные условия')).toBeInTheDocument();
    expect(screen.getAllByText('Условия не совпали').length).toBeGreaterThan(0);
    expect(screen.getByText('Ошибки условий')).toBeInTheDocument();
    expect(screen.getByText(/conditions\.0\.value: bad value/)).toBeInTheDocument();
    expect(screen.getByText(/Нет запланированных действий/)).toBeInTheDocument();
  });

  it('shows run button only when canRun is true', () => {
    renderWithProviders(<DryRunPanel ruleId={1} rule={RULE} meta={META} canRun />);
    fireEvent.change(input(), { target: { value: '42' } });
    expect(screen.getByRole('button', { name: /Запустить/ })).toBeInTheDocument();
  });
});
