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
import { Button, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft, ArrowRight, Plus } from '@gravity-ui/icons';
import { useCounterpartiesQuery } from '../../features/counterparties/api/counterparties-api';
import { CounterpartyFormModal } from '../../features/counterparties/ui/counterparty-form-modal';
import { navigateToCounterparty } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { ContentCard, EmptyState, ErrorState, FilterBar, PageHeader, SectionLoader } from '../../shared/ui';
import type { Counterparty } from '../../entities/counterparty';
import styles from './counterparties-page.module.css';

const PAGE_SIZE = 25;

/** Debounces a rapidly-typing search input into a stable query value. */
function useDebouncedValue<T>(value: T, delayMs: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}

/** Список контрагентов (GET /counterparties). */
export function CounterpartiesPage() {
  const [inputValue, setInputValue] = useState('');
  const search = useDebouncedValue(inputValue.trim(), 300);
  const [offset, setOffset] = useState(0);
  const [createOpen, setCreateOpen] = useState(false);

  const counterpartiesQuery = useCounterpartiesQuery({ search, limit: PAGE_SIZE, offset });

  const hasNext = (counterpartiesQuery.data?.length ?? 0) === PAGE_SIZE;

  const columns: TableColumnConfig<Counterparty>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (counterparty) => (
        <span className={styles.name}>{counterparty.name}</span>
      ),
    },
    {
      id: 'inn',
      name: 'ИНН',
      template: (counterparty) => counterparty.inn ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'account',
      name: 'Счёт',
      template: (counterparty) => counterparty.accountNumber ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'syncedAt',
      name: 'Синхронизировано',
      template: (counterparty) => (
        <span className={styles.synced}>
          {counterparty.syncedAt ? formatDateRu(counterparty.syncedAt.slice(0, 10)) : '—'}
        </span>
      ),
    },
  ];

  const open = (counterparty: Counterparty) => {
    navigateToCounterparty(counterparty.id);
  };

  let content: React.ReactNode;
  if (counterpartiesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (counterpartiesQuery.isError) {
    content = (
      <ErrorState
        message={counterpartiesQuery.error.message}
        onRetry={() => void counterpartiesQuery.refetch()}
      />
    );
  } else if (!counterpartiesQuery.data || counterpartiesQuery.data.length === 0) {
    content = (
      <EmptyState
        title={search ? 'Ничего не найдено' : 'Контрагентов пока нет'}
        description={
          search ? 'Измените поисковый запрос' : 'Создайте контрагента вручную или синхронизируйте выписки'
        }
      />
    );
  } else {
    content = (
      <Table
        columns={columns}
        data={counterpartiesQuery.data}
        onRowClick={(counterparty) => open(counterparty)}
        getRowId={(counterparty) => String(counterparty.id)}
        width="max"
        qa="counterparties-table"
      />
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Контрагенты"
        subtitle="Справочник контрагентов"
        actions={
          <>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="counterparty-create-button">
              <Plus width={16} height={16} aria-hidden />
              Новый контрагент
            </Button>
            <TextInput
              label="Поиск"
              placeholder="Название, ИНН или счёт"
              value={inputValue}
              onUpdate={setInputValue}
              hasClear
              qa="counterparty-search"
            />
          </>
        }
      />

      <ContentCard className={styles.tableCard} ariaLabel="Список контрагентов">
        {content}
      </ContentCard>

      {counterpartiesQuery.data && counterpartiesQuery.data.length > 0 ? (
        <FilterBar>
          <Button
            disabled={offset === 0}
            onClick={() => setOffset((value) => Math.max(0, value - PAGE_SIZE))}
          >
            <ArrowLeft width={16} height={16} aria-hidden />
            Назад
          </Button>
          <Button view="outlined" disabled={!hasNext} onClick={() => setOffset((value) => value + PAGE_SIZE)}>
            Далее
            <ArrowRight width={16} height={16} aria-hidden />
          </Button>
        </FilterBar>
      ) : null}

      <CounterpartyFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
    </div>
  );
}