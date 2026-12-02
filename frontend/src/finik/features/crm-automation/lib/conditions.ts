/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  type AutomationConditionGroup,
  type AutomationConditionLeaf,
  type AutomationConditionNode,
  type AutomationConditions,
  type AutomationEntityCode,
  type AutomationFieldMeta,
  type AutomationMeta,
  type AutomationOperatorCode,
  automationConditionsFromApi,
} from '../../../entities/crm-automation';

export const MAX_CONDITION_DEPTH = 5;

export interface ConditionValidationError {
  path: string;
  message: string;
}

export interface ConditionValidationContext {
  meta: AutomationMeta | undefined;
  entity: AutomationEntityCode;
}

export function isConditionGroup(node: AutomationConditionNode): node is AutomationConditionGroup {
  return 'logic' in node && Array.isArray(node.conditions);
}

export function createConditionGroup(logic: 'and' | 'or' = 'and'): AutomationConditionGroup {
  return { logic, conditions: [] };
}

export function createConditionLeaf(
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
): AutomationConditionLeaf {
  const fields = Object.values(meta?.fields[entity] ?? {});
  const field = fields[0];
  return {
    field: field?.name ?? '',
    operator: field?.operators[0] ?? 'eq',
  };
}

/** Условия правила из API в редактируемую корневую группу. */
export function conditionsToEditor(conditions: AutomationConditions): AutomationConditionGroup {
  const normalized = automationConditionsFromApi(conditions);
  if (Array.isArray(normalized)) {
    return { logic: 'and', conditions: normalized };
  }
  return normalized;
}

/**
 * Корневая группа → формат API.
 *
 * Корень с логикой AND сериализуется плоским списком (как в документации),
 * корень OR — группой. Вложенные группы всегда остаются группами.
 */
export function conditionsToApi(
  group: AutomationConditionGroup,
): AutomationConditionNode[] | AutomationConditionGroup {
  if (group.logic === 'and') {
    return group.conditions;
  }
  return { logic: group.logic, conditions: group.conditions };
}

export function conditionDepth(node: AutomationConditionNode): number {
  if (!isConditionGroup(node)) return 1;
  return 1 + node.conditions.reduce((max, child) => Math.max(max, conditionDepth(child)), 0);
}

export function groupDepth(group: AutomationConditionGroup): number {
  return conditionDepth(group);
}

/** Глубина дерева с учётом корня: корень = 1. */
export function conditionsTreeDepth(group: AutomationConditionGroup): number {
  return group.conditions.reduce(
    (max, node) => Math.max(max, conditionDepth(node)),
    1,
  );
}

export function canAddConditionGroup(group: AutomationConditionGroup): boolean {
  return conditionsTreeDepth(group) < MAX_CONDITION_DEPTH;
}

export function fieldDefinition(
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
  fieldName: string,
): AutomationFieldMeta | null {
  return meta?.fields[entity]?.[fieldName] ?? null;
}

/** Пользовательское поле `custom.*` разрешено, когда meta это поддерживает. */
export function isCustomFieldName(
  meta: AutomationMeta | undefined,
  fieldName: string,
): boolean {
  if (!meta?.supportsCustomFields || !fieldName.startsWith('custom.')) return false;
  const suffix = fieldName.slice('custom.'.length);
  return suffix !== '' && suffix.length <= 64;
}

export function operatorLabel(
  meta: AutomationMeta | undefined,
  operator: AutomationOperatorCode,
): string {
  return meta?.operatorLabels[operator] ?? operator;
}

export function operatorOptionsForField(
  meta: AutomationMeta | undefined,
  field: AutomationFieldMeta | null,
): AutomationOperatorCode[] {
  if (field) return field.operators;
  return meta?.operators ?? ['eq', 'neq'];
}

/** Поле считается денежным: значение в API — целые копейки. */
export function isMoneyField(field: AutomationFieldMeta | null): boolean {
  return field?.type === 'money';
}

