/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { renderWithProviders } from '../../../../test/render';
import type { DealCustomField } from '../../../entities/deal-custom-field';
import { DealCustomFieldControl } from './deal-custom-field-control';

function field(overrides: Partial<DealCustomField> = {}): DealCustomField {
  return {
    id: 1,
    entityType: 'deal',
    code: 'client_budget',
    name: 'Бюджет клиента',
    type: 'money',
    description: null,
    options: null,
    referenceTarget: null,
    defaultValue: null,
    isRequired: false,
    isActive: true,
    showInCard: true,
    showInForm: true,
    sortOrder: 0,
    archivedAt: null,
    createdByUserId: null,
    usageCount: 0,
    createdAt: '2026-12-01T10:00:00+00:00',
    updatedAt: null,
    ...overrides,
  };
}

function input(): HTMLInputElement {
  const el = document.querySelector('input, textarea');
  expect(el).toBeInstanceOf(HTMLInputElement);
  return el as HTMLInputElement;
}

async function chooseSelectOption(
  user: ReturnType<typeof userEvent.setup>,
  qa: string,
  optionName: string,
): Promise<void> {
  const root = document.querySelector<HTMLElement>(`[data-qa="${qa}"]`);
  expect(root).not.toBeNull();
  await user.click(root?.querySelector('button') ?? (root as HTMLElement));

  let option: HTMLElement | undefined;
  await waitFor(() => {
    const listboxes = Array.from(document.querySelectorAll<HTMLElement>('[role="listbox"]'));
    const listbox = listboxes[listboxes.length - 1];
    expect(listbox).toBeDefined();
    option = Array.from(listbox?.querySelectorAll<HTMLElement>('[role="option"]') ?? []).find(
      (node) => node.textContent?.includes(optionName),
    );
    expect(option).toBeDefined();
  });
  fireEvent.click(option as HTMLElement);
}

describe('DealCustomFieldControl', () => {
  it('updates a text field and shows required/error state', () => {
    const onChange = vi.fn();
    renderWithProviders(
      <DealCustomFieldControl
        field={field({ type: 'text', isRequired: true })}
        value=""
        onChange={onChange}
        error="Заполните обязательное поле"
      />,
    );

    expect(screen.getByText('Бюджет клиента *')).toBeInTheDocument();
    expect(screen.getByText('Заполните обязательное поле')).toBeInTheDocument();

    fireEvent.change(input(), { target: { value: 'VIP' } });
    expect(onChange).toHaveBeenCalledWith('VIP');
  });

  it('keeps money in major units for MoneyInput', () => {
    const onChange = vi.fn();
    renderWithProviders(
      <DealCustomFieldControl
        field={field({ type: 'money' })}
        value="1500,50"
        onChange={onChange}
      />,
    );

    expect(input()).toHaveValue('1 500,50');
    fireEvent.change(input(), { target: { value: '2000' } });
    expect(onChange).toHaveBeenCalledWith('2000');
  });

  it('selects an option and keeps an unknown current value readable', async () => {
    const user = userEvent.setup();
    const onChange = vi.fn();
    const { rerender } = renderWithProviders(
      <DealCustomFieldControl
        field={field({
          type: 'select',
          options: [
            { value: 'high', label: 'Высокий' },
            { value: 'normal', label: 'Обычный' },
          ],
        })}
        value="legacy"
        onChange={onChange}
      />,
    );

    expect(document.body).toHaveTextContent('legacy');
    await chooseSelectOption(user, 'deal-custom-field-client_budget', 'Высокий');
    expect(onChange).toHaveBeenCalledWith('high');

    rerender(
      <DealCustomFieldControl
        field={field({
          type: 'select',
          options: [{ value: 'high', label: 'Высокий' }],
        })}
        value="high"
        onChange={onChange}
      />,
    );
    expect(document.body).toHaveTextContent('Высокий');
  });

  it('renders reference fallback and multiselect labels', () => {
    renderWithProviders(
      <DealCustomFieldControl
        field={field({
          code: 'owner',
          name: 'Владелец',
          type: 'reference',
          referenceTarget: 'counterparty',
        })}
        value={42}
        onChange={vi.fn()}
        referenceOptions={[]}
      />,
    );
    expect(document.body).toHaveTextContent('ID 42');
  });

  it('renders all multiselect values', () => {
    renderWithProviders(
      <DealCustomFieldControl
        field={field({
          type: 'multiselect',
          options: [
            { value: 'a', label: 'Первый' },
            { value: 'b', label: 'Второй' },
          ],
        })}
        value={['a', 'b']}
        onChange={vi.fn()}
      />,
    );
    expect(document.body).toHaveTextContent('Первый');
    expect(document.body).toHaveTextContent('Второй');
  });
});
