'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Button, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft, Calendar, Pencil, TrashBin } from '@gravity-ui/icons';
import type { DepreciationEntry, FixedAsset } from '../../entities/fixed-asset';
import {
  DEPRECIATION_METHOD_LABEL,
  FIXED_ASSET_STATUS_LABEL,
} from '../../entities/fixed-asset';
import {
  useAssetDepreciationQuery,
  useDepreciateFixedAssetMutation,
  useDisposeFixedAssetMutation,
  useFixedAssetQuery,
  useRestoreFixedAssetMutation,
} from '../../features/fixed-asset/api/fixed-asset-api';
import { FixedAssetFormModal } from '../../features/fixed-asset/ui/fixed-asset-form-modal';
import { useAllEmployeesQuery } from '../../features/payroll/api/payroll-api';
import { currentFixedAssetId, navigate } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../shared/lib/money';
import type { Kopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { nextSortOrder } from '../../shared/lib/use-hash-filters';
import type { SortOrder } from '../../shared/lib/use-hash-filters';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  SectionLoader,
} from '../../shared/ui';
import {
  NumberCell,
  SortableHeader,
  StatusLabel,
  TableSkeleton,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './fixed-asset-detail-page.module.css';

const HISTORY_PAGE_SIZE = 20;

interface AssetHistoryEvent {
  id: string;
  date: string;
  event: string;
  period: string;
  amount: Kopecks | null;
  accumulatedAfter: Kopecks;
  residualAfter: Kopecks;
  basis: string;
}

interface FieldProps {
  label: string;
  children: ReactNode;
}

function Field({ label, children }: FieldProps) {
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{children}</span>
    </div>
  );
}

function buildHistory(asset: FixedAsset, entries: DepreciationEntry[]): AssetHistoryEvent[] {
  const chronological = [...entries].sort(
    (left, right) => left.periodEnd.localeCompare(right.periodEnd) || left.id - right.id,
  );

  let accumulated = 0;

  const events: AssetHistoryEvent[] = chronological.map((entry) => {
    accumulated += entry.amount;

    return {
      id: `depreciation-${entry.id}`,
      date: entry.periodEnd,
      event: 'Амортизация',
      period: `${formatDateRu(entry.periodStart)} — ${formatDateRu(entry.periodEnd)}`,
      amount: entry.amount,
      accumulatedAfter: asKopecks(accumulated),
      residualAfter: asKopecks(asset.initialCost - accumulated),
      basis: 'Проводка амортизации',
    };
  });

  if (asset.disposedAt) {
    events.push({
      id: `disposed-${asset.id}`,
      date: asset.disposedAt,
      event: 'Списание',
      period: formatDateRu(asset.disposedAt),
      amount: null,
      accumulatedAfter: asset.accumulatedDepreciation,
      residualAfter: asset.bookValue,
      basis: 'Изменение статуса на «Списано»',
    });
  }

  return events.sort(
    (left, right) => right.date.localeCompare(left.date) || right.id.localeCompare(left.id),
  );
}

