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

import { useEffect, useMemo, useState } from 'react';
import {
  Button,
  DropdownMenu,
  Flex,
  Icon,
  Label,
  Select,
  Table,
  Text,
  TextInput,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowRight,
  Briefcase,
  Copy,
  EllipsisVertical,
  Magnifier,
  Person,
  Plus,
} from '@gravity-ui/icons';
import { useCounterpartiesQuery } from '../../features/counterparties/api/counterparties-api';
import {
  CounterpartiesEmpty,
  CounterpartyDuplicatesDialog,
  CounterpartyFormModal,
} from '../../features/counterparties/ui';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { useLegalEntityScopeStore } from '../../features/legal-entity/model/legal-entity-scope-store';
import { navigateToCounterparty } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import {
  ColumnsSettingsPopover,
  ContentCard,
  DataPagination,
  ErrorState,
  LegalEntityName,
  PageHeader,
  SectionLoader,
  useVisibleColumns,
  type ColumnOption,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import type { Counterparty } from '../../entities/counterparty';
import styles from './counterparties-page.module.css';

type CounterpartyRole = 'customer' | 'supplier';

const STATUS_META: Record<
  Counterparty['status'],
  { label: string; theme: 'success' | 'warning' | 'danger'; visible: boolean }
> = {
  active: { label: 'Активный', theme: 'success', visible: false },
  liquidating: { label: 'Ликвидируется', theme: 'warning', visible: true },
  liquidated: { label: 'Ликвидирован', theme: 'danger', visible: true },
  bankrupt: { label: 'Банкрот', theme: 'danger', visible: true },
};

const CORPORATE_PREFIXES = new Set([
  'ООО',
  'ОАО',
  'ЗАО',
  'ПАО',
  'АО',
  'НАО',
  'ГУП',
  'МУП',
  'ФГУП',
]);

function isCorporate(name: string): boolean {
  const first = name.trim().split(/\s+/)[0]?.toUpperCase().replace(/[«»"]/g, '') ?? '';
  return CORPORATE_PREFIXES.has(first);
}

const COUNTERPARTY_COLUMN_OPTIONS: ColumnOption[] = [
  { key: 'name', label: 'Наименование', required: true },
  { key: 'inn', label: 'ИНН' },
  { key: 'account', label: 'Счёт' },
  { key: 'syncedAt', label: 'Синхронизировано' },
  { key: 'legalEntityId', label: 'Юрлицо' },
  { key: 'responsible', label: 'Ответственный' },
  { key: 'actions', label: 'Действия', required: true },
];

const COUNTERPARTY_COLUMN_KEYS = COUNTERPARTY_COLUMN_OPTIONS.map((option) => option.key);
const COUNTERPARTY_REQUIRED_KEYS = COUNTERPARTY_COLUMN_OPTIONS
  .filter((option) => option.required === true)
  .map((option) => option.key);
const COUNTERPARTY_COLUMNS_STORAGE_KEY = 'finik.counterparties.visibleColumns';

/** Debounces a rapidly-typing search input into a stable query value. */
function useDebouncedValue<T>(value: T, delayMs: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(value), delayMs);
    return () => window.clearTimeout(timer);
  }, [value, delayMs]);
  return debounced;
}

function RowActions({ counterparty }: { counterparty: Counterparty }) {
  const items: DropdownMenuItem[] = [
    {
      text: 'Открыть карточку',
      iconStart: <ArrowRight width={16} height={16} />,
      action: () => navigateToCounterparty(counterparty.id),
    },
  ];

  return (
    <span
      className={styles.actions}
      onClick={(event) => event.stopPropagation()}
      onPointerDown={(event) => event.stopPropagation()}
    >
      <DropdownMenu
        aria-label={`Действия с контрагентом ${counterparty.name}`}
        icon={<EllipsisVertical width={16} height={16} />}
        size="m"
        items={items}
      />
    </span>
  );
}

