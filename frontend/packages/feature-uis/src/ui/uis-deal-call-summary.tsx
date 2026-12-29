'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Skeleton } from '@gravity-ui/uikit';
import { HandsetArrowIn, HandsetArrowOut } from '@gravity-ui/icons';
import { formatDateTimeRu } from '@/finik/shared/lib/date';
import { useUisCallLogsQuery } from '../api/uis-api';
import styles from './uis-deal-call-summary.module.css';

export interface UisDealCallSummaryProps {
  dealId?: number | null;
  counterpartyId?: number | null;
  onOpenJournal?: () => void;
}

function callNumber(call: {
  direction: 'in' | 'out';
  fromNumber: string | null;
  toNumber: string | null;
}): string {
  return call.direction === 'in' ? call.fromNumber ?? '—' : call.toNumber ?? '—';
}

/** Компактная строка последнего звонка по сделке + ссылка на журнал. */
export function UisDealCallSummary({
  dealId = null,
  counterpartyId = null,
  onOpenJournal,
}: UisDealCallSummaryProps) {
  const query = useUisCallLogsQuery(
    {
      dealId: dealId ?? null,
      counterpartyId: dealId === null ? counterpartyId : null,
      perPage: 1,
    },
    { enabled: dealId !== null || counterpartyId !== null },
  );
  const call = query.data?.items[0] ?? null;

  return (
    <div className={styles.summary} data-qa="uis-deal-call-summary">
      <div className={styles.info}>
        {query.isLoading ? (
          <Skeleton width={170} height={16} />
        ) : query.isError ? (
          <>
            <span className={styles.muted}>Не удалось загрузить звонки</span>
            <Button
              view="flat"
              size="s"
              onClick={() => void query.refetch()}
              qa="deal-calls-retry"
            >
              Повторить
            </Button>
          </>
        ) : call === null ? (
          <span className={styles.muted}>Звонков нет</span>
        ) : (
          <>
            <span className={styles.icon} aria-hidden>
              {call.direction === 'in' ? (
                <HandsetArrowIn width={16} height={16} />
              ) : (
                <HandsetArrowOut width={16} height={16} />
              )}
            </span>
            <span className={styles.text} title={`${call.directionLabel} · ${callNumber(call)} · ${call.statusLabel}`}>
              <span className={styles.primaryText}>
                {call.direction === 'in' ? 'Входящий' : 'Исходящий'} · {callNumber(call)}
              </span>
              <span className={styles.meta}>
                {call.startedAt ? formatDateTimeRu(call.startedAt) : '—'} · {call.statusLabel}
              </span>
            </span>
          </>
        )}
      </div>
      {onOpenJournal ? (
        <Button
          view="flat"
          size="s"
          onClick={onOpenJournal}
          qa="deal-calls-journal-open"
        >
          Журнал звонков
        </Button>
      ) : null}
    </div>
  );
}
