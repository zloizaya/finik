/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import { ContactDetailPage } from './contact-detail-page';

const mocks = vi.hoisted(() => ({
  useContactQuery: vi.fn(),
}));

vi.mock('../../features/contacts/api/contacts-api', () => ({
  useContactQuery: mocks.useContactQuery,
  useDeleteContactMutation: () => ({ mutate: vi.fn(), isPending: false }),
  usePatchContactMutation: () => ({ mutate: vi.fn(), isPending: false }),
}));

vi.mock('../../features/contacts/ui', () => ({
  ContactDeals: () => <div data-qa="contact-deals" />,
  ContactFeed: () => <div data-qa="contact-feed" />,
  ContactFormModal: () => null,
  ContactHeader: () => <div data-qa="contact-header" />,
  ContactSidebar: () => <div data-qa="contact-sidebar" />,
}));

vi.mock('../../features/imbox/ui/imbox-recent-conversations', () => ({
  ImboxRecentConversations: () => <div data-qa="imbox-recent" />,
}));

vi.mock('../../features/modules/ui/module-gate', () => ({
  useModuleEnabled: () => true,
}));

const CONTACT = {
  id: 68255,
  fullName: 'Клиент Тестовый',
  status: 'active',
};

describe('ContactDetailPage', () => {
  beforeEach(() => {
    window.history.replaceState(null, '', '#/contacts/68255');
    mocks.useContactQuery.mockReset();
    mocks.useContactQuery.mockReturnValue({
      data: CONTACT,
      isLoading: false,
      isError: false,
      error: null,
      refetch: vi.fn(),
    });
  });

  it('keeps the sidebar and dialogues but drops the right-side deals card', () => {
    renderWithProviders(<ContactDetailPage />);

    expect(document.querySelector('[data-qa="contact-feed"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="contact-sidebar"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="imbox-recent"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="contact-deals"]')).toBeNull();
    expect(screen.queryByText('Сделки')).toBeNull();
  });
});
