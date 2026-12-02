'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState, type CSSProperties } from 'react';
import {
  Button,
  DropdownMenu,
  Icon,
  Select,
  Text,
  TextArea,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import { ArrowDown, ArrowUp, ChevronDown, Grip, Plus, TrashBin } from '@gravity-ui/icons';
import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  PointerSensor,
  closestCenter,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragStartEvent,
} from '@dnd-kit/core';
import {
  SortableContext,
  arrayMove,
  sortableKeyboardCoordinates,
  useSortable,
  verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import {
  type AutomationAction,
  type AutomationConditionGroup,
  type AutomationEntityCode,
  type AutomationFieldMeta,
  type AutomationJsonSchema,
  type AutomationMeta,
  automationActionsFromApi,
  automationConditionsFromApi,
} from '../../../entities/crm-automation';
import { minorUnitsToInput, parseRublesInput, type Kopecks } from '../../../shared/lib/money';
import {
  actionSchemaFields,
  actionTypeByCode,
  defaultActionParams,
  setFieldDefinition,
  setFieldOptions,
} from '../lib/action-schema';
import { conditionsToApi, conditionsToEditor } from '../lib/conditions';
import { errorAt } from '../lib/validation';
import { ConditionBuilder } from './condition-builder';
import { SchemaForm } from './schema-form';
import { ConfirmDialog } from '../../../shared/ui';
import styles from './crm-automation.module.css';

export const MAX_BRANCH_DEPTH = 5;

interface ActionListProps {
  actions: AutomationAction[];
  onChange: (next: AutomationAction[]) => void;
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  errors: ReadonlyMap<string, string>;
  disabled?: boolean;
  path?: string;
  branchDepth?: number;
  currentRuleId?: number | null;
  emptyText?: string;
}

interface ActionCardProps {
  action: AutomationAction;
  index: number;
  onChange: (next: AutomationAction) => void;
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
  branchDepth: number;
  currentRuleId?: number | null;
}

function JsonActionParams({
  value,
  onChange,
  disabled,
  error,
  path,
}: {
  value: Record<string, unknown>;
  onChange: (next: Record<string, unknown>) => void;
  disabled: boolean;
  error?: string;
  path: string;
}) {
  const [text, setText] = useState(JSON.stringify(value, null, 2));
  const [parseError, setParseError] = useState<string | null>(null);

  return (
    <TextArea
      aria-label="Параметры (JSON)"
      value={text}
      rows={6}
      disabled={disabled}
      validationState={error || parseError ? 'invalid' : undefined}
      errorMessage={error ?? parseError ?? undefined}
      onUpdate={(next) => {
        setText(next);
        try {
          const parsed: unknown = JSON.parse(next);
          if (parsed !== null && typeof parsed === 'object' && !Array.isArray(parsed)) {
            setParseError(null);
            onChange(parsed as Record<string, unknown>);
          } else {
            setParseError('Параметры должны быть JSON-объектом.');
          }
        } catch {
          setParseError('Некорректный JSON.');
        }
      }}
      qa={`${path}-json`}
    />
  );
}

function DelayEditor({
  params,
  onChange,
  disabled,
  error,
  path,
}: {
  params: Record<string, unknown>;
  onChange: (next: Record<string, unknown>) => void;
  disabled: boolean;
  error?: string;
  path: string;
}) {
  const unit: 'minutes' | 'hours' | 'days' =
    params.days !== undefined ? 'days' : params.hours !== undefined ? 'hours' : 'minutes';
  const value = Number(params[unit] ?? 0);

  return (
    <div className={styles.delayEditor}>
      <TextInput
        label="Длительность"
        type="number"
        value={String(value)}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        onUpdate={(next) => {
          const parsed = Math.max(0, Math.trunc(Number(next) || 0));
          onChange({ [unit]: parsed });
        }}
        qa={`${path}-duration`}
      />
      <Select
        label="Единица" aria-label="Единица"
        value={[unit]}
        options={[
          { value: 'minutes', content: 'Минуты' },
          { value: 'hours', content: 'Часы' },
          { value: 'days', content: 'Дни' },
        ]}
        disabled={disabled}
        onUpdate={(next) => {
          const nextUnit = (next[0] ?? 'minutes') as 'minutes' | 'hours' | 'days';
          onChange({ [nextUnit]: value });
        }}
        qa={`${path}-unit`}
      />
      <Text variant="caption-2" color="complementary">
        Следующее действие выполнится после задержки; job перепланируется.
      </Text>
    </div>
  );
}

function RunRuleSelect({
  params,
  onChange,
  disabled,
  error,
  path,
  currentRuleId,
  rules,
  loading,
}: {
  params: Record<string, unknown>;
  onChange: (next: Record<string, unknown>) => void;
  disabled: boolean;
  error?: string;
  path: string;
  currentRuleId?: number | null;
  rules: Array<{ id: number; name: string; isActive: boolean }>;
  loading: boolean;
}) {
  const options = rules
    .filter((rule) => rule.id !== currentRuleId)
    .map((rule) => ({
      value: String(rule.id),
      content: `${rule.name}${rule.isActive ? '' : ' (выключено)'}`,
    }));

  return (
    <div className={styles.runRuleField}>
      <Select
        label="Правило" aria-label="Правило"
        filterable
        value={params.ruleId === undefined || params.ruleId === null ? [] : [String(params.ruleId)]}
        options={options}
        loading={loading}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        placeholder="Начните вводить название"
        onUpdate={(next) => {
          const selected = next[0];
          onChange(selected === undefined ? {} : { ruleId: Number(selected) });
        }}
        qa={`${path}-rule`}
      />
      <Text variant="caption-2" color="complementary">
        Запуск защищён от рекурсии: правило не может вызвать само себя.
      </Text>
    </div>
  );
}

function fieldSelectOptions(field: AutomationFieldMeta) {
  if (field.options && field.options.length > 0) {
    return field.options.map((option) => ({ value: option.value, content: option.label }));
  }
  return (field.enumValues ?? []).map((option) => ({ value: option, content: option }));
}

function SetFieldValueInput({
  field,
  value,
  onChange,
  disabled,
  error,
  path,
}: {
  field: AutomationFieldMeta | null;
  value: unknown;
  onChange: (next: unknown) => void;
  disabled: boolean;
  error?: string;
  path: string;
}) {
  const [text, setText] = useState(
    typeof value === 'number' && field?.type === 'money'
      ? minorUnitsToInput(value as Kopecks, 2)
      : value === undefined || value === null
        ? ''
        : String(value),
  );

  if (!field) return null;

  if (field.type === 'boolean') {
    return (
      <Select
        label="Новое значение" aria-label="Новое значение"
        value={value === true ? ['true'] : value === false ? ['false'] : []}
        options={[
          { value: 'true', content: 'Да' },
          { value: 'false', content: 'Нет' },
        ]}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        onUpdate={(next) => onChange(next[0] === 'true')}
        qa={`${path}-value`}
      />
    );
  }

  if (field.type === 'enum') {
    return (
      <Select
        label="Новое значение" aria-label="Новое значение"
        value={value === undefined || value === null ? [] : [String(value)]}
        options={fieldSelectOptions(field)}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        onUpdate={(next) => onChange(next[0] ?? null)}
        qa={`${path}-value`}
      />
    );
  }

  if (field.type === 'array') {
    return (
      <Select
        label="Новое значение" aria-label="Новое значение"
        multiple
        value={Array.isArray(value) ? value.map((item) => String(item)) : []}
        options={fieldSelectOptions(field)}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        onUpdate={(next) => onChange(next)}
        qa={`${path}-value`}
      />
    );
  }

  if (field.type === 'text') {
    return (
      <TextArea
        aria-label="Новое значение"
        value={typeof value === 'string' ? value : ''}
        rows={2}
        disabled={disabled}
        validationState={error ? 'invalid' : undefined}
        errorMessage={error}
        onUpdate={(next) => onChange(next)}
        qa={`${path}-value`}
      />
    );
  }

  return (
    <TextInput
      label="Новое значение"
      value={text}
      disabled={disabled}
      controlProps={{ inputMode: field.type === 'money' || field.type === 'number' ? 'decimal' : 'text' }}
      placeholder={
        field.type === 'date'
          ? 'ГГГГ-ММ-ДД'
          : field.type === 'datetime'
            ? 'ГГГГ-ММ-ДД ЧЧ:ММ'
            : field.type === 'reference'
              ? 'ID записи справочника'
              : undefined
      }
      endContent={field.type === 'money' ? <span aria-hidden>₽</span> : undefined}
      validationState={error ? 'invalid' : undefined}
      errorMessage={error}
      onUpdate={(next) => {
        setText(next);
        if (field.type === 'money') {
          onChange(parseRublesInput(next));
        } else if (field.type === 'integer' || field.type === 'reference') {
          onChange(next === '' ? null : Math.trunc(Number(next)));
        } else if (field.type === 'number') {
          onChange(next === '' ? null : Number(next));
        } else {
          onChange(next);
        }
      }}
      qa={`${path}-value`}
    />
  );
}

function SetFieldEditor({
  params,
  onChange,
  meta,
  entity,
  disabled,
  errors,
  path,
}: {
  params: Record<string, unknown>;
  onChange: (next: Record<string, unknown>) => void;
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  disabled: boolean;
  errors: ReadonlyMap<string, string>;
  path: string;
}) {
  const options = setFieldOptions(meta, entity).filter(
    (field) => !(entity === 'deal' && field.name === 'status'),
  );
  const field = setFieldDefinition(meta, entity, params);

  return (
    <div className={styles.setFieldEditor}>
      <Select
        label="Поле" aria-label="Поле"
        value={typeof params.field === 'string' ? [params.field] : []}
        options={options.map((option) => ({
          value: option.name,
          content: `${option.label} · ${option.name}`,
        }))}
        disabled={disabled}
        validationState={errorAt(errors, `${path}.field`) ? 'invalid' : undefined}
        errorMessage={errorAt(errors, `${path}.field`)}
        onUpdate={(next) => {
          const name = next[0] ?? '';
          onChange(name === '' ? {} : { field: name });
        }}
        qa={`${path}-field`}
      />
      <SetFieldValueInput
        field={field}
        value={params.value}
        onChange={(next) => onChange({ ...params, value: next })}
        disabled={disabled}
        error={errorAt(errors, `${path}.value`)}
        path={path}
      />
    </div>
  );
}

function BranchEditor({
  params,
  onChange,
  meta,
  entity,
  disabled,
  errors,
  path,
  branchDepth,
  currentRuleId,
  allRules,
  rulesLoading,
}: {
  params: Record<string, unknown>;
  onChange: (next: Record<string, unknown>) => void;
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
  disabled: boolean;
  errors: ReadonlyMap<string, string>;
  path: string;
  branchDepth: number;
  currentRuleId?: number | null;
  allRules: Array<{ id: number; name: string; isActive: boolean }>;
  rulesLoading: boolean;
}) {
  const conditionGroup: AutomationConditionGroup = conditionsToEditor(
    automationConditionsFromApi(params.if ?? []),
  );
  const thenActions = automationActionsFromApi(params.then);
  const elseActions = automationActionsFromApi(params.else);
  const branchError = errorAt(errors, path);

  return (
    <div className={styles.branchEditor}>
      <Text variant="subheader-2" as="h4">
        Условие ветвления
      </Text>
      <ConditionBuilder
        group={conditionGroup}
        onChange={(next) => onChange({ ...params, if: conditionsToApi(next) })}
        meta={meta}
        entity={entity}
        errors={errors}
        disabled={disabled}
        path={`${path}.if`}
      />

      <div className={styles.branchColumns}>
        <section className={styles.branchColumn} aria-label="Действия при истинном условии">
          <Text variant="subheader-2" as="h4">
            Тогда
          </Text>
          <ActionList
            actions={thenActions}
            onChange={(next) => onChange({ ...params, then: next })}
            meta={meta}
            entity={entity}
            errors={errors}
            disabled={disabled}
            path={`${path}.then`}
            branchDepth={branchDepth + 1}
            currentRuleId={currentRuleId}
            allRules={allRules}
            rulesLoading={rulesLoading}
            emptyText="Нет действий в ветке «Тогда»"
          />
        </section>
        <section className={styles.branchColumn} aria-label="Действия при ложном условии">
          <Text variant="subheader-2" as="h4">
            Иначе
          </Text>
          <ActionList
            actions={elseActions}
            onChange={(next) => onChange({ ...params, else: next })}
            meta={meta}
            entity={entity}
            errors={errors}
            disabled={disabled}
            path={`${path}.else`}
            branchDepth={branchDepth + 1}
            currentRuleId={currentRuleId}
            allRules={allRules}
            rulesLoading={rulesLoading}
            emptyText="Нет действий в ветке «Иначе»"
          />
        </section>
      </div>
      {branchError ? (
        <Text variant="caption-2" color="danger-heavy">
          {branchError}
        </Text>
      ) : null}
      {branchDepth >= MAX_BRANCH_DEPTH ? (
        <Text variant="caption-2" color="warning-heavy">
          Достигнута максимальная глубина ветвлений {MAX_BRANCH_DEPTH}.
        </Text>
      ) : null}
    </div>
  );
}

function ActionCard({
  action,
  index,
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
  branchDepth,
  currentRuleId,
  allRules,
  rulesLoading,
  dragHandle,
  isDragging,
}: ActionCardProps & {
  allRules: Array<{ id: number; name: string; isActive: boolean }>;
  rulesLoading: boolean;
  dragHandle: React.ReactNode;
  isDragging: boolean;
}) {
  const [open, setOpen] = useState(true);
  const [confirmDelete, setConfirmDelete] = useState(false);
  const actionType = actionTypeByCode(meta, action.type);
  const nested = branchDepth > 0;
  const actionLabel = actionType?.label ?? action.type;
  const isNestedContainer = action.type === 'branch' || action.type === 'delay' || action.type === 'run_rule';
  const typeOptions = (meta?.actions ?? [])
    .filter((candidate) => candidate.isEnabled)
    .map((candidate) => ({ value: candidate.code, content: candidate.label }));
  if (action.type && !typeOptions.some((option) => option.value === action.type)) {
    typeOptions.push({ value: action.type, content: `${action.type} (нет в справочнике)` });
  }

  let body: React.ReactNode;
  if (!actionType) {
    body = (
      <div className={styles.actionFallback}>
        <Text variant="caption-2" color="warning-heavy">
          Тип действия отсутствует в справочнике. Проверьте JSON параметров перед сохранением.
        </Text>
        <JsonActionParams
          value={action.params}
          onChange={(params) => onChange({ ...action, params })}
          disabled={disabled}
          error={errorAt(errors, `${path}.params`)}
          path={`${path}.params`}
        />
      </div>
    );
  } else if (action.type === 'branch') {
    body = (
      <BranchEditor
        params={action.params}
        onChange={(params) => onChange({ ...action, params })}
        meta={meta}
        entity={entity}
        disabled={disabled}
        errors={errors}
        path={`${path}.params`}
        branchDepth={branchDepth}
        currentRuleId={currentRuleId}
        allRules={allRules}
        rulesLoading={rulesLoading}
      />
    );
  } else if (action.type === 'delay') {
    body = (
      <DelayEditor
        params={action.params}
        onChange={(params) => onChange({ ...action, params })}
        disabled={disabled}
        error={errorAt(errors, `${path}.params`)}
        path={`${path}.params`}
      />
    );
  } else if (action.type === 'run_rule') {
    body = (
      <RunRuleSelect
        params={action.params}
        onChange={(params) => onChange({ ...action, params })}
        disabled={disabled}
        error={errorAt(errors, `${path}.params.ruleId`)}
        path={`${path}.params`}
        currentRuleId={currentRuleId}
        rules={allRules}
        loading={rulesLoading}
      />
    );
  } else if (action.type === 'set_field') {
    body = (
      <SetFieldEditor
        params={action.params}
        onChange={(params) => onChange({ ...action, params })}
        meta={meta}
        entity={entity}
        disabled={disabled}
        errors={errors}
        path={`${path}.params`}
      />
    );
  } else {
    const schema = actionType.paramsSchema as AutomationJsonSchema;
    const fields = actionSchemaFields(actionType);
    body =
      fields === null ? (
        <div className={styles.actionFallback}>
          <Text variant="caption-2" color="warning-heavy">
            Схема «{actionType.label}» содержит неподдерживаемые типы — отредактируйте JSON.
          </Text>
          <JsonActionParams
            value={action.params}
            onChange={(params) => onChange({ ...action, params })}
            disabled={disabled}
            error={errorAt(errors, `${path}.params`)}
            path={`${path}.params`}
          />
        </div>
      ) : (
        <SchemaForm
          key={action.type}
          schema={schema}
          value={action.params}
          onChange={(params) => onChange({ ...action, params })}
          errors={errors}
          path={`${path}.params`}
          disabled={disabled}
        />
      );
  }

  return (
    <div
      className={isDragging ? `${styles.actionCard} ${styles.actionCardDragging}` : styles.actionCard}
      data-qa={`${path}-card`}
    >
      <div className={styles.actionHeader}>
        <span className={styles.dragHandle}>{dragHandle}</span>
        <span className={styles.stepBadge}>
          <span className={styles.srOnly}>Шаг </span>
          {index + 1}
        </span>
        <div className={styles.actionTypeSelect}>
          <Select
            aria-label="Тип действия"
            value={action.type ? [action.type] : []}
            options={typeOptions}
            disabled={disabled}
            validationState={errorAt(errors, `${path}.type`) ? 'invalid' : undefined}
            errorMessage={errorAt(errors, `${path}.type`)}
            onUpdate={(next) => {
              const code = next[0] ?? '';
              const definition = meta?.actions.find((candidate) => candidate.code === code);
              onChange({
                type: code,
                params: defaultActionParams(definition, meta, entity),
              });
            }}
            qa={`${path}-type`}
          />
        </div>
        <div className={styles.rowActions}>
          <Tooltip content="Переместить действие выше" openDelay={300}>
            <Button
              view="flat"
              size="s"
              disabled={disabled || !canMoveUp}
              onClick={onMoveUp}
              aria-label="Переместить действие выше"
            >
              <Icon data={ArrowUp} size={14} />
            </Button>
          </Tooltip>
          <Tooltip content="Переместить действие ниже" openDelay={300}>
            <Button
              view="flat"
              size="s"
              disabled={disabled || !canMoveDown}
              onClick={onMoveDown}
              aria-label="Переместить действие ниже"
            >
              <Icon data={ArrowDown} size={14} />
            </Button>
          </Tooltip>
          <Tooltip content={open ? 'Свернуть действие' : 'Развернуть действие'} openDelay={300}>
            <Button
              view="flat"
              size="s"
              onClick={() => setOpen((value) => !value)}
              aria-expanded={open}
              aria-label={open ? 'Свернуть действие' : 'Развернуть действие'}
            >
              <span className={open ? styles.chevronOpen : styles.chevron}>
                <Icon data={ChevronDown} size={16} />
              </span>
            </Button>
          </Tooltip>
          <Tooltip content="Удалить действие" openDelay={300}>
            <Button
              view="flat-danger"
              size="s"
              disabled={disabled}
              onClick={() => {
                if (nested) setConfirmDelete(true);
                else onRemove();
              }}
              aria-label="Удалить действие"
            >
              <Icon data={TrashBin} size={14} />
            </Button>
          </Tooltip>
        </div>
      </div>
      {open ? (
        <div className={isNestedContainer ? styles.actionBodyNested : styles.actionBody}>
          {body}
        </div>
      ) : null}
      <ConfirmDialog
        open={confirmDelete}
        title="Удалить вложенное действие?"
        message={`Действие «${actionLabel}» будет удалено из ветки. Это изменение можно отменить только до сохранения правила.`}
        confirmLabel="Удалить"
        danger
        onConfirm={() => {
          setConfirmDelete(false);
          onRemove();
        }}
        onClose={() => setConfirmDelete(false)}
      />
    </div>
  );
}

function SortableAction({
  id,
  children,
}: {
  id: string;
  children: (handle: React.ReactNode, style: CSSProperties, dragging: boolean) => React.ReactNode;
}) {
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id });
  const style: CSSProperties = {
    transform: CSS.Transform.toString(transform),
    transition,
  };
  const handle = (
    <button
      type="button"
      className={styles.dragButton}
      aria-label="Перетащить действие"
      {...attributes}
      {...listeners}
    >
      <Icon data={Grip} size={16} />
    </button>
  );
  return (
    <div ref={setNodeRef} style={style}>
      {children(handle, style, isDragging)}
    </div>
  );
}