/** Список контрагентов (GET /counterparties). */
export function CounterpartiesPage() {
  const [inputValue, setInputValue] = useState('');
  const search = useDebouncedValue(inputValue.trim(), 300);
  const [role, setRole] = useState<CounterpartyRole | null>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [duplicatesOpen, setDuplicatesOpen] = useState(false);
  const canManage = useAuthStore((s) => s.grants.settings === true);
  const paging = usePageState(25);
  const resetPaging = paging.reset;
  const legalEntityId = useLegalEntityScopeStore((s) => s.legalEntityId);

  useEffect(() => {
    resetPaging();
  }, [search, role, resetPaging]);

  const counterpartiesQuery = useCounterpartiesQuery({ search, role, legalEntityId, ...paging.params });
  const items = counterpartiesQuery.data?.items ?? [];
  const legalEntityNames = useLegalEntityNameMap(
    items
      .map((item) => item.legalEntityId)
      .filter((id): id is number => id !== null),
  );
  const showSynced = items.some((item) => item.syncedAt !== null);
  const showLegalEntity = items.some((item) => item.legalEntityId !== null);

  const {
    visibleColumns,
    setVisibleColumns,
    reset: resetColumns,
    isVisible,
  } = useVisibleColumns(
    COUNTERPARTY_COLUMN_KEYS,
    COUNTERPARTY_REQUIRED_KEYS,
    COUNTERPARTY_COLUMNS_STORAGE_KEY,
  );

  const columns = useMemo<Array<TableColumnConfig<Counterparty>>>(() => {
    const result: Array<TableColumnConfig<Counterparty>> = [
      {
        id: 'name',
        name: 'Наименование',
        template: (counterparty) => {
          const status = STATUS_META[counterparty.status];
          return (
            <Flex alignItems="center" gap="2" className={styles.nameCell}>
              <span className={styles.typeIcon} aria-hidden>
                <Icon
                  data={isCorporate(counterparty.name) ? Briefcase : Person}
                  size={16}
                />
              </span>
              <span className={styles.name}>{counterparty.name}</span>
              {status.visible ? (
                <Label size="s" theme={status.theme}>
                  {status.label}
                </Label>
              ) : null}
            </Flex>
          );
        },
      },
    ];

    if (isVisible('inn')) {
      result.push({
        id: 'inn',
        name: 'ИНН',
        className: styles.hideNarrow,
        template: (counterparty) =>
          counterparty.inn ? (
            <Text variant="code-2">{counterparty.inn}</Text>
          ) : (
            <Text color="secondary">—</Text>
          ),
      });
    }

    if (isVisible('account')) {
      result.push({
        id: 'account',
        name: 'Счёт',
        className: styles.hideNarrow,
        template: (counterparty) =>
          counterparty.accountNumber ? (
            <Text variant="code-2" className={styles.account}>
              {counterparty.accountNumber}
            </Text>
          ) : (
            <Text color="secondary">—</Text>
          ),
      });
    }

    if (showSynced && isVisible('syncedAt')) {
      result.push({
        id: 'syncedAt',
        name: 'Синхронизировано',
        template: (counterparty) =>
          counterparty.syncedAt ? (
            <Flex alignItems="center" gap="2">
              <Label size="s" theme="success">
                Да
              </Label>
              <Text variant="caption-2" color="secondary">
                {formatDateRu(counterparty.syncedAt.slice(0, 10))}
              </Text>
            </Flex>
          ) : null,
      });
    }

    if (showLegalEntity && isVisible('legalEntityId')) {
      result.push({
        id: 'legalEntityId',
        name: 'Юрлицо',
        template: (counterparty) => (
          <LegalEntityName
            legalEntityId={counterparty.legalEntityId}
            name={
              counterparty.legalEntityId === null
                ? null
                : legalEntityNames.get(counterparty.legalEntityId)
            }
          />
        ),
      });
    }

    if (isVisible('responsible')) {
      result.push({
        id: 'responsible',
        name: 'Ответственный',
        template: (counterparty) =>
          counterparty.isAvailableForAll ? (
            <Label size="xs" theme="info">
              Доступен для всех
            </Label>
          ) : counterparty.responsibleUserName ? (
            <Text>{counterparty.responsibleUserName}</Text>
          ) : (
            <Text color="secondary">Не назначен</Text>
          ),
      });
    }

    result.push({
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      width: 56,
      template: (counterparty) => <RowActions counterparty={counterparty} />,
    });

    return result;
  }, [showLegalEntity, showSynced, isVisible, legalEntityNames]);

  const hasFilters = search !== '' || role !== null;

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
  } else if (items.length === 0) {
    content = <CounterpartiesEmpty filtered={hasFilters} onCreate={() => setCreateOpen(true)} />;
  } else {
    content = (
      <>
        <div className={styles.tableWrap}>
          <Table
            columns={columns}
            data={items}
            onRowClick={(counterparty) => navigateToCounterparty(counterparty.id)}
            getRowId={(counterparty) => String(counterparty.id)}
            width="max"
            qa="counterparties-table"
          />
        </div>
        <div className={styles.tableFooter}>
          <DataPagination page={counterpartiesQuery.data} onPageChange={paging.onPageChange} />
        </div>
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Контрагенты"
        subtitle="Справочник контрагентов"
        actions={
          <>
            <Button
              view="action"
              onClick={() => setCreateOpen(true)}
              qa="counterparty-create-button"
            >
              <Plus width={16} height={16} aria-hidden />
              Новый контрагент
            </Button>
            {canManage ? (
              <Button
                view="outlined"
                onClick={() => setDuplicatesOpen(true)}
                qa="counterparty-duplicates-button"
              >
                <Copy width={16} height={16} aria-hidden />
                Дубли и обогащение
              </Button>
            ) : null}
          </>
        }
      />

      <div className={styles.toolbar}>
        <div className={styles.search}>
          <TextInput
            size="m"
            placeholder="Название, ИНН или счёт"
            value={inputValue}
            onUpdate={setInputValue}
            hasClear
            startContent={<Icon data={Magnifier} size={16} />}
            aria-label="Поиск по контрагентам"
            qa="counterparty-search"
          />
        </div>
        <Select
          width={220}
          value={[role ?? 'all']}
          onUpdate={(values) => {
            const next = values[0] ?? 'all';
            setRole(next === 'all' ? null : (next as CounterpartyRole));
          }}
          options={[
            { value: 'all', content: 'Все роли' },
            { value: 'customer', content: 'Покупатель' },
            { value: 'supplier', content: 'Поставщик' },
          ]}
          aria-label="Роль контрагента"
          qa="counterparty-role-filter"
        />
        <ColumnsSettingsPopover
          columns={COUNTERPARTY_COLUMN_OPTIONS}
          visibleColumns={visibleColumns}
          onChange={setVisibleColumns}
          onReset={resetColumns}
          qa="counterparties-columns-settings"
        />
      </div>

      <ContentCard className={styles.tableCard} ariaLabel="Список контрагентов">
        {content}
      </ContentCard>

      <CounterpartyFormModal key={legalEntityId ?? 'all'} open={createOpen} onClose={() => setCreateOpen(false)} />
      {duplicatesOpen ? (
        <CounterpartyDuplicatesDialog open onClose={() => setDuplicatesOpen(false)} />
      ) : null}
    </div>
  );
}
