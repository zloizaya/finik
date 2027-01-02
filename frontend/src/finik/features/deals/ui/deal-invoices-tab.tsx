'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Label, Tooltip } from '@gravity-ui/uikit';
import { Plus, Receipt } from '@gravity-ui/icons';
import type { CurrencyCode } from '../../../entities/currency';
import type { Deal } from '../../../entities/deal';
import { INVOICE_STATUS_LABELS, type Invoice } from '../../../entities/invoice';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import {
  useCreateInvoiceFromDealMutation,
  useInvoicesQuery,
} from '../../invoices/api/invoices-api';
import { InvoicePaymentModal } from '../../invoices/ui/invoice-payment-modal';
import { useDownloadPdfMutation } from '../../pdf/api/pdf-api';
import { navigateToInvoice } from '../../../app/router';
import { formatDealAmount } from './deal-money';
import { DealEmptyState } from './deal-empty-state';
import styles from './deal-detail.module.css';

interface DealInvoicesTabProps {
  deal: Deal;
  invoices: Invoice[];
  feedLoading: boolean;
  feedError: unknown;
  onRetry: () => void;
  canManage: boolean;
  currencyCodes?: CurrencyCode[];
  onOpenCreate: () => void;
  onChanged: () => void;
}

function statusTheme(
  status: Invoice['status'],
): 'success' | 'danger' | 'info' | 'normal' | 'warning' {
  if (status === 'paid') return 'success';
  if (status === 'overdue') return 'danger';
  if (status === 'cancelled') return 'normal';
  if (status === 'partially_paid') return 'warning';
  return 'info';
}

