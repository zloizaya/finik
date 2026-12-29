/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Label, Progress } from '@gravity-ui/uikit';
import {
  invoiceDiscountAmount,
  invoiceLineDiscountAmount,
  invoiceTotalAmount,
  invoiceVatAmount,
  type Invoice,
} from '../../../entities/invoice';
import { formatDateRu, today } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import {
  invoiceOverdueDays,
  invoicePaymentPercent,
  invoicePaymentPercentForAmount,
  isInvoiceOverdue,
  type InvoiceDraftPreview,
} from '../model/invoice-detail-model';
import styles from './invoice-summary.module.css';

function pluralDays(days: number): string {
  const mod10 = days % 10;
  const mod100 = days % 100;
  if (mod10 === 1 && mod100 !== 11) return `${days} день`;
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return `${days} дня`;
  return `${days} дней`;
}

export interface InvoiceSummaryProps {
  invoice: Invoice;
  /** Предпросмотр черновика позиций/скидок, пока есть несохранённые изменения. */
  draft?: InvoiceDraftPreview | null;
  dirty?: boolean;
}

/** Сводка счёта: сумма, оплата, остаток, срок оплаты и прогресс оплаты. */
export function InvoiceSummary({ invoice, draft = null, dirty = false }: InvoiceSummaryProps) {
  const activeDraft = dirty ? draft : null;
  const currency = invoice.currency;
  const total = activeDraft ? asKopecks(activeDraft.totalAmount) : invoiceTotalAmount(invoice);
  const overdue = isInvoiceOverdue(invoice);
  const overdueDays = invoiceOverdueDays(invoice, today());
  const paid = invoice.paidAmount;
  const outstanding = activeDraft
    ? asKopecks(Math.max(0, total - paid))
    : invoice.outstanding;
  const draftBelowPaid = activeDraft !== null && total < paid;
  const percent = activeDraft
    ? invoicePaymentPercentForAmount(total, paid)
    : invoicePaymentPercent(invoice);
  const discountsTotal = asKopecks(
    activeDraft
      ? activeDraft.lineDiscountAmount + activeDraft.invoiceDiscountAmount
      : invoiceLineDiscountAmount(invoice) + invoiceDiscountAmount(invoice),
  );
  const vat = activeDraft ? activeDraft.vatAmount : invoiceVatAmount(invoice);

  return (
    <section className={styles.summary} aria-label="Сводка по счёту" data-qa="invoice-summary">
      <div className={styles.kpiGrid} data-qa="invoice-kpi-grid">
        <article className={styles.kpiCard} aria-label="Сумма счёта">
          <div className={styles.kpiLabelRow}>
            <span className={styles.kpiLabel}>Сумма</span>
            {dirty ? (
              <span
                className={styles.dirtyIndicator}
                role="status"
                aria-live="polite"
                data-qa="invoice-summary-dirty"
              >
                Есть несохранённые изменения
              </span>
            ) : null}
          </div>
          <span className={styles.kpiValue} data-qa="invoice-kpi-total">
            {formatKopecks(total, currency)}
          </span>
          {discountsTotal > 0 || vat > 0 ? (
            <span className={styles.kpiHint}>
              {discountsTotal > 0 ? `Скидка ${formatKopecks(discountsTotal, currency)}` : null}
              {discountsTotal > 0 && vat > 0 ? ' · ' : null}
              {vat > 0 ? `НДС ${formatKopecks(vat, currency)}` : null}
            </span>
          ) : null}
        </article>

        <article className={styles.kpiCard} aria-label="Оплачено">
          <span className={styles.kpiLabel}>Оплачено</span>
          <span className={`${styles.kpiValue} ${paid > 0 ? styles.kpiPositive : ''}`} data-qa="invoice-kpi-paid">
            {formatKopecks(paid, currency)}
          </span>
          {total > 0 ? (
            <span className={styles.kpiHint}>{percent.toFixed(1).replace('.', ',')}% от суммы</span>
          ) : null}
          <div
            className={styles.kpiProgress}
            role="progressbar"
            aria-label="Прогресс оплаты счёта"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(percent)}
            aria-valuetext={`${percent.toFixed(1).replace('.', ',')}% оплачено`}
          >
            <Progress
              value={Math.min(100, Math.max(0, percent))}
              size="s"
              theme={percent >= 100 ? 'success' : overdue ? 'danger' : 'default'}
              aria-hidden
            />
          </div>
        </article>

        <article className={styles.kpiCard} aria-label="Остаток к оплате">
          <span className={styles.kpiLabel}>Остаток</span>
          <span
            className={`${styles.kpiValue} ${outstanding > 0 || draftBelowPaid ? styles.kpiDanger : styles.kpiPositive}`}
            data-qa="invoice-kpi-outstanding"
          >
            {outstanding > 0 || draftBelowPaid
              ? formatKopecks(outstanding, currency)
              : 'Оплачен полностью'}
          </span>
          {draftBelowPaid ? (
            <span className={styles.kpiHintDanger}>Сумма черновика меньше оплаченной</span>
          ) : invoice.status === 'cancelled' ? (
            <span className={styles.kpiHint}>Счёт отменён</span>
          ) : null}
        </article>

        <article
          className={overdue ? `${styles.kpiCard} ${styles.kpiCardOverdue}` : styles.kpiCard}
          aria-label="Срок оплаты"
          data-qa="invoice-due-card"
        >
          <span className={styles.kpiLabel}>Срок оплаты</span>
          <span className={styles.kpiValue} data-qa="invoice-kpi-due">
            {invoice.dueAt ? formatDateRu(invoice.dueAt) : '—'}
          </span>
          {overdue ? (
            <Label theme="danger" size="xs" qa="invoice-overdue-badge">
              Просрочено на {pluralDays(overdueDays)}
            </Label>
          ) : (
            <span className={styles.kpiHint}>
              {invoice.dueAt ? 'Оплатить до указанной даты' : 'Срок не указан'}
            </span>
          )}
        </article>
      </div>

    </section>
  );
}
