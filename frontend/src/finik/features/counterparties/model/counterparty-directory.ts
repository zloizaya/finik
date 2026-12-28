/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Counterparty, CounterpartyDuplicateGroup } from '../../../entities/counterparty';
import type { HashFilters, SortOrder } from '../../../shared/lib/use-hash-filters';

export type CounterpartyKind = 'legal' | 'entrepreneur' | 'individual' | 'government';
export type CounterpartySortField = 'name' | 'inn' | 'syncedAt' | 'responsible';
export type CounterpartySyncFilter = 'all' | 'synced' | 'not_synced' | 'error';
export type CounterpartyAvailabilityFilter = 'all' | 'all_users' | 'specific';

export interface CounterpartyDirectoryFilters extends HashFilters {
  search: string;
  kind: string;
  role: string;
  responsible: string;
  sync: string;
  availability: string;
  page: number;
  perPage: number;
  sort: string;
  order: SortOrder;
}

export const DEFAULT_COUNTERPARTY_FILTERS: CounterpartyDirectoryFilters = {
  search: '',
  kind: 'all',
  role: 'all',
  responsible: 'all',
  sync: 'all',
  availability: 'all',
  page: 1,
  perPage: 25,
  sort: 'name',
  order: 'asc',
};

export const COUNTERPARTY_KIND_OPTIONS: Array<{
  value: CounterpartyKind;
  label: string;
  theme: 'info' | 'success' | 'normal' | 'warning';
}> = [
  { value: 'legal', label: 'Юрлицо', theme: 'info' },
  { value: 'entrepreneur', label: 'ИП', theme: 'success' },
  { value: 'individual', label: 'Физлицо', theme: 'normal' },
  { value: 'government', label: 'Госорган', theme: 'warning' },
];

export function counterpartyKindMeta(kind: CounterpartyKind) {
  return COUNTERPARTY_KIND_OPTIONS.find((option) => option.value === kind) ?? COUNTERPARTY_KIND_OPTIONS[2];
}

const GOVERNMENT_RE =
  /^(фгбу|гбу|мбу|гку|фку|фгау|гау|кгбу|кгку|фгбоу|гбоу|мбоу|фгку|фгбоу|администрация|министерство|федеральная|федеральное|государственное|муниципальное|департамент|комитет|управление|инспекция|прокуратура|суд|фнс|мвд|пфр|сфр|ффомс|цб|банк россии)(?=\s|$)/i;
const LEGAL_RE = /^(ооо|оао|зао|пао|ао|нао|нко|гуп|муп|фгуп)(?=\s|$)/i;
const ENTREPRENEUR_RE = /^(ип|индивидуальный предприниматель)(?=\s|$)/i;

