/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  DocumentTemplateType,
  PlaceholderDefinition,
  PlaceholdersCatalog,
} from '../../../entities/document-template';
import { DOCUMENT_TYPES } from '../document-types';

export const PLACEHOLDER_PREVIEW_LIMIT = 6;

export interface PlaceholderCategoryDefinition {
  id: string;
  label: string;
  namespaces: readonly string[];
}

export interface PlaceholderCategory {
  id: string;
  label: string;
  items: PlaceholderDefinition[];
}

const CATEGORY_DEFINITIONS: readonly PlaceholderCategoryDefinition[] = [
  { id: 'document', label: 'Документ', namespaces: ['document'] },
  { id: 'legal_entity', label: 'Юрлицо', namespaces: ['legal_entity', 'legal-entity'] },
  { id: 'counterparty', label: 'Контрагент', namespaces: ['counterparty'] },
  { id: 'invoice', label: 'Счёт', namespaces: ['invoice'] },
  { id: 'amount', label: 'Суммы', namespaces: ['amount'] },
  { id: 'tax', label: 'Налоги', namespaces: ['tax'] },
  { id: 'payments', label: 'Платежи', namespaces: ['payment', 'payments'] },
  { id: 'contract', label: 'Договор', namespaces: ['contract'] },
  { id: 'employee', label: 'Сотрудник', namespaces: ['employee'] },
  { id: 'order', label: 'Приказ', namespaces: ['order'] },
  { id: 'totals', label: 'Итоги', namespaces: ['totals', 'rows'] },
  {
    id: 'finance',
    label: 'Финансы',
    namespaces: ['cash', 'reserved', 'profit', 'dividends', 'safety_months'],
  },
  { id: 'other', label: 'Прочее', namespaces: [] },
];

const CATEGORY_BY_NAMESPACE = new Map<string, PlaceholderCategoryDefinition>();
for (const definition of CATEGORY_DEFINITIONS) {
  for (const namespace of definition.namespaces) {
    CATEGORY_BY_NAMESPACE.set(namespace.toLowerCase(), definition);
  }
}

const CATEGORY_ORDER = new Map(CATEGORY_DEFINITIONS.map((item, index) => [item.id, index]));
const OTHER_CATEGORY = CATEGORY_DEFINITIONS[CATEGORY_DEFINITIONS.length - 1];

export function placeholderNamespace(key: string): string {
  const trimmed = key.trim();
  const dotIndex = trimmed.indexOf('.');
  if (dotIndex <= 0) return '';
  return trimmed.slice(0, dotIndex).toLowerCase();
}

/** Категория плейсхолдера по namespace ключа; неизвестные и без точки → «Прочее». */
export function placeholderCategoryForKey(key: string): { id: string; label: string } {
  const namespace = placeholderNamespace(key);
  if (namespace === '') return { id: OTHER_CATEGORY.id, label: OTHER_CATEGORY.label };
  const category = CATEGORY_BY_NAMESPACE.get(namespace);
  if (!category) return { id: OTHER_CATEGORY.id, label: OTHER_CATEGORY.label };
  return { id: category.id, label: category.label };
}

/**
 * Определения для выбранного вида документа. Для `all` объединяет типы в
 * порядке `DOCUMENT_TYPES` и убирает дубли ключей (первое описание считается
 * основным, чтобы не показывать один и тот же ключ несколько раз).
 */
export function collectPlaceholderDefinitions(
  catalog: PlaceholdersCatalog,
  documentType: string | null | undefined,
): PlaceholderDefinition[] {
  if (documentType && documentType !== 'all') {
    return [...(catalog[documentType] ?? [])];
  }

  const orderedTypes: string[] = DOCUMENT_TYPES.map((item) => item.value);
  for (const key of Object.keys(catalog)) {
    if (!orderedTypes.includes(key)) orderedTypes.push(key);
  }

  const result: PlaceholderDefinition[] = [];
  const seen = new Set<string>();
  for (const type of orderedTypes) {
    for (const definition of catalog[type] ?? []) {
      if (seen.has(definition.key)) continue;
      seen.add(definition.key);
      result.push(definition);
    }
  }
  return result;
}

