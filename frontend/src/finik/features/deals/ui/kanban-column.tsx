'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useDroppable } from '@dnd-kit/core';
import type { DealKanbanColumn } from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import type { DealStagePageState } from '../model/kanban-pages';
import { formatDealAmount } from './deal-money';
import { VirtualizedColumn } from './virtualized-column';
import styles from './deals.module.css';

export interface KanbanColumnProps {
  column: DealKanbanColumn;
  stageState: DealStagePageState | undefined;
  activeId?: number | null;
  selected: ReadonlySet<number>;
  taskCounts: Record<number, number>;
  currencyCodes: CurrencyCode[] | undefined;
  onToggle: (id: number) => void;
  onOpen: (id: number) => void;
  onLoadMore: () => void;
  onRetry: () => void;
  readOnly?: boolean;
}

/** Колонка kanban: цвет стадии, суммы по валютам и виртуализированный список сделок. */
export function KanbanColumn({
  column,
  stageState,
  activeId = null,
  selected,
  taskCounts,
  currencyCodes,
  onToggle,
  onOpen,
  onLoadMore,
  onRetry,
  readOnly = false,
}: KanbanColumnProps) {
  const { setNodeRef, isOver } = useDroppable({ id: `stage-${column.stage.id}` });

  const deals = stageState?.deals ?? column.deals;
  const total = Math.max(column.total, stageState?.total ?? 0, deals.length);

  return (
    <section
      ref={setNodeRef}
      className={[styles.column, isOver ? styles.columnDragOver : ''].filter(Boolean).join(' ')}
      aria-label={`Стадия ${column.stage.name}`}
      data-qa={`deal-column-${column.stage.id}`}
    >
      <header
        className={styles.columnHeader}
        style={column.stage.color ? { borderTopColor: column.stage.color } : undefined}
      >
        <div className={styles.columnTitleRow}>
          <span className={styles.columnTitle}>{column.stage.name}</span>
          <span className={styles.columnCount}>{total}</span>
        </div>
        <div className={styles.columnTotals}>
          {column.totals.length === 0 ? (
            <span>Нет сумм</span>
          ) : (
            column.totals.map((total) => (
              <span key={`${column.stage.id}-${total.currency}`}>
                {formatDealAmount(total.amount, total.currency, currencyCodes)} · {total.count}
              </span>
            ))
          )}
          {!column.conversionComplete && column.missingRates.length > 0 ? (
            <span className={styles.missingRate} title={`Нет курса: ${column.missingRates.join(', ')}`}>
              Нет курса: {column.missingRates.join(', ')}
            </span>
          ) : null}
        </div>
      </header>

      <VirtualizedColumn
        stageId={column.stage.id}
        deals={deals}
        activeId={activeId}
        total={total}
        hasMore={stageState?.hasMore ?? false}
        isLoading={stageState?.isLoading ?? false}
        isLoadingMore={stageState?.isLoadingMore ?? false}
        isError={stageState?.isError ?? false}
        selected={selected}
        taskCounts={taskCounts}
        currencyCodes={currencyCodes}
        onToggle={onToggle}
        onOpen={onOpen}
        onLoadMore={onLoadMore}
        onRetry={onRetry}
        readOnly={readOnly}
      />
    </section>
  );
}