export function DealInvoicesTab({
  deal,
  invoices,
  feedLoading,
  feedError,
  onRetry,
  canManage,
  currencyCodes,
  onOpenCreate,
  onChanged,
}: DealInvoicesTabProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const invoicesQuery = useInvoicesQuery(
    { dealId: deal.id, page: 1, perPage: 200 },
    { silentForbidden: true },
  );
  const createFromDeal = useCreateInvoiceFromDealMutation();
  const pdfMutation = useDownloadPdfMutation();
  const [paymentInvoice, setPaymentInvoice] = useState<Invoice | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  const mergedInvoices = useMemo(() => {
    const byId = new Map<number, Invoice>();
    for (const invoice of invoices) byId.set(invoice.id, invoice);
    for (const invoice of invoicesQuery.data?.items ?? []) {
      if (invoice.dealId === deal.id) byId.set(invoice.id, invoice);
    }
    return [...byId.values()].sort((left, right) => right.id - left.id);
  }, [invoices, invoicesQuery.data, deal.id]);

  const createFromDealAction = async () => {
    if (!canManage || createFromDeal.isPending) return;
    setActionError(null);
    try {
      const created = await createFromDeal.mutateAsync(deal.id);
      notifySuccess('Счёт создан из сделки', created?.number);
      onChanged();
      if (created?.id) navigateToInvoice(created.id);
    } catch (error) {
      const message = errorToMessage(error);
      setActionError(message);
      notifyError('Не удалось создать счёт из сделки', message);
    }
  };

  const readOnlyReason = !canManage ? 'Только просмотр: недостаточно прав' : null;
  const busy = createFromDeal.isPending;

  const toolbar = (
    <div className={styles.tabToolbar}>
      <div className={styles.tabToolbarActions}>
        <Tooltip content={readOnlyReason ?? ''} disabled={readOnlyReason === null} disablePortal>
          <span className={styles.disabledWrap} tabIndex={readOnlyReason ? 0 : undefined}>
            <Button
              view="outlined"
              onClick={onOpenCreate}
              disabled={!canManage}
              qa="deal-invoice-create"
            >
              <Plus width={16} height={16} aria-hidden />
              Создать счёт
            </Button>
          </span>
        </Tooltip>
        <Tooltip content={readOnlyReason ?? ''} disabled={readOnlyReason === null} disablePortal>
          <span className={styles.disabledWrap} tabIndex={readOnlyReason ? 0 : undefined}>
            <Button
              view="outlined"
              loading={busy}
              onClick={() => void createFromDealAction()}
              disabled={!canManage || busy}
              qa="deal-invoice-from-deal"
            >
              <Receipt width={16} height={16} aria-hidden />
              Счёт из сделки
            </Button>
          </span>
        </Tooltip>
      </div>
    </div>
  );

  if (feedLoading && mergedInvoices.length === 0) {
    return (
      <div className={styles.tabContent} data-qa="deal-invoices-tab">
        {toolbar}
        <TableSkeleton rows={4} columns={5} label="Загрузка счетов сделки" />
      </div>
    );
  }

  if (feedError && mergedInvoices.length === 0) {
    return (
      <div className={styles.tabContent} data-qa="deal-invoices-tab">
        {toolbar}
        <ErrorState
          message={`Не удалось загрузить счета сделки: ${errorToMessage(feedError)}`}
          onRetry={onRetry}
        />
      </div>
    );
  }

  const actions = (invoice: Invoice) => (
    <div className={styles.inlineActions}>
      <Button
        view="flat"
        size="s"
        href={`#/invoices/${invoice.id}`}
        qa={`deal-invoice-open-${invoice.id}`}
      >
        Открыть
      </Button>
      <Button
        view="flat"
        size="s"
        onClick={() =>
          pdfMutation.mutate({ kind: 'invoice', id: invoice.id, number: invoice.number, date: invoice.issuedAt })
        }
        qa={`deal-invoice-pdf-${invoice.id}`}
      >
        PDF
      </Button>
      {invoice.outstanding > 0 && canManage ? (
        <Button
          view="flat"
          size="s"
          onClick={() => setPaymentInvoice(invoice)}
          qa={`deal-invoice-pay-${invoice.id}`}
        >
          Оплата
        </Button>
      ) : null}
    </div>
  );

  return (
    <div className={styles.tabContent} data-qa="deal-invoices-tab">
      {toolbar}
      {actionError ? (
        <div className={styles.inlineAlert} role="alert" data-qa="deal-invoices-error">
          {actionError}
        </div>
      ) : null}

      {mergedInvoices.length === 0 ? (
        <DealEmptyState
          icon={Receipt}
          title="Счетов пока нет"
          description="Создайте счёт вручную или сформируйте счёт из позиций сделки."
          action={
            canManage ? (
              <>
                <Button view="outlined" onClick={onOpenCreate} qa="deal-invoice-create-empty">
                  <Plus width={16} height={16} aria-hidden />
                  Создать счёт
                </Button>
                <Button
                  view="outlined"
                  loading={busy}
                  onClick={() => void createFromDealAction()}
                  qa="deal-invoice-from-deal-empty"
                >
                  Счёт из сделки
                </Button>
              </>
            ) : undefined
          }
          qa="deal-invoices-empty"
        />
      ) : isMobile ? (
        <ul className={styles.mobileCards} aria-label="Счета сделки" data-qa="deal-invoices-cards">
          {mergedInvoices.map((invoice) => (
            <li key={invoice.id} className={styles.mobileCard} data-qa={`deal-invoice-card-${invoice.id}`}>
              <div className={styles.mobileCardHead}>
                <span className={styles.mobileCardTitle}>Счёт №{invoice.number}</span>
                <Label size="xs" theme={statusTheme(invoice.status)}>
                  {INVOICE_STATUS_LABELS[invoice.status] ?? invoice.status}
                </Label>
              </div>
              <div className={styles.mobileCardRows}>
                <div>
                  <span className={styles.cardFieldLabel}>Дата</span>
                  <span>{formatDateRu(invoice.issuedAt)}</span>
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Сумма</span>
                  <span className={styles.numericValue}>
                    {formatDealAmount(invoice.totalAmount ?? invoice.amount, invoice.currency, currencyCodes)}
                  </span>
                </div>
              </div>
              {actions(invoice)}
            </li>
          ))}
        </ul>
      ) : (
        <div className={styles.tableScroll}>
          <table className={styles.dataTable} data-qa="deal-invoices-table">
            <caption className={styles.srOnly}>Счета сделки</caption>
            <thead>
              <tr>
                <th scope="col">Номер</th>
                <th scope="col">Дата</th>
                <th scope="col" className={styles.colNumeric}>
                  Сумма
                </th>
                <th scope="col">Статус</th>
                <th scope="col" className={styles.colActions}>
                  <span className={styles.srOnly}>Действия</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {mergedInvoices.map((invoice) => (
                <tr key={invoice.id} data-qa={`deal-invoice-row-${invoice.id}`}>
                  <td className={styles.strongCell}>№{invoice.number}</td>
                  <td className={styles.nowrapCell}>{formatDateRu(invoice.issuedAt)}</td>
                  <td className={`${styles.colNumeric} ${styles.amountCell}`}>
                    {formatDealAmount(invoice.totalAmount ?? invoice.amount, invoice.currency, currencyCodes)}
                  </td>
                  <td>
                    <Label size="xs" theme={statusTheme(invoice.status)}>
                      {INVOICE_STATUS_LABELS[invoice.status] ?? invoice.status}
                    </Label>
                  </td>
                  <td className={styles.colActions}>{actions(invoice)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <InvoicePaymentModal
        open={paymentInvoice !== null}
        invoice={paymentInvoice}
        onClose={() => {
          setPaymentInvoice(null);
          onChanged();
        }}
      />
    </div>
  );
}
