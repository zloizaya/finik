'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { Button, Label, Text } from '@gravity-ui/uikit';
import { Calendar, Check, ChevronDown, CircleExclamation, Clock, Xmark } from '@gravity-ui/icons';
import { TAX_STATUS_LABELS } from '../../../entities/tax-obligation';
import type { TaxObligation, TaxObligationStatus } from '../../../entities/tax-obligation';
import { formatDateRu } from '../../../shared/lib/date';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { TAX_STATUS_THEMES, taxKindLabel } from './tax-labels';
import styles from './tax-calendar.module.css';

const MONTH_NAMES = [
  'Январь',
  'Февраль',
  'Март',
  'Апрель',
  'Май',
  'Июнь',
  'Июль',
  'Август',
  'Сентябрь',
  'Октябрь',
  'Ноябрь',
  'Декабрь',
];

const STATUS_ICONS: Record<TaxObligationStatus, ReactNode> = {
  overdue: <CircleExclamation width={12} height={12} aria-hidden />,
  planned: <Clock width={12} height={12} aria-hidden />,
  paid: <Check width={12} height={12} aria-hidden />,
  cancelled: <Xmark width={12} height={12} aria-hidden />,
};

interface ObligationGroup {
  key: string;
  label: string;
  items: TaxObligation[];
  total: number | null;
  overdueCount: number;
}

interface GroupToggleProps {
  group: ObligationGroup;
  collapsed: boolean;
  controlsId: string;
  titleId: string;
  onToggle: () => void;
}

interface RowActionsProps {
  item: TaxObligation;
  onPay: (obligation: TaxObligation) => void;
  onCancel: (obligation: TaxObligation) => void;
  payPendingId?: number;
  cancelPendingId?: number;
}

export interface TaxObligationsTableProps {
  obligations: TaxObligation[];
  onPay: (obligation: TaxObligation) => void;
  onCancel: (obligation: TaxObligation) => void;
  payPendingId?: number;
  cancelPendingId?: number;
}

function sumAmounts(items: TaxObligation[]): number | null {
  let total = 0;
  let hasAmount = false;
  for (const item of items) {
    if (item.amount !== null) {
      total += item.amount;
      hasAmount = true;
    }
  }
  return hasAmount ? total : null;
}

function formatAmount(amount: number | null): string {
  return amount === null ? '—' : formatKopecks(asKopecks(amount));
}

function pluralObligations(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return 'обязательство';
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return 'обязательства';
  return 'обязательств';
}

function monthLabel(key: string): string {
  if (key === 'unknown') return 'Без срока';
  const [year, month] = key.split('-');
  const index = Number(month) - 1;
  return `${MONTH_NAMES[index] ?? key} ${year}`;
}

function buildGroups(obligations: TaxObligation[]): ObligationGroup[] {
  const buckets = new Map<string, TaxObligation[]>();
  for (const item of obligations) {
    const key = /^\d{4}-\d{2}/.test(item.dueDate) ? item.dueDate.slice(0, 7) : 'unknown';
    const bucket = buckets.get(key);
    if (bucket) bucket.push(item);
    else buckets.set(key, [item]);
  }

  return [...buckets.entries()]
    .sort(([left], [right]) => {
      if (left === 'unknown') return 1;
      if (right === 'unknown') return -1;
      return left.localeCompare(right);
    })
    .map(([key, items]) => {
      const sorted = [...items].sort((left, right) => left.dueDate.localeCompare(right.dueDate) || left.id - right.id);
      return {
        key,
        label: monthLabel(key),
        items: sorted,
        total: sumAmounts(sorted),
        overdueCount: sorted.filter((item) => item.status === 'overdue').length,
      };
    });
}

