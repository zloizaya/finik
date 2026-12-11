/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { ContactFeed } from './contact-feed';

const mocks = vi.hoisted(() => ({
  useContactFeedQuery: vi.fn(),
  useContactTasksQuery: vi.fn(),
  useMeQuery: vi.fn(),
  useUsersQuery: vi.fn(),
  useModuleEnabled: vi.fn(),
}));

vi.mock('../api/contacts-api', () => ({
  useContactFeedQuery: mocks.useContactFeedQuery,
  useContactTasksQuery: mocks.useContactTasksQuery,
  useAddContactCommentMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useCreateContactTaskMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useDeleteContactCommentMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useUpdateContactCommentMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
}));

vi.mock('../../auth/api/auth-api', () => ({
  useMeQuery: mocks.useMeQuery,
  useUsersQuery: mocks.useUsersQuery,
}));

vi.mock('../../modules/ui/module-gate', () => ({
  useModuleEnabled: mocks.useModuleEnabled,
}));

function feedQuery(deals: number) {
  return {
    data: {
      comments: [],
      counts: { tasks: 0, deals, documents: 0, comments: 0 },
    },
    isLoading: false,
    isError: false,
  };
}

describe('ContactFeed', () => {
  beforeEach(() => {
    mocks.useContactFeedQuery.mockReset();
    mocks.useContactTasksQuery.mockReset();
    mocks.useMeQuery.mockReset();
    mocks.useUsersQuery.mockReset();
    mocks.useModuleEnabled.mockReset();

    mocks.useModuleEnabled.mockImplementation((module: string) => module === 'deal');
    mocks.useContactFeedQuery.mockReturnValue(feedQuery(34));
    mocks.useContactTasksQuery.mockReturnValue({ data: [], isLoading: false, isError: false });
    mocks.useMeQuery.mockReturnValue({ data: { userId: '1' } });
    mocks.useUsersQuery.mockReturnValue({ data: [] });
  });

  it('links the deals KPI to the contact-filtered table', () => {
    renderWithProviders(<ContactFeed contactId={68255} />);

    const link = screen.getByRole('link', {
      name: /Сделки: 34\. Открыть список сделок контакта/,
    });

    expect(link).toHaveAttribute('href', '#/deals?view=table&contactId=68255');
    expect(document.querySelector('[data-qa="contact-feed-deals"]')).toHaveTextContent('34');
  });
});
