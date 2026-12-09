/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import { Card, Select, Text, TextInput } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { AUDIT_ACTION_LABELS } from '../../../entities/audit';
import type { User } from '../../../entities/user';
import { fromApiDate, toApiDate } from '../../../shared/lib/date';
import { ResponsiveFilters } from '../../../shared/ui/data-table';
import { useUsersQuery } from '../../auth/api/auth-api';
import { auditEntityLabel, auditEntityOptionGroups } from '../model/audit-descriptions';
import {
  AUDIT_PERIOD_OPTIONS,
  buildAuditPeriodRange,
  countActiveAuditFilters,
  type AuditActionFilter,
  type AuditFilterState,
  type AuditPeriodPreset,
} from '../model/audit-filters';
import styles from './audit.module.css';

interface AuditFiltersProps {
  value: AuditFilterState;
  onChange: (patch: Partial<AuditFilterState>) => void;
  onReset: () => void;
  total: number | undefined;
  loading: boolean;
  error?: boolean;
}

const ACTION_OPTIONS = [
  { value: 'all', content: 'Любое действие' },
  ...Object.entries(AUDIT_ACTION_LABELS).map(([value, content]) => ({ value, content })),
];

const PERIOD_OPTIONS = [
  ...AUDIT_PERIOD_OPTIONS.map((option) => ({ value: option.value, content: option.label })),
];

const ENTITY_ALL_OPTION = { value: 'all', content: 'Все сущности' };

/** Панель фильтров журнала аудита (desktop — 1–2 строки, mobile — popover). */
export function AuditFilters({ value, onChange, onReset, total, loading, error = false }: AuditFiltersProps) {
  const usersQuery = useUsersQuery(true);

  const userOptions = useMemo(() => {
    const options = [{ value: 'all', content: 'Все пользователи' }];
    const seen = new Set<string>(['all']);

    for (const user of usersQuery.data ?? []) {
      options.push({ value: user.userId, content: formatUserOption(user) });
      seen.add(user.userId);
    }

    // Пользователь мог быть удалён — не теряем выбранное значение из URL.
    if (value.userId !== '' && !seen.has(value.userId)) {
      options.push({
        value: value.userId,
        content: `Пользователь #${value.userId}`,
      });
    }

    return options;
  }, [usersQuery.data, value.userId]);

  const entityGroups = useMemo(() => {
    const groups = [
      { label: '', options: [ENTITY_ALL_OPTION] },
      ...auditEntityOptionGroups().map((group) => ({
        label: group.label,
        options: group.options,
      })),
    ];

    const known = new Set(groups.flatMap((group) => group.options.map((option) => option.value)));
    if (value.entityType !== '' && !known.has(value.entityType)) {
      groups.push({
        label: 'Другое',
        options: [
          {
            value: value.entityType,
            content: auditEntityLabel(value.entityType),
          },
        ],
      });
    }

    return groups;
  }, [value.entityType]);

  const range = buildAuditPeriodRange(value);
  const pickerValue: RangeValue<DateTime> | null =
    value.period === 'custom' && range
      ? (() => {
          const start = fromApiDate(range.from);
          const end = fromApiDate(range.to);
          return start && end ? { start, end } : null;
        })()
      : null;

  const updatePeriod = (next: AuditPeriodPreset) => {
    if (next === 'custom') {
      const fallback = range ?? buildAuditPeriodRange({ period: 'month', from: '', to: '' });
      onChange({
        period: 'custom',
        from: fallback?.from ?? '',
        to: fallback?.to ?? '',
        page: 1,
      });
      return;
    }

    onChange({ period: next, from: '', to: '', page: 1 });
  };

  const updateRange = (next: RangeValue<DateTime> | null) => {
    if (!next) {
      onChange({ period: 'all', from: '', to: '', page: 1 });
      return;
    }

    onChange({
      period: 'custom',
      from: toApiDate(next.start),
      to: toApiDate(next.end),
      page: 1,
    });
  };

  return (
    <Card view="filled" className={styles.filtersCard} aria-label="Фильтры журнала аудита">
      <div className={styles.filtersHeader}>
        <Text variant="subheader-2" as="h2">
          Фильтры
        </Text>
        <span className={styles.resultCount} role="status" aria-live="polite">
          Найдено: {error ? '—' : loading ? '…' : (total ?? 0)}
        </span>
      </div>

      <ResponsiveFilters
        activeCount={countActiveAuditFilters(value)}
        onReset={onReset}
      >
        <div className={styles.entityField}>
          <Select
            label="Сущность"
            width="max"
            filterable
            filterPlaceholder="Поиск сущности"
            virtualizationThreshold={100}
            value={[value.entityType || 'all']}
            options={entityGroups}
            onUpdate={(next) => onChange({ entityType: next[0] === 'all' ? '' : (next[0] ?? ''), page: 1 })}
            qa="audit-entity-type-filter"
          />
        </div>

        <div className={styles.idField}>
          <TextInput
            label="ID сущности"
            placeholder="Например 42"
            value={value.entityId}
            onUpdate={(next) =>
              onChange({ entityId: next.replace(/\D/g, '').slice(0, 18), page: 1 })
            }
            controlProps={{ inputMode: 'numeric', pattern: '[0-9]*', maxLength: 18 }}
            hasClear
            qa="audit-entity-id-filter"
          />
        </div>

        <div className={styles.userField}>
          <Select
            label="Пользователь"
            width="max"
            filterable
            filterPlaceholder="Имя или email"
            loading={usersQuery.isLoading}
            value={[value.userId || 'all']}
            options={userOptions}
            onUpdate={(next) =>
              onChange({ userId: next[0] === 'all' ? '' : (next[0] ?? ''), page: 1 })
            }
            qa="audit-user-filter"
          />
        </div>

        <div className={styles.actionField}>
          <Select
            label="Действие"
            width="max"
            value={[value.action]}
            options={ACTION_OPTIONS}
            onUpdate={(next) => {
              const action = (next[0] ?? 'all') as AuditActionFilter;
              if (action === 'all' || action in AUDIT_ACTION_LABELS) {
                onChange({ action: action as AuditActionFilter, page: 1 });
              }
            }}
            qa="audit-action-filter"
          />
        </div>

        <div className={styles.periodField}>
          <Select
            label="Период"
            width="max"
            value={[value.period]}
            options={PERIOD_OPTIONS}
            onUpdate={(next) => updatePeriod((next[0] ?? 'all') as AuditPeriodPreset)}
            qa="audit-period-filter"
          />
        </div>

        {value.period === 'custom' ? (
          <div className={styles.rangeField}>
            <RangeDatePicker
              label="Свой период"
              format="DD.MM.YYYY"
              value={pickerValue}
              onUpdate={updateRange}
              size="m"
              aria-label="Свой период аудита"
            />
          </div>
        ) : null}
      </ResponsiveFilters>
    </Card>
  );
}

function formatUserOption(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();

  return name === '' ? user.email : `${name} — ${user.email}`;
}
