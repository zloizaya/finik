'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { formatDateRu } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  ConfirmDialog,
  DataPagination,
  EmptyState,
  ErrorState,
  SectionLoader,
} from '../../../shared/ui';
import type { Fund, FundAllocation } from '../../../entities/fund';
import {
  useDeleteFundAllocationMutation,
  useFundAllocationsQuery,
} from '../api/fund-api';
import styles from './fund-modals.module.css';

const PER_PAGE = 10;

export interface FundAllocationsDialogProps {
  open: boolean;
  fund: Fund;
  onClose: () => void;
}

export function FundAllocationsDialog({ open, fund, onClose }: FundAllocationsDialogProps) {
  const query = useFundAllocationsQuery(fund.id, open);
  const remove = useDeleteFundAllocationMutation();
  const [page, setPage] = useState(1);
  const [deleteTarget, setDeleteTarget] = useState<FundAllocation | null>(null);

  const total = query.data?.length ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const safePage = Math.min(page, pages);
  const pageData = useMemo(
    () => ({
      items: (query.data ?? []).slice((safePage - 1) * PER_PAGE, safePage * PER_PAGE),
      total,
      page: safePage,
      perPage: PER_PAGE,
      pages,
    }),
    [query.data, safePage, total, pages],
  );

  const columns = [
    {
      id: 'date',
      name: 'Дата',
      width: 110,
      template: (allocation: FundAllocation) => formatDateRu(allocation.date),
    },
    {
      id: 'kind',
      name: 'Тип',
      width: 120,
      template: (allocation: FundAllocation) =>
        allocation.amount >= 0 ? (
          <Label theme="success" size="xs">
            Пополнение
          </Label>
        ) : (
          <Label theme="danger" size="xs">
            Изъятие
          </Label>
        ),
    },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'right' as const,
      width: 150,
      template: (allocation: FundAllocation) => (
        <Text
          className={styles.historyAmount}
          color={allocation.amount >= 0 ? 'positive' : 'danger'}
        >
          {allocation.amount >= 0 ? '+' : '−'}
          {formatKopecks(asKopecks(Math.abs(allocation.amount)), fund.currency)}
        </Text>
      ),
    },
    {
      id: 'description',
      name: 'Комментарий',
      template: (allocation: FundAllocation) => allocation.description || '—',
    },
    {
      id: 'author',
      name: 'Автор',
      width: 160,
      template: (allocation: FundAllocation) => allocation.createdByName || '—',
    },
    {
      id: 'actions',
      name: '',
      width: 56,
      template: (allocation: FundAllocation) => (
        <Button
          view="flat-danger"
          size="s"
          onClick={() => setDeleteTarget(allocation)}
          aria-label={`Удалить движение от ${formatDateRu(allocation.date)}`}
        >
          Удалить
        </Button>
      ),
    },
  ];

  const confirmDelete = (): void => {
    if (!deleteTarget) return;
    remove.mutate(
      { fundId: fund.id, allocationId: deleteTarget.id },
      {
        onSuccess: () => {
          setDeleteTarget(null);
          notifySuccess('Движение удалено');
        },
        onError: (error) => notifyError('Не удалось удалить движение', error.message),
      },
    );
  };

  return (
    <>
      <Dialog
        open={open}
        onClose={onClose}
        size="l"
        aria-label={`История движений фонда «${fund.name}»`}
        qa="fund-allocations-dialog"
      >
        <Dialog.Header caption="История движений" />
        <Dialog.Body>
          <div className={styles.historyToolbar}>
            <div className={styles.historySummary}>
              <Text variant="subheader-1">{fund.name}</Text>
              <Text color="secondary">
                Остаток: <Text className={styles.historyAmount}>{formatKopecks(fund.balance)}</Text>
              </Text>
            </div>
          </div>

          {query.isLoading && <SectionLoader label="Загружаем движения…" />}
          {query.isError && (
            <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
          )}
          {!query.isLoading && !query.isError && total === 0 && (
            <EmptyState
              title="Движений пока нет"
              description="Пополнения и изъятия появятся здесь после первой операции."
            />
          )}
          {!query.isLoading && !query.isError && total > 0 && (
            <>
              <Table data={pageData.items} columns={columns} getRowId={(row) => String(row.id)} />
              <DataPagination page={pageData} onPageChange={setPage} />
            </>
          )}
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={onClose}
          textButtonCancel="Закрыть"
        />
      </Dialog>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Удалить движение?"
        message="Остаток фонда будет пересчитан. Созданные операции не изменятся."
        confirmLabel="Удалить"
        cancelLabel="Отмена"
        danger
        loading={remove.isPending}
        onConfirm={confirmDelete}
        onClose={() => {
          if (!remove.isPending) setDeleteTarget(null);
        }}
      />
    </>
  );
}
