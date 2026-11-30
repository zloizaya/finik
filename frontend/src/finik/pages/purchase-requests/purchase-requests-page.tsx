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
  Table,
  Text,
  TextInput,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { EllipsisVertical, Eye, Plus, TrashBin } from '@gravity-ui/icons';
import type { PurchaseRequest, PurchaseRequestStatus } from '../../entities/purchase-request';
import {
  PURCHASE_PRIORITY_LABELS,
  PURCHASE_PRIORITY_THEMES,
  PURCHASE_REQUEST_STATUS_LABELS,
  PURCHASE_REQUEST_STATUS_THEMES,
} from '../../entities/purchase-request';
import {
  useCancelPurchaseRequestMutation,
  usePurchaseRequestApprovalQueueQuery,
  usePurchaseRequestsQuery,
} from '../../features/purchase-requests/api/purchase-request-api';
import { PurchaseRequestFormModal } from '../../features/purchase-requests/ui/purchase-request-form-modal';
import { PurchaseRequestDecideDialog } from '../../features/purchase-requests/ui/purchase-request-decide-dialog';
import { ApiError } from '../../shared/api/http-client';
import { navigateToPurchaseRequest } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { usePageState } from '../../shared/lib/use-pagination';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { useHashFilters } from '../../shared/lib/use-hash-filters';
import {
  ConfirmDialog,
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
  ResponsiveFilters,
  StatusLabel,
  TableSkeleton,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './purchase-requests-page.module.css';

type RequestTab = 'requests' | 'approval';
type StatusFilter = 'all' | PurchaseRequestStatus;

interface RequestsFilters {
  q: string;
  status: StatusFilter;
  mine: boolean;
  page: number;
  perPage: number;
}

const DEFAULT_FILTERS: RequestsFilters = {
  q: '',
  status: 'all',
  mine: false,
  page: 1,
  perPage: 20,
};

const STATUS_FILTERS: StatusFilter[] = [
  'all',
  'new',
  'approved',
  'in_procurement',
  'rejected',
  'closed',
  'cancelled',
];

const TAB_ITEMS: TabsItemProps[] = [
  { id: 'requests', title: 'Заявки' },
  { id: 'approval', title: 'На согласовании' },
];

function parseFilters(params: URLSearchParams): RequestsFilters {
  const rawStatus = params.get('status');
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));

  return {
    q: (params.get('q') ?? '').slice(0, 255),
    status:
      rawStatus !== null && (STATUS_FILTERS as string[]).includes(rawStatus)
        ? (rawStatus as StatusFilter)
        : 'all',
    mine: params.get('mine') === '1' || params.get('mine') === 'true',
    page: Number.isFinite(pageRaw) && pageRaw > 0 ? Math.floor(pageRaw) : 1,
    perPage: [20, 50, 100, 200].includes(perPageRaw) ? perPageRaw : DEFAULT_FILTERS.perPage,
  };
}

function statusTheme(status: PurchaseRequestStatus) {
  return PURCHASE_REQUEST_STATUS_THEMES[status];
}

