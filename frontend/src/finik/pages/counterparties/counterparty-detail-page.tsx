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

import { useEffect, useState } from 'react';
import { Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft } from '@gravity-ui/icons';
import {
  useCounterpartyQuery,
  useCounterpartyTransactionsQuery,
} from '../../features/counterparties/api/counterparties-api';
import { currentCounterpartyId, navigate } from '../../app/router';
import { ApiError } from '../../shared/api/http-client';
import { formatDateRu } from '../../shared/lib/date';
import { formatSignedKopecks } from '../../shared/lib/money';
import { ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import type { Counterparty } from '../../entities/counterparty';
import type { Transaction, TransactionType } from '../../entities/transaction';
import styles from './counterparty-detail-page.module.css';

const TYPE_META: Record<TransactionType, { label: string; theme: 'success' | 'danger' | 'info' }> = {
  income: { label: 'Доход', theme: 'success' },
  expense: { label: 'Расход', theme: 'danger' },
  transfer: { label: 'Перевод', theme: 'info' },
};

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{value}</span>
    </div>
  );
}

/** Детальный просмотр контрагента и связанных с ним транзакций. */
export function CounterpartyDetailPage() {
  // re-render on every hash change so the id follows the current address bar
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentCounterpartyId();

  const counterpartyQuery = useCounterpartyQuery(id);
  const transactionsQuery = useCounterpartyTransactionsQuery(id);

  const counterparty = counterpartyQuery.data;

  const transactionsColumns: TableColumnConfig<Transaction>[] = [
    {
      id: 'date',
      name: 'Дата',
      template: (transaction) => <span className={styles.date}>{formatDateRu(transaction.date)}</span>,
    },
    {
      id: 'type',
      name: 'Тип',
      template: (transaction) => (
        <Label size="xs" theme={TYPE_META[transaction.type].theme}>
          {TYPE_META[transaction.type].label}
        </Label>
      ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (transaction) => (
        <span className={styles.amount}>{formatSignedKopecks(transaction.amount, transaction.type)}</span>
      ),
    },
    {
      id: 'wallet',
      name: 'Кошелёк',
      template: (transaction) => transaction.walletName,
    },
    {
      id: 'category',
      name: 'Категория',
      template: (transaction) => transaction.categoryName ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'description',
      name: 'Описание',
      template: (transaction) => transaction.description ?? <Text color="secondary">—</Text>,
    },
  ];

  let transactionsContent: React.ReactNode;
  if (transactionsQuery.isLoading) {
    transactionsContent = <SectionLoader />;
  } else if (transactionsQuery.isError) {
    transactionsContent = (
      <ErrorState message={transactionsQuery.error.message} onRetry={() => void transactionsQuery.refetch()} />
    );
  } else if (!transactionsQuery.data || transactionsQuery.data.length === 0) {
    transactionsContent = (
      <EmptyState title="Транзакций пока нет" description="По контрагенту пока не было операций" />
    );
  } else {
    transactionsContent = (
      <Table
        columns={transactionsColumns}
        data={transactionsQuery.data}
        getRowId={(transaction) => String(transaction.id)}
        width="max"
        qa="counterparty-transactions-table"
      />
    );
  }

  let body: React.ReactNode;
  if (id === null) {
    body = (
      <ErrorState message="Некорректный идентификатор контрагента" onRetry={() => navigate('counterparties')} />
    );
  } else if (counterpartyQuery.isLoading) {
    body = <SectionLoader />;
  } else if (counterpartyQuery.isError) {
    body = (
      <ErrorState
        message={
          counterpartyQuery.error instanceof ApiError && counterpartyQuery.error.status === 404
            ? 'Контрагент не найден в справочнике'
            : counterpartyQuery.error.message
        }
        onRetry={() => void counterpartyQuery.refetch()}
      />
    );
  } else if (!counterparty) {
    body = <SectionLoader />;
  } else {
    body = (
      <div className={styles.details}>
        <ContentCard className={styles.fieldsCard} ariaLabel="Реквизиты контрагента">
          <div className={styles.fieldsGrid}>
            <Field label="ИНН" value={counterparty.inn ?? '—'} />
            <Field label="КПП" value={counterparty.kpp ?? '—'} />
            <Field label="ОГРН" value={counterparty.ogrn ?? '—'} />
            <Field label="Расчётный счёт" value={counterparty.accountNumber ?? '—'} />
            <Field label="Банк" value={counterparty.bankName ?? '—'} />
            <Field label="БИК" value={counterparty.bik ?? '—'} />
            <Field label="Корр. счёт банка" value={counterparty.correspondentAccount ?? '—'} />
            <Field
              label="Внешний ID (Sber)"
              value={counterparty.externalId ?? <Text color="secondary">—</Text>}
            />
            <Field
              label="Синхронизировано"
              value={counterparty.syncedAt ? formatDateRu(counterparty.syncedAt.slice(0, 10)) : <Text color="secondary">—</Text>}
            />
          </div>
        </ContentCard>

        <ContentCard className={styles.tableCard} ariaLabel="Транзакции контрагента">
          {transactionsContent}
        </ContentCard>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title={counterparty ? counterparty.name : 'Контрагент'}
        subtitle={counterparty ? `ИНН ${counterparty.inn ?? '—'}` : 'Детали контрагента'}
        actions={
          <button type="button" className={styles.back} onClick={() => navigate('counterparties')}>
            <ArrowLeft width={16} height={16} aria-hidden />
            К списку
          </button>
        }
      />
      {body}
    </div>
  );
}