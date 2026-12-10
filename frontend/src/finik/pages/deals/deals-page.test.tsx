/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import { useDealsViewStore } from '../../features/deals/model/deals-view-store';
import { DealsPage } from './deals-page';

const mocks = vi.hoisted(() => ({
  useDealsQuery: vi.fn(),
  useDealKanbanQuery: vi.fn(),
  useKanbanStagePages: vi.fn(),
  useDealPipelinesQuery: vi.fn(),
  useDealTypesQuery: vi.fn(),
  useDealTagsQuery: vi.fn(),
  useDealTaskCountsQuery: vi.fn(),
  useUpdateDealMutation: vi.fn(),
  useDealBulkMutation: vi.fn(),
  useDeleteDealMutation: vi.fn(),
  useMeQuery: vi.fn(),
  useCurrencyCodesQuery: vi.fn(),
  useLegalEntityNameMap: vi.fn(),
}));

vi.mock('../../features/deals/api/deals-api', () => ({
  useDealsQuery: mocks.useDealsQuery,
  useDealKanbanQuery: mocks.useDealKanbanQuery,
  useKanbanStagePages: mocks.useKanbanStagePages,
  useDealPipelinesQuery: mocks.useDealPipelinesQuery,
  useDealTypesQuery: mocks.useDealTypesQuery,
  useDealTagsQuery: mocks.useDealTagsQuery,
  useDealTaskCountsQuery: mocks.useDealTaskCountsQuery,
  useUpdateDealMutation: mocks.useUpdateDealMutation,
  useDealBulkMutation: mocks.useDealBulkMutation,
  useDeleteDealMutation: mocks.useDeleteDealMutation,
}));

vi.mock('../../features/auth/api/auth-api', () => ({
  useMeQuery: mocks.useMeQuery,
}));

vi.mock('../../features/currency/api/currencies-api', () => ({
  useCurrencyCodesQuery: mocks.useCurrencyCodesQuery,
}));

vi.mock('../../features/legal-entity/api/legal-entity-api', () => ({
  useLegalEntityNameMap: mocks.useLegalEntityNameMap,
}));

vi.mock('../../features/legal-entity/model/legal-entity-scope-store', () => ({
  useLegalEntityScopeStore: (selector: (state: { legalEntityId: number | null }) => unknown) =>
    selector({ legalEntityId: null }),
}));

vi.mock('next/dynamic', () => ({
  default: () => () => null,
}));

vi.mock('../../features/deals/ui/deal-table', () => ({ DealTable: () => null }));
vi.mock('../../features/deals/ui/deal-form-modal', () => ({ DealFormModal: () => null }));
vi.mock('../../features/deals/ui/deal-bulk-bar', () => ({ DealBulkBar: () => null }));
vi.mock('../../features/deals/ui/deal-export-modal', () => ({ DealExportModal: () => null }));
vi.mock('../../features/deals/ui/deal-import-modal', () => ({ DealImportModal: () => null }));
vi.mock('../../features/deals/ui/deal-onec-modal', () => ({ DealOneCModal: () => null }));

const PIPELINE = {
  id: 1,
  name: 'Продажи',
  isDefault: true,
  sortOrder: 0,
  autoWonStageId: null,
  autoLostStageId: null,
  dealsCount: 0,
  stages: [
    { id: 11, pipelineId: 1, name: 'Новый лид', sortOrder: 0, color: null, group: 'open' },
  ],
};

function pageQuery() {
  return {
    data: { items: [], total: 0, page: 1, perPage: 50, pages: 0 },
    isLoading: false,
    isError: false,
    isFetching: false,
    error: null,
    refetch: vi.fn(),
  };
}

describe('DealsPage contact filter', () => {
  beforeEach(() => {
    window.localStorage.clear();
    window.history.replaceState(null, '', '#/deals');
    useDealsViewStore.setState({
      view: 'kanban',
      pipelineId: null,
      showWonColumns: false,
      showLostColumns: false,
      freshOnly: false,
      onlyMine: false,
    });

    mocks.useDealPipelinesQuery.mockReturnValue({
      data: [PIPELINE],
      isLoading: false,
      isError: false,
    });
    mocks.useDealTypesQuery.mockReturnValue({ data: [], isLoading: false, isError: false });
    mocks.useDealTagsQuery.mockReturnValue({ data: [], isLoading: false, isError: false });
    mocks.useDealTaskCountsQuery.mockReturnValue({ data: {} });
    mocks.useUpdateDealMutation.mockReturnValue({ mutateAsync: vi.fn(), isPending: false });
    mocks.useDealBulkMutation.mockReturnValue({ mutateAsync: vi.fn(), isPending: false });
    mocks.useDeleteDealMutation.mockReturnValue({ mutateAsync: vi.fn(), isPending: false });
    mocks.useMeQuery.mockReturnValue({ data: { roles: ['admin'] } });
    mocks.useCurrencyCodesQuery.mockReturnValue({ data: ['RUB'] });
    mocks.useLegalEntityNameMap.mockReturnValue(new Map());
    mocks.useDealsQuery.mockReturnValue(pageQuery());
    mocks.useDealKanbanQuery.mockReturnValue({ data: undefined, isLoading: false, isError: false });
    mocks.useKanbanStagePages.mockReturnValue({ states: {}, loadMore: vi.fn(), retry: vi.fn() });
  });

  it('forces the table, hides kanban and passes contactId to the query', async () => {
    window.history.replaceState(null, '', '#/deals?view=kanban&contactId=68255');

    renderWithProviders(<DealsPage />);

    expect(await screen.findByText('Сделки контакта #68255')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Канбан' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Таблица' })).toBeNull();

    const tableCall = mocks.useDealsQuery.mock.calls.at(-1);
    expect(tableCall?.[0]).toMatchObject({ contactId: 68255, page: 1 });
    expect(tableCall?.[1]).toEqual({ enabled: true });

    for (const call of mocks.useDealKanbanQuery.mock.calls) {
      expect(call[1]).toMatchObject({ enabled: false });
    }
  });

  it('removes contactId from the URL and the query on reset', async () => {
    window.history.replaceState(null, '', '#/deals?view=table&contactId=68255');

    renderWithProviders(<DealsPage />);
    expect(await screen.findByText('Сделки контакта #68255')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Сбросить' }));

    expect(window.location.hash).toContain('view=table');
    expect(window.location.hash).not.toContain('contactId');
    expect(screen.queryByText('Сделки контакта #68255')).toBeNull();

    await waitFor(() => {
      const tableCall = mocks.useDealsQuery.mock.calls.at(-1);
      expect(tableCall?.[0]).toMatchObject({ contactId: null });
    });
  });
});
