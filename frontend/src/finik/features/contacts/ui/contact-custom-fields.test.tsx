/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { Contact } from '../../../entities/contact';
import { useAuthStore } from '../../auth/model/auth-store';
import { useCustomFieldsQuery } from '../../custom-fields/api/custom-fields-api';
import { ContactCustomFields } from './contact-custom-fields';

vi.mock('../../custom-fields/api/custom-fields-api', () => ({
  useCustomFieldsQuery: vi.fn(),
}));

vi.mock('../../custom-fields/lib/use-custom-reference-data', () => ({
  useCustomReferenceData: () => ({
    optionsFor: () => [],
    resolveReference: () => null,
    loading: false,
  }),
}));

const mockCustomFieldsQuery = vi.mocked(useCustomFieldsQuery);

const contact: Contact = {
  id: 1,
  fullName: 'Иван Петров',
  position: null,
  phone: null,
  email: null,
  counterpartyId: null,
  counterpartyName: null,
  responsibleId: null,
  responsibleName: null,
  isAvailableForAll: true,
  status: 'active',
  statusLabel: 'Активный',
  tags: [],
  notes: null,
  customFields: {
    client_segment: 'VIP',
    amo_field_42: 'Лид с сайта',
  },
  createdAt: '2026-01-01T00:00:00+00:00',
  updatedAt: null,
  deletedAt: null,
};

function mockQuery(overrides: Record<string, unknown> = {}): void {
  mockCustomFieldsQuery.mockReturnValue({
    data: [],
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
    ...overrides,
  } as unknown as ReturnType<typeof useCustomFieldsQuery>);
}

afterEach(() => {
  useAuthStore.setState({ modules: {} });
});

describe('ContactCustomFields', () => {
  it('keeps imported values visible when definitions are unavailable', () => {
    mockQuery();

    renderWithProviders(<ContactCustomFields contact={contact} />);

    const card = document.querySelector('[data-qa="contact-custom-fields-card"]');
    expect(card).not.toBeNull();
    expect(screen.getByText('Дополнительные поля')).toBeInTheDocument();
    expect(screen.getByText('Client segment')).toBeInTheDocument();
    expect(screen.getByText('VIP')).toBeInTheDocument();
    expect(screen.getByText('Поле amoCRM #42')).toBeInTheDocument();
    expect(screen.getByText('Лид с сайта')).toBeInTheDocument();
  });

  it('uses definition names and formats known fields', () => {
    mockQuery({
      data: [
        {
          id: 1,
          entityType: 'contact',
          code: 'client_segment',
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
          usageCount: 1,
          createdAt: '2026-01-01T00:00:00+00:00',
          updatedAt: null,
        },
      ],
    });

    renderWithProviders(<ContactCustomFields contact={contact} />);

    expect(screen.getByText('Сегмент клиента')).toBeInTheDocument();
    expect(screen.getByText('VIP')).toBeInTheDocument();
    expect(screen.getByText('Поле amoCRM #42')).toBeInTheDocument();
  });

  it('shows a retryable definitions error without hiding values', () => {
    mockQuery({
      isError: true,
      error: new Error('Нет доступа к справочнику'),
    });

    renderWithProviders(<ContactCustomFields contact={contact} />);

    expect(screen.getByText('Client segment')).toBeInTheDocument();
    expect(
      screen.getByText('Названия полей недоступны: Нет доступа к справочнику'),
    ).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Повторить' })).toBeInTheDocument();
  });

  it('is hidden when the contact module is disabled', () => {
    mockQuery();
    useAuthStore.setState({ modules: { contact: false } });

    renderWithProviders(<ContactCustomFields contact={contact} />);

    expect(document.querySelector('[data-qa="contact-custom-fields-card"]')).toBeNull();
    expect(mockCustomFieldsQuery).toHaveBeenCalledWith('contact', { enabled: false });
  });
});
