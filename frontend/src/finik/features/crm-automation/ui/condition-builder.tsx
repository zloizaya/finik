'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useId, useMemo, useState } from 'react';
import { Button, Checkbox, Icon, Label, SegmentedRadioGroup, Select, Text, TextArea, TextInput, Tooltip } from '@gravity-ui/uikit';
import { ArrowDown, ArrowUp, Plus, TrashBin } from '@gravity-ui/icons';
import {
  type AutomationConditionGroup,
  type AutomationConditionLeaf,
  type AutomationConditionNode,
  type AutomationEntityCode,
  type AutomationFieldMeta,
  type AutomationMeta,
  type AutomationOperatorCode,
} from '../../../entities/crm-automation';
import { minorUnitsToInput, parseRublesInput, type Kopecks } from '../../../shared/lib/money';
import {
  MAX_CONDITION_DEPTH,
  canAddConditionGroup,
  createConditionLeaf,
  createConditionGroup,
  fieldDefinition,
  fieldRefName,
  isChangeOperator,
  isConditionGroup,
  isFieldRefValue,
  isListOperator,
  isUnaryOperator,
  makeFieldRef,
  operatorLabel,
  operatorOptionsForField,
  type ConditionValidationError,
} from '../lib/conditions';
import { errorAt } from '../lib/validation';
import styles from './crm-automation.module.css';

interface ConditionBuilderProps {
  group: AutomationConditionGroup;
  onChange: (next: AutomationConditionGroup) => void;
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  errors: ReadonlyMap<string, string>;
  disabled?: boolean;
  /** Корневой путь ошибок: `conditions` или `actions.0.params.if`. */
  path?: string;
  /** Глубина корневой группы: 1. */
  depth?: number;
  /** Заголовок группы; на корне обычно скрыт. */
  rootLabel?: string;
}

interface GroupEditorProps extends Omit<ConditionBuilderProps, 'group' | 'onChange'> {
  group: AutomationConditionGroup;
  onChange: (next: AutomationConditionGroup) => void;
  path: string;
  depth: number;
  isRoot: boolean;
  onRemove?: () => void;
  onMoveUp?: () => void;
  onMoveDown?: () => void;
  canMoveUp?: boolean;
  canMoveDown?: boolean;
}

function fieldOptions(meta: AutomationMeta | undefined, entity: AutomationEntityCode) {
  const fields = Object.values(meta?.fields[entity] ?? {});
  return fields.map((field) => ({
    value: field.name,
    content: `${field.label} · ${field.name}`,
    text: `${field.label} ${field.name}`,
  }));
}

function operatorOptions(
  meta: AutomationMeta | undefined,
  field: AutomationFieldMeta | null,
  current: AutomationOperatorCode,
) {
  const allowed = operatorOptionsForField(meta, field);
  const values = allowed.includes(current) ? allowed : [current, ...allowed];
  return values.map((operator) => ({
    value: operator,
    content: operatorLabel(meta, operator),
  }));
}

function ConditionMessage({ id, message }: { id: string; message?: string }) {
  return (
    <div className={styles.conditionMessage} aria-live="polite">
      {message ? (
        <Text variant="caption-2" color="danger-heavy" id={id} role="alert">
          {message}
        </Text>
      ) : null}
    </div>
  );
}

function MoneyValueInput({
  value,
  onChange,
  label,
  disabled,
  error,
  errorId,
  qa,
}: {
  value: unknown;
  onChange: (next: number | null) => void;
  label: string;
  disabled: boolean;
  error?: string;
  errorId?: string;
  qa: string;
}) {
  const [text, setText] = useState(typeof value === 'number' ? minorUnitsToInput(value as Kopecks, 2) : '');

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- локальный текст синхронизируется с внешним значением (draft/field change)
    setText(typeof value === 'number' ? minorUnitsToInput(value as Kopecks, 2) : '');
  }, [value]);

  return (
    <TextInput
      label={label}
      value={text}
      disabled={disabled}
      controlProps={{
        inputMode: 'decimal',
        'aria-describedby': error && errorId ? errorId : undefined,
      }}
      placeholder="0,00"
      endContent={<span aria-hidden>₽</span>}
      validationState={error ? 'invalid' : undefined}
      onUpdate={(next) => {
        setText(next);
        onChange(parseRublesInput(next));
      }}
      qa={qa}
    />
  );
}

