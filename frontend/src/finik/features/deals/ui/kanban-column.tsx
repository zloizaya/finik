'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useDroppable } from '@dnd-kit/core';
import type { DealKanbanColumn } from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import { formatDealAmount } from './deal-money';
import { DealCard } from './deal-card';
import styles from './deals.module.css';

export interface KanbanColumnProps {
  column: DealKanbanColumn;
  selected: ReadonlySet<number>;
  taskCounts: Record<number, number>;
  currencyCodes: CurrencyCode[] | undefined;
  onToggle: (id: number) => void;
  onOpen: (id: number) => void;
  readOnly?: boolean;
}

/** Колонка kanban: цвет стадии, суммы по валютам и количество сделок. */
export function KanbanColumn({ column, selected, taskCounts, currencyCodes, onToggle, onOpen, readOnly = false }: KanbanColumnProps) {
  const { setNodeRef, isOver } = useDroppable({ id: `stage-${column.stage.id}` });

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
          <span className={styles.columnCount}>{column.deals.length}</span>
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

      <div className={styles.columnBody}>
        {column.deals.length === 0 ? (
          <div className={styles.emptyColumn}>Перетащите сделку сюда</div>
        ) : (
          column.deals.map((deal) => (
            <DealCard
              key={deal.id}
              deal={deal}
              selected={selected.has(deal.id)}
              taskCount={taskCounts[deal.id] ?? 0}
              currencyCodes={currencyCodes}
              onToggle={onToggle}
              onOpen={onOpen}
              readOnly={readOnly}
            />
          ))
        )}
      </div>
    </section>
  );
}
