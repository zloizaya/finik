'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CSSProperties, KeyboardEvent, ReactNode } from 'react';
import { useEffect, useRef } from 'react';
import { Button, Icon, Label, Popover, Skeleton } from '@gravity-ui/uikit';
import { ArrowChevronDown, ArrowDown, ArrowUp, ArrowUpArrowDown } from '@gravity-ui/icons';
import { FilterBar } from './shared-ui';
import styles from './data-table.module.css';

export type SortOrder = 'asc' | 'desc';

export function SortableHeader({
  label,
  field,
  sort,
  order,
  onSort,
  align = 'start',
}: {
  label: string;
  field: string;
  sort: string;
  order: SortOrder;
  onSort: (field: string) => void;
  align?: 'start' | 'end';
}) {
  const active = sort === field;
  const direction = active ? (order === 'asc' ? 'по возрастанию' : 'по убыванию') : 'не задана';
  const buttonRef = useRef<HTMLButtonElement>(null);

  // ARIA-сортировка belongs to the column header cell, not to the button.
  useEffect(() => {
    const header = buttonRef.current?.closest('th');
    if (!header) return;
    header.setAttribute('aria-sort', active ? (order === 'asc' ? 'ascending' : 'descending') : 'none');
  }, [active, order]);

  return (
    <button
      ref={buttonRef}
      type="button"
      className={align === 'end' ? `${styles.sortButton} ${styles.sortButtonEnd}` : styles.sortButton}
      onClick={() => onSort(field)}
      aria-label={`${label}: сортировка ${direction}`}
    >
      <span>{label}</span>
      {active ? (
        order === 'asc' ? (
          <Icon data={ArrowUp} size={14} aria-hidden />
        ) : (
          <Icon data={ArrowDown} size={14} aria-hidden />
        )
      ) : (
        <Icon data={ArrowUpArrowDown} size={14} className={styles.sortIdle} aria-hidden />
      )}
    </button>
  );
}

export function TwoLineCell({
  primary,
  secondary,
  secondaryTitle,
  secondaryMuted = true,
}: {
  primary: ReactNode;
  secondary?: ReactNode;
  secondaryTitle?: string;
  secondaryMuted?: boolean;
}) {
  return (
    <div className={styles.twoLine}>
      <span className={styles.primary}>{primary}</span>
      {secondary !== undefined && secondary !== null && secondary !== '' ? (
        <span
          className={secondaryMuted ? `${styles.secondary} ${styles.secondaryMuted}` : styles.secondary}
          title={secondaryTitle}
        >
          {secondary}
        </span>
      ) : null}
    </div>
  );
}

export function NumberCell({
  value,
  unit,
  tone = 'default',
}: {
  value: ReactNode;
  unit?: string;
  tone?: 'default' | 'muted' | 'danger' | 'success';
}) {
  return (
    <span className={`${styles.numeric} ${styles[`numeric_${tone}`]}`}>
      <span>{value}</span>
      {unit ? <span className={styles.unit}>{unit}</span> : null}
    </span>
  );
}

export function StatusLabel({
  theme,
  children,
}: {
  theme: 'normal' | 'info' | 'danger' | 'warning' | 'success' | 'utility' | 'unknown';
  children: ReactNode;
}) {
  return (
    <Label theme={theme} size="xs">
      {children}
    </Label>
  );
}

export function TableSkeleton({
  rows = 6,
  columns = 6,
  label = 'Загрузка таблицы',
}: {
  rows?: number;
  columns?: number;
  label?: string;
}) {
  return (
    <div
      className={styles.skeleton}
      role="status"
      aria-busy="true"
      aria-label={label}
      style={{ '--skeleton-columns': columns } as CSSProperties}
    >
      <div className={styles.skeletonHeader} aria-hidden>
        {Array.from({ length: columns }, (_, index) => (
          <Skeleton key={index} animation="pulse" height={8} className={styles.skeletonBar} />
        ))}
      </div>
      {Array.from({ length: rows }, (_, rowIndex) => (
        <div key={rowIndex} className={styles.skeletonRow} aria-hidden>
          {Array.from({ length: columns }, (_, columnIndex) => (
            <Skeleton
              key={columnIndex}
              animation="pulse"
              height={10}
              className={styles.skeletonBar}
              style={{ width: columnIndex === 0 ? '72%' : `${44 + ((rowIndex + columnIndex) % 4) * 9}%` }}
            />
          ))}
        </div>
      ))}
      <span className={styles.srOnly}>{label}</span>
    </div>
  );
}