function GroupToggle({ group, collapsed, controlsId, titleId, onToggle }: GroupToggleProps) {
  return (
    <button
      type="button"
      className={styles.groupToggle}
      onClick={onToggle}
      aria-expanded={!collapsed}
      aria-controls={controlsId}
    >
      <span className={`${styles.chevron} ${collapsed ? styles.chevronCollapsed : ''}`}>
        <ChevronDown width={16} height={16} aria-hidden />
      </span>
      <span className={styles.groupTitle} id={titleId}>{group.label}</span>
      <span className={styles.groupMeta}>
        {group.items.length} {pluralObligations(group.items.length)}
      </span>
      {group.overdueCount > 0 ? (
        <Label size="xs" theme="danger">
          {group.overdueCount} просрочено
        </Label>
      ) : null}
      <span className={styles.groupTotal}>{formatAmount(group.total)}</span>
    </button>
  );
}

function RowActions({ item, onPay, onCancel, payPendingId, cancelPendingId }: RowActionsProps) {
  if (item.status === 'paid' || item.status === 'cancelled') return null;

  return (
    <div className={styles.rowActions}>
      <Button
        view="action"
        size="s"
        loading={payPendingId === item.id}
        onClick={() => onPay(item)}
      >
        Оплатить
      </Button>
      <Button
        view="flat"
        theme="danger"
        size="s"
        loading={cancelPendingId === item.id}
        onClick={() => onCancel(item)}
      >
        Отменить
      </Button>
    </div>
  );
}

function StatusLabel({ status }: { status: TaxObligationStatus }) {
  return (
    <Label size="xs" theme={TAX_STATUS_THEMES[status]} icon={STATUS_ICONS[status]}>
      {TAX_STATUS_LABELS[status]}
    </Label>
  );
}

function TaxSummary({ obligations }: { obligations: TaxObligation[] }) {
  const payable = obligations.filter((item) => item.status === 'planned' || item.status === 'overdue');
  const overdue = obligations.filter((item) => item.status === 'overdue');
  const nextDueDate = payable.reduce<string | null>(
    (earliest, item) => (earliest === null || item.dueDate < earliest ? item.dueDate : earliest),
    null,
  );

  return (
    <div className={styles.summary} role="group" aria-label="Сводка по налогам">
      <div className={styles.summaryItem}>
        <Text variant="caption-1" color="secondary">К оплате</Text>
        <Text variant="subheader-3" className={styles.summaryValue}>{formatAmount(sumAmounts(payable))}</Text>
        <Text variant="caption-1" color="secondary">
          {payable.length} {pluralObligations(payable.length)}
        </Text>
      </div>
      <div className={styles.summaryItem}>
        <Text variant="caption-1" color="secondary">Просрочено</Text>
        <Text
          variant="subheader-3"
          className={`${styles.summaryValue} ${overdue.length > 0 ? styles.summaryDanger : ''}`}
        >
          {formatAmount(sumAmounts(overdue))}
        </Text>
        <Text variant="caption-1" color="secondary">
          {overdue.length} {pluralObligations(overdue.length)}
        </Text>
      </div>
      <div className={styles.summaryItem}>
        <Text variant="caption-1" color="secondary">Ближайший срок</Text>
        <Text variant="subheader-3" className={styles.summaryValue}>
          {nextDueDate === null ? '—' : formatDateRu(nextDueDate)}
        </Text>
        <Text variant="caption-1" color="secondary">
          {nextDueDate === null ? 'нет платежей' : 'ближайшая оплата'}
        </Text>
      </div>
    </div>
  );
}

