'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Checkbox, DropdownMenu, Label, Table, Text } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, TrashBin } from '@gravity-ui/icons';
import {
  DEAL_STATUS_LABELS,
  DEAL_STATUS_THEMES,
  type Deal,
} from '../../../entities/deal';
import type { CurrencyCode } from '../../../entities/currency';
import { formatDateRu } from '../../../shared/lib/date';
import { LegalEntityName } from '../../../shared/ui';
import { isInteractiveRowClick } from '../../../shared/lib/table';
import { formatDealAmount } from './deal-money';
import styles from './deals.module.css';

export interface DealTableProps {
  deals: Deal[];
  selected: ReadonlySet<number>;
  currencyCodes: CurrencyCode[] | undefined;
  onToggle: (id: number) => void;
  onOpen: (id: number) => void;
  onEdit: (deal: Deal) => void;
  onDelete: (deal: Deal) => void;
  canManage?: boolean;
}

/** Таблица сделок: ID, название, контрагент, сумма, стадия, статус, ответственный, дата. */
export function DealTable({ deals, selected, currencyCodes, onToggle, onOpen, onEdit, onDelete, canManage = true }: DealTableProps) {
  const columns: TableColumnConfig<Deal>[] = [
    ...(canManage
      ? [
          {
            id: 'select',
            name: '',
            width: 44,
            template: (deal: Deal) => (
              <span
                onPointerDown={(event) => event.stopPropagation()}
                onClick={(event) => event.stopPropagation()}
              >
                <Checkbox
                  checked={selected.has(deal.id)}
                  onUpdate={() => onToggle(deal.id)}
                  aria-label={`Выбрать сделку «${deal.title}»`}
                  qa={`deal-table-select-${deal.id}`}
                />
              </span>
            ),
          },
        ]
      : []),
    {
      id: 'id',
      name: 'ID',
      width: 64,
      template: (deal) => <Text variant="code-2">{deal.id}</Text>,
    },
    {
      id: 'title',
      name: 'Название',
      width: '26%',
      template: (deal) => (
        <div className={styles.cellStack}>
          <span className={styles.nameLink}>{deal.title}</span>
          {deal.tags.length > 0 ? (
            <span className={styles.cardTags}>
              {deal.tags.slice(0, 3).map((tag) => (
                <span key={tag.id ?? tag.name} className={styles.tag}>
                  {tag.name}
                </span>
              ))}
            </span>
          ) : null}
        </div>
      ),
    },
    {
      id: 'counterparty',
      name: 'Контрагент',
      width: '18%',
      template: (deal) => deal.counterparty?.name ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      width: '12%',
      template: (deal) => (
        <span className={styles.amountCell}>
          {formatDealAmount(deal.amount, deal.currency, currencyCodes)}
        </span>
      ),
    },
    {
      id: 'stage',
      name: 'Стадия',
      width: '12%',
      template: (deal) => deal.stage?.name ?? '—',
    },
    {
      id: 'status',
      name: 'Статус',
      width: 110,
      template: (deal) => (
        <Label theme={DEAL_STATUS_THEMES[deal.status]} size="xs">
          {DEAL_STATUS_LABELS[deal.status]}
        </Label>
      ),
    },
    {
      id: 'legalEntity',
      name: 'Юрлицо',
      width: '10%',
      template: (deal) => <LegalEntityName legalEntityId={deal.legalEntityId} />,
    },
    {
      id: 'responsible',
      name: 'Ответственный',
      width: '12%',
      template: (deal) => deal.responsible?.name ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'dueDate',
      name: 'Срок',
      width: 100,
      template: (deal) => (deal.dueDate ? formatDateRu(deal.dueDate) : '—'),
    },
    ...(canManage
      ? [
          {
            id: 'actions',
            name: '',
            align: 'end' as const,
            width: 56,
            sticky: 'end' as const,
            template: (deal: Deal) => {
              const items: DropdownMenuItem[] = [
                { text: 'Изменить', iconStart: <Pencil width={16} height={16} />, action: () => onEdit(deal) },
                {
                  text: 'Удалить',
                  theme: 'danger',
                  iconStart: <TrashBin width={16} height={16} />,
                  action: () => onDelete(deal),
                },
              ];
              return <DropdownMenu aria-label={`Действия со сделкой «${deal.title}»`} items={items} />;
            },
          },
        ]
      : []),
  ];

  return (
    <Table
      width="max"
      data={deals}
      columns={columns}
      getRowId={(deal) => String(deal.id)}
      onRowClick={(deal, _index, event) => {
        if (isInteractiveRowClick(event)) return;
        onOpen(deal.id);
      }}
      qa="deals-table"
    />
  );
}
