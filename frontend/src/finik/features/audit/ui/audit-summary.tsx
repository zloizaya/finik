/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import { Label, Text } from '@gravity-ui/uikit';
import type { AuditLog } from '../../../entities/audit';
import { auditEntityLabel } from '../model/audit-descriptions';
import { pluralizeRu, type AuditPeriodPreset } from '../model/audit-filters';
import styles from './audit.module.css';

interface AuditSummaryProps {
  total: number | undefined;
  items: AuditLog[];
  period: AuditPeriodPreset;
  periodLabel: string;
  loading: boolean;
  error?: boolean;
}

const TOP_ENTITIES_LIMIT = 3;

/** Компактная сводка над таблицей: число событий и частые сущности страницы. */
export function AuditSummary({ total, items, period, periodLabel, loading, error = false }: AuditSummaryProps) {
  const topEntities = useMemo(() => {
    const counts = new Map<string, number>();
    for (const log of items) {
      counts.set(log.entityType, (counts.get(log.entityType) ?? 0) + 1);
    }

    return [...counts.entries()]
      .sort((left, right) => right[1] - left[1] || left[0].localeCompare(right[0], 'ru'))
      .slice(0, TOP_ENTITIES_LIMIT)
      .map(([entityType, count]) => ({ label: auditEntityLabel(entityType), count }));
  }, [items]);

  const countText = `${total ?? 0} ${pluralizeRu(total ?? 0, ['событие', 'события', 'событий'])}`;

  return (
    <div className={styles.summary}>
      <Text variant="body-1" color="secondary">
        {period === 'all' ? 'За всё время: ' : `За период «${periodLabel}»: `}
        <Text as="span" variant="body-1" color="primary" className={styles.summaryCount}>
          {loading ? '…' : error ? '—' : countText}
        </Text>
      </Text>

      {topEntities.length > 0 ? (
        <div className={styles.summaryEntities} title="По текущей странице журнала">
          {topEntities.map((entity) => (
            <Label key={entity.label} size="xs" theme="normal">
              {entity.label} · {entity.count}
            </Label>
          ))}
        </div>
      ) : null}
    </div>
  );
}
