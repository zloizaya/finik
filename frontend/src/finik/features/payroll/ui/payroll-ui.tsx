'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  useMemo,
  useRef,
  useState,
  type CSSProperties,
  type KeyboardEvent,
  type ReactNode,
} from 'react';
import { Select, Tooltip } from '@gravity-ui/uikit';
import {
  ArrowDown,
  ArrowUp,
  ArrowUpArrowDown,
  CircleExclamation,
  CircleInfo,
  Clock,
  TriangleExclamation,
  CircleCheck,
} from '@gravity-ui/icons';
import { useDebouncedValue } from '../../../shared/lib/use-debounced-value';
import { asKopecks, formatKopecks } from '../../../shared/lib/money';
import { EmptyState } from '../../../shared/ui';
import type { Employee } from '../../../entities/employee';
import styles from './payroll-ui.module.css';

export type PayrollTone = 'info' | 'success' | 'warning' | 'danger' | 'neutral';

const TONE_ICON: Record<PayrollTone, ReactNode> = {
  info: <CircleInfo width={14} height={14} aria-hidden />,
  success: <CircleCheck width={14} height={14} aria-hidden />,
  warning: <TriangleExclamation width={14} height={14} aria-hidden />,
  danger: <CircleExclamation width={14} height={14} aria-hidden />,
  neutral: <Clock width={14} height={14} aria-hidden />,
};

/** Статус-бейдж: всегда текст + иконка (не только цвет). */
export function PayrollBadge({
  tone = 'neutral',
  icon,
  children,
}: {
  tone?: PayrollTone;
  icon?: ReactNode;
  children: ReactNode;
}) {
  return (
    <span className={`${styles.badge} ${styles[`badge${tone[0].toUpperCase()}${tone.slice(1)}`]}`}>
      <span className={styles.badgeIcon} aria-hidden>
        {icon ?? TONE_ICON[tone]}
      </span>
      <span>{children}</span>
    </span>
  );
}

/** Информационный/warning callout с иконкой и заголовком. */
export function PayrollNotice({
  tone = 'info',
  title,
  children,
  role,
  qa,
}: {
  tone?: PayrollTone;
  title?: string;
  children?: ReactNode;
  role?: 'status' | 'alert';
  qa?: string;
}) {
  const icon =
    tone === 'success' ? (
      <CircleCheck width={18} height={18} aria-hidden />
    ) : tone === 'warning' ? (
      <TriangleExclamation width={18} height={18} aria-hidden />
    ) : tone === 'danger' ? (
      <CircleExclamation width={18} height={18} aria-hidden />
    ) : (
      <CircleInfo width={18} height={18} aria-hidden />
    );
  return (
    <div
      className={`${styles.notice} ${styles[`notice${tone[0].toUpperCase()}${tone.slice(1)}`]}`}
      role={role}
      data-qa={qa ?? 'payroll-notice'}
    >
      <span className={styles.noticeIcon} aria-hidden>
        {icon}
      </span>
      <div className={styles.noticeBody}>
        {title ? <span className={styles.noticeTitle}>{title}</span> : null}
        {children ? <span>{children}</span> : null}
      </div>
    </div>
  );
}

/** Нейтральное центрированное пустое состояние (без предупреждающего треугольника). */
export function PayrollEmptyState({
  title,
  description,
  action,
  icon,
  qa,
}: {
  title: string;
  description?: string;
  action?: ReactNode;
  icon?: ReactNode;
  qa?: string;
}) {
  return (
    <div className={styles.emptyWrap} data-qa={qa ?? 'payroll-empty-state'}>
      <EmptyState
        title={title}
        description={description}
        action={action}
        icon={icon ?? <CircleInfo width={40} height={40} aria-hidden />}
      />
    </div>
  );
}

/** Поле формы: человеческая подпись, подсказка и ошибка под контролом. */
export function PayrollField({
  label,
  htmlFor,
  hint,
  error,
  required,
  children,
  className,
}: {
  label: string;
  htmlFor?: string;
  hint?: ReactNode;
  error?: string | null;
  required?: boolean;
  children: ReactNode;
  className?: string;
}) {
  return (
    <div className={`${styles.field} ${className ?? ''}`}>
      {htmlFor ? (
        <label className={styles.fieldLabel} htmlFor={htmlFor}>
          {label}
          {required ? <span className={styles.requiredMark} aria-hidden>*</span> : null}
        </label>
      ) : (
        <span className={styles.fieldLabel}>
          {label}
          {required ? <span className={styles.requiredMark} aria-hidden>*</span> : null}
        </span>
      )}
      {children}
      {error ? (
        <p className={styles.fieldError} role="alert" id={htmlFor ? `${htmlFor}-error` : undefined}>
          {error}
        </p>
      ) : hint ? (
        <span className={styles.fieldHint} id={htmlFor ? `${htmlFor}-hint` : undefined}>
          {hint}
        </span>
      ) : null}
    </div>
  );
}

