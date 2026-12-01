'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import { Checkbox, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import type { AutomationJsonSchema } from '../../../entities/crm-automation';
import { minorUnitsToInput, parseRublesInput, type Kopecks } from '../../../shared/lib/money';
import {
  actionEnumOptionLabel,
  actionSchemaFields,
  type ActionSchemaField,
} from '../lib/action-schema';
import { errorAt } from '../lib/validation';
import styles from './crm-automation.module.css';

interface SchemaFormProps {
  schema: AutomationJsonSchema;
  value: Record<string, unknown>;
  onChange: (next: Record<string, unknown>) => void;
  errors: ReadonlyMap<string, string>;
  /** Префикс пути ошибок, например `actions.0.params`. */
  path: string;
  disabled?: boolean;
}

function setOrDelete(
  value: Record<string, unknown>,
  key: string,
  next: unknown,
  nullable: boolean,
): Record<string, unknown> {
  const copy = { ...value };
  if (next === undefined || (next === '' && !nullable)) {
    delete copy[key];
    return copy;
  }
  if (next === '' && nullable) {
    copy[key] = null;
    return copy;
  }
  copy[key] = next;
  return copy;
}

function NumberParamInput({
  field,
  value,
  onChange,
  disabled,
  error,
  qa,
}: {
  field: ActionSchemaField;
  value: unknown;
  onChange: (next: number | null | undefined) => void;
  disabled: boolean;
  error?: string;
  qa: string;
}) {
  const [text, setText] = useState(value === undefined || value === null ? '' : String(value));

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- локальный текст синхронизируется с внешним значением
    setText(value === undefined || value === null ? '' : String(value));
  }, [value]);

  return (
    <TextInput
      label={field.required ? `${field.label} *` : field.label}
      value={text}
      disabled={disabled}
      controlProps={{ inputMode: 'numeric' }}
      validationState={error ? 'invalid' : undefined}
      errorMessage={error}
      onUpdate={(next) => {
        setText(next);
        const normalized = next.replace(/\s/g, '').replace(',', '.');
        if (normalized === '') {
          onChange(field.nullable ? null : undefined);
          return;
        }
        const parsed = Number(normalized);
        if (Number.isFinite(parsed)) {
          onChange(field.kind === 'integer' || field.kind === 'reference' ? Math.trunc(parsed) : parsed);
        }
      }}
      qa={qa}
    />
  );
}

function MoneyParamInput({
  field,
  value,
  onChange,
  disabled,
  error,
  qa,
}: {
  field: ActionSchemaField;
  value: unknown;
  onChange: (next: number | null) => void;
  disabled: boolean;
  error?: string;
  qa: string;
}) {
  const [text, setText] = useState(
    typeof value === 'number' ? minorUnitsToInput(value as Kopecks, 2) : '',
  );

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- локальный текст синхронизируется с внешним значением
    setText(typeof value === 'number' ? minorUnitsToInput(value as Kopecks, 2) : '');
  }, [value]);

  return (
    <TextInput
      label={field.required ? `${field.label} *` : field.label}
      value={text}
      disabled={disabled}
      controlProps={{ inputMode: 'decimal' }}
      placeholder="0,00"
      endContent={<span aria-hidden>₽</span>}
      validationState={error ? 'invalid' : undefined}
      errorMessage={error}
      onUpdate={(next) => {
        setText(next);
        const kopecks = parseRublesInput(next);
        onChange(kopecks);
      }}
      qa={qa}
    />
  );
}

function JsonParamInput({
  field,
  value,
  onChange,
  disabled,
  error,
  qa,
}: {
  field: ActionSchemaField;
  value: unknown;
  onChange: (next: unknown) => void;
  disabled: boolean;
  error?: string;
  qa: string;
}) {
  const initial = useMemo(
    () => (value === undefined ? '' : JSON.stringify(value, null, 2)),
    // eslint-disable-next-line react-hooks/exhaustive-deps -- initial value only; edits stay local
    [],
  );
  const [text, setText] = useState(initial);
  const [parseError, setParseError] = useState<string | null>(null);

  return (
    <div className={styles.jsonField}>
      <TextArea
        aria-label={field.required ? `${field.label} *` : field.label}
        value={text}
        disabled={disabled}
        rows={4}
        validationState={error || parseError ? 'invalid' : undefined}
        errorMessage={error ?? parseError ?? undefined}
        onUpdate={(next) => {
          setText(next);
          if (next.trim() === '') {
            setParseError(null);
            onChange(field.nullable ? null : undefined);
            return;
          }
          try {
            const parsed: unknown = JSON.parse(next);
            setParseError(null);
            onChange(parsed);
          } catch {
            setParseError('Некорректный JSON.');
          }
        }}
        qa={qa}
      />
      <Text variant="caption-2" color="secondary">
        JSON-значение; схема этого поля не поддерживает визуальный редактор.
      </Text>
    </div>
  );
}

