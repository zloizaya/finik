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

import { useEffect, useMemo, useState, type ReactNode } from 'react';
import {
  Button,
  Checkbox,
  DropdownMenu,
  Select,
  Table,
  Text,
  TextInput,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { Eye, ShoppingCart } from '@gravity-ui/icons';
import type { PurchaseBatch, PurchaseBatchStatus } from '../../entities/purchase-batch';
import {
  PURCHASE_BATCH_STATUS_LABELS,
  PURCHASE_BATCH_STATUS_THEMES,
} from '../../entities/purchase-batch';
import type {
  PurchaseRequest,
  PurchaseRequestStatus,
} from '../../entities/purchase-request';
import {
  PURCHASE_PRIORITY_LABELS,
  PURCHASE_PRIORITY_THEMES,
} from '../../entities/purchase-request';
import {
  usePurchaseRequestsQuery,
} from '../../features/purchase-requests/api/purchase-request-api';
import { usePurchaseBatchesQuery } from '../../features/procurement/api/purchase-batch-api';
import { CreateBatchModal } from '../../features/procurement/ui/create-batch-modal';
import { navigateToProcurementBatch, navigateToPurchaseRequest } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { usePageState } from '../../shared/lib/use-pagination';
import { isInteractiveRowClick } from '../../shared/lib/table';
import {
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  PageHeader,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  ResponsiveFilters,
  StatusLabel,
  TableSkeleton,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './procurement-page.module.css';

type ProcurementTab = 'requests' | 'batches';
type RequestStatusFilter = Extract<PurchaseRequestStatus, 'approved' | 'in_procurement'>;
type BatchStatusFilter = 'all' | PurchaseBatchStatus;

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'requests', title: 'Заявки к закупке' },
  { id: 'batches', title: 'Партии' },
];

const BATCH_STATUSES: BatchStatusFilter[] = [
  'all',
  'draft',
  'pdf_generated',
  'sent',
  'closed',
  'cancelled',
];

