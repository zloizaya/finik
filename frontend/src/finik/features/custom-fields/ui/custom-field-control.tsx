'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ReactNode } from 'react';
import { Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import type { CustomField, CustomFieldEntityType } from '../../../entities/custom-field';
import { MoneyInput } from '../../../shared/ui';
import type { ReferenceOption } from '../lib/use-custom-reference-data';
import styles from './custom-fields.module.css';

export interface CustomFieldControlProps {
  field: CustomField;
  value: unknown;
  onChange: (value: unknown) => void;
  entityType?: CustomFieldEntityType;
  error?: string | null;
  referenceOptions?: ReferenceOption[];
  currency?: string;
  disabled?: boolean;
  qa?: string;
}

function optionLabel(field: CustomField, value: string): string {
  return field.options?.find((option) => option.value === value)?.label ?? value;
}

function withCurrentOption(
  options: ReferenceOption[],
  current: string,
): ReferenceOption[] {
  if (current === '' || options.some((option) => option.value === current)) return options;
  return [...options, { value: current, label: `ID ${current}` }];
}

/**
 * Универсальный контрол значения пользовательского поля.
 * Значение формы: строки для чисел/денег/дат, boolean, string[], number для reference.
 */
export function CustomFieldControl({
  field,
  value,
  onChange,
  entityType = 'deal',
  error,
  referenceOptions = [],
  currency = 'RUB',
  disabled = false,
  qa = `${entityType}-custom-field-${field.code}`,
}: CustomFieldControlProps) {
  const label = field.isRequired ? `${field.name} *` : field.name;
  const validationState = error ? 'invalid' : undefined;
  const errorMessage = error ?? undefined;

  let control: ReactNode;

  switch (field.type) {
    case 'textarea':
      control = (
        <div className={styles.control}>
          <div className={styles.controlLabel}>{label}</div>
          <TextArea
            value={typeof value === 'string' ? value : ''}
            onUpdate={(next) => onChange(next)}
            minRows={2}
            disabled={disabled}
            validationState={validationState}
            errorMessage={errorMessage}
          />
        </div>
      );
      break;
    case 'integer':
      control = (
        <TextInput
          label={label}
          value={typeof value === 'string' ? value : String(value ?? '')}
          onUpdate={(next) => onChange(next)}
          controlProps={{ inputMode: 'numeric' }}
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
    case 'number':
      control = (
        <TextInput
          label={label}
          value={typeof value === 'string' ? value : String(value ?? '')}
          onUpdate={(next) => onChange(next)}
          controlProps={{ inputMode: 'decimal' }}
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
    case 'money':
      control = (
        <MoneyInput
          label={label}
          value={typeof value === 'string' ? value : String(value ?? '')}
          onUpdate={(next) => onChange(next)}
          currency={currency}
          formatThousands
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
    case 'boolean':
      control = (
        <Select
          label={label}
          width="max"
          value={value === true ? ['true'] : value === false ? ['false'] : []}
          options={[
            ...(field.isRequired ? [] : [{ value: '', content: 'Не задано' }]),
            { value: 'true', content: 'Да' },
            { value: 'false', content: 'Нет' },
          ]}
          onUpdate={(next) => {
            const selected = next[0];
            onChange(selected === undefined || selected === '' ? null : selected === 'true');
          }}
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
    case 'date': {
      const dateValue =
        typeof value === 'string' && value !== ''
          ? dateTime({ input: value, format: 'YYYY-MM-DD' })
          : null;
      const pickerValue = dateValue && isDateTimeValid(dateValue) ? dateValue : null;
      control = (
        <>
          <div className={styles.controlLabel}>{label}</div>
          <DatePicker
            value={pickerValue}
            format="DD.MM.YYYY"
            onUpdate={(next: DateTime | null) => {
              onChange(next && isDateTimeValid(next) ? next.format('YYYY-MM-DD') : '');
            }}
            disabled={disabled}
            validationState={validationState}
          />
          {error ? (
            <Text variant="caption-2" color="danger-heavy" role="alert">
              {error}
            </Text>
          ) : null}
        </>
      );
      break;
    }
    case 'datetime': {
      const dateValue =
        typeof value === 'string' && value !== '' ? dateTime({ input: value }) : null;
      const pickerValue = dateValue && isDateTimeValid(dateValue) ? dateValue : null;
      control = (
        <>
          <div className={styles.controlLabel}>{label}</div>
          <DatePicker
            value={pickerValue}
            format="DD.MM.YYYY HH:mm"
            onUpdate={(next: DateTime | null) => {
              onChange(next && isDateTimeValid(next) ? next.toISOString() : '');
            }}
            disabled={disabled}
            validationState={validationState}
          />
          {error ? (
            <Text variant="caption-2" color="danger-heavy" role="alert">
              {error}
            </Text>
          ) : null}
        </>
      );
      break;
    }
    case 'select': {
      const current = typeof value === 'string' ? value : '';
      const baseOptions = (field.options ?? []).map((option) => ({
        value: option.value,
        content: option.label,
      }));
      const options =
        current !== '' && !baseOptions.some((option) => option.value === current)
          ? [...baseOptions, { value: current, content: optionLabel(field, current) }]
          : baseOptions;
      control = (
        <Select
          label={label}
          width="max"
          value={current === '' ? [] : [current]}
          options={options}
          placeholder={field.isRequired ? 'Выберите значение' : 'Не выбрано'}
          onUpdate={(next) => onChange(next[0] ?? '')}
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
    }
    case 'multiselect':
      control = (
        <Select
          label={label}
          width="max"
          multiple
          value={Array.isArray(value) ? value.map((item) => String(item)) : []}
          options={(field.options ?? []).map((option) => ({
            value: option.value,
            content: option.label,
          }))}
          placeholder="Не выбрано"
          onUpdate={(next) => onChange(next)}
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
    case 'reference': {
      const current = value === null || value === undefined ? '' : String(value);
      control = (
        <Select
          label={label}
          width="max"
          filterable
          value={current === '' ? [] : [current]}
          options={withCurrentOption(referenceOptions, current).map((option) => ({
            value: option.value,
            content: option.label,
          }))}
          placeholder={field.isRequired ? 'Выберите значение' : 'Не выбрано'}
          onUpdate={(next) => {
            const selected = next[0];
            onChange(selected === undefined || selected === '' ? null : Number(selected));
          }}
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
    }
    default:
      control = (
        <TextInput
          label={label}
          value={typeof value === 'string' ? value : String(value ?? '')}
          onUpdate={(next) => onChange(next)}
          disabled={disabled}
          validationState={validationState}
          errorMessage={errorMessage}
        />
      );
      break;
  }

  return (
    <div className={styles.control} data-qa={qa}>
      {control}
      {field.description ? (
        <Text variant="caption-2" color="complementary">
          {field.description}
        </Text>
      ) : null}
    </div>
  );
}
