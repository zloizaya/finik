/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import { fireEvent, screen, within } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { AuditChangesDetails, formatChangeField, formatChangeValue } from './audit-changes';

describe('AuditChangesDetails', () => {
  it('renders added permissions and collapses large arrays', () => {
    renderWithProviders(
      <AuditChangesDetails
        changes={{
          permissions: {
            old: ['wallet/read'],
            new: [
              'wallet/read',
              'perm-1',
              'perm-2',
              'perm-3',
              'perm-4',
              'perm-5',
              'perm-6',
              'perm-7',
              'perm-8',
            ],
          },
        }}
      />,
    );

    expect(screen.getByText('Права')).toBeInTheDocument();
    const chips = screen.getByRole('list', { name: 'Права: изменения' });
    expect(within(chips).getByText(/perm-6/)).toBeInTheDocument();
    expect(within(chips).queryByText(/perm-8/)).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: '+ ещё 2' }));

    expect(within(chips).getByText(/perm-8/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Свернуть' })).toBeInTheDocument();
  });

  it('renders removed items and a code block for complex values', () => {
    const { container } = renderWithProviders(
      <AuditChangesDetails
        changes={{
          conditions: {
            old: { field: 'amount', op: 'gt' },
            new: { field: 'amount', op: 'lt' },
          },
        }}
      />,
    );

    expect(screen.getByText('Условия: было')).toBeInTheDocument();
    expect(screen.getByText('Условия: стало')).toBeInTheDocument();
    expect(
      screen.getAllByRole('button', { name: /Скопировать значение поля/ }),
    ).toHaveLength(2);

    const code = Array.from(container.querySelectorAll('pre'))
      .map((node) => node.textContent)
      .join('\n');
    expect(code).toContain('"field": "amount"');
    expect(code).toContain('"op": "gt"');
    expect(code).toContain('"op": "lt"');
  });

  it('shows a JSON disclosure with the full payload', () => {
    renderWithProviders(
      <AuditChangesDetails changes={{ name: { old: 'Было', new: 'Стало' } }} />,
    );

    expect(screen.getByText('JSON изменений')).toBeInTheDocument();
    expect(
      screen.getByRole('button', { name: 'Скопировать JSON изменений' }),
    ).toBeInTheDocument();
  });

  it('shows an empty state', () => {
    renderWithProviders(<AuditChangesDetails changes={{}} />);

    expect(screen.getByText('Изменений нет')).toBeInTheDocument();
  });

  it('formats change values without raw JSON', () => {
    expect(formatChangeValue(true)).toBe('да');
    expect(formatChangeValue(null)).toBe('—');
    expect(formatChangeField('sortOrder', 3)).toBe('Порядок: 3');
    expect(formatChangeField('position', { old: 'Менеджер', new: 'Директор' })).toBe(
      'Должность: Менеджер → Директор',
    );
  });
  it('limits many fields and reveals the rest with Показать все', () => {
    const changes = Object.fromEntries(
      Array.from({ length: 10 }, (_, index) => [`field${index}`, { old: `old-${index}`, new: `new-${index}` }]),
    );
    const { container } = renderWithProviders(<AuditChangesDetails changes={changes} />);

    expect(container.querySelectorAll('[data-qa^="audit-change-field"]')).toHaveLength(8);
    const showAll = screen.getByRole('button', { name: /Показать все \(10\)/ });
    fireEvent.click(showAll);
    expect(container.querySelectorAll('[data-qa^="audit-change-field"]')).toHaveLength(10);
    expect(screen.getByRole('button', { name: 'Свернуть' })).toBeInTheDocument();
  });

  it('expands long field values and renders old/new table cells', () => {
    const longValue = 'Очень длинное значение поля '.repeat(4);
    renderWithProviders(
      <AuditChangesDetails
        changes={{ description: { old: 'Короткое', new: longValue } }}
      />,
    );

    expect(screen.getByRole('table', { name: 'Изменённые поля' })).toBeInTheDocument();
    expect(screen.getByText('Описание')).toBeInTheDocument();
    const toggle = screen.getByRole('button', { name: 'Показать полностью' });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    fireEvent.click(toggle);
    expect(screen.getByRole('button', { name: 'Свернуть' })).toBeInTheDocument();
  });

});