function NumberValueInput({
  value,
  onChange,
  label,
  disabled,
  error,
  errorId,
  integer,
  qa,
}: {
  value: unknown;
  onChange: (next: number | null) => void;
  label: string;
  disabled: boolean;
  error?: string;
  errorId?: string;
  integer: boolean;
  qa: string;
}) {
  const [text, setText] = useState(value === undefined || value === null ? '' : String(value));

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- локальный текст синхронизируется с внешним значением (draft/field change)
    setText(value === undefined || value === null ? '' : String(value));
  }, [value]);

  return (
    <TextInput
      label={label}
      value={text}
      disabled={disabled}
      controlProps={{
        inputMode: integer ? 'numeric' : 'decimal',
        'aria-describedby': error && errorId ? errorId : undefined,
      }}
      validationState={error ? 'invalid' : undefined}
      onUpdate={(next) => {
        setText(next);
        const normalized = next.replace(/\s/g, '').replace(',', '.');
        if (normalized === '') {
          onChange(null);
          return;
        }
        const parsed = Number(normalized);
        if (Number.isFinite(parsed)) onChange(integer ? Math.trunc(parsed) : parsed);
      }}
      qa={qa}
    />
  );
}

function BooleanValueInput({
  value,
  onChange,
  label,
  disabled,
  optional,
  error,
  errorId,
  qa,
}: {
  value: unknown;
  onChange: (next: boolean | null) => void;
  label: string;
  disabled: boolean;
  optional: boolean;
  error?: string;
  errorId?: string;
  qa: string;
}) {
  return (
    <Select
      label={label} aria-label={label}
      value={value === true ? ['true'] : value === false ? ['false'] : optional ? [''] : []}
      options={[
        ...(optional ? [{ value: '', content: 'Любое значение' }] : []),
        { value: 'true', content: 'Да' },
        { value: 'false', content: 'Нет' },
      ]}
      disabled={disabled}
      validationState={error ? 'invalid' : undefined}
      aria-describedby={error ? errorId : undefined}
      onUpdate={(next) => {
        const selected = next[0];
        if (selected === undefined || selected === '') onChange(null);
        else onChange(selected === 'true');
      }}
      qa={qa}
    />
  );
}

function EnumValueInput({
  field,
  value,
  onChange,
  label,
  disabled,
  optional,
  error,
  errorId,
  qa,
}: {
  field: AutomationFieldMeta;
  value: unknown;
  onChange: (next: string | null) => void;
  label: string;
  disabled: boolean;
  optional: boolean;
  error?: string;
  errorId?: string;
  qa: string;
}) {
  const options = [
    ...(optional ? [{ value: '', content: 'Любое значение' }] : []),
    ...(field.options && field.options.length > 0
      ? field.options.map((option) => ({ value: option.value, content: option.label }))
      : (field.enumValues ?? []).map((option) => ({ value: option, content: option }))),
  ];
  return (
    <Select
      label={label} aria-label={label}
      value={value === null || value === undefined ? (optional ? [''] : []) : [String(value)]}
      options={options}
      disabled={disabled}
      validationState={error ? 'invalid' : undefined}
      aria-describedby={error ? errorId : undefined}
      onUpdate={(next) => {
        const selected = next[0];
        onChange(selected === undefined || selected === '' ? null : selected);
      }}
      qa={qa}
    />
  );
}

function parseListValue(field: AutomationFieldMeta | null, text: string): unknown[] {
  return text
    .split(',')
    .map((item) => item.trim())
    .filter((item) => item !== '')
    .map((item) => {
      if (field?.type === 'money') {
        const kopecks = parseRublesInput(item);
        return kopecks === null ? Number.NaN : kopecks;
      }
      if (field?.type === 'integer' || field?.type === 'number' || field?.type === 'reference') {
        return Number(item);
      }
      if (field?.type === 'boolean') return item === 'true' || item === '1';
      return item;
    });
}

