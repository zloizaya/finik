/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { dealFromApi, type Deal } from '../../../entities/deal';
import { VirtualizedColumn } from './virtualized-column';

function makeDeals(count: number): Deal[] {
  return Array.from({ length: count }, (_, index) => dealFromApi({
    id: index + 1,
    title: `Сделка ${index + 1}`,
    amount: 1000,
    currency: 'RUB',
    pipelineId: 1,
    stageId: 1,
    status: 'open',
    tags: [],
  }));
}

function renderColumn(props: Partial<React.ComponentProps<typeof VirtualizedColumn>> = {}) {
  return renderWithProviders(
    <VirtualizedColumn
      stageId={1}
      deals={makeDeals(500)}
      total={13000}
      hasMore
      isLoading={false}
      isLoadingMore={false}
      isError={false}
      selected={new Set<number>()}
      taskCounts={{}}
      currencyCodes={undefined}
      onToggle={vi.fn()}
      onOpen={vi.fn()}
      onLoadMore={vi.fn()}
      onRetry={vi.fn()}
      {...props}
    />,
  );
}

describe('VirtualizedColumn', () => {
  beforeAll(() => {
    Object.defineProperty(HTMLElement.prototype, 'clientHeight', {
      configurable: true,
      get: () => 480,
    });
    Object.defineProperty(HTMLElement.prototype, 'offsetHeight', {
      configurable: true,
      get: () => 128,
    });
    Object.defineProperty(HTMLElement.prototype, 'clientWidth', {
      configurable: true,
      get: () => 300,
    });
    Object.defineProperty(HTMLElement.prototype, 'offsetWidth', {
      configurable: true,
      get: () => 300,
    });
  });

  afterAll(() => {
    delete (HTMLElement.prototype as { clientHeight?: number }).clientHeight;
    delete (HTMLElement.prototype as { offsetHeight?: number }).offsetHeight;
    delete (HTMLElement.prototype as { clientWidth?: number }).clientWidth;
    delete (HTMLElement.prototype as { offsetWidth?: number }).offsetWidth;
  });

  it('renders only the visible window for a 500-card column', () => {
    renderColumn();

    const cards = document.querySelectorAll('[data-qa^="deal-card-"]');
    expect(cards.length).toBeGreaterThan(0);
    expect(cards.length).toBeLessThan(30);
    expect(screen.getByText('Показано 500 из 13000')).toBeInTheDocument();
  });

  it('offers manual load-more and shows a compact loader', () => {
    const onLoadMore = vi.fn();
    const { rerender } = renderColumn({ onLoadMore });

    fireEvent.click(screen.getByRole('button', { name: 'Показать ещё' }));
    expect(onLoadMore).toHaveBeenCalledTimes(1);

    rerender(
      <VirtualizedColumn
        stageId={1}
        deals={makeDeals(50)}
        total={13000}
        hasMore
        isLoading={false}
        isLoadingMore
        isError={false}
        selected={new Set<number>()}
        taskCounts={{}}
        currencyCodes={undefined}
        onToggle={vi.fn()}
        onOpen={vi.fn()}
        onLoadMore={vi.fn()}
        onRetry={vi.fn()}
      />,
    );
    expect(screen.getByText('Загружаем ещё…')).toBeInTheDocument();
  });
});
