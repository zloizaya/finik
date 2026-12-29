/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { DocumentTemplate, DocumentTemplateType } from '../../../entities/document-template';
import { isHtmlTemplate, templateFileName } from '../../../entities/document-template';
import type { SortOrder } from '../../../shared/lib/use-hash-filters';
import { DOCUMENT_TYPES } from '../document-types';

export const TEMPLATE_STATUS_VALUES = ['all', 'active', 'archive'] as const;
export type TemplateStatusFilter = (typeof TEMPLATE_STATUS_VALUES)[number];

export const TEMPLATE_SORT_FIELDS = [
  'name',
  'documentType',
  'file',
  'status',
  'updatedAt',
] as const;
export type TemplateSortField = (typeof TEMPLATE_SORT_FIELDS)[number];

export const TEMPLATE_PER_PAGE_OPTIONS = [10, 20, 50] as const;
export type TemplatePerPage = (typeof TEMPLATE_PER_PAGE_OPTIONS)[number];

export interface DocumentTemplatesFiltersState {
  /** Поиск по названию (клиентский, синхронизируется с URL `q`). */
  q: string;
  /** `all` или значение `DocumentTemplateType` (URL `type`). */
  type: string;
  /** URL `status` = all | active | archive. */
  status: TemplateStatusFilter;
  sort: TemplateSortField;
  order: SortOrder;
  page: number;
  perPage: TemplatePerPage;
}

export const DEFAULT_DOCUMENT_TEMPLATES_FILTERS: DocumentTemplatesFiltersState = {
  q: '',
  type: 'all',
  status: 'all',
  sort: 'updatedAt',
  order: 'desc',
  page: 1,
  perPage: 10,
};

export const DOCUMENT_TEMPLATE_DEFAULT_ORDER: Record<TemplateSortField, SortOrder> = {
  name: 'asc',
  documentType: 'asc',
  file: 'asc',
  status: 'asc',
  updatedAt: 'desc',
};

const MAX_SEARCH_LENGTH = 255;

export function isDocumentTemplateType(value: string): value is DocumentTemplateType {
  return DOCUMENT_TYPES.some((item) => item.value === value);
}

export function documentTypeLabel(value: string): string {
  if (value === 'all') return 'Все виды';
  return DOCUMENT_TYPES.find((item) => item.value === value)?.content ?? value;
}

export function templateStatusLabel(status: TemplateStatusFilter): string {
  if (status === 'active') return 'Активные';
  if (status === 'archive') return 'Архивные';
  return 'Все статусы';
}

/** Разбор hash-параметров вкладки шаблонов; неизвестные значения → безопасные default. */
export function parseDocumentTemplatesFilters(params: URLSearchParams): DocumentTemplatesFiltersState {
  const typeRaw = params.get('type') ?? 'all';
  const type = typeRaw === 'all' || isDocumentTemplateType(typeRaw) ? typeRaw : 'all';

  const statusRaw = params.get('status');
  const status: TemplateStatusFilter =
    statusRaw === 'active' || statusRaw === 'archive'
      ? statusRaw
      : statusRaw === 'inactive'
        ? 'archive'
        : 'all';

  const sortRaw = params.get('sort');
  const sort: TemplateSortField = TEMPLATE_SORT_FIELDS.includes(sortRaw as TemplateSortField)
    ? (sortRaw as TemplateSortField)
    : DEFAULT_DOCUMENT_TEMPLATES_FILTERS.sort;

  const orderRaw = params.get('order');
  const order: SortOrder =
    orderRaw === 'asc' || orderRaw === 'desc'
      ? orderRaw
      : sortRaw
        ? DOCUMENT_TEMPLATE_DEFAULT_ORDER[sort]
        : DEFAULT_DOCUMENT_TEMPLATES_FILTERS.order;

  const pageRaw = Number(params.get('page'));
  const page = Number.isFinite(pageRaw) && pageRaw >= 1 ? Math.floor(pageRaw) : 1;

  const perPageRaw = Number(params.get('perPage'));
  const perPage: TemplatePerPage = TEMPLATE_PER_PAGE_OPTIONS.includes(perPageRaw as TemplatePerPage)
    ? (perPageRaw as TemplatePerPage)
    : DEFAULT_DOCUMENT_TEMPLATES_FILTERS.perPage;

  const q = (params.get('q') ?? '').trim().slice(0, MAX_SEARCH_LENGTH);

  return { q, type, status, sort, order, page, perPage };
}

export function isActiveFromTemplateStatus(status: TemplateStatusFilter): boolean | null {
  if (status === 'active') return true;
  if (status === 'archive') return false;
  return null;
}

export interface TemplateFilterChip {
  key: 'q' | 'type' | 'status';
  label: string;
  patch: Partial<DocumentTemplatesFiltersState>;
}