export function FixedAssetDetailPage() {
  const [, setTick] = useState(0);

  useEffect(() => {
    const onHashChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const id = currentFixedAssetId();
  const assetQuery = useFixedAssetQuery(id);
  const depreciationQuery = useAssetDepreciationQuery(id);
  const employeesQuery = useAllEmployeesQuery(assetQuery.data?.assignedEmployeeId != null);

  const [editing, setEditing] = useState(false);
  const [depreciating, setDepreciating] = useState(false);
  const [disposing, setDisposing] = useState(false);
  const [restoring, setRestoring] = useState(false);
  const [historyOrder, setHistoryOrder] = useState<SortOrder>('desc');
  const [historyPage, setHistoryPage] = useState(1);

  const depreciateMutation = useDepreciateFixedAssetMutation();
  const disposeMutation = useDisposeFixedAssetMutation();
  const restoreMutation = useRestoreFixedAssetMutation();

  const asset = assetQuery.data;
  const assignedEmployeeName = asset?.assignedEmployeeId
    ? employeesQuery.data?.find((employee) => employee.id === asset.assignedEmployeeId)?.fullName
    : null;

  const runDepreciate = async () => {
    if (!asset) return;

    try {
      const result = await depreciateMutation.mutateAsync({ id: asset.id });
      notifySuccess(
        result.entriesCreated > 0 ? 'Амортизация начислена' : 'Амортизация уже начислена',
        result.entriesCreated > 0
          ? `Проводок: ${result.entriesCreated}, сумма: ${formatKopecks(result.amount)}`
          : 'Новых проводок нет',
      );
      setDepreciating(false);
    } catch (error) {
      notifyError(
        'Не удалось начислить амортизацию',
        error instanceof Error && error.message
          ? error.message
          : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  };

  const runDispose = async () => {
    if (!asset) return;

    try {
      await disposeMutation.mutateAsync({ id: asset.id });
      notifySuccess('Основное средство списано', asset.inventoryNumber);
      setDisposing(false);
    } catch (error) {
      notifyError(
        'Не удалось списать основное средство',
        error instanceof Error && error.message
          ? error.message
          : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  };

  const runRestore = async () => {
    if (!asset) return;

    try {
      await restoreMutation.mutateAsync(asset.id);
      notifySuccess('Основное средство восстановлено', asset.inventoryNumber);
    } catch (error) {
      notifyError(
        'Не удалось восстановить основное средство',
        error instanceof Error && error.message
          ? error.message
          : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  };

  if (id === null) {
    return (
      <div className={styles.page}>
        <ErrorState
          message="Основное средство не найдено"
          onRetry={() => navigate('fixed-assets')}
        />
      </div>
    );
  }

  if (assetQuery.isLoading) {
    return (
      <div className={styles.page}>
        <SectionLoader label="Загрузка основного средства" />
      </div>
    );
  }

  if (assetQuery.isError || !asset) {
    return (
      <div className={styles.page}>
        <ErrorState
          message="Не удалось загрузить основное средство"
          onRetry={() => void assetQuery.refetch()}
        />
      </div>
    );
  }

  const history = buildHistory(asset, depreciationQuery.data?.entries ?? []);
  const orderedHistory =
    historyOrder === 'desc' ? history : [...history].reverse();
  const totalPages = Math.max(1, Math.ceil(orderedHistory.length / HISTORY_PAGE_SIZE));
  const safePage = Math.min(historyPage, totalPages);
  const pageItems = orderedHistory.slice(
    (safePage - 1) * HISTORY_PAGE_SIZE,
    safePage * HISTORY_PAGE_SIZE,
  );

  const historyColumns: TableColumnConfig<AssetHistoryEvent>[] = [
    {
      id: 'date',
      name: () => (
        <SortableHeader
          label="Дата"
          field="date"
          sort="date"
          order={historyOrder}
          onSort={() => {
            setHistoryOrder(nextSortOrder('date', historyOrder, 'date', 'desc').order);
            setHistoryPage(1);
          }}
        />
      ),
      template: (event) => formatDateRu(event.date),
    },
    {
      id: 'event',
      name: 'Событие',
      template: (event) => <TwoLineCell primary={event.event} secondary={event.period} />,
    },
    {
      id: 'amount',
      name: 'Начислено',
      align: 'end',
      template: (event) =>
        event.amount === null ? (
          <Text color="secondary">—</Text>
        ) : (
          <NumberCell value={formatKopecks(event.amount)} />
        ),
    },
    {
      id: 'accumulated',
      name: 'Накоплено',
      align: 'end',
      template: (event) => <NumberCell value={formatKopecks(event.accumulatedAfter)} />,
    },
    {
      id: 'residual',
      name: 'Остаточная',
      align: 'end',
      template: (event) => <NumberCell value={formatKopecks(event.residualAfter)} />,
    },
    {
      id: 'basis',
      name: 'Основание',
      template: (event) => event.basis,
    },
  ];

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div className={styles.titleBlock}>
          <Button
            view="flat"
            size="s"
            className={styles.back}
            onClick={() => navigate('fixed-assets')}
          >
            <ArrowLeft width={16} height={16} />
            К списку
          </Button>
          <div className={styles.titleRow}>
            <h1 className={styles.title}>{asset.name}</h1>
            <StatusLabel theme={asset.status === 'active' ? 'success' : 'unknown'}>
              {FIXED_ASSET_STATUS_LABEL[asset.status]}
            </StatusLabel>
          </div>
          <span className={styles.inventory}>Инв. № {asset.inventoryNumber}</span>
        </div>

        <div className={styles.actions}>
          {asset.status === 'active' ? (
            <>
              <Button view="outlined" onClick={() => setEditing(true)}>
                <Pencil width={16} height={16} />
                Редактировать
              </Button>
              <Button
                view="action"
                loading={depreciateMutation.isPending}
                onClick={() => setDepreciating(true)}
              >
                <Calendar width={16} height={16} />
                Начислить амортизацию
              </Button>
              <Button view="outlined-danger" onClick={() => setDisposing(true)}>
                <TrashBin width={16} height={16} />
                Списать
              </Button>
            </>
          ) : (
            <Button
              view="outlined"
              loading={restoreMutation.isPending}
              onClick={() => setRestoring(true)}
            >
              <Calendar width={16} height={16} />
              Восстановить
            </Button>
          )}
        </div>
      </header>

      <ContentCard className={styles.card} ariaLabel="Реквизиты основного средства">
        <div className={styles.fieldsGrid}>
          <Field label="Первоначальная стоимость">
            <span className={styles.amount}>{formatKopecks(asset.initialCost)}</span>
          </Field>
          <Field label="Накопленная амортизация">
            <span className={styles.amount}>{formatKopecks(asset.accumulatedDepreciation)}</span>
          </Field>
          <Field label="Остаточная стоимость">
            <span className={styles.amount}>{formatKopecks(asset.residualValue)}</span>
          </Field>
          <Field label="Балансовая стоимость">
            <span className={styles.amount}>{formatKopecks(asset.bookValue)}</span>
          </Field>
          <Field label="Дата постановки">{formatDateRu(asset.acquiredAt)}</Field>
          <Field label="Срок использования">{asset.usefulLifeMonths} мес.</Field>
          <Field label="Метод">{DEPRECIATION_METHOD_LABEL[asset.depreciationMethod]}</Field>
          <Field label="Кошелёк">
            {asset.walletName || <Text color="secondary">—</Text>}
          </Field>
          <Field label="Категория">
            {asset.categoryName || <Text color="secondary">—</Text>}
          </Field>
          <Field label="Модель">
            {asset.model || <Text color="secondary">—</Text>}
          </Field>
          <Field label="Серийный номер">
            {asset.serialNumber || <Text color="secondary">—</Text>}
          </Field>
          <Field label="Цвет">
            {asset.color || <Text color="secondary">—</Text>}
          </Field>
          <Field label="Выдан сотруднику">
            {assignedEmployeeName || <Text color="secondary">—</Text>}
          </Field>
          {asset.disposedAt ? (
            <Field label="Дата списания">{formatDateRu(asset.disposedAt)}</Field>
          ) : null}
        </div>
      </ContentCard>

      <ContentCard className={styles.historyCard} ariaLabel="История движения основного средства">
        <div className={styles.historyHeader}>
          <h2 className={styles.sectionTitle}>История движения</h2>
          <span className={styles.historyCount}>Событий: {history.length}</span>
        </div>

        {depreciationQuery.isLoading ? (
          <TableSkeleton rows={4} columns={6} label="Загрузка истории движения" />
        ) : depreciationQuery.isError ? (
          <ErrorState
            message="Не удалось загрузить историю движения"
            onRetry={() => void depreciationQuery.refetch()}
          />
        ) : history.length === 0 ? (
          <EmptyState
            title="Движений пока нет"
            description="Амортизация ещё не начислялась, статус не менялся."
          />
        ) : (
          <>
            <div className={styles.tableWrap}>
              <Table
                data={pageItems}
                columns={historyColumns}
                getRowId={(event) => event.id}
                width="max"
                className={tableStyles.table}
                aria-label="История движения"
              />
            </div>
            <DataPagination
              page={{
                items: pageItems,
                total: orderedHistory.length,
                page: safePage,
                perPage: HISTORY_PAGE_SIZE,
                pages: totalPages,
              }}
              onPageChange={(page) => setHistoryPage(page)}
            />
          </>
        )}
      </ContentCard>

      <FixedAssetFormModal open={editing} asset={asset} onClose={() => setEditing(false)} />

      <ConfirmDialog
        open={depreciating}
        title="Начислить амортизацию?"
        message={`Будет рассчитана амортизация по карточке «${asset.name}» на текущую дату.`}
        confirmLabel="Начислить"
        loading={depreciateMutation.isPending}
        onConfirm={() => void runDepreciate()}
        onClose={() => setDepreciating(false)}
      />

      <ConfirmDialog
        open={disposing}
        title="Списать основное средство?"
        message={`Карточка «${asset.name}» (${asset.inventoryNumber}) будет переведена в статус «Списано».`}
        confirmLabel="Списать"
        danger
        loading={disposeMutation.isPending}
        onConfirm={() => void runDispose()}
        onClose={() => setDisposing(false)}
      />

      <ConfirmDialog
        open={restoring}
        title="Восстановить основное средство?"
        message={`Карточка «${asset.name}» вернётся в статус «На балансе».`}
        confirmLabel="Восстановить"
        loading={restoreMutation.isPending}
        onConfirm={() => {
          setRestoring(false);
          void runRestore();
        }}
        onClose={() => setRestoring(false)}
      />
    </div>
  );
}
