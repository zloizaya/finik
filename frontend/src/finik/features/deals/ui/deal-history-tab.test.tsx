/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import type { AuditLog } from '../../../entities/audit';
import type { Deal, DealPipeline, DealTag, DealType } from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import { DealHistoryTab } from './deal-history-tab';

const { useDealHistoryQueryMock } = vi.hoisted(() => ({
  useDealHistoryQueryMock: vi.fn(),
}));

vi.mock('../api/deals-api', () => ({
  useDealHistoryQuery: useDealHistoryQueryMock,
}));

const PIPELINE: DealPipeline = {
  id: 1,
  name: 'Продажи',
  isDefault: true,
  sortOrder: 0,
  autoWonStageId: 3,
  autoLostStageId: 4,
  dealsCount: 1,
  stages: [
    { id: 1, pipelineId: 1, name: 'Новая', sortOrder: 0, color: null, group: 'open' },
    { id: 2, pipelineId: 1, name: 'Переговоры', sortOrder: 1, color: null, group: 'open' },
  ],
};

const DEAL = {
  id: 1,
  title: 'Внедрение CRM',
  amount: 150000,
  currency: 'RUB',
  pipelineId: 1,
  stageId: 1,
  status: 'open',
  tags: [],
  counterparty: null,
  responsible: null,
  project: null,
  contract: null,
  pipeline: PIPELINE,
  stage: PIPELINE.stages[0] ?? null,
  type: null,
  contactId: null,
} as unknown as Deal;

const TYPES: DealType[] = [];
const TAGS: DealTag[] = [];
const CURRENCY_CODES: CurrencyCode[] = [
  { code: 'RUB', name: 'Российский рубль', symbol: '₽', minorUnits: 2, isDefault: true },
];

function historyResult(logs: AuditLog[]) {
  return {
    data: logs,
    isLoading: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
  };
}

function log(id: number): AuditLog {
  return {
    id,
    entityType: 'deal',
    entityId: '1',
    action: 'create',
    userId: '2',
    userName: 'Борисов Борис Борисович',
    userRoles: ['manager'],
    changes: {},
    createdAt: `2026-11-23 10:${String(id).padStart(2, '0')}:00`,
    labels: {},
  };
}

function renderTab() {
  return renderWithProviders(
    <DealHistoryTab
      deal={DEAL}
      pipelines={[PIPELINE]}
      types={TYPES}
      tags={TAGS}
      currencyCodes={CURRENCY_CODES}
    />,
  );
}

describe('DealHistoryTab', () => {
  beforeEach(() => {
    useDealHistoryQueryMock.mockReset();
  });

  it('shows the empty state when there are no audit events', () => {
    useDealHistoryQueryMock.mockReturnValue(historyResult([]));
    renderTab();

    expect(screen.getByText('Действий пока нет')).toBeInTheDocument();
    expect(
      screen.getByText(/Здесь появятся изменения карточки сделки/),
    ).toBeInTheDocument();
  });

  it('renders a human-readable entry with actor and relative time', () => {
    useDealHistoryQueryMock.mockReturnValue(historyResult([log(1)]));
    renderTab();

    expect(screen.getByText('Создал сделку')).toBeInTheDocument();
    expect(screen.getByText('Создание')).toBeInTheDocument();
    expect(screen.getByText('Борисов Борис Борисович')).toBeInTheDocument();
    expect(screen.getByText('Менеджер')).toBeInTheDocument();
    expect(screen.getByText('23.11.2026, 10:01:00')).toBeInTheDocument();
  });

  it('paginates with an explicit shown/total count', () => {
    useDealHistoryQueryMock.mockReturnValue(
      historyResult(Array.from({ length: 13 }, (_, index) => log(index + 1))),
    );
    renderTab();

    expect(screen.getByText('Показано 12 из 13')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Показать ещё/ }));

    expect(screen.getByText('Показано 13 из 13')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Показать ещё/ })).toBeNull();
  });

  it('collapses change details behind a toggle', () => {
    useDealHistoryQueryMock.mockReturnValue(
      historyResult([
        {
          ...log(5),
          action: 'update',
          changes: { amount: { old: asKopecks(100000), new: asKopecks(150000) } },
        },
      ]),
    );
    renderTab();

    expect(screen.getByText('Изменил сумму сделки')).toBeInTheDocument();
    expect(screen.queryByText('1 000,00 ₽')).toBeNull();

    const toggle = screen.getByRole('button', { name: /Детали \(1\)/ });
    fireEvent.click(toggle);
    expect(screen.getByRole('button', { name: /Скрыть детали/ })).toHaveAttribute(
      'aria-expanded',
      'true',
    );
    expect(screen.getByText('Сумма')).toBeInTheDocument();
  });
});
