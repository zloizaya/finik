/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useMemo, type ReactNode } from 'react';
import { Select, Tooltip, type SelectOption, type SelectSize } from '@gravity-ui/uikit';
import clsx from 'clsx';
import styles from './form-select.module.css';

export interface FormSelectOption {
  value: string;
  /** Текст для отображения и поиска. */
  label: string;
  /** Цветовой маркер слева от названия (например, цвет типа отсутствия). */
  color?: string;
  disabled?: boolean;
  qa?: string;
}

export interface FormSelectProps {
  value: string | null;
  onChange: (value: string | null) => void;
  options: readonly FormSelectOption[];
  placeholder?: ReactNode;
  filterable?: boolean;
  filterPlaceholder?: string;
  disabled?: boolean;
  /** Причина блокировки: показывается в Tooltip у disabled-контрола. */
  disabledReason?: string | null;
  loading?: boolean;
  validationState?: 'invalid';
  errorMessage?: ReactNode;
  /** Дополнительный блок под контролом (пустое состояние, ошибка загрузки и т.п.). */
  feedback?: ReactNode;
  qa?: string;
  ariaLabel?: string;
  width?: 'auto' | 'max' | number;
  size?: SelectSize;
  hasClear?: boolean;
  id?: string;
  className?: string;
  onOpenChange?: (open: boolean) => void;
}

/**
 * Единый controlled-select формы на Gravity Select: поиск, цветовой маркер,
 * inline-ошибка и disabled-причина в Tooltip. Используется для сотрудника и типа.
 */
export function FormSelect({
  value,
  onChange,
  options,
  placeholder,
  filterable = false,
  filterPlaceholder,
  disabled = false,
  disabledReason = null,
  loading = false,
  validationState,
  errorMessage,
  feedback,
  qa,
  ariaLabel,
  width = 'max',
  size,
  hasClear = false,
  id,
  className,
  onOpenChange,
}: FormSelectProps) {
  const selectOptions = useMemo<SelectOption[]>(
    () =>
      options.map((option) => ({
        value: option.value,
        text: option.label,
        disabled: option.disabled,
        qa: option.qa,
        content: option.color ? (
          <span className={styles.optionContent}>
            <span
              className={styles.colorDot}
              style={{ backgroundColor: option.color }}
              aria-hidden="true"
            />
            <span className={styles.optionLabel}>{option.label}</span>
          </span>
        ) : (
          option.label
        ),
      })),
    [options],
  );

  const select = (
    <Select
      id={id}
      width={width}
      size={size}
      value={value === null ? [] : [value]}
      options={selectOptions}
      onUpdate={(values) => {
        const next = values[0];
        onChange(next === undefined || next === '' ? null : next);
      }}
      onOpenChange={onOpenChange}
      placeholder={placeholder}
      filterable={filterable}
      filterPlaceholder={filterPlaceholder}
      loading={loading}
      hasClear={hasClear}
      disabled={disabled}
      validationState={validationState}
      errorMessage={errorMessage}
      qa={qa}
      aria-label={ariaLabel}
    />
  );

  const control =
    disabled && disabledReason ? (
      <Tooltip content={disabledReason} openDelay={100}>
        <span
          className={styles.disabledAnchor}
          tabIndex={0}
          data-qa={qa ? `${qa}-disabled-hint` : undefined}
        >
          {select}
        </span>
      </Tooltip>
    ) : (
      select
    );

  return (
    <div className={clsx(styles.root, className)}>
      {control}
      {feedback}
    </div>
  );
}