/** Активные фильтры (без сортировки/пагинации) в виде чипов со сбросом. */
export function buildTemplateFilterChips(
  filters: Pick<DocumentTemplatesFiltersState, 'q' | 'type' | 'status'>,
): TemplateFilterChip[] {
  const chips: TemplateFilterChip[] = [];
  const query = filters.q.trim();

  if (query !== '') {
    chips.push({
      key: 'q',
      label: `Поиск: «${query}»`,
      patch: { q: '', page: 1 },
    });
  }
  if (filters.type !== 'all') {
    chips.push({
      key: 'type',
      label: `Вид: ${documentTypeLabel(filters.type)}`,
      patch: { type: 'all', page: 1 },
    });
  }
  if (filters.status !== 'all') {
    chips.push({
      key: 'status',
      label: `Статус: ${templateStatusLabel(filters.status)}`,
      patch: { status: 'all', page: 1 },
    });
  }
  return chips;
}

export function countActiveTemplateFilters(
  filters: Pick<DocumentTemplatesFiltersState, 'q' | 'type' | 'status'>,
): number {
  return buildTemplateFilterChips(filters).length;
}

export function filterTemplatesByName(items: DocumentTemplate[], query: string): DocumentTemplate[] {
  const needle = query.trim().toLocaleLowerCase('ru');
  if (needle === '') return items;
  return items.filter((item) => item.name.toLocaleLowerCase('ru').includes(needle));
}

function compareTemplates(
  left: DocumentTemplate,
  right: DocumentTemplate,
  sort: TemplateSortField,
): number {
  switch (sort) {
    case 'name':
      return left.name.localeCompare(right.name, 'ru');
    case 'documentType': {
      const leftLabel = left.documentTypeLabel || left.documentType;
      const rightLabel = right.documentTypeLabel || right.documentType;
      return leftLabel.localeCompare(rightLabel, 'ru');
    }
    case 'file':
      return templateFileName(left).localeCompare(templateFileName(right), 'ru');
    case 'status':
      return Number(left.isActive) - Number(right.isActive);
    case 'updatedAt': {
      const leftTime = Date.parse(left.updatedAt ?? left.createdAt);
      const rightTime = Date.parse(right.updatedAt ?? right.createdAt);
      return (Number.isFinite(leftTime) ? leftTime : 0) - (Number.isFinite(rightTime) ? rightTime : 0);
    }
    default:
      return 0;
  }
}

/**
 * Клиентская сортировка с устойчивым порядком: равные значения сохраняют
 * исходный порядок выдачи API (в том числе при `desc`).
 */
export function sortTemplates(
  items: DocumentTemplate[],
  sort: TemplateSortField,
  order: SortOrder,
): DocumentTemplate[] {
  const factor = order === 'asc' ? 1 : -1;
  const indexed = items.map((item, index) => ({ item, index }));
  indexed.sort((left, right) => {
    const compared = compareTemplates(left.item, right.item, sort) * factor;
    if (compared !== 0) return compared;
    return left.index - right.index;
  });
  return indexed.map(({ item }) => item);
}

export interface PaginatedTemplates {
  items: DocumentTemplate[];
  total: number;
  page: number;
  pages: number;
  perPage: number;
  /** Номера первой и последней строк на странице (1-based), 0 при пустой выборке. */
  start: number;
  end: number;
}

export function paginateTemplates(
  items: DocumentTemplate[],
  page: number,
  perPage: number,
): PaginatedTemplates {
  const total = items.length;
  const safePerPage = Math.max(1, Math.floor(perPage) || 1);
  const pages = Math.max(1, Math.ceil(total / safePerPage));
  const safePage = Math.min(Math.max(1, Math.floor(page) || 1), pages);
  const startIndex = (safePage - 1) * safePerPage;
  const pageItems = items.slice(startIndex, startIndex + safePerPage);
  const start = total === 0 || pageItems.length === 0 ? 0 : startIndex + 1;
  const end = total === 0 ? 0 : startIndex + pageItems.length;

  return {
    items: pageItems,
    total,
    page: safePage,
    pages,
    perPage: safePerPage,
    start,
    end,
  };
}

export function formatShownRange(
  page: number,
  perPage: number,
  total: number,
  shownCount: number,
): string {
  if (total <= 0 || shownCount <= 0) return 'Показано 0 из 0';
  const safePage = Math.max(1, page);
  const safePerPage = Math.max(1, perPage);
  const start = (safePage - 1) * safePerPage + 1;
  const end = Math.min(total, start + shownCount - 1);
  return `Показано ${start}–${end} из ${total}`;
}

export type TemplateFormat = 'DOCX' | 'XLSX' | 'HTML' | 'Файл';

export function templateFormatLabel(template: DocumentTemplate): TemplateFormat {
  if (isHtmlTemplate(template)) return 'HTML';
  const mime = (template.mimeType ?? '').toLowerCase();
  const name = (templateFileName(template) || template.fileName || '').toLowerCase();
  if (mime.includes('spreadsheetml') || name.endsWith('.xlsx')) return 'XLSX';
  if (mime.includes('wordprocessingml') || name.endsWith('.docx')) return 'DOCX';
  return 'Файл';
}