export function PurchaseRequestsPage() {
  const canCreate = usePermission(PERMISSIONS.purchaseRequestCreate);
  const canApprove = usePermission(PERMISSIONS.purchaseRequestApprove);
  const canReject = usePermission(PERMISSIONS.purchaseRequestReject);
  const canDecide = canApprove || canReject;
  const canCancel = usePermission(PERMISSIONS.purchaseRequestCancel);

  const [tab, setTab] = useState<RequestTab>('requests');
  const [filters, update] = useHashFilters(DEFAULT_FILTERS, parseFilters);
  const [searchDraft, setSearchDraft] = useState<string | null>(null);
  const searchInput = searchDraft ?? filters.q;

  const [createOpen, setCreateOpen] = useState(false);
  const [deciding, setDeciding] = useState<PurchaseRequest | null>(null);
  const [cancelling, setCancelling] = useState<PurchaseRequest | null>(null);

  const tabItems = useMemo(
    () => (canDecide ? TAB_ITEMS : [TAB_ITEMS[0]]),
    [canDecide],
  );

  const queuePaging = usePageState();
  const resetQueuePaging = queuePaging.reset;

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const value = searchInput.trim();
      if (value !== filters.q) update({ q: value, page: 1 });
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput, filters.q, update]);

  const requestsQuery = usePurchaseRequestsQuery(
    {
      status: filters.status === 'all' ? null : filters.status,
      mine: filters.mine,
      search: filters.q || undefined,
      page: filters.page,
      perPage: filters.perPage,
    },
    tab === 'requests',
  );

  const queueQuery = usePurchaseRequestApprovalQueueQuery(
    queuePaging.page,
    queuePaging.perPage,
    tab === 'approval' && canDecide,
  );

  const cancelMutation = useCancelPurchaseRequestMutation();

  useEffect(() => {
    resetQueuePaging();
  }, [tab, resetQueuePaging]);

  const items = useMemo(() => requestsQuery.data?.items ?? [], [requestsQuery.data?.items]);
  const queueItems = useMemo(() => queueQuery.data?.items ?? [], [queueQuery.data?.items]);

  const resetFilters = () => update(DEFAULT_FILTERS);
  const activeFilterCount =
    (filters.q !== '' ? 1 : 0) +
    (filters.status !== 'all' ? 1 : 0) +
    (filters.mine ? 1 : 0);

  const cancelRequest = async () => {
    if (!cancelling) return;
    try {
      await cancelMutation.mutateAsync(cancelling.id);
      notifySuccess('Заявка отменена', cancelling.number);
      setCancelling(null);
    } catch (error) {
      notifyError(
        'Не удалось отменить заявку',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию.',
      );
    }
  };

  const rowActions = (request: PurchaseRequest): DropdownMenuItem[] => {
    const actions: DropdownMenuItem[] = [
      {
        text: 'Открыть',
        iconStart: <Eye width={16} height={16} aria-hidden />,
        action: () => navigateToPurchaseRequest(request.id),
      },
    ];

    if (canCancel && (request.status === 'new' || request.status === 'approved')) {
      actions.push({
        text: 'Отменить',
        iconStart: <TrashBin width={16} height={16} aria-hidden />,
        theme: 'danger',
        action: () => setCancelling(request),
      });
    }

    return actions;
  };

  const actionSwitcher = (label: string) => (
    <Button view="flat" size="s" aria-label={label}>
      <Button.Icon>
        <EllipsisVertical width={16} height={16} aria-hidden />
      </Button.Icon>
    </Button>
  );

  const commonColumns: TableColumnConfig<PurchaseRequest>[] = [
    {
      id: 'number',
      name: 'Номер',
      width: '18%',
      template: (request) => <span className={styles.number}>{request.number}</span>,
    },
    {
      id: 'status',
      name: 'Статус',
      width: '14%',
      template: (request) => (
        <StatusLabel theme={statusTheme(request.status)}>{request.statusLabel}</StatusLabel>
      ),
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
        <span className={styles.amount}>
          {formatKopecks(request.totalAmount, request.currency)}
        </span>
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
          items={rowActions(request)}
          size="s"
          switcher={actionSwitcher(`Действия с заявкой ${request.number}`)}
        />
      ),
    },
  ];

  const queueColumns: TableColumnConfig<PurchaseRequest>[] = [
    commonColumns[0],
    commonColumns[2],
    commonColumns[3],
    commonColumns[4],
    commonColumns[5],
    {
      id: 'actions',
      name: '',
      width: 60,
      align: 'end',
      sticky: 'end',
      template: (request) => (
        <DropdownMenu
          items={[
            {
              text: 'Согласовать / отклонить',
              action: () => setDeciding(request),
            },
            {
              text: 'Открыть',
              action: () => navigateToPurchaseRequest(request.id),
            },
          ]}
          size="s"
          switcher={actionSwitcher(`Решение по заявке ${request.number}`)}
        />
      ),
    },
  ];

  const requestCard = (request: PurchaseRequest) => (
    <DataCard
      key={request.id}
      title={request.number}
      subtitle={request.requestedByName ?? undefined}
      badge={<StatusLabel theme={statusTheme(request.status)}>{request.statusLabel}</StatusLabel>}
      actions={
        <DropdownMenu
          items={rowActions(request)}
          size="s"
          switcher={actionSwitcher(`Действия с заявкой ${request.number}`)}
        />
      }
      onClick={() => navigateToPurchaseRequest(request.id)}
      ariaLabel={`Заявка ${request.number}`}
    >
      <DataCardRow label="Приоритет">{PURCHASE_PRIORITY_LABELS[request.priority]}</DataCardRow>
      <DataCardRow label="Создана">{formatDateRu(request.createdAt)}</DataCardRow>
      <DataCardRow label="Сумма">
        {formatKopecks(request.totalAmount, request.currency)}
      </DataCardRow>
    </DataCard>
  );

  const queueForbidden =
    queueQuery.error instanceof ApiError && queueQuery.error.status === 403;

  let content: ReactNode;

  if (tab === 'requests') {
    if (requestsQuery.isLoading) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки на закупку">
          <TableSkeleton rows={8} columns={7} label="Загрузка заявок" />
        </ContentCard>
      );
    } else if (requestsQuery.isError) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки на закупку">
          <ErrorState
            message="Не удалось загрузить заявки. Проверьте соединение и повторите попытку."
            onRetry={() => void requestsQuery.refetch()}
          />
        </ContentCard>
      );
    } else if (items.length === 0) {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки на закупку">
          <EmptyState
            title={activeFilterCount > 0 ? 'Ничего не найдено' : 'Заявок пока нет'}
            description={
              activeFilterCount > 0
                ? 'Измените фильтры или сбросьте поиск'
                : 'Создайте заявку — согласованную потребность закупщик соберёт в партию'
            }
            action={
              activeFilterCount > 0 ? (
                <Button view="outlined" onClick={resetFilters}>
                  Сбросить фильтры
                </Button>
              ) : canCreate ? (
                <Button view="action" onClick={() => setCreateOpen(true)}>
                  Новая заявка
                </Button>
              ) : undefined
            }
          />
        </ContentCard>
      );
    } else {
      content = (
        <ContentCard className={styles.tableCard} ariaLabel="Заявки на закупку">
          <div className={tableStyles.tableOnly}>
            <Table
              columns={commonColumns}
              data={items}
              getRowId={(request) => String(request.id)}
              width="max"
              qa="purchase-requests-table"
              aria-label="Заявки на закупку"
              onRowClick={(request, _index, event) => {
                if (!isInteractiveRowClick(event)) navigateToPurchaseRequest(request.id);
              }}
            />
          </div>
          <DataCardList label="Заявки на закупку" busy={requestsQuery.isFetching}>
            {items.map(requestCard)}
          </DataCardList>
          <DataPagination
            page={requestsQuery.data}
            onPageChange={(page, perPage) => update({ page, perPage })}
          />
        </ContentCard>
      );
    }
  } else if (queueQuery.isLoading) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Очередь согласования">
        <TableSkeleton rows={6} columns={6} label="Загрузка очереди согласования" />
      </ContentCard>
    );
  } else if (queueForbidden) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Очередь согласования">
        <EmptyState
          title="Согласование недоступно"
          description="У вашей роли нет права на очередь согласования заявок на закупку."
        />
      </ContentCard>
    );
  } else if (queueQuery.isError) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Очередь согласования">
        <ErrorState
          message="Не удалось загрузить очередь согласования. Повторите попытку."
          onRetry={() => void queueQuery.refetch()}
        />
      </ContentCard>
    );
  } else if (queueItems.length === 0) {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Очередь согласования">
        <EmptyState
          title="Очередь пуста"
          description="Новых заявок других сотрудников нет"
        />
      </ContentCard>
    );
  } else {
    content = (
      <ContentCard className={styles.tableCard} ariaLabel="Очередь согласования">
        <div className={tableStyles.tableOnly}>
          <Table
            columns={queueColumns}
            data={queueItems}
            getRowId={(request) => String(request.id)}
            width="max"
            qa="purchase-approval-queue-table"
            aria-label="Очередь согласования заявок на закупку"
            onRowClick={(request, _index, event) => {
              if (!isInteractiveRowClick(event)) setDeciding(request);
            }}
          />
        </div>
        <DataCardList label="Очередь согласования" busy={queueQuery.isFetching}>
          {queueItems.map((request) => (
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
                <Button view="action" size="s" onClick={() => setDeciding(request)}>
                  Решение
                </Button>
              }
              onClick={() => setDeciding(request)}
              ariaLabel={`Согласование заявки ${request.number}`}
            >
              <DataCardRow label="Создана">{formatDateRu(request.createdAt)}</DataCardRow>
              <DataCardRow label="Сумма">
                {formatKopecks(request.totalAmount, request.currency)}
              </DataCardRow>
            </DataCard>
          ))}
        </DataCardList>
        <DataPagination
          page={queueQuery.data}
          onPageChange={(page, perPage) => queuePaging.onPageChange(page, perPage)}
        />
      </ContentCard>
    );
  }

  return (
    <div className={styles.page} data-qa="purchase-requests-page">
      <PageHeader
        title="Заявки на закупку"
        subtitle="Потребность в товарах: согласование и передача закупщику"
        actions={
          canCreate ? (
            <Button view="action" onClick={() => setCreateOpen(true)} qa="purchase-request-create-button">
              <Button.Icon>
                <Plus />
              </Button.Icon>
              Новая заявка
            </Button>
          ) : undefined
        }
      />

      <Tabs
        size="m"
        activeTab={tab}
        items={tabItems}
        onSelectTab={(tabId) => setTab(tabId as RequestTab)}
        qa="purchase-requests-tabs"
      />

      {tab === 'requests' ? (
        <>
          <ResponsiveFilters activeCount={activeFilterCount} onReset={resetFilters}>
            <TextInput
              label="Поиск"
              placeholder="Номер или обоснование"
              value={searchInput}
              onUpdate={setSearchDraft}
              onBlur={() => {
                const value = searchInput.trim();
                if (value !== filters.q) update({ q: value, page: 1 });
                setSearchDraft(null);
              }}
              hasClear
              qa="purchase-request-search"
            />
            <Checkbox
              checked={filters.mine}
              onUpdate={(checked) => update({ mine: checked, page: 1 })}
              qa="purchase-request-mine-checkbox"
            >
              Только мои
            </Checkbox>
          </ResponsiveFilters>
          <div className={styles.statusChips} role="group" aria-label="Фильтр по статусу">
            {STATUS_FILTERS.map((status) => {
              const active = filters.status === status;
              return (
                <Button
                  key={status}
                  view={active ? 'action' : 'outlined'}
                  size="s"
                  onClick={() => update({ status, page: 1 })}
                  aria-pressed={active}
                  qa={`purchase-request-status-${status}`}
                >
                  {status === 'all' ? 'Все' : PURCHASE_REQUEST_STATUS_LABELS[status]}
                </Button>
              );
            })}
          </div>
        </>
      ) : (
        <Text variant="caption-2" color="secondary" className={styles.queueHint}>
          Заявки в статусе «Новая», созданные другими сотрудниками. Свои заявки согласовать нельзя.
        </Text>
      )}

      {content}

      {canCreate ? (
        <PurchaseRequestFormModal
          open={createOpen}
          onClose={() => setCreateOpen(false)}
          onCreated={(id) => navigateToPurchaseRequest(id)}
        />
      ) : null}

      {deciding && canDecide ? (
        <PurchaseRequestDecideDialog
          request={deciding}
          canApprove={canApprove}
          canReject={canReject}
          onClose={() => setDeciding(null)}
        />
      ) : null}

      <ConfirmDialog
        open={cancelling !== null}
        title="Отменить заявку?"
        message={
          cancelling ? (
            <>
              Заявка <b>{cancelling.number}</b> будет переведена в статус «Отменена».
              Отменить действие нельзя.
            </>
          ) : (
            ''
          )
        }
        confirmLabel="Отменить заявку"
        danger
        loading={cancelMutation.isPending}
        onConfirm={() => void cancelRequest()}
        onClose={() => setCancelling(null)}
      />
    </div>
  );
}
