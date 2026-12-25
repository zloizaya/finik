/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { DEAL_STATUS_LABELS, type Deal } from '@/finik/entities/deal';
import type { ImboxConversation } from '@/finik/entities/imbox';
import { renderWithProviders } from '@/test/render';
import { ImboxDealsPanel } from './imbox-deals-panel';

const mocks = vi.hoisted(() => ({
  dealsQuery: vi.fn(),
  pipelinesQuery: vi.fn(),
  typesQuery: vi.fn(),
  tagsQuery: vi.fn(),
  currencyCodesQuery: vi.fn(),
  dealEnabled: true,
  roles: [] as string[],
  permissions: [] as string[],
  linkMutation: vi.fn(),
  linkMutate: vi.fn(),
  navigateToDeal: vi.fn(),
  navigateToDeals: vi.fn(),
  dealFormProps: [] as Record<string, unknown>[],
}));

vi.mock('@/finik/features/deals/api/deals-api', () => ({
  useDealsQuery: (...args: unknown[]) => mocks.dealsQuery(...args),
  useDealPipelinesQuery: () => mocks.pipelinesQuery(),
  useDealTypesQuery: () => mocks.typesQuery(),
  useDealTagsQuery: () => mocks.tagsQuery(),
}));

vi.mock('@/finik/features/deals/ui/deal-form-modal', () => ({
  DealFormModal: (props: Record<string, unknown>) => {
    mocks.dealFormProps.push(props);
    return null;
  },
}));

vi.mock('@/finik/features/currency/api/currencies-api', () => ({
  useCurrencyCodesQuery: () => mocks.currencyCodesQuery(),
}));

vi.mock('@/finik/features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('@/finik/features/modules/ui/module-gate', () => ({
  useModuleEnabled: () => mocks.dealEnabled,
}));

vi.mock('../api/imbox-api', () => ({
  useImboxLinkMutation: (...args: unknown[]) => mocks.linkMutation(...args),
}));

vi.mock('@/finik/app/router', () => ({
  navigateToDeal: (...args: unknown[]) => mocks.navigateToDeal(...args),
  navigateToDeals: (...args: unknown[]) => mocks.navigateToDeals(...args),
}));

const STATUS = Object.keys(DEAL_STATUS_LABELS)[0] as Deal['status'];

function conversation(overrides: Partial<ImboxConversation> = {}): ImboxConversation {
  return {
    id: 1,
    contactId: 10,
    counterpartyId: 20,
    dealId: null,
    ...overrides,
  } as ImboxConversation;
}

function deal(id: number, title: string): Deal {
  return {
    id,
    title,
    amount: 150000,
    status: STATUS,
    dueDate: null,
    createdAt: '2026-12-17T10:00:00+03:00',
    updatedAt: '2026-12-17T10:00:00+03:00',
  } as Deal;
}

function dealsQuery(items: Deal[]) {
  return {
    data: { items, total: items.length, page: 1, perPage: 50 },
    isLoading: false,
    isError: false,
  };
}

function qa(name: string): HTMLElement | null {
  return document.querySelector<HTMLElement>(`[data-qa="${name}"]`);
}

function clickQa(name: string): void {
  const element = qa(name);
  if (element === null) throw new Error(`Element [data-qa="${name}"] not found`);
  fireEvent.click(element);
}

function emitDealCreated(created: Deal): void {
  const props = mocks.dealFormProps[0];
  if (props === undefined) throw new Error('DealFormModal is not opened');
  (props.onCreated as (deal: Deal) => void)(created);
}

