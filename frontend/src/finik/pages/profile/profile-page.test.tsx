/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '@/test/render';
import { ProfilePage } from './profile-page';

const mocks = vi.hoisted(() => ({
  useMeQuery: vi.fn(),
  useUpdateProfileMutation: vi.fn(),
  useChangePasswordMutation: vi.fn(),
}));

vi.mock('../../features/auth/api/auth-api', () => ({
  useMeQuery: mocks.useMeQuery,
  useUpdateProfileMutation: mocks.useUpdateProfileMutation,
  useChangePasswordMutation: mocks.useChangePasswordMutation,
}));

vi.mock('../../features/bot/ui/bot-link-card', () => ({
  BotLinkCard: () => <div data-qa="bot-link-card" />,
}));

describe('ProfilePage', () => {
  it('renders self-service password change block', () => {
    mocks.useMeQuery.mockReturnValue({
      data: {
        userId: '1',
        email: 'admin@finik.local',
        firstName: 'Алексей',
        lastName: 'Абрамов',
        middleName: null,
        phone: null,
        roles: ['admin'],
        permissions: [],
      },
      isLoading: false,
      isError: false,
      error: null,
      refetch: vi.fn(),
    });
    mocks.useUpdateProfileMutation.mockReturnValue({ mutateAsync: vi.fn(), isPending: false });
    mocks.useChangePasswordMutation.mockReturnValue({ mutateAsync: vi.fn(), isPending: false });

    renderWithProviders(<ProfilePage />);

    expect(screen.getByText('Смена пароля')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="profile-password-current"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="profile-password-new"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="profile-password-confirm"]')).not.toBeNull();
    expect(document.querySelector('[data-qa="profile-password-save"]')).not.toBeNull();
  });
});
