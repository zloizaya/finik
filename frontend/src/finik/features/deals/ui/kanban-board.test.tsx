/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { asKopecks } from '../../../shared/lib/money';
import {
  type DealKanban,
  type DealKanbanColumn,
  type DealPipeline,
  type DealStatus,
} from '../../../entities/deal';
import { KanbanBoard } from './kanban-board';

function makeColumn(id: number, name: string, group: DealStatus): DealKanbanColumn {
  return {
    stage: { id, pipelineId: 1, name, sortOrder: id, color: null, group },
    totals: [],
    convertedTotal: asKopecks(0),
    conversionComplete: true,
    missingRates: [],
    total: 0,
    deals: [],
  };
}

const pipeline: DealPipeline = {
  id: 1,
  name: 'Продажи',
  isDefault: true,
  sortOrder: 0,
  autoWonStageId: 3,
  autoLostStageId: 4,
  dealsCount: 0,
  stages: [],
};

const kanban: DealKanban = {
  pipeline,
  stages: [
    makeColumn(1, 'Новая', 'open'),
    makeColumn(2, 'Переговоры', 'open'),
    makeColumn(3, 'Успех', 'won'),
    makeColumn(4, 'Провал', 'lost'),
  ],
  totals: [],
  convertedTotal: asKopecks(0),
  conversionComplete: true,
  missingRates: [],
};

function renderBoard(props: { showWon?: boolean; showLost?: boolean } = {}) {
  return renderWithProviders(
    <KanbanBoard
      kanban={kanban}
      stageStates={{}}
      selected={new Set<number>()}
      taskCounts={{}}
      currencyCodes={undefined}
      onToggle={vi.fn()}
      onOpen={vi.fn()}
      onDragEnd={vi.fn()}
      onLoadMore={vi.fn()}
      onRetryStage={vi.fn()}
      {...props}
    />,
  );
}

function renderedColumnIds(): string[] {
  return Array.from(document.querySelectorAll('[data-qa^="deal-column-"]')).map(
    (element) => element.getAttribute('data-qa') ?? '',
  );
}

describe('KanbanBoard closed columns', () => {
  it('hides won and lost columns by default', () => {
    renderBoard();

    expect(renderedColumnIds()).toEqual(['deal-column-1', 'deal-column-2']);
    expect(screen.queryByText('Успех')).toBeNull();
    expect(screen.queryByText('Провал')).toBeNull();
  });

  it('renders closed columns at the end when both are enabled', () => {
    renderBoard({ showWon: true, showLost: true });

    expect(renderedColumnIds()).toEqual([
      'deal-column-1',
      'deal-column-2',
      'deal-column-3',
      'deal-column-4',
    ]);
  });

  it('can show only the lost group', () => {
    renderBoard({ showLost: true });

    expect(renderedColumnIds()).toEqual(['deal-column-1', 'deal-column-2', 'deal-column-4']);
    expect(screen.queryByText('Успех')).toBeNull();
  });
});