/** Классифицирует организационно-правовой тип по доступным полям карточки (API не отдаёт тип). */
export function classifyCounterparty(counterparty: Pick<Counterparty, 'name' | 'inn' | 'ogrn'>): CounterpartyKind {
  const name = counterparty.name.trim().replace(/[«»"]/g, ' ').replace(/\s+/g, ' ');
  if (GOVERNMENT_RE.test(name)) return 'government';
  if (ENTREPRENEUR_RE.test(name)) return 'entrepreneur';
  if (LEGAL_RE.test(name)) return 'legal';

  const inn = (counterparty.inn ?? '').replace(/\D/g, '');
  const ogrn = (counterparty.ogrn ?? '').replace(/\D/g, '');
  if (inn.length === 10 || ogrn.length === 13) return 'legal';
  if (inn.length === 12 || ogrn.length === 15) return 'individual';
  return 'individual';
}

export function normalizeCounterpartyName(name: string): string {
  let value = name.trim().toLocaleLowerCase('ru-RU');
  value = value.replace(/^["«»\s]*(ооо|оао|зао|пао|ао|ип|нко)\s+/u, '');
  value = value.replace(/[«»"']/g, '');
  value = value.replace(/[^\p{L}\p{N}]+/gu, ' ');
  return value.replace(/\s+/g, ' ').trim();
}

function duplicateKeys(counterparty: Counterparty): Record<string, string> {
  const phone = (counterparty.phone ?? '').replace(/\D+/g, '');
  const email = (counterparty.email ?? '').trim().toLowerCase();
  return {
    inn: (counterparty.inn ?? '').trim(),
    ogrn: (counterparty.ogrn ?? '').trim(),
    email,
    phone,
    name: normalizeCounterpartyName(counterparty.name),
  };
}

function completeness(counterparty: Counterparty): number {
  const values = [
    counterparty.inn,
    counterparty.kpp,
    counterparty.ogrn,
    counterparty.accountNumber,
    counterparty.bankName,
    counterparty.email,
    counterparty.phone,
    counterparty.legalAddress,
    counterparty.directorName,
  ];
  return values.filter((value) => value !== null && value !== undefined && value.trim() !== '').length;
}

export interface CounterpartyDuplicateMeta {
  groups: CounterpartyDuplicateGroup[];
  duplicateIds: Set<number>;
  groupByCounterpartyId: Map<number, CounterpartyDuplicateGroup>;
}

/** Повторяет ключи backend-дедупликатора, чтобы подсветить дубли без отдельного запроса. */
export function buildCounterpartyDuplicateMeta(counterparties: Counterparty[]): CounterpartyDuplicateMeta {
  const buckets = new Map<string, Map<string, Counterparty>>();
  for (const counterparty of counterparties) {
    const keys = duplicateKeys(counterparty);
    for (const [matchType, key] of Object.entries(keys)) {
      if (key === '') continue;
      const bucketKey = `${matchType}\u0000${key}`;
      const byId = buckets.get(bucketKey) ?? new Map<string, Counterparty>();
      byId.set(String(counterparty.id), counterparty);
      buckets.set(bucketKey, byId);
    }
  }

  const rawGroups: CounterpartyDuplicateGroup[] = [];
  const seenMemberSets = new Set<string>();
  for (const bucketKey of [...buckets.keys()].sort()) {
    const items = [...(buckets.get(bucketKey)?.values() ?? [])];
    if (items.length < 2) continue;
    const membersKey = items.map((item) => item.id).sort((a, b) => a - b).join(',');
    if (seenMemberSets.has(membersKey)) continue;
    seenMemberSets.add(membersKey);
    const [matchType, rawKey] = bucketKey.split('\u0000');
    const sorted = [...items].sort((a, b) => completeness(b) - completeness(a) || a.id - b.id);
    rawGroups.push({
      matchType,
      key: rawKey,
      suggestedCanonicalId: sorted[0].id,
      counterparties: items.map((item) => ({
        id: item.id,
        name: item.name,
        inn: item.inn,
        ogrn: item.ogrn,
        email: null,
        phone: null,
      })),
    });
  }

  const duplicateIds = new Set<number>();
  const groupByCounterpartyId = new Map<number, CounterpartyDuplicateGroup>();
  for (const group of rawGroups) {
    for (const entry of group.counterparties) {
      duplicateIds.add(entry.id);
      if (!groupByCounterpartyId.has(entry.id)) {
        groupByCounterpartyId.set(entry.id, group);
      }
    }
  }
  return { groups: rawGroups, duplicateIds, groupByCounterpartyId };
}

export function syncDateOf(counterparty: Counterparty): string | null {
  return counterparty.dadataSyncedAt ?? counterparty.syncedAt;
}

export function parseCounterpartyFilters(params: URLSearchParams): CounterpartyDirectoryFilters {
  const defaults = DEFAULT_COUNTERPARTY_FILTERS;
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));
  const orderRaw = params.get('order');
  const sortRaw = params.get('sort');
  const kindRaw = params.get('kind');
  const roleRaw = params.get('role');
  const syncRaw = params.get('sync');
  const availabilityRaw = params.get('availability');
  return {
    search: params.get('search') ?? defaults.search,
    kind: kindRaw && ['all', 'legal', 'entrepreneur', 'individual', 'government'].includes(kindRaw) ? kindRaw : defaults.kind,
    role: roleRaw && ['all', 'customer', 'supplier'].includes(roleRaw) ? roleRaw : defaults.role,
    responsible: params.get('responsible') ?? defaults.responsible,
    sync: syncRaw && ['all', 'synced', 'not_synced', 'error'].includes(syncRaw) ? syncRaw : defaults.sync,
    availability:
      availabilityRaw && ['all', 'all_users', 'specific'].includes(availabilityRaw)
        ? availabilityRaw
        : defaults.availability,
    page: Number.isFinite(pageRaw) && pageRaw >= 1 ? Math.floor(pageRaw) : defaults.page,
    perPage: [20, 50, 100, 200].includes(perPageRaw) ? perPageRaw : defaults.perPage,
    sort: sortRaw && ['name', 'inn', 'syncedAt', 'responsible'].includes(sortRaw) ? sortRaw : defaults.sort,
    order: orderRaw === 'desc' ? 'desc' : 'asc',
  };
}

export function countActiveCounterpartyFilters(filters: CounterpartyDirectoryFilters): number {
  let count = 0;
  if (filters.search.trim() !== '') count += 1;
  if (filters.kind !== 'all') count += 1;
  if (filters.role !== 'all') count += 1;
  if (filters.responsible !== 'all') count += 1;
  if (filters.sync !== 'all') count += 1;
  if (filters.availability !== 'all') count += 1;
  return count;
}

export function hasCounterpartyFilters(filters: CounterpartyDirectoryFilters): boolean {
  return countActiveCounterpartyFilters(filters) > 0;
}

export function filterCounterparties(
  items: Counterparty[],
  filters: CounterpartyDirectoryFilters,
  errorIds: Set<number>,
): Counterparty[] {
  const query = filters.search.trim().toLocaleLowerCase('ru-RU');
  return items.filter((item) => {
    if (query !== '') {
      const haystack = [item.name, item.inn ?? '', item.accountNumber ?? '']
        .join(' ')
        .toLocaleLowerCase('ru-RU');
      if (!haystack.includes(query)) return false;
    }
    if (filters.kind !== 'all' && classifyCounterparty(item) !== filters.kind) return false;
    if (filters.role === 'customer' && item.isCustomer !== true) return false;
    if (filters.role === 'supplier' && item.isSupplier !== true) return false;
    if (filters.responsible === 'unassigned' && item.responsibleUserId !== null) return false;
    if (filters.responsible !== 'all' && filters.responsible !== 'unassigned') {
      const id = Number(filters.responsible);
      if (!Number.isFinite(id) || item.responsibleUserId !== id) return false;
    }
    const synced = syncDateOf(item) !== null;
    if (filters.sync === 'synced' && !synced) return false;
    if (filters.sync === 'not_synced' && synced) return false;
    if (filters.sync === 'error' && !errorIds.has(item.id)) return false;
    if (filters.availability === 'all_users' && !item.isAvailableForAll) return false;
    if (filters.availability === 'specific' && item.isAvailableForAll) return false;
    return true;
  });
}

export function sortCounterparties(items: Counterparty[], sort: string, order: SortOrder): Counterparty[] {
  const factor = order === 'desc' ? -1 : 1;
  const valueOf = (item: Counterparty): string => {
    switch (sort as CounterpartySortField) {
      case 'inn':
        return item.inn ?? '';
      case 'syncedAt':
        return syncDateOf(item) ?? '';
      case 'responsible':
        return item.responsibleUserName ?? (item.isAvailableForAll ? '' : 'я');
      case 'name':
      default:
        return item.name;
    }
  };
  return [...items].sort((a, b) => {
    if (sort === 'syncedAt') {
      const da = syncDateOf(a);
      const db = syncDateOf(b);
      if (da === null && db === null) return a.id - b.id;
      if (da === null) return 1;
      if (db === null) return -1;
      return da.localeCompare(db) * factor || a.id - b.id;
    }
    if (sort === 'inn') {
      return valueOf(a).localeCompare(valueOf(b)) * factor || a.id - b.id;
    }
    return valueOf(a).localeCompare(valueOf(b), 'ru', { numeric: true }) * factor || a.id - b.id;
  });
}

export function counterpartyRoleLabel(counterparty: Pick<Counterparty, 'isCustomer' | 'isSupplier'>): string {
  if (counterparty.isCustomer === true && counterparty.isSupplier === true) return 'Покупатель и поставщик';
  if (counterparty.isCustomer === true) return 'Покупатель';
  if (counterparty.isSupplier === true) return 'Поставщик';
  return '—';
}

function csvCell(value: string): string {
  if (/[";\n\r]/.test(value)) return `"${value.replace(/"/g, '""')}"`;
  return value;
}

export function buildCounterpartiesCsv(items: Counterparty[]): string {
  const header = [
    'Наименование',
    'Тип',
    'Роль',
    'ИНН',
    'КПП',
    'ОГРН',
    'Счёт',
    'Банк',
    'БИК',
    'Корр. счёт',
    'Синхронизировано',
    'Ответственный',
    'Доступность',
    'Телефон',
    'Email',
    'Юридический адрес',
    'Статус',
  ];
  const rows = items.map((item) => [
    item.name,
    counterpartyKindMeta(classifyCounterparty(item)).label,
    counterpartyRoleLabel(item),
    item.inn ?? '',
    item.kpp ?? '',
    item.ogrn ?? '',
    item.accountNumber ?? '',
    item.bankName ?? '',
    item.bik ?? '',
    item.correspondentAccount ?? '',
    syncDateOf(item) ?? '',
    item.responsibleUserName ?? '',
    item.isAvailableForAll ? 'Доступен для всех' : 'Конкретный ответственный',
    item.phone ?? '',
    item.email ?? '',
    item.legalAddress ?? '',
    item.status,
  ]);
  return [header, ...rows].map((row) => row.map((cell) => csvCell(String(cell))).join(';')).join('\r\n');
}
