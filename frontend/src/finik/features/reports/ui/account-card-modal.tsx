'use client';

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

import { Button, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { AppDialog } from '@/finik/shared/ui/app-dialog';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { EmptyState, ErrorState, ReportWarnings } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import type { AccountCardEntry } from '../../../entities/trial-balance';
import { useAccountCardQuery } from '../api/trial-balance-api';
import styles from './account-card-modal.module.css';

export interface AccountCardModalProps {
  open: boolean;
  categoryId: number | null;
  categoryName: string;
  from: string;
  to: string;
  onClose: () => void;
}

const TYPE_LABELS: Record<AccountCardEntry['type'], string> = {
  income: 'Доход',
  expense: 'Расход',
};

/** Карточка счёта категории: открывается по клику на строку ОСВ. */
export function AccountCardModal({
  open,
  categoryId,
  categoryName,
  from,
  to,
  onClose,
}: AccountCardModalProps) {
  const query = useAccountCardQuery(categoryId, from, to, open);
  const data = query.data;

  const columns: TableColumnConfig<AccountCardEntry>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (entry) => <span className={styles.nowrap}>{formatDateRu(entry.date)}</span>,
    },
    {
      id: 'description',
      name: 'Операция',
      template: (entry) =>
        entry.description ? (
          <span>{entry.description}</span>
        ) : (
          <Tooltip content="Нет данных">
            <span className={styles.emptyCell} tabIndex={0} aria-label="Нет данных">
              —
            </span>
          </Tooltip>
        ),
    },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (entry) =>
        entry.counterpartyName ? (
          <span>{entry.counterpartyName}</span>
        ) : (
          <Tooltip content="Нет данных">
            <span className={styles.emptyCell} tabIndex={0} aria-label="Нет данных">
              —
            </span>
          </Tooltip>
        ),
    },
    {
      id: 'type',
      name: 'Тип',
      template: (entry) => TYPE_LABELS[entry.type],
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (entry) => <span className={styles.amount}>{formatKopecks(entry.amount)}</span>,
    },
    {
      id: 'runningBalance',
      name: 'Остаток',
      align: 'end',
      template: (entry) => (
        <span
          className={
            entry.runningBalance < 0 ? styles.amountDanger : styles.amount
          }
        >
          {formatKopecks(entry.runningBalance)}
        </span>
      ),
    },
  ];

  let body: React.ReactNode;
  if (query.isLoading) {
    body = <TableSkeleton rows={6} columns={5} label="Загрузка карточки счёта" />;
  } else if (query.isError) {
    body = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (!data) {
    body = (
      <EmptyState
        title="Нет данных"
        description="По категории не найдено операций"
      />
    );
  } else {
    body = (
      <div className={styles.stack}>
        <div className={styles.summaryGrid}>
          <div className={styles.summaryItem}>
            <Text variant="caption-2" color="secondary">
              Входящий остаток
            </Text>
            <span
              className={
                data.openingBalance < 0 ? styles.amountDanger : styles.amount
              }
            >
              {formatKopecks(data.openingBalance)}
            </span>
          </div>
          <div className={styles.summaryItem}>
            <Text variant="caption-2" color="secondary">
              Исходящий остаток
            </Text>
            <span
              className={
                data.closingBalance < 0 ? styles.amountDanger : styles.amount
              }
            >
              {formatKopecks(data.closingBalance)}
            </span>
          </div>
          <div className={styles.summaryItem}>
            <Text variant="caption-2" color="secondary">
              Операций
            </Text>
            <span className={styles.amount}>{data.entries.length}</span>
          </div>
        </div>

        <ReportWarnings warnings={data.warnings} qa="account-card-warnings" />

        {data.entries.length === 0 ? (
          <EmptyState
            title="Операций нет"
            description="За выбранный период движений по категории не было"
          />
        ) : (
          <div className={styles.tableScroll} data-qa="account-card-entries-scroll">
            <Table
              columns={columns}
              data={data.entries}
              getRowId={(entry) => String(entry.transactionId)}
              width="max"
              qa="account-card-entries"
            />
          </div>
        )}
      </div>
    );
  }

  return (
    <AppDialog
      open={open}
      onClose={onClose}
      title="Карточка счёта"
      subtitle={`${categoryName} · ${formatDateRu(from)} — ${formatDateRu(to)}`}
      variant="offcanvas"
      placement="right"
      width={560}
      titleId="account-card-title"
      qa="account-card-modal"
      closeLabel="Закрыть карточку счёта"
      footer={
        <Button view="normal" onClick={onClose} qa="account-card-close">
          Закрыть
        </Button>
      }
    >
      {body}
    </AppDialog>
  );
}
