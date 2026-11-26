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
import {
  ColumnsSettingsPopover,
  LegalEntityName,
  useVisibleColumns,
  type ColumnOption,
} from '../../../shared/ui';
import { isInteractiveRowClick } from '../../../shared/lib/table';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { formatDealAmount } from './deal-money';
import styles from './deals.module.css';

export interface DealTableProps {
  deals: Deal[];
  selected: ReadonlySet<number>;
  legalEntityNames?: Map<number, string>;
  currencyCodes: CurrencyCode[] | undefined;
  onToggle: (id: number) => void;
  onOpen: (id: number) => void;
  onEdit: (deal: Deal) => void;
  onDelete: (deal: Deal) => void;
  canManage?: boolean;
}

const DEAL_COLUMN_OPTIONS: ColumnOption[] = [
  { key: 'title', label: 'Название', required: true },
  { key: 'id', label: 'ID' },
  { key: 'counterparty', label: 'Контрагент' },
  { key: 'amount', label: 'Сумма' },
  { key: 'stage', label: 'Стадия' },
  { key: 'status', label: 'Статус' },
  { key: 'legalEntity', label: 'Юрлицо' },
  { key: 'responsible', label: 'Ответственный' },
  { key: 'dueDate', label: 'Срок' },
  { key: 'actions', label: 'Действия', required: true },
];

const DEAL_COLUMN_KEYS = DEAL_COLUMN_OPTIONS.map((option) => option.key);
const DEAL_REQUIRED_KEYS = DEAL_COLUMN_OPTIONS
  .filter((option) => option.required === true)
  .map((option) => option.key);
const DEALS_COLUMNS_STORAGE_KEY = 'finik.deals.table.visibleColumns';

/** Таблица сделок: ID, название, контрагент, сумма, стадия, статус, ответственный, дата. */
export function DealTable({
  deals,
  selected,
  legalEntityNames,
  currencyCodes,
  onToggle,
  onOpen,
  onEdit,
  onDelete,
  canManage = true,
}: DealTableProps) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const columnOptions = counterpartyEnabled
    ? DEAL_COLUMN_OPTIONS
    : DEAL_COLUMN_OPTIONS.filter((option) => option.key !== 'counterparty');
  const {
    visibleColumns,
    setVisibleColumns,
    reset: resetColumns,
    isVisible,
  } = useVisibleColumns(DEAL_COLUMN_KEYS, DEAL_REQUIRED_KEYS, DEALS_COLUMNS_STORAGE_KEY);

  const columns: TableColumnConfig<Deal>[] = [];

  if (canManage) {
    columns.push({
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
    });
  }

  if (isVisible('id')) {
    columns.push({
      id: 'id',
      name: 'ID',
      width: 64,
      template: (deal) => <Text variant="code-2">{deal.id}</Text>,
    });
  }

  columns.push({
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
  });

  if (counterpartyEnabled && isVisible('counterparty')) {
    columns.push({
      id: 'counterparty',
      name: 'Контрагент',
      width: '18%',
      template: (deal) => deal.counterparty?.name ?? <Text color="secondary">—</Text>,
    });
  }

  if (isVisible('amount')) {
    columns.push({
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      width: '12%',
      template: (deal) => (
        <span className={styles.amountCell}>
          {formatDealAmount(deal.amount, deal.currency, currencyCodes)}
        </span>
      ),
    });
  }

  if (isVisible('stage')) {
    columns.push({
      id: 'stage',
      name: 'Стадия',
      width: '12%',
      template: (deal) => deal.stage?.name ?? '—',
    });
  }

  if (isVisible('status')) {
    columns.push({
      id: 'status',
      name: 'Статус',
      width: 110,
      template: (deal) => (
        <Label theme={DEAL_STATUS_THEMES[deal.status]} size="xs">
          {DEAL_STATUS_LABELS[deal.status]}
        </Label>
      ),
    });
  }

  if (isVisible('legalEntity')) {
    columns.push({
      id: 'legalEntity',
      name: 'Юрлицо',
      width: '10%',
      template: (deal) => (
        <LegalEntityName
          legalEntityId={deal.legalEntityId}
          name={
            deal.legalEntityId === null
              ? null
              : legalEntityNames?.get(deal.legalEntityId)
          }
        />
      ),
    });
  }

  if (isVisible('responsible')) {
    columns.push({
      id: 'responsible',
      name: 'Ответственный',
      width: '12%',
      template: (deal) => deal.responsible?.name ?? <Text color="secondary">—</Text>,
    });
  }

  if (isVisible('dueDate')) {
    columns.push({
      id: 'dueDate',
      name: 'Срок',
      width: 100,
      template: (deal) => (deal.dueDate ? formatDateRu(deal.dueDate) : '—'),
    });
  }

  if (canManage && isVisible('actions')) {
    columns.push({
      id: 'actions',
      name: '',
      align: 'end',
      width: 56,
      sticky: 'end',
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
    });
  }

  return (
    <div className={styles.tableShell}>
      <div className={styles.tableToolbar}>
        <ColumnsSettingsPopover
          columns={columnOptions}
          visibleColumns={visibleColumns}
          onChange={setVisibleColumns}
          onReset={resetColumns}
          qa="deals-columns-settings"
        />
      </div>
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
    </div>
  );
}
