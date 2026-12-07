'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Checkbox, Text } from '@gravity-ui/uikit';
import { ListCheck } from '@gravity-ui/icons';
import { useDraggable } from '@dnd-kit/core';
import { CSS } from '@dnd-kit/utilities';
import type { Deal } from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import { formatDateRu } from '../../../shared/lib/date';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { formatDealAmount } from './deal-money';
import styles from './deals.module.css';

function initials(name: string | undefined): string {
  if (!name) return '—';
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
}

export interface DealCardProps {
  deal: Deal;
  selected: boolean;
  taskCount: number;
  currencyCodes: CurrencyCode[] | undefined;
  onToggle: (id: number) => void;
  onOpen: (id: number) => void;
  readOnly?: boolean;
}

/** Карточка kanban: чекбокс выделения, сумма по валюте, бейдж задач. */
export function DealCard({ deal, selected, taskCount, currencyCodes, onToggle, onOpen, readOnly = false }: DealCardProps) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const { attributes, listeners, setNodeRef, transform, isDragging } = useDraggable({
    id: deal.id,
    disabled: readOnly,
    // Board shows DragOverlay from this payload: kanban больше не держит все
    // сделки в памяти, карточки живут в постадийных страницах.
    data: { deal },
  });

  return (
    <div
      ref={setNodeRef}
      style={{ transform: CSS.Translate.toString(transform) }}
      className={[styles.card, selected ? styles.cardSelected : '', isDragging ? styles.cardDragging : '']
        .filter(Boolean)
        .join(' ')}
      data-qa={`deal-card-${deal.id}`}
      onClick={(event) => {
        if (event.metaKey || event.ctrlKey) {
          event.preventDefault();
          onToggle(deal.id);
          return;
        }
        onOpen(deal.id);
      }}
      {...attributes}
      {...listeners}
    >
      <div className={styles.cardHeader}>
        {!readOnly ? (
          <span
            className={styles.checkbox}
            onPointerDown={(event) => event.stopPropagation()}
            onClick={(event) => event.stopPropagation()}
          >
            <Checkbox
              checked={selected}
              onUpdate={() => onToggle(deal.id)}
              aria-label={`Выбрать сделку «${deal.title}»`}
              qa={`deal-select-${deal.id}`}
            />
          </span>
        ) : null}
        <span className={styles.cardTitle}>{deal.title}</span>
      </div>

      <div className={styles.cardMeta}>
        {counterpartyEnabled ? <span>{deal.counterparty?.name ?? 'Без контрагента'}</span> : null}
        <span className={styles.cardAmount}>{formatDealAmount(deal.amount, deal.currency, currencyCodes)}</span>
      </div>

      {deal.tags.length > 0 ? (
        <div className={styles.cardTags}>
          {deal.tags.slice(0, 3).map((tag) => (
            <span key={tag.id ?? tag.name} className={styles.tag} style={tag.color ? { borderLeft: `3px solid ${tag.color}` } : undefined}>
              {tag.name}
            </span>
          ))}
        </div>
      ) : null}

      <div className={styles.cardFooter}>
        <span className={styles.cellMuted}>{deal.dueDate ? formatDateRu(deal.dueDate) : 'Без срока'}</span>
        <span className={styles.cardFooter}>
          {taskCount > 0 ? (
            <span className={styles.taskBadge} title={`Незавершённых задач: ${taskCount}`}>
              <ListCheck width={12} height={12} aria-hidden />
              {taskCount}
            </span>
          ) : null}
          <span className={styles.avatar} title={deal.responsible?.name ?? 'Без ответственного'}>
            {initials(deal.responsible?.name)}
          </span>
        </span>
      </div>
      <Text className={styles.cellMuted} qa={`deal-card-status-${deal.id}`}>
        {deal.stage?.name ?? ''}
      </Text>
    </div>
  );
}