function ParamField({
  field,
  value,
  onChange,
  disabled,
  error,
  path,
}: {
  field: ActionSchemaField;
  value: unknown;
  onChange: (next: unknown) => void;
  disabled: boolean;
  error?: string;
  path: string;
}) {
  const label = field.required ? `${field.label} *` : field.label;
  const qa = `${path}-control`;

  if (field.kind === 'json') {
    return (
      <JsonParamInput
        field={field}
        value={value}
        onChange={onChange}
        disabled={disabled}
        error={error}
        qa={`${qa}-json`}
      />
    );
  }

  if (field.kind === 'boolean') {
    return (
      <div className={styles.checkboxField}>
        <Checkbox
          checked={value === true}
          disabled={disabled}
          onUpdate={(checked) => onChange(checked)}
          content={label}
          qa={qa}
        />
        {field.description ? (
          <Text variant="caption-2" color="secondary">
            {field.description}
          </Text>
        ) : null}
      </div>
    );
  }

  if (field.kind === 'enum') {
    const options = (field.enumValues ?? []).map((option) => ({
      value: String(option),
      content: actionEnumOptionLabel(field.key, option),
    }));
    return (
      <Select
        label={label} aria-label={label}
        value={value === undefined || value === null ? [] : [String(value)]}
        options={options}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        onUpdate={(next) => {
          const selected = next[0];
          onChange(selected === undefined ? (field.nullable ? null : undefined) : selected);
        }}
        qa={qa}
      />
    );
  }

  if (field.kind === 'money') {
    return (
      <MoneyParamInput
        field={field}
        value={value}
        onChange={onChange}
        disabled={disabled}
        error={error}
        qa={qa}
      />
    );
  }

  if (field.kind === 'integer' || field.kind === 'number' || field.kind === 'reference') {
    return (
      <NumberParamInput
        field={field}
        value={value}
        onChange={onChange}
        disabled={disabled}
        error={error}
        qa={qa}
      />
    );
  }

  if (field.kind === 'text') {
    return (
      <TextArea
        aria-label={label}
        value={typeof value === 'string' ? value : ''}
        disabled={disabled}
        rows={3}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        onUpdate={(next) => onChange(next)}
        qa={qa}
      />
    );
  }

  return (
    <TextInput
      label={label}
      value={typeof value === 'string' || typeof value === 'number' ? String(value) : ''}
      disabled={disabled}
      placeholder={field.kind === 'date' ? 'ГГГГ-ММ-ДД' : field.kind === 'datetime' ? 'ГГГГ-ММ-ДД ЧЧ:ММ' : undefined}
      validationState={error ? 'invalid' : undefined}
      errorMessage={error}
      onUpdate={(next) => onChange(next)}
      qa={qa}
    />
  );
}

/**
 * Динамическая форма параметров действия по `paramsSchema`.
 * Новые action-types и поля подхватываются из API без изменений кода.
 */
export function SchemaForm({
  schema,
  value,
  onChange,
  errors,
  path,
  disabled = false,
}: SchemaFormProps) {
  const fields = actionSchemaFields(undefined, schema);

  if (fields === null) {
    return (
      <div className={styles.jsonField}>
        <Text variant="caption-2" color="warning">
          Схема действия использует неподдерживаемый тип — отредактируйте параметры как JSON.
        </Text>
        <JsonParamInput
          field={{
            key: 'params',
            label: 'Параметры',
            description: null,
            kind: 'json',
            required: true,
            nullable: false,
            enumValues: null,
            schema,
          }}
          value={value}
          onChange={(next) => onChange(next !== null && typeof next === 'object' && !Array.isArray(next) ? (next as Record<string, unknown>) : {})}
          disabled={disabled}
          error={errorAt(errors, path)}
          qa={`${path}-json`}
        />
      </div>
    );
  }

  if (fields.length === 0) {
    return (
      <Text variant="caption-2" color="secondary">
        У действия нет параметров.
      </Text>
    );
  }

  return (
    <div className={styles.schemaGrid}>
      {fields.map((field) => (
        <div key={field.key} data-qa={`${path}.${field.key}`}>
          <ParamField
            field={field}
            value={value[field.key]}
            disabled={disabled}
            error={errorAt(errors, `${path}.${field.key}`)}
            path={`${path}.${field.key}`}
            onChange={(next) => onChange(setOrDelete(value, field.key, next, field.nullable))}
          />
        </div>
      ))}
    </div>
  );
}
