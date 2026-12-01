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

import { useEffect, useState, type ReactNode } from 'react';
import { Button, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowLeft, Envelope, FileArrowDown, PaperPlane } from '@gravity-ui/icons';
import type {
  PurchaseBatchItem,
  PurchaseBatchRequestLink,
} from '../../entities/purchase-batch';
import {
  canMarkPurchaseBatchSent,
  PURCHASE_BATCH_STATUS_THEMES,
} from '../../entities/purchase-batch';
import {
  useDownloadPurchaseBatchPdfMutation,
  useMarkPurchaseBatchSentMutation,
  usePurchaseBatchQuery,
} from '../../features/procurement/api/purchase-batch-api';
import { PurchaseBatchEmailDialog } from '../../features/procurement/ui/purchase-batch-email-dialog';
import { currentProcurementBatchId, navigate, navigateToPurchaseRequest } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { isInteractiveRowClick } from '../../shared/lib/table';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  StatusLabel,
  TwoLineCell,
} from '../../shared/ui/data-table';
import tableStyles from '../../shared/ui/data-table.module.css';
import styles from './purchase-batch-detail-page.module.css';

function Field({ label, children }: { label: string; children: ReactNode }) {
  if (children === null || children === undefined || children === '') return null;
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{children}</span>
    </div>
  );
}

function vatLabel(rate: number | null): string {
  return rate === null ? 'Без НДС' : `${rate}%`;
}