function ListValueInput({
  field,
  value,
  onChange,
  label,
  disabled,
  error,
  errorId,
  onLocalError,
  qa,
}: {
  field: AutomationFieldMeta | null;
  value: unknown;
  onChange: (next: unknown[]) => void;
  label: string;
  disabled: boolean;
  error?: string;
  errorId?: string;
  onLocalError?: (message: string | null) => void;
  qa: string;
}) {
  const selectOptions =
    field?.options && field.options.length > 0
      ? field.options
      : (field?.enumValues ?? []).map((option) => ({ value: option, label: option }));
  const isEnum =
    (field?.type === 'enum' || field?.type === 'array') && selectOptions.length > 0;
  const values = Array.isArray(value)
    ? value
    : value === null || value === undefined
      ? []
      : [value];
  const [text, setText] = useState(
    values
      .map((item) =>
        field?.type === 'money' && typeof item === 'number'
          ? minorUnitsToInput(item as Kopecks, 2)
          : String(item),
      )
      .join(', '),
  );

  if (isEnum) {
    return (
      <Select
        label={label} aria-label={label}
        multiple
        value={values.map((item) => String(item))}
        options={selectOptions.map((option) => ({ value: option.value, content: option.label }))}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        aria-describedby={error ? errorId : undefined}
        onUpdate={(next) => onChange(next)}
        qa={qa}
      />
    );
  }

  return (
    <TextInput
      label={label}
      value={text}
      disabled={disabled}
      placeholder={field?.type === 'money' ? '1 000, 5 000' : 'Значения через запятую'}
      validationState={error ? 'invalid' : undefined}
      controlProps={{
        'aria-describedby': error && errorId ? errorId : undefined,
      }}
      onUpdate={(next) => {
        setText(next);
        const parsed = parseListValue(field, next);
        if (parsed.some((item) => typeof item === 'number' && Number.isNaN(item))) {
          onLocalError?.('Проверьте числовые значения списка.');
          return;
        }
        onLocalError?.(null);
        onChange(parsed);
      }}
      qa={qa}
    />
  );
}

function ScalarValueInput({
  field,
  operator,
  value,
  onChange,
  meta,
  entity,
  disabled,
  error,
  errorId,
  qa,
  optional = false,
}: {
  field: AutomationFieldMeta | null;
  operator: AutomationOperatorCode;
  value: unknown;
  onChange: (next: unknown) => void;
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  disabled: boolean;
  error?: string;
  errorId?: string;
  qa: string;
  optional?: boolean;
}) {
  const showFieldRef = operator === 'field_ref' || isFieldRefValue(value);

  const referenceOptions = useMemo(
    () =>
      Object.values(meta?.fields[entity] ?? {}).map((candidate) => ({
        value: candidate.name,
        content: `${candidate.label} · ${candidate.name}`,
      })),
    [meta, entity],
  );

  if (showFieldRef) {
    return (
      <div className={styles.fieldRefRow}>
        <Select
          label="Поле для сравнения" aria-label="Поле для сравнения"
          value={fieldRefName(value) ? [String(fieldRefName(value))] : []}
          options={referenceOptions}
          disabled={disabled}
          validationState={error ? 'invalid' : undefined}
          aria-describedby={error ? errorId : undefined}
          onUpdate={(next) => {
            const selected = next[0];
            onChange(selected === undefined ? undefined : makeFieldRef(selected));
          }}
          qa={qa}
        />
      </div>
    );
  }

  const type = field?.type ?? 'string';

  if (type === 'array' && field) {
    const options = [
      ...(optional ? [{ value: '', content: 'Любое значение' }] : []),
      ...(field.options && field.options.length > 0
        ? field.options.map((option) => ({ value: option.value, content: option.label }))
        : (field.enumValues ?? []).map((option) => ({ value: option, content: option }))),
    ];
    return (
      <Select
        label="Значение" aria-label="Значение"
        value={value === null || value === undefined ? (optional ? [''] : []) : [String(value)]}
        options={options}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        aria-describedby={error ? errorId : undefined}
        onUpdate={(next) => {
          const selected = next[0];
          onChange(selected === undefined || selected === '' ? null : selected);
        }}
        qa={qa}
      />
    );
  }

  if (type === 'money') {
    return (
      <MoneyValueInput
        value={value}
        onChange={onChange}
        label="Значение"
        disabled={disabled}
        error={error}
        errorId={errorId}
        qa={qa}
      />
    );
  }

  if (type === 'integer' || type === 'number' || type === 'reference') {
    return (
      <NumberValueInput
        value={value}
        onChange={onChange}
        label="Значение"
        disabled={disabled}
        integer={type !== 'number'}
        error={error}
        errorId={errorId}
        qa={qa}
      />
    );
  }

  if (type === 'boolean') {
    return (
      <BooleanValueInput
        value={value}
        onChange={onChange}
        label="Значение"
        disabled={disabled}
        optional={optional}
        error={error}
        errorId={errorId}
        qa={qa}
      />
    );
  }

  if (type === 'enum' && field) {
    return (
      <EnumValueInput
        field={field}
        value={value}
        onChange={onChange}
        label="Значение"
        disabled={disabled}
        optional={optional}
        error={error}
        errorId={errorId}
        qa={qa}
      />
    );
  }

  if (type === 'text') {
    return (
      <TextArea
        aria-label="Значение"
        value={typeof value === 'string' ? value : ''}
        disabled={disabled}
        rows={1}
        validationState={error ? 'invalid' : undefined}
        controlProps={{
          'aria-describedby': error && errorId ? errorId : undefined,
        }}
        onUpdate={(next) => onChange(next)}
        qa={qa}
      />
    );
  }

  return (
    <TextInput
      label="Значение"
      value={typeof value === 'string' || typeof value === 'number' ? String(value) : ''}
      disabled={disabled}
      placeholder={type === 'date' ? 'ГГГГ-ММ-ДД' : type === 'datetime' ? 'ГГГГ-ММ-ДД ЧЧ:ММ' : undefined}
      validationState={error ? 'invalid' : undefined}
      controlProps={{
        'aria-describedby': error && errorId ? errorId : undefined,
      }}
      onUpdate={(next) => onChange(next)}
      qa={qa}
    />
  );
}