export function isUnaryOperator(operator: AutomationOperatorCode): boolean {
  return operator === 'is_null' || operator === 'is_not_null';
}

export function isChangeOperator(operator: AutomationOperatorCode): boolean {
  return operator === 'changed_from' || operator === 'changed_to';
}

export function isListOperator(operator: AutomationOperatorCode): boolean {
  return operator === 'in' || operator === 'not_in';
}

export function isFieldRefValue(value: unknown): value is { field_ref: string } {
  return (
    value !== null &&
    typeof value === 'object' &&
    !Array.isArray(value) &&
    typeof (value as { field_ref?: unknown }).field_ref === 'string'
  );
}

export function fieldRefName(value: unknown): string | null {
  if (typeof value === 'string' && value.trim() !== '') return value.trim();
  if (isFieldRefValue(value) && value.field_ref.trim() !== '') return value.field_ref.trim();
  if (
    value !== null &&
    typeof value === 'object' &&
    !Array.isArray(value) &&
    typeof (value as { field?: unknown }).field === 'string'
  ) {
    const name = (value as { field: string }).field.trim();
    return name === '' ? null : name;
  }
  return null;
}

export function makeFieldRef(field: string): { field_ref: string } {
  return { field_ref: field };
}

function isNumeric(value: unknown): boolean {
  if (typeof value === 'number') return Number.isFinite(value);
  if (typeof value === 'string' && value.trim() !== '') return Number.isFinite(Number(value));
  return false;
}

function isBooleanValue(value: unknown): boolean {
  return (
    typeof value === 'boolean' ||
    value === 0 ||
    value === 1 ||
    value === '0' ||
    value === '1' ||
    value === 'true' ||
    value === 'false'
  );
}

function isValidDateValue(value: unknown): boolean {
  if (typeof value !== 'string' || value.trim() === '') return false;
  return !Number.isNaN(Date.parse(value));
}

function validateScalar(
  field: AutomationFieldMeta | null,
  value: unknown,
  path: string,
  errors: ConditionValidationError[],
): void {
  if (value === null || value === undefined) return;
  if (field?.type === 'array' && Array.isArray(value)) {
    const allowed =
      field.options?.map((option) => option.value) ?? field.enumValues;
    if (value.some((item) => typeof item !== 'string')) {
      errors.push({ path, message: 'Значения должны быть строками.' });
      return;
    }
    if (allowed !== null && allowed !== undefined) {
      const invalid = value.find((item) => !allowed.includes(String(item)));
      if (invalid !== undefined) {
        errors.push({
          path,
          message: `Допустимые значения: ${allowed.join(', ')}.`,
        });
      }
    }
    return;
  }
  if (typeof value !== 'string' && typeof value !== 'number' && typeof value !== 'boolean') {
    errors.push({ path, message: 'Значение должно быть скаляром или null.' });
    return;
  }
  if (!field) return;

  switch (field.type) {
    case 'integer':
      if (!isNumeric(value) || !Number.isInteger(Number(value))) {
        errors.push({ path, message: 'Значение должно быть целым числом.' });
      }
      return;
    case 'money':
      if (!isNumeric(value) || !Number.isInteger(Number(value))) {
        errors.push({ path, message: 'Сумма должна быть целым числом копеек.' });
      }
      return;
    case 'number':
      if (!isNumeric(value)) {
        errors.push({ path, message: 'Значение должно быть числом.' });
      }
      return;
    case 'boolean':
      if (!isBooleanValue(value)) {
        errors.push({ path, message: 'Значение должно быть логическим.' });
      }
      return;
    case 'date':
    case 'datetime':
      if (!isValidDateValue(value)) {
        errors.push({ path, message: 'Укажите корректную дату/время.' });
      }
      return;
    case 'enum':
      if (field.enumValues !== null && !field.enumValues.includes(String(value))) {
        errors.push({
          path,
          message: `Допустимые значения: ${field.enumValues.join(', ')}.`,
        });
      }
      return;
    case 'reference': {
      const id = Number(value);
      if (!Number.isInteger(id) || id <= 0) {
        errors.push({ path, message: 'Значение должно быть положительным ID.' });
      }
      return;
    }
    case 'array': {
      const allowed =
        field.options?.map((option) => option.value) ?? field.enumValues;
      const values = Array.isArray(value) ? value : [value];
      if (Array.isArray(value) && value.some((item) => typeof item !== 'string')) {
        errors.push({ path, message: 'Значения должны быть строками.' });
        return;
      }
      if (allowed !== null && allowed !== undefined) {
        const invalid = values.find((item) => !allowed.includes(String(item)));
        if (invalid !== undefined) {
          errors.push({
            path,
            message: `Допустимые значения: ${allowed.join(', ')}.`,
          });
        }
      }
      return;
    }
    default:
      return;
  }
}

