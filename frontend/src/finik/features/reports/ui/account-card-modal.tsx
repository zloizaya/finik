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

import { Table, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { EmptyState, ErrorState, ReportWarnings, SectionLoader } from '../../../shared/ui';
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

  const columns: TableColumnConfig<AccountCardEntry>[] = [
    { id: 'date', name: 'Дата', template: (entry) => formatDateRu(entry.date) },
    {
      id: 'description',
      name: 'Операция',
      template: (entry) => entry.description ?? 'без описания',
    },
    {
      id: 'counterparty',
      name: 'Контрагент',
      template: (entry) => entry.counterpartyName ?? '—',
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
      template: (entry) => formatKopecks(entry.amount),
    },
    {
      id: 'runningBalance',
      name: 'Остаток',
      align: 'end',
      template: (entry) => formatKopecks(entry.runningBalance),
    },
  ];

  let body: React.ReactNode;
  if (query.isLoading) {
    body = <SectionLoader />;
  } else if (query.isError) {
    body = <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;
  } else if (!query.data) {
    body = <EmptyState title="Нет данных" description="По категории не найдено операций" />;
  } else {
    const data = query.data;
    body = (
      <div className={styles.stack}>
        <div className={styles.summary}>
          <Text variant="body-2" color="secondary">
            Период: {formatDateRu(from)} — {formatDateRu(to)}
          </Text>
          <Text variant="body-2">
            Входящий остаток: <span className={styles.amount}>{formatKopecks(data.openingBalance)}</span>
          </Text>
          <Text variant="body-2">
            Исходящий остаток: <span className={styles.amount}>{formatKopecks(data.closingBalance)}</span>
          </Text>
        </div>

        <ReportWarnings warnings={data.warnings} qa="account-card-warnings" />

        {data.entries.length === 0 ? (
          <EmptyState title="Операций нет" description="За выбранный период движений по категории не было" />
        ) : (
          <Table
            columns={columns}
            data={data.entries}
            getRowId={(entry) => String(entry.transactionId)}
            width="max"
            qa="account-card-entries"
          />
        )}
      </div>
    );
  }

  return (
    <Dialog open={open} onClose={onClose} aria-labelledby="account-card-title" qa="account-card-modal">
      <Dialog.Header id="account-card-title" caption={`Карточка счёта: ${categoryName}`} />
      <Dialog.Body>{body}</Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} textButtonCancel="Закрыть" />
    </Dialog>
  );
}