function ConditionValueEditor({
  field,
  operator,
  value,
  onChange,
  meta,
  entity,
  disabled,
  errors,
  errorId,
  onLocalError,
  path,
}: {
  field: AutomationFieldMeta | null;
  operator: AutomationOperatorCode;
  value: unknown;
  onChange: (next: unknown) => void;
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  disabled: boolean;
  errors: ReadonlyMap<string, string>;
  errorId: string;
  onLocalError: (message: string | null) => void;
  path: string;
}) {
  if (isUnaryOperator(operator)) {
    return (
      <div className={styles.conditionNoValue}>
        <Text variant="caption-2" color="complementary">
          Значение не требуется.
        </Text>
      </div>
    );
  }

  if (operator === 'between') {
    const bounds = Array.isArray(value) ? value : [undefined, undefined];
    const genericError = errors.get(`${path}.value`);
    return (
      <div className={styles.betweenRow}>
        <ScalarValueInput
          field={field}
          operator={operator}
          value={bounds[0]}
          onChange={(next) => onChange([next, bounds[1]])}
          meta={meta}
          entity={entity}
          disabled={disabled}
          error={errors.get(`${path}.value.0`) ?? genericError}
          errorId={errorId}
          qa={`${path}-from`}
        />
        <ScalarValueInput
          field={field}
          operator={operator}
          value={bounds[1]}
          onChange={(next) => onChange([bounds[0], next])}
          meta={meta}
          entity={entity}
          disabled={disabled}
          error={errors.get(`${path}.value.1`) ?? genericError}
          errorId={errorId}
          qa={`${path}-to`}
        />
      </div>
    );
  }

  if (
    field?.type === 'array' &&
    (operator === 'eq' || operator === 'neq' || isChangeOperator(operator))
  ) {
    return (
      <ListValueInput
        field={field}
        value={value}
        onChange={onChange}
        label="Значения"
        disabled={disabled}
        error={errorAt(errors, `${path}.value`)}
        errorId={errorId}
        onLocalError={onLocalError}
        qa={`${path}-value`}
      />
    );
  }

  if (isListOperator(operator)) {
    return (
      <ListValueInput
        field={field}
        value={value}
        onChange={onChange}
        label="Значения"
        disabled={disabled}
        error={errorAt(errors, `${path}.value`)}
        errorId={errorId}
        onLocalError={onLocalError}
        qa={`${path}-value`}
      />
    );
  }

  return (
    <ScalarValueInput
      field={field}
      operator={operator}
      value={value}
      onChange={onChange}
      meta={meta}
      entity={entity}
      disabled={disabled}
      optional={isChangeOperator(operator)}
      error={errorAt(errors, `${path}.value`)}
      errorId={errorId}
      qa={`${path}-value`}
    />
  );
}

