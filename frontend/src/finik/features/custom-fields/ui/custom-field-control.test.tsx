/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { CustomField } from '../../../entities/custom-field';
import { CustomFieldControl } from './custom-field-control';

function field(overrides: Partial<CustomField> = {}): CustomField {
  return {
    id: 1,
    entityType: 'counterparty',
    code: 'limit',
    name: 'Лимит',
    type: 'money',
    description: null,
    options: null,
    referenceTarget: null,
    defaultValue: null,
    isRequired: true,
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

describe('CustomFieldControl (generic)', () => {
  it('uses the entity-specific QA and keeps money in major units', () => {
    const onChange = vi.fn();
    renderWithProviders(
      <CustomFieldControl
        field={field()}
        entityType="counterparty"
        value="1500,50"
        onChange={onChange}
      />,
    );

    const root = document.querySelector('[data-qa="counterparty-custom-field-limit"]');
    expect(root).not.toBeNull();
    expect(root).toHaveTextContent('Лимит *');
    const input = root?.querySelector('input');
    expect(input).toHaveValue('1 500,50');
    fireEvent.change(input as HTMLInputElement, { target: { value: '2000' } });
    expect(onChange).toHaveBeenCalledWith('2000');
  });

  it('shows the server error under the control', () => {
    renderWithProviders(
      <CustomFieldControl
        field={field({ type: 'text' })}
        entityType="contact"
        value=""
        onChange={vi.fn()}
        error="Заполните обязательное поле"
      />,
    );

    expect(screen.getByText('Заполните обязательное поле')).toBeInTheDocument();
  });
});