export function ProcurementPage() {
  const canCreateBatch = usePermission(PERMISSIONS.purchaseBatchCreate);
  const [tab, setTab] = useState<ProcurementTab>('requests');

  const [requestStatus, setRequestStatus] = useState<RequestStatusFilter>('approved');
  const [requestSearchDraft, setRequestSearchDraft] = useState<string | null>(null);
  const [requestSearch, setRequestSearch] = useState('');
  const requestPaging = usePageState();
  const resetRequestPaging = requestPaging.reset;
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [batchOpen, setBatchOpen] = useState(false);

  const [batchStatus, setBatchStatus] = useState<BatchStatusFilter>('all');
  const [batchSearchDraft, setBatchSearchDraft] = useState<string | null>(null);
  const [batchSearch, setBatchSearch] = useState('');
  const batchPaging = usePageState();
  const resetBatchPaging = batchPaging.reset;

  const requestSearchInput = requestSearchDraft ?? requestSearch;
  const batchSearchInput = batchSearchDraft ?? batchSearch;

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const value = requestSearchInput.trim();
      if (value !== requestSearch) {
        setRequestSearch(value);
        setSelectedIds([]);
        resetRequestPaging();
      }
    }, 300);
    return () => window.clearTimeout(timer);
  }, [requestSearchInput, requestSearch, resetRequestPaging]);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const value = batchSearchInput.trim();
      if (value !== batchSearch) {
        setBatchSearch(value);
        resetBatchPaging();
      }
    }, 300);
    return () => window.clearTimeout(timer);
  }, [batchSearchInput, batchSearch, resetBatchPaging]);

  const requestsQuery = usePurchaseRequestsQuery(
    {
      status: requestStatus,
      search: requestSearch || undefined,
      page: requestPaging.page,
      perPage: requestPaging.perPage,
    },
    tab === 'requests',
  );

  const batchesQuery = usePurchaseBatchesQuery(
    {
      status: batchStatus === 'all' ? null : batchStatus,
      search: batchSearch || undefined,
      page: batchPaging.page,
      perPage: batchPaging.perPage,
    },
    tab === 'batches',
  );

  const requests = useMemo(() => requestsQuery.data?.items ?? [], [requestsQuery.data?.items]);
  const batches = useMemo(() => batchesQuery.data?.items ?? [], [batchesQuery.data?.items]);

  const pageIds = requests.map((request) => request.id);
  const allPageSelected =
    pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));

  const toggleRequest = (id: number, selected: boolean) => {
    setSelectedIds((current) =>
      selected
        ? current.includes(id)
          ? current
          : [...current, id]
        : current.filter((value) => value !== id),
    );
  };

  const togglePage = (selected: boolean) => {
    setSelectedIds((current) => {
      if (selected) {
        return Array.from(new Set([...current, ...pageIds]));
      }
      return current.filter((id) => !pageIds.includes(id));
    });
  };

  const resetRequestFilters = () => {
    setRequestStatus('approved');
    setRequestSearchDraft('');
    setRequestSearch('');
    setSelectedIds([]);
    resetRequestPaging();
  };

  const resetBatchFilters = () => {
    setBatchStatus('all');
    setBatchSearchDraft('');
    setBatchSearch('');
    resetBatchPaging();
  };

  const requestActions = (request: PurchaseRequest): DropdownMenuItem[] => [
    {
      text: 'Открыть заявку',
      iconStart: <Eye width={16} height={16} aria-hidden />,
      action: () => navigateToPurchaseRequest(request.id),
    },
  ];

  const batchActions = (batch: PurchaseBatch): DropdownMenuItem[] => [
    {
      text: 'Открыть партию',
      iconStart: <Eye width={16} height={16} aria-hidden />,
      action: () => navigateToProcurementBatch(batch.id),
    },
  ];

  const actionSwitcher = (label: string) => (
    <Button view="flat" size="s" aria-label={label}>
      <Button.Icon>
        <Eye width={16} height={16} aria-hidden />
      </Button.Icon>
    </Button>
  );

  const selectColumn: TableColumnConfig<PurchaseRequest> = {
    id: 'select',
    name: () => (
      <Checkbox
        checked={allPageSelected}
        onUpdate={togglePage}
        aria-label="Выбрать все заявки на странице"
        qa="procurement-select-page"
      />
    ),
    width: 44,
    template: (request) => (
      <Checkbox
        checked={selectedIds.includes(request.id)}
        onUpdate={(checked) => toggleRequest(request.id, checked)}
        aria-label={`Выбрать заявку ${request.number}`}
        qa={`procurement-select-request-${request.id}`}
      />
    ),
  };

  const requestColumns: TableColumnConfig<PurchaseRequest>[] = [
    ...(canCreateBatch ? [selectColumn] : []),
    {
      id: 'number',
      name: 'Номер',
      width: '18%',
      template: (request) => <span className={styles.number}>{request.number}</span>,
    },
    {
      id: 'priority',
      name: 'Приоритет',
      width: '12%',
      template: (request) => (
        <StatusLabel theme={PURCHASE_PRIORITY_THEMES[request.priority]}>
          {PURCHASE_PRIORITY_LABELS[request.priority]}
        </StatusLabel>
      ),
    },
    {
      id: 'author',
      name: 'Автор',
      width: '20%',
      template: (request) => request.requestedByName ?? '—',
    },
    {
      id: 'createdAt',
      name: 'Создана',
      width: '12%',
      template: (request) => formatDateRu(request.createdAt),
    },
    {
      id: 'total',
      name: 'Сумма',
      align: 'end',
      width: '16%',
      template: (request) => (
        <span className={styles.amount}>{formatKopecks(request.totalAmount, request.currency)}</span>
      ),
    },
    {
      id: 'actions',
      name: '',
      width: 60,
      align: 'end',
      sticky: 'end',
      template: (request) => (
        <DropdownMenu
          items={requestActions(request)}
          size="s"
          switcher={actionSwitcher(`Действия с заявкой ${request.number}`)}
        />
      ),
    },
  ];

  const batchColumns: TableColumnConfig<PurchaseBatch>[] = [
    {
      id: 'number',
      name: 'Номер',
      width: '16%',
      template: (batch) => <span className={styles.number}>{batch.number}</span>,
    },
    {
      id: 'kind',
      name: 'Вид',
      width: '14%',
      template: (batch) => batch.kindLabel,
    },
    {
      id: 'status',
      name: 'Статус',
      width: '14%',
      template: (batch) => (
        <StatusLabel theme={PURCHASE_BATCH_STATUS_THEMES[batch.status]}>
          {batch.statusLabel}
        </StatusLabel>
      ),
    },
    {
      id: 'warehouse',
      name: 'Склад',
      width: '16%',
      template: (batch) => batch.warehouseName ?? '—',
    },
    {
      id: 'date',
      name: 'Желаемая дата',
      width: '12%',
      template: (batch) => (batch.desiredDate ? formatDateRu(batch.desiredDate) : '—'),
    },
    {
      id: 'supplier',
      name: 'Поставщик',
      width: '14%',
      template: (batch) => batch.supplierName ?? '—',
    },
    {
      id: 'total',
      name: 'Сумма',
      align: 'end',
      width: '12%',
      template: (batch) => <NumberCell value={formatKopecks(batch.totalAmount, batch.currency)} />,
    },
    {
      id: 'actions',
      name: '',
      width: 60,
      align: 'end',
      sticky: 'end',
      template: (batch) => (
        <DropdownMenu
          items={batchActions(batch)}
          size="s"
          switcher={actionSwitcher(`Действия с партией ${batch.number}`)}
        />
      ),
    },
  ];

  let content: ReactNode;

  if (tab === 'requests') {
    if (requestsQuery.isLoading) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки к закупке">
          <TableSkeleton rows={8} columns={7} label="Загрузка заявок к закупке" />
        </ContentCard>
      );
    } else if (requestsQuery.isError) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки к закупке">
          <ErrorState
            message="Не удалось загрузить заявки к закупке. Повторите попытку."
            onRetry={() => void requestsQuery.refetch()}
          />
        </ContentCard>
      );
    } else if (requests.length === 0) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки к закупке">
          <EmptyState
            title="Заявок к закупке нет"
            description={
              requestStatus === 'approved'
                ? 'Согласованные заявки появятся здесь'
                : 'Нет заявок с частичной закупкой'
            }
          />
        </ContentCard>
      );
    } else {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки к закупке">
          <div className={tableStyles.tableOnly}>
            <Table
              columns={requestColumns}
              data={requests}
              getRowId={(request) => String(request.id)}
              width="max"
              qa="procurement-requests-table"
              aria-label="Заявки к закупке"
              onRowClick={(request, _index, event) => {
                if (!isInteractiveRowClick(event)) navigateToPurchaseRequest(request.id);
              }}
            />
          </div>
          <DataCardList label="Заявки к закупке" busy={requestsQuery.isFetching}>
            {requests.map((request) => (
              <DataCard
                key={request.id}
                title={request.number}
                subtitle={request.requestedByName ?? undefined}
                badge={
                  <StatusLabel theme={PURCHASE_PRIORITY_THEMES[request.priority]}>
                    {PURCHASE_PRIORITY_LABELS[request.priority]}
                  </StatusLabel>
                }
                actions={
                  canCreateBatch ? (
                    <Checkbox
                      checked={selectedIds.includes(request.id)}
                      onUpdate={(checked) => toggleRequest(request.id, checked)}
                      aria-label={`Выбрать заявку ${request.number}`}
                    />
                  ) : undefined
                }
                onClick={() => navigateToPurchaseRequest(request.id)}
                ariaLabel={`Заявка к закупке ${request.number}`}
              >
                <DataCardRow label="Создана">{formatDateRu(request.createdAt)}</DataCardRow>
                <DataCardRow label="Сумма">
                  {formatKopecks(request.totalAmount, request.currency)}
                </DataCardRow>
              </DataCard>
            ))}
          </DataCardList>
          <DataPagination
            page={requestsQuery.data}
            onPageChange={(page, perPage) => requestPaging.onPageChange(page, perPage)}
          />
        </ContentCard>
      );
    }
  } else if (batchesQuery.isLoading) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Партии закупок">
        <TableSkeleton rows={8} columns={8} label="Загрузка партий закупок" />
      </ContentCard>
    );
  } else if (batchesQuery.isError) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Партии закупок">
        <ErrorState
          message="Не удалось загрузить партии закупок. Повторите попытку."
          onRetry={() => void batchesQuery.refetch()}
        />
      </ContentCard>
    );
  } else if (batches.length === 0) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Партии закупок">
        <EmptyState
          title="Партий пока нет"
          description="Выберите согласованные заявки и сформируйте первую партию"
          action={
            <Button view="action" onClick={() => setTab('requests')}>
              К заявкам
            </Button>
          }
        />
      </ContentCard>
    );
  } else {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Партии закупок">
        <div className={tableStyles.tableOnly}>
          <Table
            columns={batchColumns}
            data={batches}
            getRowId={(batch) => String(batch.id)}
            width="max"
            qa="procurement-batches-table"
            aria-label="Партии закупок"
            onRowClick={(batch, _index, event) => {
              if (!isInteractiveRowClick(event)) navigateToProcurementBatch(batch.id);
            }}
          />
        </div>
        <DataCardList label="Партии закупок" busy={batchesQuery.isFetching}>
          {batches.map((batch) => (
            <DataCard
              key={batch.id}
              title={batch.number}
              subtitle={`${batch.kindLabel} · ${batch.warehouseName ?? 'Без склада'}`}
              badge={
                <StatusLabel theme={PURCHASE_BATCH_STATUS_THEMES[batch.status]}>
                  {batch.statusLabel}
                </StatusLabel>
              }
              onClick={() => navigateToProcurementBatch(batch.id)}
              ariaLabel={`Партия ${batch.number}`}
            >
              <DataCardRow label="Желаемая дата">
                {batch.desiredDate ? formatDateRu(batch.desiredDate) : '—'}
              </DataCardRow>
              <DataCardRow label="Поставщик">{batch.supplierName ?? '—'}</DataCardRow>
              <DataCardRow label="Сумма">
                {formatKopecks(batch.totalAmount, batch.currency)}
              </DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
        <DataPagination
          page={batchesQuery.data}
          onPageChange={(page, perPage) => batchPaging.onPageChange(page, perPage)}
        />
      </ContentCard>
    );
  }

  const activeFilterCount =
    tab === 'requests'
      ? (requestStatus !== 'approved' ? 1 : 0) + (requestSearch !== '' ? 1 : 0)
      : (batchStatus !== 'all' ? 1 : 0) + (batchSearch !== '' ? 1 : 0);

  return (
    <div className={styles.page} data-qa="procurement-page">
      <PageHeader
        title="Закупки"
        subtitle="Согласованные заявки, партии закупок и запросы предложений"
        actions={
          tab === 'requests' && canCreateBatch ? (
            <Button
              view="action"
              onClick={() => setBatchOpen(true)}
              disabled={selectedIds.length === 0}
              qa="purchase-batch-create-button"
            >
              <Button.Icon>
                <ShoppingCart width={16} height={16} aria-hidden />
              </Button.Icon>
              Сформировать закупку
              {selectedIds.length > 0 ? ` (${selectedIds.length})` : ''}
            </Button>
          ) : undefined
        }
      />

      <Tabs
        size="m"
        activeTab={tab}
        items={TAB_ITEMS}
        onSelectTab={(tabId) => setTab(tabId as ProcurementTab)}
        qa="procurement-tabs"
      />

      {tab === 'requests' ? (
        <>
          <ResponsiveFilters activeCount={activeFilterCount} onReset={resetRequestFilters}>
            <Select
              label="Статус заявки"
              width={220}
              value={[requestStatus]}
              onUpdate={(value) => {
                setRequestStatus((value[0] as RequestStatusFilter) ?? 'approved');
                setSelectedIds([]);
                resetRequestPaging();
              }}
              options={[
                { value: 'approved', content: 'Согласованы' },
                { value: 'in_procurement', content: 'В закупке (частично)' },
              ]}
              qa="procurement-request-status"
            />
            <TextInput
              label="Поиск"
              placeholder="Номер или обоснование"
              value={requestSearchInput}
              onUpdate={setRequestSearchDraft}
              onBlur={() => {
                const value = requestSearchInput.trim();
                if (value !== requestSearch) {
                  setRequestSearch(value);
                  setSelectedIds([]);
                  resetRequestPaging();
                }
                setRequestSearchDraft(null);
              }}
              hasClear
              qa="procurement-request-search"
            />
            {canCreateBatch && selectedIds.length > 0 ? (
              <Button view="flat" onClick={() => setSelectedIds([])}>
                Снять выбор ({selectedIds.length})
              </Button>
            ) : null}
          </ResponsiveFilters>
          {canCreateBatch ? (
            <Text variant="caption-2" color="secondary" className={styles.hint}>
              Отметьте одну или несколько заявок и сформируйте из их позиций партию закупки.
            </Text>
          ) : null}
        </>
      ) : (
        <ResponsiveFilters activeCount={activeFilterCount} onReset={resetBatchFilters}>
          <Select
            label="Статус партии"
            width={240}
            value={[batchStatus]}
            onUpdate={(value) => {
              setBatchStatus((value[0] as BatchStatusFilter) ?? 'all');
              resetBatchPaging();
            }}
            options={BATCH_STATUSES.map((status) => ({
              value: status,
              content: status === 'all' ? 'Все партии' : PURCHASE_BATCH_STATUS_LABELS[status],
            }))}
            qa="procurement-batch-status"
          />
          <TextInput
            label="Поиск"
            placeholder="Номер или примечание"
            value={batchSearchInput}
            onUpdate={setBatchSearchDraft}
            onBlur={() => {
              const value = batchSearchInput.trim();
              if (value !== batchSearch) {
                setBatchSearch(value);
                resetBatchPaging();
              }
              setBatchSearchDraft(null);
            }}
            hasClear
            qa="procurement-batch-search"
          />
        </ResponsiveFilters>
      )}

      {content}

      {canCreateBatch ? (
        <CreateBatchModal
          open={batchOpen}
          requestIds={selectedIds}
          onClose={() => setBatchOpen(false)}
          onCreated={(id) => navigateToProcurementBatch(id)}
        />
      ) : null}
    </div>
  );
}
