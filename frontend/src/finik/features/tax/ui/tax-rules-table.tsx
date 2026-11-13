'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Fragment, useState } from 'react';
import { Button } from '@gravity-ui/uikit';
import { ChevronDown, Pencil } from '@gravity-ui/icons';
import type { TaxCalendarRule } from '../../../entities/tax-obligation';
import { taxKindLabel, taxPeriodicityLabel, taxRegimeLabel } from './tax-labels';
import styles from './tax-calendar.module.css';

interface RuleGroup {
  key: string;
  label: string;
  items: TaxCalendarRule[];
}

export interface TaxRulesTableProps {
  rules: TaxCalendarRule[];
  onEdit: (rule: TaxCalendarRule) => void;
  editingRuleId?: number;
}

function pluralRules(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return 'правило';
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return 'правила';
  return 'правил';
}

function formatRuleDue(rule: TaxCalendarRule): string {
  const offset = rule.dueMonthOffset > 0 ? `, +${rule.dueMonthOffset} мес.` : '';
  return `День ${rule.dueDay}${offset}`;
}

function buildGroups(rules: TaxCalendarRule[]): RuleGroup[] {
  const buckets = new Map<string, TaxCalendarRule[]>();
  for (const rule of rules) {
    const key = rule.regime || 'unknown';
    const bucket = buckets.get(key);
    if (bucket) bucket.push(rule);
    else buckets.set(key, [rule]);
  }

  return [...buckets.entries()]
    .map(([key, items]) => ({
      key,
      label: key === 'unknown' ? 'Без режима' : taxRegimeLabel(key),
      items: [...items].sort((left, right) => taxKindLabel(left.kind).localeCompare(taxKindLabel(right.kind), 'ru')),
    }))
    .sort((left, right) => left.label.localeCompare(right.label, 'ru'));
}

export function TaxRulesTable({ rules, onEdit, editingRuleId }: TaxRulesTableProps) {
  const [collapsed, setCollapsed] = useState<ReadonlySet<string>>(() => new Set());
  const groups = buildGroups(rules);

  const toggle = (key: string) => {
    setCollapsed((previous) => {
      const next = new Set(previous);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  return (
    <div className={styles.tableScroll} data-qa="tax-rules-table">
      <table className={styles.table} aria-label="Правила календаря">
        <thead>
          <tr>
            <th>Вид</th>
            <th>Периодичность</th>
            <th>Срок</th>
            <th className={styles.actionsCell}><span className={styles.visuallyHidden}>Действия</span></th>
          </tr>
        </thead>
        {groups.map((group) => {
          const isCollapsed = collapsed.has(group.key);
          const controlsId = `tax-rule-group-${group.key}`;
          return (
            <Fragment key={group.key}>
              <tbody>
                <tr className={styles.groupRow}>
                  <th colSpan={4} scope="colgroup">
                    <button
                      type="button"
                      className={styles.groupToggle}
                      onClick={() => toggle(group.key)}
                      aria-expanded={!isCollapsed}
                      aria-controls={controlsId}
                    >
                      <span className={`${styles.chevron} ${isCollapsed ? styles.chevronCollapsed : ''}`}>
                        <ChevronDown width={16} height={16} aria-hidden />
                      </span>
                      <span className={styles.groupTitle}>{group.label}</span>
                      <span className={styles.groupMeta}>
                        {group.items.length} {pluralRules(group.items.length)}
                      </span>
                    </button>
                  </th>
                </tr>
              </tbody>
              <tbody id={controlsId} hidden={isCollapsed}>
                {group.items.map((rule) => (
                  <tr key={rule.id}>
                    <td><span className={styles.kind}>{taxKindLabel(rule.kind)}</span></td>
                    <td>{taxPeriodicityLabel(rule.periodicity)}</td>
                    <td className={styles.ruleDue}>{formatRuleDue(rule)}</td>
                    <td className={styles.actionsCell}>
                      <Button
                        view="flat"
                        size="s"
                        loading={editingRuleId === rule.id}
                        onClick={() => onEdit(rule)}
                      >
                        <span className={styles.editButtonContent}>
                          <Pencil width={14} height={14} aria-hidden />
                          Изменить
                        </span>
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </Fragment>
          );
        })}
      </table>
    </div>
  );
}
