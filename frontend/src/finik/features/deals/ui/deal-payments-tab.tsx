'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Label, Tooltip } from '@gravity-ui/uikit';
import { Plus, Receipt } from '@gravity-ui/icons';
import type { CurrencyCode } from '../../../entities/currency';
import type { Deal } from '../../../entities/deal';
import {
  DEAL_PAYMENT_SOURCE_LABELS,
  DEAL_PAYMENT_STATUS_LABELS,
  DEAL_PAYMENT_STATUS_THEMES,
  dealPaymentMethodLabel,
  type DealPayment,
  type DealPaymentSummary,
} from '../../../entities/deal-payment';
import { errorToMessage } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { ErrorState } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { formatDealAmount } from './deal-money';
import { DealEmptyState } from './deal-empty-state';
import styles from './deal-detail.module.css';

interface DealPaymentsTabProps {
  deal: Deal;
  payments: DealPayment[];
  paymentSummary: DealPaymentSummary | null;
  loading: boolean;
  error: unknown;
  onRetry: () => void;
  canManage: boolean;
  currencyCodes?: CurrencyCode[];
  onAcceptPayment: () => void;
}

export function DealPaymentsTab({
  deal,
  payments,
  paymentSummary,
  loading,
  error,
  onRetry,
  canManage,
  currencyCodes,
  onAcceptPayment,
}: DealPaymentsTabProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const currency = paymentSummary?.currency ?? deal.currency;
  const paid = paymentSummary?.paid ?? null;
  const remaining = paymentSummary?.remaining ?? null;
  const total = paymentSummary?.total ?? deal.amount;
  const count = paymentSummary?.paymentsCount ?? payments.length;
  const placeholder = loading ? '…' : '—';
  const readOnlyReason = !canManage ? 'Только просмотр: недостаточно прав' : null;

  const payButton = (
    <Tooltip content={readOnlyReason ?? ''} disabled={readOnlyReason === null} disablePortal>
      <span className={styles.disabledWrap} tabIndex={readOnlyReason ? 0 : undefined}>
        <Button
          view="outlined"
          onClick={onAcceptPayment}
          disabled={!canManage}
          qa="deal-payments-accept"
        >
          <Plus width={16} height={16} aria-hidden />
          Принять оплату
        </Button>
      </span>
    </Tooltip>
  );

  const summaryStrip = (
    <div className={styles.paymentsSummaryStrip} data-qa="deal-payments-meta">
      {isMobile ? (
        <div className={styles.paymentMetric}>
          <span className={styles.cardFieldLabel}>Сумма</span>
          <span className={styles.paymentMetricValue}>
            {formatDealAmount(total, currency, currencyCodes)}
          </span>
        </div>
      ) : null}
      <div className={styles.paymentMetric}>
        <span className={styles.cardFieldLabel}>Оплачено</span>
        <span className={`${styles.paymentMetricValue} ${styles.positiveText}`}>
          {paid === null ? placeholder : formatDealAmount(paid, currency, currencyCodes)}
        </span>
      </div>
      <div className={styles.paymentMetric}>
        <span className={styles.cardFieldLabel}>Остаток</span>
        <span className={styles.paymentMetricValue}>
          {remaining === null ? placeholder : formatDealAmount(remaining, currency, currencyCodes)}
        </span>
      </div>
      <div className={styles.paymentMetric}>
        <span className={styles.cardFieldLabel}>Платежей</span>
        <span className={styles.paymentMetricValue}>{count}</span>
      </div>
    </div>
  );

  if (loading && payments.length === 0) {
    return (
      <div className={styles.tabContent} data-qa="deal-payments-tab">
        <div className={styles.tabToolbar}>
          <div className={styles.tabToolbarActions}>{payButton}</div>
        </div>
        <TableSkeleton rows={4} columns={6} label="Загрузка платежей сделки" />
      </div>
    );
  }

  if (error && payments.length === 0) {
    return (
      <div className={styles.tabContent} data-qa="deal-payments-tab">
        <div className={styles.tabToolbar}>
          <div className={styles.tabToolbarActions}>{payButton}</div>
        </div>
        <ErrorState
          message={`Не удалось загрузить платежи сделки: ${errorToMessage(error)}`}
          onRetry={onRetry}
        />
      </div>
    );
  }

  return (
    <div className={styles.tabContent} data-qa="deal-payments-tab">
      <div className={styles.tabToolbar}>
        {summaryStrip}
        <div className={styles.tabToolbarActions}>{payButton}</div>
      </div>

      {payments.length === 0 ? (
        <DealEmptyState
          icon={Receipt}
          title="Платежей нет"
          description="Платежи появятся после оплаты счёта или сделки."
          action={
            canManage ? (
              <Button view="outlined" onClick={onAcceptPayment} qa="deal-payments-accept-empty">
                <Plus width={16} height={16} aria-hidden />
                Принять оплату
              </Button>
            ) : undefined
          }
          qa="deal-payments-empty"
        />
      ) : isMobile ? (
        <ul className={styles.mobileCards} aria-label="Платежи сделки" data-qa="deal-payments-cards">
          {payments.map((payment) => (
            <li key={payment.id} className={styles.mobileCard} data-qa={`deal-payment-card-${payment.id}`}>
              <div className={styles.mobileCardHead}>
                <span className={styles.mobileCardTitle}>
                  {formatDealAmount(payment.amount, payment.currency, currencyCodes)}
                </span>
                <Label size="xs" theme={DEAL_PAYMENT_STATUS_THEMES[payment.status] ?? 'normal'}>
                  {DEAL_PAYMENT_STATUS_LABELS[payment.status] ?? payment.status}
                </Label>
              </div>
              <div className={styles.mobileCardRows}>
                <div>
                  <span className={styles.cardFieldLabel}>Дата</span>
                  <span>{payment.paidAt ? formatDateRu(payment.paidAt) : '—'}</span>
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Метод и источник</span>
                  <span>
                    {DEAL_PAYMENT_SOURCE_LABELS[payment.source] ?? payment.source} ·{' '}
                    {dealPaymentMethodLabel(payment.method)}
                  </span>
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Счёт</span>
                  {payment.invoiceId > 0 ? (
                    <a className={styles.link} href={`#/invoices/${payment.invoiceId}`}>
                      {payment.invoiceNumber ? `№${payment.invoiceNumber}` : `#${payment.invoiceId}`}
                    </a>
                  ) : (
                    <span>—</span>
                  )}
                </div>
                <div>
                  <span className={styles.cardFieldLabel}>Операция</span>
                  {payment.transactionId > 0 ? (
                    <a className={styles.link} href={`#/transactions/${payment.transactionId}`}>
                      #{payment.transactionId}
                    </a>
                  ) : (
                    <span>—</span>
                  )}
                </div>
              </div>
            </li>
          ))}
        </ul>
      ) : (
        <div className={styles.tableScroll}>
          <table className={styles.dataTable} data-qa="deal-payments-table">
            <caption className={styles.srOnly}>Платежи сделки</caption>
            <thead>
              <tr>
                <th scope="col">Дата</th>
                <th scope="col" className={styles.colNumeric}>
                  Сумма
                </th>
                <th scope="col">Метод и источник</th>
                <th scope="col">Счёт</th>
                <th scope="col">Операция</th>
                <th scope="col">Статус</th>
              </tr>
            </thead>
            <tbody>
              {payments.map((payment) => (
                <tr key={payment.id} data-qa={`deal-payment-row-${payment.id}`}>
                  <td>
                    <div className={styles.nowrapCell}>
                      {payment.paidAt ? formatDateRu(payment.paidAt) : '—'}
                    </div>
                    {payment.createdByName ? (
                      <div className={styles.secondaryText}>{payment.createdByName}</div>
                    ) : null}
                  </td>
                  <td className={`${styles.colNumeric} ${styles.amountCell}`}>
                    {formatDealAmount(payment.amount, payment.currency, currencyCodes)}
                  </td>
                  <td>
                    <div>{DEAL_PAYMENT_SOURCE_LABELS[payment.source] ?? payment.source}</div>
                    <div className={styles.secondaryText}>
                      {dealPaymentMethodLabel(payment.method)}
                    </div>
                  </td>
                  <td>
                    {payment.invoiceId > 0 ? (
                      <a className={styles.link} href={`#/invoices/${payment.invoiceId}`}>
                        {payment.invoiceNumber ? `№${payment.invoiceNumber}` : `#${payment.invoiceId}`}
                      </a>
                    ) : (
                      <span className={styles.secondaryText}>—</span>
                    )}
                  </td>
                  <td>
                    {payment.transactionId > 0 ? (
                      <a className={styles.link} href={`#/transactions/${payment.transactionId}`}>
                        #{payment.transactionId}
                      </a>
                    ) : (
                      <span className={styles.secondaryText}>—</span>
                    )}
                  </td>
                  <td>
                    <Label size="xs" theme={DEAL_PAYMENT_STATUS_THEMES[payment.status] ?? 'normal'}>
                      {DEAL_PAYMENT_STATUS_LABELS[payment.status] ?? payment.status}
                    </Label>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
