/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest';
import type { DocumentTemplate } from '../../../entities/document-template';
import {
  buildTemplateFilterChips,
  countActiveTemplateFilters,
  DEFAULT_DOCUMENT_TEMPLATES_FILTERS,
  documentTypeLabel,
  filterTemplatesByName,
  formatShownRange,
  isActiveFromTemplateStatus,
  paginateTemplates,
  parseDocumentTemplatesFilters,
  sortTemplates,
  templateFormatLabel,
  templateStatusLabel,
} from './document-templates-view';

function template(overrides: Partial<DocumentTemplate> = {}): DocumentTemplate {
  return {
    id: 1,
    name: 'Шаблон',
    documentType: 'invoice',
    documentTypeLabel: 'Счёт',
    fileName: 'invoice.docx',
    mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    size: 12000,
    isActive: true,
    uploadedBy: '1',
    createdAt: '2026-01-10T10:00:00+00:00',
    updatedAt: null,
    downloadUrl: '/document-templates/1/download',
    ...overrides,
  };
}

describe('document-templates-view', () => {
  it('parses URL filters with safe defaults and supports direct values', () => {
    expect(parseDocumentTemplatesFilters(new URLSearchParams())).toEqual(
      DEFAULT_DOCUMENT_TEMPLATES_FILTERS,
    );

    expect(
      parseDocumentTemplatesFilters(
        new URLSearchParams(
          'q=%20Счёт%20&type=invoice&status=archive&sort=name&order=asc&page=3&perPage=20',
        ),
      ),
    ).toEqual({
      q: 'Счёт',
      type: 'invoice',
      status: 'archive',
      sort: 'name',
      order: 'asc',
      page: 3,
      perPage: 20,
    });

    expect(
      parseDocumentTemplatesFilters(
        new URLSearchParams('type=unknown&status=inactive&sort=bad&page=-2&perPage=777'),
      ),
    ).toMatchObject({
      type: 'all',
      status: 'archive',
      sort: 'updatedAt',
      order: 'desc',
      page: 1,
      perPage: 10,
    });
  });

  it('maps status filter to API isActive and builds active chips', () => {
    expect(isActiveFromTemplateStatus('all')).toBeNull();
    expect(isActiveFromTemplateStatus('active')).toBe(true);
    expect(isActiveFromTemplateStatus('archive')).toBe(false);
    expect(templateStatusLabel('all')).toBe('Все статусы');
    expect(templateStatusLabel('active')).toBe('Активные');
    expect(templateStatusLabel('archive')).toBe('Архивные');
    expect(documentTypeLabel('invoice')).toBe('Счёт');
    expect(documentTypeLabel('all')).toBe('Все виды');

    expect(buildTemplateFilterChips({ q: '', type: 'all', status: 'all' })).toEqual([]);
    expect(countActiveTemplateFilters({ q: '  ', type: 'all', status: 'all' })).toBe(0);

    const chips = buildTemplateFilterChips({ q: 'счёт', type: 'invoice', status: 'archive' });
    expect(chips.map((chip) => chip.key)).toEqual(['q', 'type', 'status']);
    expect(chips[0]).toMatchObject({
      label: 'Поиск: «счёт»',
      patch: { q: '', page: 1 },
    });
    expect(chips[1]).toMatchObject({
      label: 'Вид: Счёт',
      patch: { type: 'all', page: 1 },
    });
    expect(chips[2]).toMatchObject({
      label: 'Статус: Архивные',
      patch: { status: 'all', page: 1 },
    });
  });

  it('filters templates by name case-insensitively', () => {
    const items = [
      template({ id: 1, name: 'Счёт DOCX' }),
      template({ id: 2, name: 'Договор поставки' }),
      template({ id: 3, name: 'Счёт HTML' }),
    ];
    expect(filterTemplatesByName(items, '  счёт ').map((item) => item.id)).toEqual([1, 3]);
    expect(filterTemplatesByName(items, '')).toHaveLength(3);
  });

  it('sorts all supported fields in both directions and stays stable on ties', () => {
    const items = [
      template({
        id: 1,
        name: 'Бета',
        documentType: 'contract',
        documentTypeLabel: 'Договор',
        fileName: 'b.docx',
        isActive: false,
        updatedAt: '2026-01-02T00:00:00+00:00',
      }),
      template({
        id: 2,
        name: 'Альфа',
        documentType: 'invoice',
        documentTypeLabel: 'Счёт',
        fileName: 'a.xlsx',
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        isActive: true,
        updatedAt: '2026-01-03T00:00:00+00:00',
      }),
      template({
        id: 3,
        name: 'Альфа',
        documentType: 'act',
        documentTypeLabel: 'Акт',
        fileName: 'a.docx',
        isActive: true,
        updatedAt: '2026-01-03T00:00:00+00:00',
      }),
    ];

    expect(sortTemplates(items, 'name', 'asc').map((item) => item.id)).toEqual([2, 3, 1]);
    expect(sortTemplates(items, 'name', 'desc').map((item) => item.id)).toEqual([1, 2, 3]);
    expect(sortTemplates(items, 'documentType', 'asc').map((item) => item.id)).toEqual([3, 1, 2]);
    expect(sortTemplates(items, 'file', 'asc').map((item) => item.id)).toEqual([3, 2, 1]);
    expect(sortTemplates(items, 'status', 'asc').map((item) => item.id)).toEqual([1, 2, 3]);
    expect(sortTemplates(items, 'status', 'desc').map((item) => item.id)).toEqual([2, 3, 1]);
    expect(sortTemplates(items, 'updatedAt', 'desc').map((item) => item.id)).toEqual([2, 3, 1]);

    const sameNames = [
      template({ id: 10, name: 'Одинаковый' }),
      template({ id: 11, name: 'Одинаковый' }),
      template({ id: 12, name: 'Одинаковый' }),
    ];
    expect(sortTemplates(sameNames, 'name', 'asc').map((item) => item.id)).toEqual([10, 11, 12]);
    expect(sortTemplates(sameNames, 'name', 'desc').map((item) => item.id)).toEqual([10, 11, 12]);
  });

  it('paginates client-side and formats the shown range', () => {
    const items = Array.from({ length: 23 }, (_, index) => template({ id: index + 1 }));

    const first = paginateTemplates(items, 1, 10);
    expect(first).toMatchObject({ total: 23, page: 1, pages: 3, perPage: 10, start: 1, end: 10 });
    expect(first.items.map((item) => item.id)).toEqual([1, 2, 3, 4, 5, 6, 7, 8, 9, 10]);

    const last = paginateTemplates(items, 3, 10);
    expect(last).toMatchObject({ total: 23, page: 3, pages: 3, start: 21, end: 23 });
    expect(last.items.map((item) => item.id)).toEqual([21, 22, 23]);

    expect(paginateTemplates(items, 99, 10).page).toBe(3);
    expect(paginateTemplates([], 5, 10)).toMatchObject({ total: 0, page: 1, pages: 1, start: 0, end: 0 });

    expect(formatShownRange(1, 10, 23, 10)).toBe('Показано 1–10 из 23');
    expect(formatShownRange(3, 10, 23, 3)).toBe('Показано 21–23 из 23');
    expect(formatShownRange(1, 10, 0, 0)).toBe('Показано 0 из 0');
  });

  it('detects template format for icon and badge', () => {
    expect(templateFormatLabel(template({ mimeType: 'text/html', fileName: 'x.html' }))).toBe('HTML');
    expect(templateFormatLabel(template({ mimeType: 'application/octet-stream', fileName: 'x.xlsx' }))).toBe('XLSX');
    expect(templateFormatLabel(template())).toBe('DOCX');
    expect(templateFormatLabel(template({ mimeType: 'application/pdf', fileName: 'x.pdf' }))).toBe('Файл');
  });
});