export function TaxObligationsTable({
  obligations,
  onPay,
  onCancel,
  payPendingId,
  cancelPendingId,
}: TaxObligationsTableProps) {
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const [collapsed, setCollapsed] = useState<ReadonlySet<string>>(() => new Set());
  const groups = buildGroups(obligations);

  const toggle = (key: string) => {
    setCollapsed((previous) => {
      const next = new Set(previous);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  return (
    <div className={styles.obligations}>
      <TaxSummary obligations={obligations} />

      {isMobile ? (
        <div className={styles.cards} data-qa="tax-obligations-table">
          {groups.map((group) => {
            const isCollapsed = collapsed.has(group.key);
            const controlsId = `tax-obligation-group-${group.key}`;
            const titleId = `tax-obligation-group-title-${group.key}`;
            return (
              <section className={styles.mobileGroup} key={group.key} aria-labelledby={titleId}>
                <div className={styles.mobileGroupHeader}>
                  <GroupToggle
                    group={group}
                    collapsed={isCollapsed}
                    controlsId={controlsId}
                    titleId={titleId}
                    onToggle={() => toggle(group.key)}
                  />
                </div>
                {isCollapsed ? null : (
                  <div className={styles.mobileGroupBody} id={controlsId}>
                    {group.items.map((item) => (
                      <article
                        className={`${styles.mobileCard} ${item.status === 'overdue' ? styles.mobileOverdue : ''}`}
                        key={item.id}
                      >
                        <div className={styles.mobileCardHeader}>
                          <span className={styles.kind}>{taxKindLabel(item.kind)}</span>
                          <StatusLabel status={item.status} />
                        </div>
                        <div className={styles.mobileMeta}>
                          <span>
                            <span className={styles.mobileMetaLabel}>Период:</span>{' '}
                            {formatDateRu(item.periodStart)} — {formatDateRu(item.periodEnd)}
                          </span>
                          <span className={styles.dueDate}>
                            <span className={styles.dueDateIcon}>
                              <Calendar width={14} height={14} aria-hidden />
                            </span>
                            {formatDateRu(item.dueDate)}
                          </span>
                        </div>
                        <div className={styles.mobileCardFooter}>
                          <span className={styles.mobileAmount}>{formatAmount(item.amount)}</span>
                          <RowActions
                            item={item}
                            onPay={onPay}
                            onCancel={onCancel}
                            payPendingId={payPendingId}
                            cancelPendingId={cancelPendingId}
                          />
                        </div>
                      </article>
                    ))}
                  </div>
                )}
              </section>
            );
          })}
        </div>
      ) : (
        <div className={styles.tableScroll} data-qa="tax-obligations-table">
          <table className={styles.table} aria-label="Налоговые обязательства">
            <thead>
              <tr>
                <th>Налог</th>
                <th className={styles.periodCell}>Период</th>
                <th>Срок</th>
                <th className={styles.amountCell}>Сумма</th>
                <th>Статус</th>
                <th className={styles.actionsCell}><span className={styles.visuallyHidden}>Действия</span></th>
              </tr>
            </thead>
            {groups.map((group) => {
              const isCollapsed = collapsed.has(group.key);
              const controlsId = `tax-obligation-group-${group.key}`;
              const titleId = `tax-obligation-group-title-${group.key}`;
              return (
                <Fragment key={group.key}>
                  <tbody>
                    <tr className={styles.groupRow}>
                      <th colSpan={6} scope="colgroup">
                        <GroupToggle
                          group={group}
                          collapsed={isCollapsed}
                          controlsId={controlsId}
                          titleId={titleId}
                          onToggle={() => toggle(group.key)}
                        />
                      </th>
                    </tr>
                  </tbody>
                  <tbody id={controlsId} hidden={isCollapsed}>
                    {group.items.map((item) => (
                      <tr
                        className={item.status === 'overdue' ? styles.overdueRow : undefined}
                        key={item.id}
                      >
                        <td><span className={styles.kind}>{taxKindLabel(item.kind)}</span></td>
                        <td className={styles.periodCell}>
                          {formatDateRu(item.periodStart)} — {formatDateRu(item.periodEnd)}
                        </td>
                        <td>
                          <span className={styles.dueDate}>
                            <span className={styles.dueDateIcon}>
                              <Calendar width={14} height={14} aria-hidden />
                            </span>
                            {formatDateRu(item.dueDate)}
                          </span>
                        </td>
                        <td className={styles.amountCell}>
                          {item.amount === null ? <Text color="secondary">—</Text> : formatAmount(item.amount)}
                        </td>
                        <td><StatusLabel status={item.status} /></td>
                        <td className={styles.actionsCell}>
                          <RowActions
                            item={item}
                            onPay={onPay}
                            onCancel={onCancel}
                            payPendingId={payPendingId}
                            cancelPendingId={cancelPendingId}
                          />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </Fragment>
              );
            })}
          </table>
        </div>
      )}
    </div>
  );
}
