/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { useAuthStore } from '../../auth/model/auth-store';
import type { Document } from '../../../entities/document';
import { DocumentMetadata } from './document-metadata';

const document = {
  id: 1,
  kind: 'invoice',
  kindLabel: 'Счёт',
  status: 'draft',
  statusLabel: 'Черновик',
  issuedAt: '2026-11-24',
  counterpartyName: 'ООО «Ромашка»',
  amount: 10000,
  currency: 'RUB',
  sourceEntityType: null,
  sourceEntityId: null,
} as unknown as Document;

afterEach(() => {
  useAuthStore.setState({ modules: {} });
});

describe('DocumentMetadata', () => {
  it('hides counterparty when the counterparty module is disabled', () => {
    useAuthStore.setState({ modules: { counterparty: false } });

    renderWithProviders(<DocumentMetadata document={document} completeness={undefined} />);

    expect(screen.queryByText('Контрагент')).toBeNull();
  });

  it('shows counterparty when the counterparty module is enabled', () => {
    useAuthStore.setState({ modules: { counterparty: true } });

    renderWithProviders(<DocumentMetadata document={document} completeness={undefined} />);

    expect(screen.getByText('Контрагент')).toBeInTheDocument();
    expect(screen.getByText('ООО «Ромашка»')).toBeInTheDocument();
  });
});