/** Подсказка для недоступной кнопки (disabled + Tooltip с причиной). */
export function PayrollDisabledHint({
  disabled,
  reason,
  children,
}: {
  disabled: boolean;
  reason: string;
  children: ReactNode;
}) {
  if (!disabled) return <>{children}</>;
  return (
    <Tooltip content={reason}>
      <span className={styles.tooltipAnchor} tabIndex={0}>
        {children}
      </span>
    </Tooltip>
  );
}

/** Значение «—» с подсказкой «Нет данных» для пустых ячеек. */
export function EmptyValue({ label = 'Нет данных' }: { label?: string }) {
  return (
    <Tooltip content={label}>
      <span className={styles.muted} tabIndex={0} aria-label={label}>
        —
      </span>
    </Tooltip>
  );
}

/** Денежное значение или «—» с подсказкой, если данных нет. */
export function MoneyOrEmpty({
  value,
  currency = 'RUB',
}: {
  value: number | null | undefined;
  currency?: string;
}) {
  if (value === null || value === undefined || !Number.isFinite(value)) {
    return <EmptyValue />;
  }
  return <span className={styles.numeric}>{formatKopecks(asKopecks(Math.trunc(value)), currency)}</span>;
}

/** Строка сводки: «Дней: 365 · Рабочих: …». */
export function SummaryLine({ items }: { items: Array<{ label: string; value: ReactNode }> }) {
  return (
    <div className={styles.summaryLine} role="status" aria-live="polite">
      {items.map((item, index) => (
        <span key={item.label} className={styles.summaryItem}>
          {index > 0 ? (
            <span className={styles.summarySeparator} aria-hidden>
              ·
            </span>
          ) : null}
          <span className={styles.summaryItemLabel}>{item.label}:</span>
          <span>{item.value}</span>
        </span>
      ))}
    </div>
  );
}

export interface PayrollTabItem {
  id: string;
  label: string;
  disabled?: boolean;
}

/** Доступные вкладки: role=tab, aria-selected/controls, стрелки/Home/End. */
export function PayrollTabs({
  items,
  activeId,
  onChange,
  ariaLabel = 'Разделы зарплаты',
  qa = 'payroll-tabs',
}: {
  items: PayrollTabItem[];
  activeId: string;
  onChange: (id: string) => void;
  ariaLabel?: string;
  qa?: string;
}) {
  const refs = useRef<Array<HTMLButtonElement | null>>([]);

  const focusTab = (index: number): void => {
    const enabledItems = items.map((item, idx) => ({ item, idx })).filter(({ item }) => !item.disabled);
    if (enabledItems.length === 0) return;
    const normalized = ((index % enabledItems.length) + enabledItems.length) % enabledItems.length;
    const target = enabledItems[normalized];
    if (!target) return;
    onChange(target.item.id);
    refs.current[target.idx]?.focus();
  };

  const handleKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number): void => {
    if (event.key === 'ArrowRight') {
      event.preventDefault();
      focusTab(index + 1);
    } else if (event.key === 'ArrowLeft') {
      event.preventDefault();
      focusTab(index - 1);
    } else if (event.key === 'Home') {
      event.preventDefault();
      focusTab(0);
    } else if (event.key === 'End') {
      event.preventDefault();
      focusTab(items.length - 1);
    }
  };

  return (
    <div className={styles.tabsWrap}>
      <div className={styles.tabs} role="tablist" aria-label={ariaLabel} data-qa={qa}>
        {items.map((item, index) => {
          const active = item.id === activeId;
          return (
            <button
              key={item.id}
              ref={(element) => {
                refs.current[index] = element;
              }}
              type="button"
              role="tab"
              id={`payroll-tab-${item.id}`}
              aria-selected={active}
              aria-controls={`payroll-panel-${item.id}`}
              aria-disabled={item.disabled ? true : undefined}
              tabIndex={active ? 0 : -1}
              disabled={item.disabled}
              className={`${styles.tab} ${active ? styles.tabActive : ''} ${item.disabled ? styles.tabDisabled : ''}`}
              onClick={() => {
                if (!item.disabled) onChange(item.id);
              }}
              onKeyDown={(event) => handleKeyDown(event, index)}
              data-qa={`payroll-tab-${item.id}`}
            >
              {item.label}
            </button>
          );
        })}
      </div>
    </div>
  );
}

export interface PeriodOption<K extends string> {
  value: K;
  label: string;
}

