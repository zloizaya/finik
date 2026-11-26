/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { useAuthStore } from '../../auth/model/auth-store';
import { useDealsQuery } from '../../deals/api/deals-api';
import { ContactDeals } from './contact-deals';

vi.mock('../../deals/api/deals-api', () => ({
  useDealsQuery: vi.fn(),
}));

const mockDealsQuery = vi.mocked(useDealsQuery);

function mockEmptyDeals(): void {
  mockDealsQuery.mockReturnValue({
    data: { items: [], total: 0, page: 1, perPage: 200 },
    isLoading: false,
    isError: false,
  } as unknown as ReturnType<typeof useDealsQuery>);
}

afterEach(() => {
  useAuthStore.setState({ modules: {} });
});

describe('ContactDeals', () => {
  it('is hidden when the deal module is disabled', () => {
    mockEmptyDeals();
    useAuthStore.setState({ modules: { deal: false } });

    renderWithProviders(<ContactDeals contactId={1} />);

    expect(screen.queryByText('Сделки')).toBeNull();
    expect(mockDealsQuery).toHaveBeenCalledWith({ page: 1, perPage: 200 }, { enabled: false });
  });

  it('is rendered when the deal module is enabled', () => {
    mockEmptyDeals();
    useAuthStore.setState({ modules: { deal: true } });

    renderWithProviders(<ContactDeals contactId={1} />);

    expect(screen.getByText('Сделки')).toBeInTheDocument();
    expect(mockDealsQuery).toHaveBeenCalledWith({ page: 1, perPage: 200 }, { enabled: true });
  });
});
