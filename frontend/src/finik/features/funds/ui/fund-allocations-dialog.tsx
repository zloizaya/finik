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

import { Button, Dialog, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { TrashBin } from '@gravity-ui/icons';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import type { Fund, FundAllocation } from '../../../entities/fund';
import {
  useDeleteFundAllocationMutation,
  useFundAllocationsQuery,
} from '../api/fund-api';

export interface FundAllocationsDialogProps {
  open: boolean;
  fund: Fund | null;
  onClose: () => void;
}

export function FundAllocationsDialog({ open, fund, onClose }: FundAllocationsDialogProps) {
  const query = useFundAllocationsQuery(fund?.id ?? null, open);
  const remove = useDeleteFundAllocationMutation();

  const columns: TableColumnConfig<FundAllocation>[] = [
    { id: 'date', name: 'Дата', width: 110 },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (allocation) => (
        <Text color={allocation.amount < 0 ? 'danger' : 'positive'}>
          {formatKopecks(allocation.amount)}
        </Text>
      ),
    },
    {
      id: 'kind',
      name: 'Тип',
      width: 100,
      template: (allocation) => (
        <Label size="xs" theme={allocation.amount < 0 ? 'danger' : 'success'}>
          {allocation.amount < 0 ? 'Изъятие' : 'Пополнение'}
        </Label>
      ),
    },
    { id: 'description', name: 'Комментарий', template: (item) => item.description ?? '—' },
    { id: 'author', name: 'Автор', template: (item) => item.createdByName ?? '—' },
    {
      id: 'actions',
      name: '',
      width: 50,
      template: (allocation) => (
        <Button
          view="flat-danger"
          size="s"
          aria-label="Удалить распределение"
          onClick={() => {
            if (!fund) return;
            remove.mutate(
              { fundId: fund.id, allocationId: allocation.id },
              {
                onSuccess: () => notifySuccess('Распределение удалено'),
                onError: (error) =>
                  notifyError('Не удалось удалить распределение', error.message),
              },
            );
          }}
          qa={`fund-allocation-delete-${allocation.id}`}
        >
          <TrashBin width={16} height={16} aria-hidden />
        </Button>
      ),
    },
  ];

  return (
    <Dialog open={open} onClose={onClose} size="l" aria-label="Движения фонда">
      <Dialog.Header caption={fund ? `Движения фонда «${fund.name}»` : 'Движения фонда'} />
      <Dialog.Body>
        {query.isLoading ? (
          <SectionLoader />
        ) : query.isError ? (
          <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
        ) : (query.data ?? []).length === 0 ? (
          <EmptyState
            title="Движений нет"
            description="Пополните фонд или изымите средства — операции появятся здесь"
          />
        ) : (
          <Table
            columns={columns}
            data={query.data ?? []}
            qa="fund-allocations-table"
            width="max"
          />
        )}
      </Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} textButtonCancel="Закрыть" />
    </Dialog>
  );
}
