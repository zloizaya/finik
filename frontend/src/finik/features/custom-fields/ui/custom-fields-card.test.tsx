/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { CustomField } from '../../../entities/custom-field';
import type { CustomReferenceData } from '../lib/use-custom-reference-data';
import { CustomFieldsCard } from './custom-fields-card';

function field(overrides: Partial<CustomField> = {}): CustomField {
  return {
    id: 1,
    entityType: 'contact',
    code: 'segment',
    name: 'Сегмент клиента',
    type: 'text',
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

const referenceData: CustomReferenceData = {
  optionsFor: () => [],
  resolveReference: () => null,
  loading: false,
};

describe('CustomFieldsCard', () => {
  it('renders imported values without definitions using readable code labels', () => {
    renderWithProviders(
      <CustomFieldsCard
        entityType="contact"
        title="Дополнительные поля"
        fields={[]}
        values={{}}
        valuesWithoutDefinitions={{
          client_segment: 'VIP',
          amo_field_42: ['Первый', 'Второй'],
        }}
        referenceData={referenceData}
        currency="RUB"
      />,
    );

    const card = document.querySelector('[data-qa="contact-custom-fields-card"]');
    expect(card).not.toBeNull();
    expect(card).toHaveTextContent('Дополнительные поля');
    expect(card).toHaveTextContent('Client segment');
    expect(card).toHaveTextContent('VIP');
    expect(card).toHaveTextContent('Поле amoCRM #42');
    expect(card).toHaveTextContent('Первый, Второй');
    expect(
      document.querySelector('[data-qa="contact-custom-field-value-client_segment"]'),
    ).toHaveAttribute('data-fallback', 'true');
  });

  it('combines definitions, fallback values and a definitions error', () => {
    const onRetry = vi.fn();
    renderWithProviders(
      <CustomFieldsCard
        entityType="contact"
        fields={[field({ code: 'segment', name: 'Сегмент клиента' })]}
        values={{ segment: 'VIP', legacy_code: 42 }}
        valuesWithoutDefinitions={{ legacy_code: 42 }}
        referenceData={referenceData}
        currency="RUB"
        loadError="Нет доступа к справочнику"
        onRetry={onRetry}
      />,
    );

    expect(screen.getByText('Сегмент клиента')).toBeInTheDocument();
    expect(screen.getByText('VIP')).toBeInTheDocument();
    expect(screen.getByText('Legacy code')).toBeInTheDocument();
    expect(screen.getByText('42')).toBeInTheDocument();
    expect(screen.getByText('Названия полей недоступны: Нет доступа к справочнику')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }));
    expect(onRetry).toHaveBeenCalledTimes(1);
  });

  it('shows a loading note without hiding available values', () => {
    renderWithProviders(
      <CustomFieldsCard
        entityType="contact"
        fields={[]}
        values={{}}
        valuesWithoutDefinitions={{ client_segment: 'VIP' }}
        referenceData={referenceData}
        currency="RUB"
        loading
      />,
    );

    expect(screen.getByText('Client segment')).toBeInTheDocument();
    expect(screen.getByText('Загружаем названия полей…')).toBeInTheDocument();
  });

  it('renders nothing when there are no values to display', () => {
    const { container } = renderWithProviders(
      <CustomFieldsCard
        entityType="contact"
        fields={[]}
        values={{}}
        referenceData={referenceData}
        currency="RUB"
      />,
    );

    expect(container).toBeEmptyDOMElement();
  });
});