function validateFieldReference(
  context: ConditionValidationContext,
  value: unknown,
  path: string,
  errors: ConditionValidationError[],
): void {
  const reference = fieldRefName(value);
  if (reference === null) {
    errors.push({
      path,
      message: 'Ссылка на поле должна быть именем поля или {"field_ref": "поле"}.',
    });
    return;
  }
  if (
    !context.meta?.fields[context.entity]?.[reference]
    && !isCustomFieldName(context.meta, reference)
  ) {
    errors.push({
      path,
      message: `Поле «${reference}» недоступно для сущности «${context.entity}».`,
    });
  }
}

function validateLeaf(
  context: ConditionValidationContext,
  node: AutomationConditionLeaf,
  path: string,
  errors: ConditionValidationError[],
): void {
  const fieldName = node.field.trim();
  if (fieldName === '') {
    errors.push({ path: `${path}.field`, message: 'Выберите поле.' });
    return;
  }

  const field = fieldDefinition(context.meta, context.entity, fieldName);
  const custom = isCustomFieldName(context.meta, fieldName);
  if (!field && !custom) {
    errors.push({
      path: `${path}.field`,
      message: `Поле «${fieldName}» недоступно для сущности «${context.entity}».`,
    });
    return;
  }

  if (!node.operator) {
    errors.push({ path: `${path}.operator`, message: 'Выберите оператор.' });
    return;
  }

  const allowedOperators = field?.operators ?? context.meta?.operators ?? [];
  if (!allowedOperators.includes(node.operator)) {
    errors.push({
      path: `${path}.operator`,
      message: `Оператор «${node.operator}» не поддерживается для поля «${fieldName}».`,
    });
  }

  if (isUnaryOperator(node.operator)) return;

  const hasValue = Object.prototype.hasOwnProperty.call(node, 'value');
  if (isChangeOperator(node.operator) && !hasValue) return;

  if (!hasValue || node.value === undefined || node.value === null || node.value === '') {
    errors.push({ path: `${path}.value`, message: 'Укажите значение.' });
    return;
  }

  const value = node.value;

  if (node.operator === 'field_ref') {
    validateFieldReference(context, value, `${path}.value`, errors);
    return;
  }

  if (isFieldRefValue(value)) {
    validateFieldReference(context, value, `${path}.value`, errors);
    return;
  }

  if (node.operator === 'between') {
    if (!Array.isArray(value) || value.length !== 2) {
      errors.push({
        path: `${path}.value`,
        message: 'Оператор «между» требует ровно два значения.',
      });
      return;
    }
    value.forEach((bound, index) => {
      if (isFieldRefValue(bound)) {
        validateFieldReference(context, bound, `${path}.value.${index}`, errors);
      } else {
        validateScalar(field, bound, `${path}.value.${index}`, errors);
      }
    });
    return;
  }

  if (isListOperator(node.operator)) {
    if (!Array.isArray(value)) {
      errors.push({
        path: `${path}.value`,
        message: 'Оператор списка требует массив значений.',
      });
      return;
    }
    value.forEach((item, index) => {
      if (isFieldRefValue(item)) {
        validateFieldReference(context, item, `${path}.value.${index}`, errors);
      } else {
        validateScalar(field, item, `${path}.value.${index}`, errors);
      }
    });
    return;
  }

  validateScalar(field, value, `${path}.value`, errors);
}

