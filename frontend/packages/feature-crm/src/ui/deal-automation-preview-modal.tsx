'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Table, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import type { DealAutomationPreviewItem } from '@/finik/entities/deal';
import { formatMinorUnits } from '@/finik/shared/lib/money';
import { useCurrencyCodesQuery } from '@/finik/features/currency/api/currencies-api';
import { ErrorState, SectionLoader } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import { useDealAutomationPreviewQuery } from '@/finik/features/deals/api/deals-api';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

export function DealAutomationPreviewModal({
  open,
  pipelineId,
  onClose,
}: {
  open: boolean;
  pipelineId: number | null;
  onClose: () => void;
}) {
  const previewQuery = useDealAutomationPreviewQuery(pipelineId, null, null, { enabled: open });
  const currencyCodesQuery = useCurrencyCodesQuery({ enabled: open });

  const columns: TableColumnConfig<DealAutomationPreviewItem>[] = [
    { id: 'title', name: 'Сделка', template: (item) => item.title },
    { id: 'invoiceNumber', name: 'Счёт', template: (item) => item.invoiceNumber },
    {
      id: 'daysOverdue',
      name: 'Просрочка',
      template: (item) => `${item.daysOverdue} дн.`,
    },
    {
      id: 'remainingAmount',
      name: 'Остаток',
      align: 'end',
      template: (item) => {
        const minorUnits =
          currencyCodesQuery.data?.find((code) => code.code === item.currency)?.minorUnits ?? 2;
        return formatMinorUnits(item.remainingAmount, item.currency, minorUnits);
      },
    },
  ];

  return (
    <Dialog open={open} onClose={onClose} size="l" qa="crm-automation-preview-dialog">
      <Dialog.Header caption="Проверка авто-провала" />
      <Dialog.Body>
        <Text className={styles.hint}>
          Read-only: показаны сделки, которые были бы переведены в auto-lost стадию при текущих настройках.
          Ничего не записывается.
        </Text>
        <div style={{ marginTop: 12 }}>
          {previewQuery.isLoading ? (
            <SectionLoader />
          ) : previewQuery.isError ? (
            <ErrorState
              message={errorToMessage(previewQuery.error)}
              onRetry={() => void previewQuery.refetch()}
            />
          ) : (previewQuery.data?.items.length ?? 0) === 0 ? (
            <Text color="secondary">Сделок для авто-провала нет</Text>
          ) : (
            <Table
              width="max"
              data={previewQuery.data?.items ?? []}
              columns={columns}
              getRowId={(item) => `${item.dealId}-${item.invoiceId}`}
              qa="crm-automation-preview-table"
            />
          )}
        </div>
      </Dialog.Body>
      <Dialog.Footer onClickButtonCancel={onClose} textButtonCancel="Закрыть" />
    </Dialog>
  );
}