function ConditionLeafEditor({
  node,
  onChange,
  onRemove,
  onMoveUp,
  onMoveDown,
  canMoveUp,
  canMoveDown,
  meta,
  entity,
  errors,
  disabled,
  path,
}: {
  node: AutomationConditionLeaf;
  onChange: (next: AutomationConditionLeaf) => void;
  onRemove: () => void;
  onMoveUp: () => void;
  onMoveDown: () => void;
  canMoveUp: boolean;
  canMoveDown: boolean;
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  errors: ReadonlyMap<string, string>;
  disabled: boolean;
  path: string;
}) {
  const field = fieldDefinition(meta, entity, node.field);
  const isCustom = node.field.startsWith('custom.');
  const customSuffix = isCustom ? node.field.slice('custom.'.length) : '';
  const [customField, setCustomField] = useState(customSuffix);
  const [localValueError, setLocalValueError] = useState<string | null>(null);
  const fieldErrorId = useId();
  const operatorErrorId = useId();
  const valueErrorId = useId();

  const fieldError = errorAt(errors, `${path}.field`);
  const operatorError = errorAt(errors, `${path}.operator`);
  const valueError = localValueError ?? errorAt(errors, `${path}.value`);
  const otherFields = Object.values(meta?.fields[entity] ?? {}).filter(
    (candidate) => candidate.name !== node.field,
  );
  const hasAnyChange =
    isChangeOperator(node.operator) && !Object.prototype.hasOwnProperty.call(node, 'value');
  const fieldRefSupported =
    field !== null &&
    ['money', 'integer', 'number', 'reference', 'date', 'datetime', 'string'].includes(field.type);
  const showFieldRefToggle =
    !hasAnyChange &&
    fieldRefSupported &&
    !isUnaryOperator(node.operator) &&
    !isListOperator(node.operator) &&
    node.operator !== 'between' &&
    node.operator !== 'field_ref' &&
    otherFields.length > 0;
  const isFieldRef = isFieldRefValue(node.value);
  const showValueOptions =
    (!hasAnyChange && isChangeOperator(node.operator)) || showFieldRefToggle;

  const options = useMemo(() => {
    const result = fieldOptions(meta, entity);
    if (node.field && !result.some((option) => option.value === node.field)) {
      result.push({
        value: node.field,
        content: `${node.field} (нет в meta)`,
        text: `${node.field} (нет в meta)`,
      });
    }
    result.push({ value: '__custom__', content: 'Другое поле (custom.*)', text: 'Другое поле' });
    return result;
  }, [meta, entity, node.field]);

  const changeField = (next: string) => {
    setLocalValueError(null);
    if (next === '__custom__') {
      const name = `custom.${customField || 'field'}`;
      const nextField = meta?.fields[entity]?.[name] ?? null;
      onChange({
        field: name,
        operator: nextField?.operators[0] ?? 'eq',
      });
      return;
    }
    const nextField = meta?.fields[entity]?.[next] ?? null;
    onChange({
      field: next,
      operator: nextField?.operators[0] ?? 'eq',
    });
  };

  const changeOperator = (next: AutomationOperatorCode) => {
    setLocalValueError(null);
    const base: AutomationConditionLeaf = { field: node.field, operator: next };
    if (next === 'between') {
      onChange({ ...base, value: [undefined, undefined] });
    } else if (isListOperator(next)) {
      onChange({ ...base, value: [] });
    } else if (next === 'field_ref') {
      const reference = Object.keys(meta?.fields[entity] ?? {}).find((name) => name !== node.field);
      onChange({ ...base, value: reference ? makeFieldRef(reference) : undefined });
    } else {
      onChange(base);
    }
  };

  return (
    <div className={styles.conditionLeaf} role="group" aria-label={`Условие: ${field?.label ?? node.field}`}>
      <div className={styles.conditionGrid}>
        <div className={`${styles.conditionCell} ${styles.conditionField}`}>
          <div className={styles.conditionControl}>
            <Select
              label="Поле" aria-label="Поле"
              filterable
              value={
                field
                  ? [node.field]
                  : node.field.startsWith('custom.')
                    ? ['__custom__']
                    : [node.field]
              }
              options={options}
              disabled={disabled}
              validationState={fieldError ? 'invalid' : undefined}
              aria-describedby={fieldError ? fieldErrorId : undefined}
              onUpdate={(next) => changeField(next[0] ?? '')}
              qa={`${path}-field`}
            />
          </div>
          <div className={styles.conditionValueOptions} aria-hidden />
          <ConditionMessage id={fieldErrorId} message={fieldError} />
        </div>
        <div className={`${styles.conditionCell} ${styles.conditionOperator}`}>
          <div className={styles.conditionControl}>
            <Select
              label="Оператор" aria-label="Оператор"
              value={[node.operator]}
              options={operatorOptions(meta, field, node.operator)}
              disabled={disabled}
              validationState={operatorError ? 'invalid' : undefined}
              aria-describedby={operatorError ? operatorErrorId : undefined}
              onUpdate={(next) => {
                const operator = (next[0] ?? 'eq') as AutomationOperatorCode;
                changeOperator(operator);
              }}
              qa={`${path}-operator`}
            />
          </div>
          <div className={styles.conditionValueOptions} aria-hidden />
          <ConditionMessage id={operatorErrorId} message={operatorError} />
        </div>
        <div className={`${styles.conditionCell} ${styles.conditionValue}`}>
          <div className={styles.conditionControl}>
            {hasAnyChange ? (
              <div className={styles.conditionNoValue}>
                <Checkbox
                  checked
                  disabled={disabled}
                  content="Любое изменение (без значения)"
                  onUpdate={(checked) => {
                    if (!checked) onChange({ ...node, value: '' });
                  }}
                  qa={`${path}-any-change`}
                />
              </div>
            ) : (
              <ConditionValueEditor
                field={field}
                operator={node.operator}
                value={node.value}
                onChange={(next) => onChange({ ...node, value: next })}
                meta={meta}
                entity={entity}
                disabled={disabled}
                errors={errors}
                errorId={valueErrorId}
                onLocalError={setLocalValueError}
                path={path}
              />
            )}
          </div>
          <div className={styles.conditionValueOptions}>
            {showValueOptions && !hasAnyChange && isChangeOperator(node.operator) ? (
              <Checkbox
                checked={false}
                disabled={disabled}
                content="Любое изменение (без значения)"
                onUpdate={(checked) => {
                  if (checked) {
                    const next = { ...node };
                    delete next.value;
                    setLocalValueError(null);
                    onChange(next);
                  }
                }}
                qa={`${path}-any-change`}
              />
            ) : null}
            {showValueOptions && showFieldRefToggle ? (
              <Checkbox
                checked={isFieldRef}
                disabled={disabled}
                onUpdate={(checked) => {
                  setLocalValueError(null);
                  if (checked) {
                    onChange({
                      ...node,
                      value: makeFieldRef(otherFields[0]?.name ?? node.field),
                    });
                  } else {
                    onChange({ ...node, value: undefined });
                  }
                }}
                content="Сравнить с полем"
                qa={`${path}-value-field-ref`}
              />
            ) : null}
          </div>
          <ConditionMessage id={valueErrorId} message={valueError} />
        </div>
        <div className={styles.rowActions}>
          <Tooltip content="Переместить условие выше" openDelay={300}>
            <Button
              view="flat"
              size="s"
              disabled={disabled || !canMoveUp}
              onClick={onMoveUp}
              aria-label="Переместить условие выше"
            >
              <Icon data={ArrowUp} size={14} />
            </Button>
          </Tooltip>
          <Tooltip content="Переместить условие ниже" openDelay={300}>
            <Button
              view="flat"
              size="s"
              disabled={disabled || !canMoveDown}
              onClick={onMoveDown}
              aria-label="Переместить условие ниже"
            >
              <Icon data={ArrowDown} size={14} />
            </Button>
          </Tooltip>
          <Tooltip content="Удалить условие" openDelay={300}>
            <Button
              view="flat-danger"
              size="s"
              disabled={disabled}
              onClick={onRemove}
              aria-label="Удалить условие"
            >
              <Icon data={TrashBin} size={14} />
            </Button>
          </Tooltip>
        </div>
      </div>
      {isCustom ? (
        <div className={styles.conditionCustomField}>
          <TextInput
            label="Имя custom-поля"
            value={customField}
            disabled={disabled}
            onUpdate={(next) => {
              setCustomField(next);
              const name = `custom.${next.trim()}`;
              if (next.trim() !== '') onChange({ ...node, field: name });
            }}
            qa={`${path}-custom-field`}
          />
          {!field ? (
            <Text variant="caption-2" color="warning-heavy" role="status">
              Поле отсутствует в meta: возможно, оно архивное или удалено. Правило остаётся
              читаемым, но значение проверяется только сервером.
            </Text>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

function GroupEditor({
  group,
  onChange,
  meta,
  entity,
  errors,
  disabled = false,
  path,
  depth,
  isRoot,
  onRemove,
  onMoveUp,
  onMoveDown,
  canMoveUp = false,
  canMoveDown = false,
}: GroupEditorProps) {
  const childPath = (index: number): string =>
    isRoot && group.logic === 'and'
      ? `${path}.${index}`
      : `${path}.conditions.${index}`;

  const replaceChild = (index: number, next: AutomationConditionNode) => {
    onChange({
      ...group,
      conditions: group.conditions.map((node, nodeIndex) => (nodeIndex === index ? next : node)),
    });
  };

  const moveChild = (index: number, delta: number) => {
    const target = index + delta;
    if (target < 0 || target >= group.conditions.length) return;
    const next = [...group.conditions];
    [next[index], next[target]] = [next[target], next[index]];
    onChange({ ...group, conditions: next });
  };

  const removeChild = (index: number) => {
    onChange({ ...group, conditions: group.conditions.filter((_, nodeIndex) => nodeIndex !== index) });
  };

  const addCondition = () => {
    onChange({ ...group, conditions: [...group.conditions, createConditionLeaf(meta, entity)] });
  };

  const addGroup = () => {
    onChange({ ...group, conditions: [...group.conditions, createConditionGroup()] });
  };

  const groupLabel = isRoot ? 'Корневая группа условий' : `Группа условий, глубина ${depth}`;
  const groupDepthReached = depth >= MAX_CONDITION_DEPTH || !canAddConditionGroup(group);
  const groupDepthHint = `Максимальная вложенность условий — ${MAX_CONDITION_DEPTH} уровней.`;

  const addButtons = (empty: boolean) => (
    <div className={styles.conditionActions}>
      <Button view="outlined" size="s" disabled={disabled} onClick={addCondition} qa={`${path}-add-condition`}>
        <Icon data={Plus} size={14} aria-hidden />
        {empty ? 'Добавить условие' : 'Условие'}
      </Button>
      <Tooltip content={groupDepthReached ? groupDepthHint : undefined} disabled={!groupDepthReached} openDelay={300}>
        <span className={styles.tooltipAnchor} tabIndex={groupDepthReached ? 0 : undefined}>
          <Button
            view="outlined"
            size="s"
            disabled={disabled || groupDepthReached}
            onClick={addGroup}
            qa={`${path}-add-group`}
          >
            <Icon data={Plus} size={14} aria-hidden />
            {empty ? 'Добавить группу' : 'Группа'}
          </Button>
        </span>
      </Tooltip>
    </div>
  );

  return (
    <div
      className={
        isRoot
          ? styles.conditionRoot
          : `${styles.conditionGroup} ${styles.conditionGroupNested}`
      }
      role="group"
      aria-label={`${groupLabel}, логика ${group.logic === 'and' ? 'И' : 'ИЛИ'}`}
      data-depth={depth}
    >
      <div className={styles.groupHeader}>
        <div className={styles.groupLogic}>
          <SegmentedRadioGroup
            size="s"
            value={group.logic}
            aria-label="Логика группы"
            disabled={disabled}
            onUpdate={(value) => {
              const logic = value === 'or' ? 'or' : 'and';
              onChange({ ...group, logic });
            }}
            qa={`${path}-logic`}
          >
            <SegmentedRadioGroup.Option value="and">Все условия (И)</SegmentedRadioGroup.Option>
            <SegmentedRadioGroup.Option value="or">Любое условие (ИЛИ)</SegmentedRadioGroup.Option>
          </SegmentedRadioGroup>
          <Label
            size="xs"
            theme="utility"
            title={`Условий в группе: ${group.conditions.length}`}
          >
            {group.conditions.length}
          </Label>
        </div>
        <div className={styles.rowActions}>
          {!isRoot ? (
            <>
              <Tooltip content="Переместить группу выше" openDelay={300}>
                <Button
                  view="flat"
                  size="s"
                  disabled={disabled || !canMoveUp}
                  onClick={onMoveUp}
                  aria-label="Переместить группу выше"
                >
                  <Icon data={ArrowUp} size={14} />
                </Button>
              </Tooltip>
              <Tooltip content="Переместить группу ниже" openDelay={300}>
                <Button
                  view="flat"
                  size="s"
                  disabled={disabled || !canMoveDown}
                  onClick={onMoveDown}
                  aria-label="Переместить группу ниже"
                >
                  <Icon data={ArrowDown} size={14} />
                </Button>
              </Tooltip>
              <Tooltip content="Удалить группу условий" openDelay={300}>
                <Button
                  view="flat-danger"
                  size="s"
                  disabled={disabled}
                  onClick={onRemove}
                  aria-label="Удалить группу условий"
                >
                  <Icon data={TrashBin} size={14} />
                </Button>
              </Tooltip>
            </>
          ) : null}
        </div>
      </div>

      {group.conditions.length === 0 ? (
        <div className={styles.conditionEmpty}>
          <Text variant="caption-2" color="complementary">
            Нет условий — правило сработает всегда.
          </Text>
          {addButtons(true)}
        </div>
      ) : (
        <>
          <div className={styles.conditionList}>
            {group.conditions.map((node, index) => {
              const nodePath = childPath(index);
              if (isConditionGroup(node)) {
                return (
                  <GroupEditor
                    key={index}
                    group={node}
                    onChange={(next) => replaceChild(index, next)}
                    meta={meta}
                    entity={entity}
                    errors={errors}
                    disabled={disabled}
                    path={nodePath}
                    depth={depth + 1}
                    isRoot={false}
                    onRemove={() => removeChild(index)}
                    onMoveUp={() => moveChild(index, -1)}
                    onMoveDown={() => moveChild(index, 1)}
                    canMoveUp={index > 0}
                    canMoveDown={index < group.conditions.length - 1}
                  />
                );
              }
              return (
                <ConditionLeafEditor
                  key={index}
                  node={node}
                  onChange={(next) => replaceChild(index, next)}
                  onRemove={() => removeChild(index)}
                  onMoveUp={() => moveChild(index, -1)}
                  onMoveDown={() => moveChild(index, 1)}
                  canMoveUp={index > 0}
                  canMoveDown={index < group.conditions.length - 1}
                  meta={meta}
                  entity={entity}
                  errors={errors}
                  disabled={disabled}
                  path={nodePath}
                />
              );
            })}
          </div>
          {addButtons(false)}
        </>
      )}
    </div>
  );
}

/** Рекурсивный визуальный конструктор условий (AND/OR, до 5 уровней). */
export function ConditionBuilder({
  group,
  onChange,
  meta,
  entity,
  errors,
  disabled = false,
  path = 'conditions',
  depth = 1,
  rootLabel,
}: ConditionBuilderProps) {
  return (
    <div className={styles.conditionBuilder}>
      {rootLabel ? (
        <Text variant="subheader-1" as="h3">
          {rootLabel}
        </Text>
      ) : null}
      <GroupEditor
        group={group}
        onChange={onChange}
        meta={meta}
        entity={entity}
        errors={errors}
        disabled={disabled}
        path={path}
        depth={depth}
        isRoot
      />
    </div>
  );
}

export function conditionsErrorList(errors: readonly ConditionValidationError[]): string[] {
  return errors.map((error) => `${error.path}: ${error.message}`);
}