describe('ImboxDealsPanel', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    mocks.dealEnabled = true;
    mocks.roles = [];
    mocks.permissions = [];
    mocks.dealFormProps.length = 0;
    mocks.dealsQuery.mockReturnValue(dealsQuery([]));
    mocks.pipelinesQuery.mockReturnValue({ data: [], isLoading: false });
    mocks.typesQuery.mockReturnValue({ data: [], isLoading: false });
    mocks.tagsQuery.mockReturnValue({ data: [], isLoading: false });
    mocks.currencyCodesQuery.mockReturnValue({ data: [], isLoading: false });
    mocks.linkMutation.mockReturnValue({ mutate: mocks.linkMutate });
  });

  it('merges and deduplicates deals from contact and counterparty', () => {
    mocks.dealsQuery.mockImplementation((filters: { contactId?: number; counterpartyId?: number }) => {
      if (filters.contactId !== undefined) {
        return dealsQuery([deal(1, 'Сделка контакта'), deal(2, 'Общая сделка')]);
      }
      if (filters.counterpartyId !== undefined) {
        return dealsQuery([deal(2, 'Общая сделка'), deal(3, 'Сделка компании')]);
      }
      return dealsQuery([]);
    });

    renderWithProviders(<ImboxDealsPanel conversation={conversation()} canLink />);

    expect(screen.getByText('Сделка контакта')).toBeInTheDocument();
    expect(screen.getByText('Сделка компании')).toBeInTheDocument();
    expect(screen.getAllByText('Общая сделка')).toHaveLength(1);
    expect(mocks.dealsQuery).toHaveBeenCalledWith(
      { page: 1, perPage: 50, contactId: 10 },
      { enabled: true },
    );
    expect(mocks.dealsQuery).toHaveBeenCalledWith(
      { page: 1, perPage: 50, counterpartyId: 20 },
      { enabled: true },
    );
  });

  it('shows empty states for a client without deals and for a dialog without a client', () => {
    const { rerender } = renderWithProviders(
      <ImboxDealsPanel conversation={conversation()} canLink />,
    );
    expect(screen.getByText('Сделок нет')).toBeInTheDocument();
    expect(qa('imbox-deals-empty')).toBeInTheDocument();

    rerender(<ImboxDealsPanel conversation={conversation({ contactId: null, counterpartyId: null })} canLink />);
    expect(screen.getByText('У диалога не указан контакт или компания')).toBeInTheDocument();
  });

  it('is hidden when the deals module is disabled', () => {
    mocks.dealEnabled = false;
    renderWithProviders(<ImboxDealsPanel conversation={conversation()} canLink />);

    expect(qa('imbox-deal-create')).not.toBeInTheDocument();
    expect(qa('imbox-deals-empty')).not.toBeInTheDocument();
  });

  it('shows the create button only with deal/create permission', () => {
    const { rerender } = renderWithProviders(
      <ImboxDealsPanel conversation={conversation()} canLink />,
    );
    expect(qa('imbox-deal-create')).not.toBeInTheDocument();

    mocks.permissions = ['deal/create'];
    rerender(<ImboxDealsPanel conversation={conversation()} canLink />);
    expect(qa('imbox-deal-create')).toBeInTheDocument();
  });

  it('opens DealFormModal prefilled with dialog contact and counterparty', async () => {
    mocks.permissions = ['deal/create'];
    mocks.pipelinesQuery.mockReturnValue({
      data: [{ id: 7, name: 'Основная', isDefault: true, stages: [{ id: 71, name: 'Новая' }] }],
      isLoading: false,
    });
    mocks.typesQuery.mockReturnValue({ data: [{ id: 1, name: 'Тип' }], isLoading: false });
    mocks.tagsQuery.mockReturnValue({ data: [{ id: 3, name: 'Тег' }], isLoading: false });
    mocks.currencyCodesQuery.mockReturnValue({ data: ['RUB'], isLoading: false });

    renderWithProviders(<ImboxDealsPanel conversation={conversation()} canLink />);
    clickQa('imbox-deal-create');
    fireEvent.click(await screen.findByRole('button', { name: 'Создать' }));

    await waitFor(() => expect(mocks.dealFormProps).toHaveLength(1));
    expect(mocks.dealFormProps[0]).toMatchObject({
      open: true,
      deal: null,
      pipelines: [{ id: 7 }],
      types: [{ id: 1 }],
      tags: [{ id: 3 }],
      currencyCodes: ['RUB'],
      initialContactId: 10,
      initialCounterpartyId: 20,
    });
  });

  it('links a created deal only when the dialog has no deal yet', async () => {
    mocks.permissions = ['deal/create'];
    renderWithProviders(<ImboxDealsPanel conversation={conversation()} canLink />);
    clickQa('imbox-deal-create');
    fireEvent.click(await screen.findByRole('button', { name: 'Создать' }));

    await waitFor(() => expect(mocks.dealFormProps).toHaveLength(1));
    const created = deal(5, 'Новая сделка');
    act(() => {
      emitDealCreated(created);
    });

    expect(mocks.linkMutate).toHaveBeenCalledWith(
      { entityType: 'deal', entityId: 5 },
      expect.objectContaining({ onError: expect.any(Function) }),
    );
  });

  it('does not overwrite an existing dialog deal or link without permission', async () => {
    mocks.permissions = ['deal/create'];
    const { rerender } = renderWithProviders(
      <ImboxDealsPanel conversation={conversation({ dealId: 99 })} canLink />,
    );
    clickQa('imbox-deal-create');
    fireEvent.click(await screen.findByRole('button', { name: 'Создать' }));
    await waitFor(() => expect(mocks.dealFormProps).toHaveLength(1));
    act(() => {
      emitDealCreated(deal(5, 'Новая сделка'));
    });
    expect(mocks.linkMutate).not.toHaveBeenCalled();

    // Закрываем созданную форму (как это делает реальная DealFormModal после сохранения),
    // чтобы панель вернулась в исходное состояние перед вторым сценарием.
    act(() => {
      const props = mocks.dealFormProps[0];
      (props.onClose as () => void)();
    });

    mocks.dealFormProps.length = 0;
    rerender(<ImboxDealsPanel conversation={conversation()} canLink={false} />);
    clickQa('imbox-deal-create');
    fireEvent.click(await screen.findByRole('button', { name: 'Создать' }));
    await waitFor(() => expect(mocks.dealFormProps).toHaveLength(1));
    act(() => {
      emitDealCreated(deal(6, 'Ещё одна сделка'));
    });
    expect(mocks.linkMutate).not.toHaveBeenCalled();
  });
});