export function PurchaseBatchDetailPage() {
  const [, setTick] = useState(0);
  const canPdf = usePermission(PERMISSIONS.purchaseBatchPdf);
  const canEmail = usePermission(PERMISSIONS.purchaseBatchEmail);
  const canMarkSent = usePermission(PERMISSIONS.purchaseBatchMarkSent);

  useEffect(() => {
    const onHashChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const id = currentProcurementBatchId();
  const batchQuery = usePurchaseBatchQuery(id);
  const pdfMutation = useDownloadPurchaseBatchPdfMutation();
  const markSentMutation = useMarkPurchaseBatchSentMutation();
  const [markingSent, setMarkingSent] = useState(false);
  const [emailOpen, setEmailOpen] = useState(false);

  if (id === null) {
    return (
      <div className={styles.page} data-qa="purchase-batch-detail">
        <ErrorState
          message="Партия не найдена в адресе"
          onRetry={() => navigate('procurement')}
        />
      </div>
    );
  }

  if (batchQuery.isLoading) {
    return (
      <div className={styles.page} data-qa="purchase-batch-detail">
        <SectionLoader label="Загрузка партии закупки" />
      </div>
    );
  }

  if (batchQuery.isError || !batchQuery.data) {
    return (
      <div className={styles.page} data-qa="purchase-batch-detail">
        <ErrorState
          message="Не удалось загрузить партию. Проверьте соединение и повторите попытку."
          onRetry={() => void batchQuery.refetch()}
        />
        <div>
          <Button view="outlined" onClick={() => navigate('procurement')}>
            К закупкам
          </Button>
        </div>
      </div>
    );
  }

  const batch = batchQuery.data;

  const handleMarkSent = () => {
    markSentMutation.mutate(batch.id, {
      onSuccess: () => setMarkingSent(false),
    });
  };

  const itemColumns: TableColumnConfig<PurchaseBatchItem>[] = [
    {
      id: 'product',
      name: 'Товар',
      width: '36%',
      template: (item) => (
        <TwoLineCell
          primary={item.productName ?? 'Товар удалён'}
          secondary={item.productSku ?? undefined}
        />
      ),
    },
    {
      id: 'quantity',
      name: 'Количество',
      align: 'end',
      width: '14%',
      template: (item) => <NumberCell value={String(item.quantity)} unit={item.unit} />,
    },
    {
      id: 'price',
      name: 'Оценочная цена',
      align: 'end',
      width: '16%',
      template: (item) => <NumberCell value={formatKopecks(item.estimatedUnitPrice)} />,
    },
    {
      id: 'vat',
      name: 'НДС',
      align: 'end',
      width: '10%',
      template: (item) => vatLabel(item.vatRate),
    },
    {
      id: 'total',
      name: 'Сумма',
      align: 'end',
      width: '14%',
      template: (item) => <NumberCell value={formatKopecks(item.totalAmount, batch.currency)} />,
    },
    {
      id: 'note',
      name: 'Примечание',
      width: '10%',
      template: (item) => item.note ?? '—',
    },
  ];

  const requestColumns: TableColumnConfig<PurchaseBatchRequestLink>[] = [
    {
      id: 'number',
      name: 'Заявка',
      width: '40%',
      template: (link) => link.purchaseRequestNumber ?? `#${link.purchaseRequestId}`,
    },
    {
      id: 'includedAt',
      name: 'Включена в партию',
      width: '40%',
      template: (link) => formatDateRu(link.includedAt),
    },
    {
      id: 'actions',
      name: '',
      width: 60,
      align: 'end',
      sticky: 'end',
      template: (link) => (
        <Button
          view="flat"
          size="s"
          onClick={() => navigateToPurchaseRequest(link.purchaseRequestId)}
          aria-label={`Открыть заявку ${link.purchaseRequestNumber ?? link.purchaseRequestId}`}
        >
          Открыть
        </Button>
      ),
    },
  ];

  return (
    <div className={styles.page} data-qa="purchase-batch-detail">
      <PageHeader
        title={`Партия ${batch.number}`}
        subtitle={`${batch.kindLabel} · создана ${formatDateRu(batch.createdAt)}`}
        actions={
          <Button
            view="flat"
            onClick={() => navigate('procurement')}
            aria-label="Назад к закупкам"
          >
            <Button.Icon>
              <ArrowLeft width={16} height={16} aria-hidden />
            </Button.Icon>
            К закупкам
          </Button>
        }
      />

      <div className={styles.badges}>
        <StatusLabel theme={PURCHASE_BATCH_STATUS_THEMES[batch.status]}>
          {batch.statusLabel}
        </StatusLabel>
        <span className={styles.total}>{formatKopecks(batch.totalAmount, batch.currency)}</span>
      </div>

      <ContentCard className={styles.summaryCard} ariaLabel="Реквизиты партии">
        <div className={styles.summaryGrid}>
          <Field label="Склад">{batch.warehouseName ?? 'Не указан'}</Field>
          <Field label="Поставщик">{batch.supplierName ?? 'Не указан'}</Field>
          <Field label="Закупщик">{batch.buyerName ?? '—'}</Field>
          <Field label="Желаемая дата">
            {batch.desiredDate ? formatDateRu(batch.desiredDate) : null}
          </Field>
          <Field label="PDF сформирован">
            {batch.pdfGeneratedAt ? formatDateRu(batch.pdfGeneratedAt) : null}
          </Field>
          <Field label="Отправлена">
            {batch.sentAt ? formatDateRu(batch.sentAt) : null}
          </Field>
          <Field label="Примечание">{batch.notes}</Field>
        </div>
      </ContentCard>

      <ContentCard className={styles.sectionCard} ariaLabel="Исходные заявки">
        <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
          Исходные заявки
        </Text>
        {batch.requests.length === 0 ? (
          <EmptyState title="Связей с заявками нет" description="Партия создана без исходных заявок" />
        ) : (
          <>
            <div className={tableStyles.tableOnly}>
              <Table
                columns={requestColumns}
                data={batch.requests}
                getRowId={(link) => String(link.id)}
                width="max"
                qa="purchase-batch-requests-table"
                aria-label="Исходные заявки партии"
                onRowClick={(link, _index, event) => {
                  if (!isInteractiveRowClick(event)) {
                    navigateToPurchaseRequest(link.purchaseRequestId);
                  }
                }}
              />
            </div>
            <DataCardList label="Исходные заявки" busy={batchQuery.isFetching}>
              {batch.requests.map((link) => (
                <DataCard
                  key={link.id}
                  title={link.purchaseRequestNumber ?? `#${link.purchaseRequestId}`}
                  subtitle={`Включена ${formatDateRu(link.includedAt)}`}
                  onClick={() => navigateToPurchaseRequest(link.purchaseRequestId)}
                  ariaLabel={`Исходная заявка ${link.purchaseRequestNumber ?? link.purchaseRequestId}`}
                />
              ))}
            </DataCardList>
          </>
        )}
      </ContentCard>

      <ContentCard className={styles.sectionCard} ariaLabel="Позиции партии">
        <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
          Позиции
        </Text>
        {batch.items.length === 0 ? (
          <EmptyState title="Позиций нет" description="В партии нет позиций" />
        ) : (
          <>
            <div className={tableStyles.tableOnly}>
              <Table
                columns={itemColumns}
                data={batch.items}
                getRowId={(item) => String(item.id)}
                width="max"
                qa="purchase-batch-items-table"
                aria-label="Позиции партии"
              />
            </div>
            <DataCardList label="Позиции партии" busy={batchQuery.isFetching}>
              {batch.items.map((item) => (
                <DataCard
                  key={item.id}
                  title={item.productName ?? 'Товар удалён'}
                  subtitle={item.productSku ?? undefined}
                  badge={<StatusLabel theme="normal">{item.unit}</StatusLabel>}
                  ariaLabel={`Позиция партии ${item.productName ?? item.id}`}
                >
                  <DataCardRow label="Количество">
                    <NumberCell value={String(item.quantity)} unit={item.unit} />
                  </DataCardRow>
                  <DataCardRow label="Оценочная цена">
                    {formatKopecks(item.estimatedUnitPrice)}
                  </DataCardRow>
                  <DataCardRow label="НДС">{vatLabel(item.vatRate)}</DataCardRow>
                  <DataCardRow label="Сумма">
                    {formatKopecks(item.totalAmount, batch.currency)}
                  </DataCardRow>
                  {item.note ? <DataCardRow label="Примечание">{item.note}</DataCardRow> : null}
                </DataCard>
              ))}
            </DataCardList>
          </>
        )}
      </ContentCard>

      <ContentCard className={styles.pdfCard} ariaLabel="PDF партии">
        <div className={styles.pdfRow} data-qa="purchase-batch-pdf-actions">
          <div>
            <Text variant="subheader-2" as="h2">
              PDF и отправка поставщику
            </Text>
            <Text color="secondary">
              Скачайте PDF или отправьте его поставщику по email. Отметка «Отправлена»
              фиксирует факт передачи.
            </Text>
            {batch.supplierName === null ? (
              <Text color="secondary">
                Поставщик не указан — сформировать PDF и отметить отправку можно без него.
              </Text>
            ) : null}
          </div>
          <div className={styles.pdfActions}>
            {canPdf ? (
              <Button
                view="outlined"
                loading={pdfMutation.isPending}
                onClick={() => pdfMutation.mutate({ id: batch.id, number: batch.number })}
                qa="purchase-batch-pdf-button"
              >
                <Button.Icon>
                  <FileArrowDown width={16} height={16} aria-hidden />
                </Button.Icon>
                Сформировать PDF
              </Button>
            ) : null}
            {canEmail ? (
              <Button
                view="outlined"
                onClick={() => setEmailOpen(true)}
                qa="purchase-batch-email-button"
              >
                <Button.Icon>
                  <Envelope width={16} height={16} aria-hidden />
                </Button.Icon>
                Отправить по email
              </Button>
            ) : null}
            {canMarkSent && canMarkPurchaseBatchSent(batch.status) ? (
              <Button
                view="action"
                onClick={() => setMarkingSent(true)}
                qa="purchase-batch-mark-sent-button"
              >
                <Button.Icon>
                  <PaperPlane width={16} height={16} aria-hidden />
                </Button.Icon>
                Отметить отправленной
              </Button>
            ) : null}
          </div>
        </div>
      </ContentCard>

      {emailOpen && canEmail ? (
        <PurchaseBatchEmailDialog batch={batch} onClose={() => setEmailOpen(false)} />
      ) : null}

      <ConfirmDialog
        open={markingSent}
        title="Отметить партию отправленной?"
        message={
          <>
            Партия {batch.number} будет помечена как отправленная поставщику. PDF
            автоматически не отправляется — действие только фиксирует ручную передачу.
          </>
        }
        confirmLabel="Отметить отправленной"
        loading={markSentMutation.isPending}
        onConfirm={handleMarkSent}
        onClose={() => setMarkingSent(false)}
      />
    </div>
  );
}
