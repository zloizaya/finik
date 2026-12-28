/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import type { ImboxConversation } from '@/finik/entities/imbox';
import { ImboxRecentConversations } from './imbox-recent-conversations';

vi.mock('../api/imbox-api', () => ({
  useImboxRecentConversationsQuery: vi.fn(),
}));

import { useImboxRecentConversationsQuery } from '../api/imbox-api';

const mockQuery = vi.mocked(useImboxRecentConversationsQuery);

const CONVERSATION: ImboxConversation = {
  id: 42,
  provider: 'amocrm',
  providerLabel: 'amoCRM',
  channel: 'telegram',
  channelLabel: 'Telegram',
  externalConversationId: 'chat-42',
  chatId: null,
  chatType: null,
  status: 'open',
  statusLabel: 'Открыт',
  subject: 'Вопрос по счёту',
  lastMessageAt: '2026-12-10T10:15:00+00:00',
  lastMessagePreview: 'Добрый день!',
  unreadCount: 0,
  isFavorite: false,
  counterpartyId: null,
  counterpartyName: null,
  contactId: 68255,
  contactName: 'Клиент Тестовый',
  dealId: null,
  dealTitle: null,
  responsibleUserId: null,
  canReply: true,
  createdAt: '2026-12-09T08:00:00+00:00',
  updatedAt: null,
};

describe('ImboxRecentConversations', () => {
  beforeEach(() => {
    window.history.replaceState(null, '', '#/contacts/68255');
    mockQuery.mockReset();
    mockQuery.mockReturnValue({
      data: [CONVERSATION],
      isLoading: false,
    } as unknown as ReturnType<typeof useImboxRecentConversationsQuery>);
  });

  it('opens the exact conversation from the row click', () => {
    renderWithProviders(<ImboxRecentConversations contactId={68255} />);

    fireEvent.click(screen.getByRole('button', { name: /Клиент Тестовый/ }));

    expect(window.location.hash).toBe('#/imbox?conversation=42');
  });
});
