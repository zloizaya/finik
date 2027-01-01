/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { DocumentNumberingTab } from './document-numbering-tab';
import { useDocumentNumberingQuery } from '../api/document-numbering-api';
import type { DocumentNumberingSetting } from '../../../entities/document-numbering';

vi.mock('../api/document-numbering-api', () => ({
  useDocumentNumberingQuery: vi.fn(),
  useSaveDocumentNumberingMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useResetDocumentNumberingMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
}));

vi.mock('../../auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: ['admin'], permissions: [] }),
}));

vi.mock('../../../shared/lib/use-media-query', () => ({
  MEDIA_MOBILE: '(max-width: 767px)',
  useMediaQuery: () => false,
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

const mockQuery = vi.mocked(useDocumentNumberingQuery);

const DEFAULTS = {
  template: '{prefix}{separator}{year}{separator}{number}',
  prefix: 'INV',
  padding: 4,
  startNumber: 1,
  resetPeriod: 'yearly' as const,
  separator: '-',
};

function setting(overrides: Partial<DocumentNumberingSetting>): DocumentNumberingSetting {
  return {
    documentType: 'invoice',
    label: 'Счёт на оплату',
    enabled: false,
    template: DEFAULTS.template,
    prefix: DEFAULTS.prefix,
    padding: DEFAULTS.padding,
    startNumber: DEFAULTS.startNumber,
    resetPeriod: DEFAULTS.resetPeriod,
    separator: DEFAULTS.separator,
    customized: false,
    defaults: DEFAULTS,
    example: 'INV-2026-0001',
    ...overrides,
  };
}

describe('DocumentNumberingTab', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    mockQuery.mockReturnValue({
      data: [
        setting({
          customized: true,
          template: '{prefix}{separator}{yy}{month}{separator}{number}',
          prefix: 'СЧ',
          example: 'СЧ-2601-0001',
          enabled: false,
        }),
        setting({
          documentType: 'act',
          label: 'Акт выполненных работ',
          prefix: 'ACT',
          example: 'ACT-2026-0001',
          enabled: true,
          customized: true,
        }),
      ],
      isLoading: false,
      isError: false,
      error: null,
      refetch: vi.fn(),
    } as unknown as ReturnType<typeof useDocumentNumberingQuery>);
  });

  it('shows whether automatic numbering is enabled in the table and warns in the drawer when it is off', async () => {
    renderWithProviders(<DocumentNumberingTab />);

    expect(document.querySelector('[data-qa="numbering-status-invoice"]')?.textContent).toContain(
      'Кастомная',
    );
    expect(document.querySelector('[data-qa="numbering-status-act"]')?.textContent).toContain(
      'Кастомная',
    );
    expect(document.querySelector('[data-qa="numbering-enabled-status-invoice"]')?.textContent).toContain(
      'Автонумерация выключена',
    );
    expect(document.querySelector('[data-qa="numbering-enabled-status-act"]')?.textContent).toContain(
      'Автонумерация включена',
    );

    fireEvent.click(
      document.querySelector<HTMLElement>('[data-qa="numbering-edit-invoice"]') as HTMLElement,
    );

    await waitFor(() =>
      expect(document.querySelector('[data-qa="numbering-disabled-warning"]')).not.toBeNull(),
    );
    expect(document.querySelector('[data-qa="numbering-disabled-warning"]')?.textContent).toContain(
      'нумеруются вручную',
    );

    const enabledCheckbox = document.querySelector<HTMLInputElement>(
      '[data-qa="numbering-enabled"] input',
    );
    expect(enabledCheckbox).not.toBeNull();
    fireEvent.click(enabledCheckbox as HTMLInputElement);
    await waitFor(() =>
      expect(document.querySelector('[data-qa="numbering-disabled-warning"]')).toBeNull(),
    );
  });
});
