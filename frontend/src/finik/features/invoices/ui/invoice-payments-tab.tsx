/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Label, Tooltip } from '@gravity-ui/uikit';
import { Plus, Receipt } from '@gravity-ui/icons';
import {
  INVOICE_PAYMENT_SOURCE_LABELS,
  INVOICE_PAYMENT_STATUS_LABELS,
  INVOICE_PAYMENT_STATUS_THEMES,
  invoicePaymentMethodLabel,
  type Invoice,
} from '../../../entities/invoice';
import { ApiError } from '../../../shared/api/http-client';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { EmptyState, ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useInvoicePaymentsQuery } from '../api/invoices-api';
import { canRegisterPayment } from '../model/invoice-detail-model';
import styles from './invoice-payments-tab.module.css';

interface InvoicePaymentsTabProps {
  invoice: Invoice;
  canPay: boolean;
  payDisabledReason?: string | null;
  onPay: () => void;
}

/** Вкладка «Платежи»: список платежей, итоги и приём оплаты. */
export function InvoicePaymentsTab({
  invoice,
  canPay,
  payDisabledReason,
  onPay,
}: InvoicePaymentsTabProps) {
  const canViewPayments = usePermission(PERMISSIONS.invoicePaymentsList);
  const paymentsQuery = useInvoicePaymentsQuery(invoice.id, {
    enabled: canViewPayments,
    silentForbidden: true,
  });
  const payments = paymentsQuery.data ?? [];
  const canPayNow = canRegisterPayment(invoice);
  const currency = invoice.currency;

  const addButton = canPayNow ? (
    canPay ? (
      <Button
        view="action"
        size="m"
        onClick={onPay}
        qa="invoice-payment-add-button"
      >
        <Plus width={16} height={16} aria-hidden />
        Платёж
      </Button>
    ) : (
      <Tooltip content={payDisabledReason ?? 'Недостаточно прав для приёма оплаты'} disablePortal>
        <span className={styles.disabledWrap}>
          <Button view="action" size="m" disabled qa="invoice-payment-add-button">
            <Plus width={16} height={16} aria-hidden />
            Платёж
          </Button>
        </span>
      </Tooltip>
    )
  ) : null;

  let content: React.ReactNode;
  if (!canViewPayments) {
    content = (
      <div className={styles.noAccess} role="note">
        Нет доступа к списку платежей по счёту.
      </div>
    );
  } else if (paymentsQuery.isLoading) {
    content = <TableSkeleton rows={3} columns={6} label="Загрузка платежей" />;
  } else if (paymentsQuery.isError) {
    const forbidden =
      paymentsQuery.error instanceof ApiError && paymentsQuery.error.status === 403;
    content = (
      <ErrorState
        message={
          forbidden
            ? 'Нет доступа к платежам счёта.'
            : `Не удалось загрузить платежи: ${paymentsQuery.error.message}`
        }
        onRetry={() => void paymentsQuery.refetch()}
      />
    );
  } else if (payments.length === 0) {
    content = (
      <EmptyState
        icon={<Receipt width={40} height={40} aria-hidden />}
        title="Платежей пока нет"
        description="Зарегистрируйте оплату по счёту — она появится здесь вместе со ссылкой на транзакцию."
        action={
          canPayNow && canPay ? (
            <Button view="action" onClick={onPay} qa="invoice-payments-empty-pay">
              Принять оплату
            </Button>
          ) : undefined
        }
      />
    );
  } else {
    content = (
      <div className={styles.tableScroll}>
        <table className={styles.table} data-qa="invoice-payments-table">
          <caption className={styles.srOnly}>Платежи по счёту</caption>
          <thead>
            <tr>
              <th scope="col">Дата</th>
              <th scope="col" className={styles.numeric}>
                Сумма
              </th>
              <th scope="col">Способ</th>
              <th scope="col">Источник</th>
              <th scope="col">Статус</th>
              <th scope="col">Транзакция</th>
            </tr>
          </thead>
          <tbody>
            {payments.map((payment) => (
              <tr key={payment.id} data-qa={`invoice-payment-row-${payment.id}`}>
                <td className={styles.date}>{formatDateRu(payment.paidAt)}</td>
                <td className={`${styles.numeric} ${styles.amount}`}>
                  {formatKopecks(payment.amount, currency)}
                </td>
                <td>{invoicePaymentMethodLabel(payment.method)}</td>
                <td>
                  <Label
                    size="xs"
                    theme={payment.source === 'bank' ? 'info' : 'normal'}
                    qa={`invoice-payment-source-${payment.id}`}
                  >
                    {INVOICE_PAYMENT_SOURCE_LABELS[payment.source]}
                  </Label>
                </td>
                <td>
                  <Label
                    size="xs"
                    theme={INVOICE_PAYMENT_STATUS_THEMES[payment.status]}
                  >
                    {INVOICE_PAYMENT_STATUS_LABELS[payment.status]}
                  </Label>
                </td>
                <td>
                  {payment.transactionId > 0 ? (
                    <a
                      className={styles.link}
                      href={`#/transactions/${payment.transactionId}`}
                      aria-label={`Открыть транзакцию #${payment.transactionId}`}
                      data-qa={`invoice-payment-transaction-${payment.id}`}
                    >
                      #{payment.transactionId}
                    </a>
                  ) : (
                    <span className={styles.muted}>—</span>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  }

  return (
    <div className={styles.tab} data-qa="invoice-payments-tab">
      <div className={styles.summaryStrip}>
        <div className={styles.summaryMetrics}>
          <div className={styles.metric}>
            <span className={styles.metricLabel}>Оплачено</span>
            <span className={`${styles.metricValue} ${styles.positive}`}>
              {formatKopecks(invoice.paidAmount, currency)}
            </span>
          </div>
          <div className={styles.metric}>
            <span className={styles.metricLabel}>Остаток</span>
            <span className={`${styles.metricValue} ${invoice.outstanding > 0 ? styles.danger : ''}`}>
              {invoice.outstanding > 0
                ? formatKopecks(invoice.outstanding, currency)
                : 'Оплачен полностью'}
            </span>
          </div>
          {canViewPayments && paymentsQuery.isSuccess ? (
            <div className={styles.metric}>
              <span className={styles.metricLabel}>Платежей</span>
              <span className={styles.metricValue}>{payments.length}</span>
            </div>
          ) : null}
        </div>
        {addButton}
      </div>
      {content}
    </div>
  );
}