/**
 * Упорядоченный список действий с drag-and-drop и клавиатурными кнопками.
 * Поддерживает рекурсивные ветки `branch`.
 */
export function ActionList({
  actions,
  onChange,
  meta,
  entity,
  errors,
  disabled = false,
  path = 'actions',
  branchDepth = 0,
  currentRuleId,
  emptyText = 'Действий пока нет',
  allRules = [],
  rulesLoading = false,
}: ActionListProps & {
  allRules?: Array<{ id: number; name: string; isActive: boolean }>;
  rulesLoading?: boolean;
}) {
  const [activeId, setActiveId] = useState<string | null>(null);
  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  );
  const ids = actions.map((_, index) => `${path}-action-${index}`);

  const onDragStart = (event: DragStartEvent) => setActiveId(String(event.active.id));
  const onDragEnd = (event: DragEndEvent) => {
    setActiveId(null);
    if (disabled || event.over === null || event.active.id === event.over.id) return;
    const from = ids.indexOf(String(event.active.id));
    const to = ids.indexOf(String(event.over.id));
    if (from < 0 || to < 0) return;
    onChange(arrayMove(actions, from, to));
  };

  const addAction = (code: string) => {
    const definition = meta?.actions.find((candidate) => candidate.code === code);
    onChange([...actions, { type: code, params: defaultActionParams(definition, meta, entity) }]);
  };

  const enabledActions = (meta?.actions ?? []).filter((action) => action.isEnabled);
  const firstActionCode = enabledActions[0]?.code ?? '';
  const quickAddItems: DropdownMenuItem[] = enabledActions.map((action) => ({
    text: action.label,
    action: () => addAction(action.code),
  }));

  return (
    <div
      className={styles.actionList}
      role="group"
      aria-label={branchDepth > 0 ? 'Действия вложенной ветки' : 'Действия правила'}
    >
      {actions.length === 0 ? (
        <div className={styles.actionEmpty}>
          <Text variant="body-2" color="complementary">
            Действий пока нет
          </Text>
          <Text variant="caption-2" color="complementary">
            {emptyText === 'Действий пока нет'
              ? 'Добавьте первое действие — оно выполнится сразу после условия.'
              : emptyText}
          </Text>
          <Button
            view="outlined"
            size="s"
            disabled={disabled || firstActionCode === ''}
            onClick={() => addAction(firstActionCode)}
            qa={`${path}-add-empty`}
          >
            <Icon data={Plus} size={14} aria-hidden />
            Добавить действие
          </Button>
        </div>
      ) : (
        <DndContext
          sensors={sensors}
          collisionDetection={closestCenter}
          onDragStart={onDragStart}
          onDragEnd={onDragEnd}
        >
          <SortableContext items={ids} strategy={verticalListSortingStrategy}>
            {actions.map((action, index) => (
              <div key={ids[index]}>
                <SortableAction id={ids[index]}>
                  {(handle, style, dragging) => (
                    <ActionCard
                      action={action}
                      index={index}
                      onChange={(next) =>
                        onChange(actions.map((item, itemIndex) => (itemIndex === index ? next : item)))
                      }
                      onRemove={() => onChange(actions.filter((_, itemIndex) => itemIndex !== index))}
                      onMoveUp={() => {
                        if (index === 0) return;
                        onChange(arrayMove(actions, index, index - 1));
                      }}
                      onMoveDown={() => {
                        if (index === actions.length - 1) return;
                        onChange(arrayMove(actions, index, index + 1));
                      }}
                      canMoveUp={index > 0}
                      canMoveDown={index < actions.length - 1}
                      meta={meta}
                      entity={entity}
                      errors={errors}
                      disabled={disabled}
                      path={`${path}.${index}`}
                      branchDepth={branchDepth}
                      currentRuleId={currentRuleId}
                      allRules={allRules}
                      rulesLoading={rulesLoading}
                      dragHandle={handle}
                      isDragging={dragging}
                    />
                  )}
                </SortableAction>
              </div>
            ))}
          </SortableContext>
          <DragOverlay>
            {activeId ? (
              <div className={styles.dragOverlay}>
                {meta?.actions.find((action) => action.code === actions[ids.indexOf(activeId)]?.type)?.label
                  ?? actions[ids.indexOf(activeId)]?.type
                  ?? 'Действие'}
              </div>
            ) : null}
          </DragOverlay>
        </DndContext>
      )}

      <div className={styles.actionAddRow}>
        <Select
          aria-label="Добавить действие"
          value={[]}
          options={enabledActions.map((action) => ({ value: action.code, content: action.label }))}
          disabled={disabled || enabledActions.length === 0}
          placeholder={<span className={styles.placeholderText}>Выберите действие</span>}
          onUpdate={(next) => {
            if (next[0]) addAction(next[0]);
          }}
          qa={`${path}-add`}
        />
        <div data-qa={`${path}-add-first`}>
          <DropdownMenu
            items={quickAddItems}
            disabled={disabled || enabledActions.length === 0}
            renderSwitcher={({ onClick, onKeyDown }) => (
              <Button
                view="outlined"
                size="s"
                disabled={disabled || enabledActions.length === 0}
                onClick={onClick}
                onKeyDown={onKeyDown}
              >
                <Icon data={Plus} size={14} aria-hidden />
                Быстрое добавление
              </Button>
            )}
          />
        </div>
      </div>
      {branchDepth >= MAX_BRANCH_DEPTH ? (
        <Text variant="caption-2" color="warning-heavy">
          Достигнута максимальная глубина ветвлений {MAX_BRANCH_DEPTH}.
        </Text>
      ) : null}
      {errorAt(errors, path) ? (
        <Text variant="caption-2" color="danger-heavy">
          {errorAt(errors, path)}
        </Text>
      ) : null}
    </div>
  );
}
