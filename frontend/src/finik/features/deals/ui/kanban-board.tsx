'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { createPortal } from 'react-dom';
import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  PointerSensor,
  closestCorners,
  defaultKeyboardCoordinateGetter,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragStartEvent,
} from '@dnd-kit/core';
import { DEAL_STAGE_GROUPS, DEAL_STAGE_GROUP_LABELS, type DealKanban } from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import { BoardScroll } from '../../../shared/ui';
import { KanbanColumn } from './kanban-column';
import { formatDealAmount } from './deal-money';
import styles from './deals.module.css';

export interface KanbanBoardProps {
  kanban: DealKanban;
  selected: ReadonlySet<number>;
  taskCounts: Record<number, number>;
  currencyCodes: CurrencyCode[] | undefined;
  onToggle: (id: number) => void;
  onOpen: (id: number) => void;
  onDragEnd: (activeId: number, stageId: number) => void;
  readOnly?: boolean;
  /** Closed «Успех» columns are hidden unless explicitly enabled. */
  showWon?: boolean;
  /** Closed «Провал» columns are hidden unless explicitly enabled. */
  showLost?: boolean;
}

/** Канбан, сгруппированный в «В работе / Успех / Провал». */
export function KanbanBoard({
  kanban,
  selected,
  taskCounts,
  currencyCodes,
  onToggle,
  onOpen,
  onDragEnd,
  readOnly = false,
  showWon = false,
  showLost = false,
}: KanbanBoardProps) {
  const [activeId, setActiveId] = useState<number | null>(null);

  const visibleGroups = DEAL_STAGE_GROUPS.filter((group) => {
    if (group === 'won') return showWon;
    if (group === 'lost') return showLost;
    return true;
  });

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
    useSensor(KeyboardSensor, { coordinateGetter: defaultKeyboardCoordinateGetter }),
  );

  const activeDeal = activeId === null
    ? null
    : kanban.stages.flatMap((column) => column.deals).find((deal) => deal.id === activeId) ?? null;

  const dragCount = activeId !== null && selected.has(activeId) ? selected.size : 1;

  const handleStart = (event: DragStartEvent) => {
    setActiveId(Number(event.active.id));
  };

  const handleEnd = (event: DragEndEvent) => {
    const active = Number(event.active.id);
    setActiveId(null);
    if (!event.over) return;
    const overId = String(event.over.id);
    const match = /^stage-(\d+)$/.exec(overId);
    if (!match) return;
    const stageId = Number(match[1]);
    if (!Number.isInteger(stageId) || stageId <= 0) return;
    onDragEnd(active, stageId);
  };

  return (
    <DndContext
      sensors={sensors}
      collisionDetection={closestCorners}
      onDragStart={readOnly ? undefined : handleStart}
      onDragEnd={readOnly ? undefined : handleEnd}
      onDragCancel={() => setActiveId(null)}
    >
      <BoardScroll
        qaPrefix="deals"
        step={316}
        refreshKey={`${showWon}-${showLost}-${kanban.stages.length}-${kanban.stages.reduce((sum, column) => sum + column.deals.length, 0)}`}
      >
        <div className={styles.board} data-qa="deals-board">
          {visibleGroups.map((group) => {
            const columns = kanban.stages.filter((column) => column.stage.group === group);
            if (columns.length === 0) return null;
            const count = columns.reduce((sum, column) => sum + column.deals.length, 0);
            return (
              <section key={group} className={styles.group} aria-label={DEAL_STAGE_GROUP_LABELS[group]}>
                <div className={styles.groupHeader}>
                  <span>{DEAL_STAGE_GROUP_LABELS[group]}</span>
                  <span className={styles.groupCount}>{count}</span>
                </div>
                <div className={styles.columns}>
                  {columns.map((column) => (
                    <KanbanColumn
                      key={column.stage.id}
                      column={column}
                      selected={selected}
                      taskCounts={taskCounts}
                      currencyCodes={currencyCodes}
                      onToggle={onToggle}
                      onOpen={onOpen}
                      readOnly={readOnly}
                    />
                  ))}
                </div>
              </section>
            );
          })}
        </div>
      </BoardScroll>

      {typeof document === 'undefined'
        ? null
        : createPortal(
            <DragOverlay dropAnimation={null}>
              {activeDeal ? (
                <div className={styles.overlayCard} data-qa="deal-drag-overlay">
                  <div className={styles.overlayTitle}>{activeDeal.title}</div>
                  <div className={styles.overlayCount}>
                    {dragCount > 1
                      ? `${dragCount} сделок`
                      : formatDealAmount(activeDeal.amount, activeDeal.currency, currencyCodes)}
                  </div>
                </div>
              ) : null}
            </DragOverlay>,
            document.body,
          )}
    </DndContext>
  );
}