function validateNode(
  context: ConditionValidationContext,
  node: AutomationConditionNode,
  path: string,
  depth: number,
  errors: ConditionValidationError[],
): void {
  if (!isConditionGroup(node)) {
    validateLeaf(context, node, path, errors);
    return;
  }

  if (depth > MAX_CONDITION_DEPTH) {
    errors.push({
      path,
      message: `Глубина вложенности условий не должна превышать ${MAX_CONDITION_DEPTH}.`,
    });
    return;
  }

  if (node.logic !== 'and' && node.logic !== 'or') {
    errors.push({ path: `${path}.logic`, message: 'Логика группы должна быть AND или OR.' });
  }

  node.conditions.forEach((child, index) => {
    validateNode(context, child, `${path}.conditions.${index}`, depth + 1, errors);
  });
}

/**
 * Валидация условий в формате, который уйдёт на backend.
 *
 * Пути ошибок совпадают с `error_data` сервера: `conditions.0.field`,
 * `conditions.1.conditions.0.operator` и т.д.
 */
export function validateConditions(
  group: AutomationConditionGroup,
  context: ConditionValidationContext,
): ConditionValidationError[] {
  const errors: ConditionValidationError[] = [];
  const serialized = conditionsToApi(group);

  if (Array.isArray(serialized)) {
    serialized.forEach((node, index) => {
      validateNode(context, node, `conditions.${index}`, 1, errors);
    });
    return errors;
  }

  validateNode(context, serialized, 'conditions', 1, errors);
  return errors;
}

/** Обновление узла по пути индексов; путь пуст — корень. */
export function updateConditionAtPath(
  group: AutomationConditionGroup,
  path: number[],
  updater: (node: AutomationConditionNode) => AutomationConditionNode,
): AutomationConditionGroup {
  if (path.length === 0) {
    const next = updater(group);
    return isConditionGroup(next) ? next : group;
  }

  const [head, ...rest] = path;
  return {
    ...group,
    conditions: group.conditions.map((node, index) => {
      if (index !== head) return node;
      if (rest.length === 0) return updater(node);
      return isConditionGroup(node)
        ? updateConditionAtPath(node, rest, updater)
        : node;
    }),
  };
}

export function removeConditionAtPath(
  group: AutomationConditionGroup,
  path: number[],
): AutomationConditionGroup {
  if (path.length === 0) return group;
  const [head, ...rest] = path;
  if (rest.length === 0) {
    return { ...group, conditions: group.conditions.filter((_, index) => index !== head) };
  }
  return {
    ...group,
    conditions: group.conditions.map((node, index) =>
      index === head && isConditionGroup(node)
        ? removeConditionAtPath(node, rest)
        : node,
    ),
  };
}

export function addConditionToPath(
  group: AutomationConditionGroup,
  path: number[],
  node: AutomationConditionNode,
): AutomationConditionGroup {
  return updateConditionAtPath(group, path, (target) =>
    isConditionGroup(target)
      ? { ...target, conditions: [...target.conditions, node] }
      : target,
  );
}

/** Плоский список полей сущности для селектов. */
export function fieldsForEntity(
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
): AutomationFieldMeta[] {
  return Object.values(meta?.fields[entity] ?? {});
}

/** Список кодов полей, на которые можно сослаться. */
export function fieldRefOptions(
  meta: AutomationMeta | undefined,
  entity: AutomationEntityCode,
): AutomationFieldMeta[] {
  return fieldsForEntity(meta, entity);
}
