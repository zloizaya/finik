/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Label, Progress, Text } from '@gravity-ui/uikit';
import type { CurrencyCode } from '../../../entities/currency';
import type { DealPaymentSummary as DealPaymentSummaryData } from '../../../entities/deal-payment';
import { asKopecks, type Kopecks } from '../../../shared/lib/money';
import { formatDealAmount } from './deal-money';
import styles from './deal-payment-summary.module.css';

interface DealPaymentSummaryProps {
  summary: DealPaymentSummaryData | null;
  currencyCodes?: CurrencyCode[];
  fallbackTotal: Kopecks;
  fallbackCurrency: string;
  loading?: boolean;
  compact?: boolean;
  qa?: string;
}

/** Итоги оплаты сделки: сумма, оплачено, остаток и прогресс. */
export function DealPaymentSummary({
  summary,
  currencyCodes,
  fallbackTotal,
  fallbackCurrency,
  loading = false,
  compact = false,
  qa,
}: DealPaymentSummaryProps) {
  const total = summary?.total ?? fallbackTotal;
  const currency = summary?.currency ?? fallbackCurrency;
  const paid = summary?.paid ?? null;
  const remaining = summary?.remaining ?? null;
  const progress = summary?.progressPercent ?? null;
  const missingRates = summary?.missingRates ?? [];
  const overpaid = summary?.overpaid ?? asKopecks(0);
  const placeholder = loading ? '…' : '—';

  return (
    <section
      className={compact ? `${styles.summary} ${styles.compact}` : styles.summary}
      aria-busy={loading}
      data-qa={qa}
    >
      <div className={styles.metrics}>
        <div className={styles.metric}>
          <Text variant="caption-2" color="secondary">
            Сумма сделки
          </Text>
          <span className={styles.value}>
            {formatDealAmount(total, currency, currencyCodes)}
          </span>
        </div>
        <div className={styles.metric}>
          <Text variant="caption-2" color="secondary">
            Оплачено
          </Text>
          <span className={`${styles.value} ${styles.paid}`}>
            {paid === null
              ? placeholder
              : formatDealAmount(paid, currency, currencyCodes)}
          </span>
        </div>
        <div className={styles.metric}>
          <Text variant="caption-2" color="secondary">
            Осталось оплатить
          </Text>
          <span className={`${styles.value} ${remaining !== null && remaining > 0 ? styles.remaining : ''}`}>
            {remaining === null
              ? placeholder
              : formatDealAmount(remaining, currency, currencyCodes)}
          </span>
        </div>
      </div>

      {progress !== null ? (
        <div className={styles.progressBlock}>
          <Progress value={progress} size="xs" theme={progress >= 100 ? 'success' : 'default'} aria-hidden />
          <div
            className={styles.progressMeta}
            role="progressbar"
            aria-label="Прогресс оплаты сделки"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.round(progress)}
            aria-valuetext={`${progress.toFixed(1)}% оплачено`}
          >
            <Text variant="caption-2" color="secondary">
              {progress.toFixed(1)}% оплачено
            </Text>
            {overpaid > 0 ? (
              <Label size="xs" theme="warning">
                Переплата {formatDealAmount(overpaid, currency, currencyCodes)}
              </Label>
            ) : null}
          </div>
        </div>
      ) : null}

      {missingRates.length > 0 ? (
        <Text variant="caption-2" color="warning">
          Нет курса для {missingRates.join(', ')} — итоги не рассчитаны
        </Text>
      ) : null}
    </section>
  );
}