export function TableMeta({
  total,
  children,
}: {
  total: number;
  children?: ReactNode;
}) {
  return (
    <div className={styles.tableMeta} role="status" aria-live="polite">
      <span className={styles.resultCount}>Найдено: {total}</span>
      {children ? <span className={styles.metaExtra}>{children}</span> : null}
    </div>
  );
}

export function DataCard({
  title,
  subtitle,
  subtitleTitle,
  badge,
  actions,
  onClick,
  ariaLabel,
  children,
}: {
  title: ReactNode;
  subtitle?: ReactNode;
  subtitleTitle?: string;
  badge?: ReactNode;
  actions?: ReactNode;
  onClick?: () => void;
  ariaLabel?: string;
  children?: ReactNode;
}) {
  const interactive = onClick !== undefined;

  const onKeyDown = (event: KeyboardEvent<HTMLElement>) => {
    if (!interactive) return;
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      onClick();
    }
  };

  return (
    <article
      className={interactive ? `${styles.card} ${styles.cardInteractive}` : styles.card}
      role={interactive ? 'button' : undefined}
      tabIndex={interactive ? 0 : undefined}
      aria-label={ariaLabel}
      onClick={onClick}
      onKeyDown={onKeyDown}
    >
      <div className={styles.cardHeader}>
        <div className={styles.cardTitleWrap}>
          <span className={styles.cardTitle}>{title}</span>
          {subtitle !== undefined && subtitle !== null && subtitle !== '' ? (
            <span className={styles.cardSubtitle} title={subtitleTitle}>
              {subtitle}
            </span>
          ) : null}
        </div>
        <div className={styles.cardHeaderRight}>
          {badge}
          {actions ? (
            <span
              className={styles.cardActions}
              onClick={(event) => event.stopPropagation()}
              onKeyDown={(event) => event.stopPropagation()}
            >
              {actions}
            </span>
          ) : null}
        </div>
      </div>
      {children ? <div className={styles.cardBody}>{children}</div> : null}
    </article>
  );
}

export function DataCardRow({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className={styles.cardRow}>
      <span className={styles.cardRowLabel}>{label}</span>
      <span className={styles.cardRowValue}>{children}</span>
    </div>
  );
}

export function DataCardList({
  children,
  label,
  busy = false,
}: {
  children: ReactNode;
  label: string;
  busy?: boolean;
}) {
  return (
    <div className={styles.cards} role="list" aria-label={label} aria-busy={busy}>
      {Array.isArray(children)
        ? children.map((child, index) => (
            <div key={index} role="listitem">
              {child}
            </div>
          ))
        : children}
    </div>
  );
}

export function ResponsiveFilters({
  children,
  activeCount = 0,
  onReset,
}: {
  children: ReactNode;
  activeCount?: number;
  onReset?: () => void;
}) {
  return (
    <>
      <div className={styles.desktopFilters}>
        <FilterBar>
          {children}
          {onReset && activeCount > 0 ? (
            <Button view="flat" size="m" onClick={onReset}>
              Сбросить
            </Button>
          ) : null}
        </FilterBar>
      </div>
      <div className={styles.mobileFilters}>
        <Popover
          trigger="click"
          placement="bottom-start"
          content={
            <div className={styles.filterPopover} role="dialog" aria-label="Фильтры">
              <div className={styles.filterPopoverBody}>{children}</div>
              {onReset ? (
                <div className={styles.filterPopoverFooter}>
                  <Button view="outlined" size="m" onClick={onReset} disabled={activeCount === 0}>
                    Сбросить
                  </Button>
                </div>
              ) : null}
            </div>
          }
        >
          <Button view={activeCount > 0 ? 'action' : 'outlined'} size="m">
            <Icon data={ArrowChevronDown} size={16} aria-hidden /> Фильтры
            {activeCount > 0 ? ` · ${activeCount}` : ''}
          </Button>
        </Popover>
      </div>
    </>
  );
}