/** Сегментированный переключатель периодов. */
export function PeriodPresets<K extends string>({
  value,
  onChange,
  options,
  ariaLabel = 'Период',
  disabled = false,
}: {
  value: K;
  onChange: (value: K) => void;
  options: Array<PeriodOption<K>>;
  ariaLabel?: string;
  disabled?: boolean;
}) {
  return (
    <div className={styles.segmented} role="group" aria-label={ariaLabel}>
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          className={`${styles.segment} ${value === option.value ? styles.segmentActive : ''}`}
          aria-pressed={value === option.value}
          disabled={disabled}
          onClick={() => onChange(option.value)}
          data-qa={`payroll-period-${option.value}`}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}

/** Поиск сотрудника с debounce и подсказками «ФИО · должность». */
export function EmployeeSearchSelect({
  employees,
  value,
  onChange,
  includeAll = false,
  label,
  id,
  qa,
  disabled = false,
  errorMessage,
  placeholder = 'Выберите сотрудника',
  width = 'max',
}: {
  employees: Employee[];
  value: string;
  onChange: (value: string) => void;
  includeAll?: boolean;
  label?: string;
  id?: string;
  qa?: string;
  disabled?: boolean;
  errorMessage?: string;
  placeholder?: string;
  width?: 'auto' | 'max' | number;
}) {
  const [filter, setFilter] = useState('');
  const debouncedFilter = useDebouncedValue(filter.trim().toLowerCase(), 250);

  const options = useMemo(() => {
    const base = includeAll ? [{ value: 'all', content: 'Все сотрудники' }] : [];
    const matching = employees
      .filter((employee) => {
        if (debouncedFilter === '') return true;
        return (
          employee.fullName.toLowerCase().includes(debouncedFilter)
          || employee.position.toLowerCase().includes(debouncedFilter)
        );
      })
      .map((employee) => ({
        value: String(employee.id),
        content: `${employee.fullName} · ${employee.position}`,
      }));
    return [...base, ...matching];
  }, [debouncedFilter, employees, includeAll]);

  return (
    <Select
      id={id}
      label={label}
      width={width}
      filterable
      filter={filter}
      onFilterChange={setFilter}
      filterPlaceholder="Поиск по ФИО или должности"
      placeholder={placeholder}
      value={value === '' ? [] : [value]}
      options={options}
      disabled={disabled}
      errorMessage={errorMessage}
      hasClear={false}
      onUpdate={(next) => onChange(next[0] ?? (includeAll ? 'all' : ''))}
      qa={qa ?? 'payroll-employee-select'}
    />
  );
}

export interface PayrollColumn<T> {
  key: string;
  label: string;
  align?: 'start' | 'end';
  sortField?: string;
  width?: string;
  render: (row: T) => ReactNode;
}

/** Универсальная таблица: липкая шапка, сортировка, итоговая строка, мобильные карточки. */
export function PayrollTable<T>({
  columns,
  rows,
  rowKey,
  sort,
  order,
  onSort,
  footer,
  ariaLabel,
  qa,
  mobileCard,
}: {
  columns: Array<PayrollColumn<T>>;
  rows: T[];
  rowKey: (row: T) => string | number;
  sort?: string;
  order?: 'asc' | 'desc';
  onSort?: (field: string) => void;
  footer?: ReactNode;
  ariaLabel: string;
  qa?: string;
  mobileCard?: (row: T) => ReactNode;
}) {
  return (
    <>
      <div className={`${styles.tableWrap} ${styles.nativeTableWrap}`}>
        <table className={`${styles.table} ${styles.stickyFirst}`} aria-label={ariaLabel} data-qa={qa}>
          <thead>
            <tr>
              {columns.map((column) => {
                const active = column.sortField !== undefined && sort === column.sortField;
                const ariaSort = active
                  ? order === 'asc'
                    ? 'ascending'
                    : 'descending'
                  : undefined;
                return (
                  <th
                    key={column.key}
                    scope="col"
                    aria-sort={ariaSort}
                    style={column.width ? ({ width: column.width } as CSSProperties) : undefined}
                    className={column.align === 'end' ? styles.right : undefined}
                  >
                    {column.sortField && onSort ? (
                      <button
                        type="button"
                        className={styles.sortButton}
                        onClick={() => onSort(column.sortField as string)}
                        aria-label={`${column.label}: сортировка`}
                        style={{
                          display: 'inline-flex',
                          alignItems: 'center',
                          gap: 4,
                          border: 0,
                          padding: 0,
                          background: 'transparent',
                          color: 'inherit',
                          font: 'inherit',
                          cursor: 'pointer',
                        }}
                      >
                        <span>{column.label}</span>
                        {active ? (
                          order === 'asc' ? (
                            <ArrowUp width={12} height={12} aria-hidden />
                          ) : (
                            <ArrowDown width={12} height={12} aria-hidden />
                          )
                        ) : (
                          <ArrowUpArrowDown width={12} height={12} aria-hidden />
                        )}
                      </button>
                    ) : (
                      column.label
                    )}
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={rowKey(row)}>
                {columns.map((column) => (
                  <td
                    key={column.key}
                    className={column.align === 'end' ? styles.right : undefined}
                  >
                    {column.render(row)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
          {footer ? <tfoot>{footer}</tfoot> : null}
        </table>
      </div>
      {mobileCard ? (
        <div className={styles.mobileCards} data-qa={qa ? `${qa}-cards` : undefined}>
          <div className={styles.list} role="list" aria-label={ariaLabel}>
            {rows.map((row) => (
              <div key={rowKey(row)} role="listitem">
                {mobileCard(row)}
              </div>
            ))}
          </div>
        </div>
      ) : null}
    </>
  );
}

/** Обёртка вокруг Gravity Table: липкая шапка и горизонтальный скролл. */
export function GravityTableFrame({ children }: { children: ReactNode }) {
  return <div className={styles.gravityTableWrap}>{children}</div>;
}

export { CircleInfo, TriangleExclamation, CircleExclamation };