export function filterPlaceholderDefinitions(
  definitions: readonly PlaceholderDefinition[],
  query: string,
): PlaceholderDefinition[] {
  const needle = query.trim().toLocaleLowerCase('ru');
  if (needle === '') return [...definitions];
  return definitions.filter((definition) => {
    return (
      definition.key.toLocaleLowerCase('ru').includes(needle) ||
      definition.label.toLocaleLowerCase('ru').includes(needle) ||
      definition.description.toLocaleLowerCase('ru').includes(needle)
    );
  });
}

/** Группировка по namespace с человекочитаемыми названиями и количеством. */
export function groupPlaceholderDefinitions(
  definitions: readonly PlaceholderDefinition[],
): PlaceholderCategory[] {
  const groups = new Map<string, PlaceholderCategory>();
  for (const definition of definitions) {
    const category = placeholderCategoryForKey(definition.key);
    const existing = groups.get(category.id);
    if (existing) {
      existing.items.push(definition);
    } else {
      groups.set(category.id, {
        id: category.id,
        label: category.label,
        items: [definition],
      });
    }
  }

  return [...groups.values()].sort((left, right) => {
    const leftOrder = CATEGORY_ORDER.get(left.id) ?? CATEGORY_ORDER.size;
    const rightOrder = CATEGORY_ORDER.get(right.id) ?? CATEGORY_ORDER.size;
    return leftOrder - rightOrder || left.label.localeCompare(right.label, 'ru');
  });
}

export function buildPlaceholderGroups(
  catalog: PlaceholdersCatalog,
  documentType: string | null | undefined,
  query: string,
): {
  groups: PlaceholderCategory[];
  total: number;
  matched: number;
} {
  const all = collectPlaceholderDefinitions(catalog, documentType);
  const filtered = filterPlaceholderDefinitions(all, query);
  return {
    groups: groupPlaceholderDefinitions(filtered),
    total: all.length,
    matched: filtered.length,
  };
}

export function placeholderToken(key: string): string {
  return `{{${key}}}`;
}

export function placeholderExampleText(example: string | null | undefined): string {
  const value = (example ?? '').trim();
  return value === '' ? 'Пример не указан' : `Пример: ${value}`;
}

export interface ClipboardDeps {
  writeText?: (text: string) => Promise<void>;
  fallbackCopy?: (text: string) => boolean;
}

function legacyCopyText(text: string): boolean {
  if (typeof document === 'undefined' || typeof document.execCommand !== 'function') {
    return false;
  }
  const textarea = document.createElement('textarea');
  textarea.value = text;
  textarea.setAttribute('readonly', '');
  textarea.style.position = 'fixed';
  textarea.style.opacity = '0';
  textarea.style.pointerEvents = 'none';
  document.body.appendChild(textarea);
  textarea.select();
  let copied = false;
  try {
    copied = document.execCommand('copy');
  } catch {
    copied = false;
  }
  document.body.removeChild(textarea);
  return copied;
}

/**
 * Копирование в буфер: сначала `navigator.clipboard.writeText`, затем
 * legacy-фолбэк через временный textarea; если оба недоступны — ошибка.
 */
export async function copyTextToClipboard(
  text: string,
  deps: ClipboardDeps = {},
): Promise<'clipboard' | 'fallback'> {
  const writeText =
    deps.writeText ??
    (typeof navigator !== 'undefined' ? navigator.clipboard?.writeText?.bind(navigator.clipboard) : undefined);

  if (writeText) {
    try {
      await writeText(text);
      return 'clipboard';
    } catch {
      // Пробуем резервный способ ниже.
    }
  }

  const fallback = deps.fallbackCopy ?? legacyCopyText;
  if (fallback(text)) return 'fallback';
  throw new Error('Не удалось скопировать в буфер обмена');
}

export type PlaceholderTypeSelection = DocumentTemplateType | null;

export function placeholderTypeSelection(documentType: string): PlaceholderTypeSelection {
  if (documentType === 'all') return null;
  return documentType as DocumentTemplateType;
}
