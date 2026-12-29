/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  ProductFilters,
  ProductTrackingType,
} from '../../../entities/inventory';
import {
  asKopecks,
  formatKopecks,
  minorUnitsToInput,
  parseRublesInput,
} from '../../../shared/lib/money';
import type { SortOrder } from '../../../shared/lib/use-hash-filters';

export type ProductStatusFilter = NonNullable<ProductFilters['status']>;
export type ProductMinStockState = NonNullable<ProductFilters['minStockState']>;
export type ProductSortField = NonNullable<ProductFilters['sort']>;
export type ProductTrackingTypeFilter = '' | ProductTrackingType;

export interface ProductFilterOptionRef {
  id: number;
  name: string;
}

export interface ProductTrackingTypeOption {
  value: string;
  label: string;
}

/** Ответ GET /products/filter-options. */
export interface ProductFilterOptions {
  units: string[];
  folders: ProductFilterOptionRef[];
  warehouses: ProductFilterOptionRef[];
  trackingTypes: ProductTrackingTypeOption[];
}

/** Ответ GET /products/next-sku (предпросмотр, не резервирует SKU). */
export interface ProductNextSku {
  sku: string;
}

/** Состояние фильтров списка товаров, синхронизированное с hash-URL. */
export interface ProductsFilterState {
  q: string;
  status: ProductStatusFilter;
  sku: string;
  article: string;
  code: string;
  barcode: string;
  warehouseId: number | null;
  inStock: boolean | null;
  quantityFrom: number | null;
  quantityTo: number | null;
  /** Копейки. */
  costFrom: number | null;
  costTo: number | null;
  /** Копейки. */
  saleFrom: number | null;
  saleTo: number | null;
  vatEnabled: boolean | null;
  vatRate: number | null;
  unit: string;
  trackingType: ProductTrackingTypeFilter;
  folderId: number | null;
  isWeighted: boolean | null;
  isSerialTrackable: boolean | null;
  writeOffStock: boolean | null;
  minStockState: '' | ProductMinStockState;
  sort: ProductSortField;
  order: SortOrder;
  page: number;
  perPage: number;
}

export const PRODUCT_SORT_FIELDS: readonly ProductSortField[] = [
  'name',
  'sku',
  'quantity',
  'costPrice',
  'salePrice',
  'vatRate',
  'isActive',
];

export const PRODUCT_DEFAULT_ORDER: Record<ProductSortField, SortOrder> = {
  name: 'asc',
  sku: 'asc',
  quantity: 'desc',
  costPrice: 'desc',
  salePrice: 'desc',
  vatRate: 'desc',
  isActive: 'asc',
};

export const PRODUCTS_PER_PAGE_OPTIONS = [20, 50, 100, 200] as const;

export const PRODUCTS_DEFAULT_FILTERS: ProductsFilterState = {
  q: '',
  status: 'all',
  sku: '',
  article: '',
  code: '',
  barcode: '',
  warehouseId: null,
  inStock: null,
  quantityFrom: null,
  quantityTo: null,
  costFrom: null,
  costTo: null,
  saleFrom: null,
  saleTo: null,
  vatEnabled: null,
  vatRate: null,
  unit: '',
  trackingType: '',
  folderId: null,
  isWeighted: null,
  isSerialTrackable: null,
  writeOffStock: null,
  minStockState: '',
  sort: 'name',
  order: 'asc',
  page: 1,
  perPage: 20,
};

export const TRACKING_TYPE_FALLBACK_OPTIONS: { value: string; label: string }[] = [
  { value: 'NOT_TRACKED', label: 'Не маркируется' },
  { value: 'FOOD_SUPPLEMENT', label: 'Пищевые добавки' },
  { value: 'MEDICAL_DEVICES', label: 'Медицинские изделия' },
  { value: 'PET_FOOD', label: 'Корма для животных' },
  { value: 'AUTO_FLUIDS', label: 'Автомобильные жидкости' },
  { value: 'GROCERY', label: 'Бакалея' },
  { value: 'CHEMISTRY', label: 'Химия' },
];

const TRACKING_TYPE_LABELS: Record<string, string> = Object.fromEntries(
  TRACKING_TYPE_FALLBACK_OPTIONS.map((option) => [option.value, option.label]),
);

export function trackingTypeLabel(value: string): string {
  if (value === '') return '';
  return TRACKING_TYPE_LABELS[value] ?? value;
}

function parseTextParam(params: URLSearchParams, key: string, maxLength: number): string {
  return (params.get(key) ?? '').trim().slice(0, maxLength);
}

function parseBooleanParam(value: string | null): boolean | null {
  if (value === 'true' || value === '1') return true;
  if (value === 'false' || value === '0') return false;
  return null;
}

function parsePositiveIntParam(value: string | null): number | null {
  if (value === null || !/^[1-9]\d*$/.test(value)) return null;
  const parsed = Number(value);
  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null;
}

function parseNonNegativeIntParam(value: string | null): number | null {
  if (value === null || !/^\d+$/.test(value)) return null;
  const parsed = Number(value);
  return Number.isSafeInteger(parsed) && parsed >= 0 ? parsed : null;
}

function parseVatRateParam(value: string | null): number | null {
  if (value === null || !/^\d{1,3}$/.test(value)) return null;
  const parsed = Number(value);
  return Number.isInteger(parsed) && parsed >= 0 && parsed <= 100 ? parsed : null;
}

function sanitizeRange(
  from: number | null,
  to: number | null,
): [number | null, number | null] {
  return from !== null && to !== null && from > to ? [null, null] : [from, to];
}

export function parseProductsFilters(params: URLSearchParams): ProductsFilterState {
  const statusRaw = params.get('status');
  const status: ProductStatusFilter =
    statusRaw === 'active'
      ? 'active'
      : statusRaw === 'archived' || statusRaw === 'inactive'
        ? 'archived'
        : 'all';

  const sortRaw = params.get('sort') ?? '';
  const sort: ProductSortField = (PRODUCT_SORT_FIELDS as readonly string[]).includes(sortRaw)
    ? (sortRaw as ProductSortField)
    : PRODUCTS_DEFAULT_FILTERS.sort;
  const orderRaw = params.get('order');
  const order: SortOrder =
    orderRaw === 'asc' || orderRaw === 'desc' ? orderRaw : PRODUCT_DEFAULT_ORDER[sort];

  const perPageRaw = Number(params.get('perPage'));

  const minStockRaw = params.get('minStockState');
  const minStockState: '' | ProductMinStockState =
    minStockRaw === 'below' || minStockRaw === 'above' ? minStockRaw : '';

  const trackingTypeRaw = parseTextParam(params, 'trackingType', 32);
  const trackingType = trackingTypeRaw as ProductTrackingTypeFilter;

  const [quantityFrom, quantityTo] = sanitizeRange(
    parseNonNegativeIntParam(params.get('quantityFrom')),
    parseNonNegativeIntParam(params.get('quantityTo')),
  );
  const [costFrom, costTo] = sanitizeRange(
    parseNonNegativeIntParam(params.get('costFrom')),
    parseNonNegativeIntParam(params.get('costTo')),
  );
  const [saleFrom, saleTo] = sanitizeRange(
    parseNonNegativeIntParam(params.get('saleFrom')),
    parseNonNegativeIntParam(params.get('saleTo')),
  );

  return {
    q: parseTextParam(params, 'q', 255),
    status,
    sku: parseTextParam(params, 'sku', 64),
    article: parseTextParam(params, 'article', 255),
    code: parseTextParam(params, 'code', 64),
    barcode: parseTextParam(params, 'barcode', 128),
    warehouseId: parsePositiveIntParam(params.get('warehouseId')),
    inStock: parseBooleanParam(params.get('inStock')),
    quantityFrom,
    quantityTo,
    costFrom,
    costTo,
    saleFrom,
    saleTo,
    vatEnabled: parseBooleanParam(params.get('vatEnabled')),
    vatRate: parseVatRateParam(params.get('vatRate')),
    unit: parseTextParam(params, 'unit', 16),
    trackingType,
    folderId: parsePositiveIntParam(params.get('folderId')),
    isWeighted: parseBooleanParam(params.get('isWeighted')),
    isSerialTrackable: parseBooleanParam(params.get('isSerialTrackable')),
    writeOffStock: parseBooleanParam(params.get('writeOffStock')),
    minStockState,
    sort,
    order,
    page: parsePositiveIntParam(params.get('page')) ?? PRODUCTS_DEFAULT_FILTERS.page,
    perPage: (PRODUCTS_PER_PAGE_OPTIONS as readonly number[]).includes(perPageRaw)
      ? perPageRaw
      : PRODUCTS_DEFAULT_FILTERS.perPage,
  };
}

/** Преобразует состояние URL в query-фильтры GET /products. */
export function toProductFilters(state: ProductsFilterState): ProductFilters {
  return {
    q: state.q || undefined,
    status: state.status,
    sku: state.sku || undefined,
    article: state.article || undefined,
    code: state.code || undefined,
    barcode: state.barcode || undefined,
    warehouseId: state.warehouseId ?? undefined,
    inStock: state.inStock ?? undefined,
    quantityFrom: state.quantityFrom ?? undefined,
    quantityTo: state.quantityTo ?? undefined,
    costFrom: state.costFrom ?? undefined,
    costTo: state.costTo ?? undefined,
    saleFrom: state.saleFrom ?? undefined,
    saleTo: state.saleTo ?? undefined,
    vatEnabled: state.vatEnabled ?? undefined,
    vatRate: state.vatRate ?? undefined,
    unit: state.unit || undefined,
    trackingType: state.trackingType
      ? (state.trackingType as ProductTrackingType)
      : undefined,
    folderId: state.folderId ?? undefined,
    isWeighted: state.isWeighted ?? undefined,
    isSerialTrackable: state.isSerialTrackable ?? undefined,
    writeOffStock: state.writeOffStock ?? undefined,
    minStockState: state.minStockState || undefined,
    sort: state.sort,
    order: state.order,
  };
}

export interface ProductFilterChip {
  key: string;
  label: string;
  patch: Partial<ProductsFilterState>;
}

export interface ProductFilterChipContext {
  warehouseName?: string | null;
  folderName?: string | null;
  trackingTypeName?: string | null;
}

function formatQuantity(value: number): string {
  return new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 3 }).format(value);
}

function formatRange(
  label: string,
  from: number | null,
  to: number | null,
  format: (value: number) => string,
): string {
  if (from !== null && to !== null) {
    return `${label}: ${format(from)} — ${format(to)}`;
  }
  if (from !== null) return `${label}: от ${format(from)}`;
  return `${label}: до ${format(to ?? 0)}`;
}

function formatKopecksRangeValue(value: number): string {
  return formatKopecks(asKopecks(value));
}

export function buildProductFilterChips(
  state: ProductsFilterState,
  context: ProductFilterChipContext = {},
): ProductFilterChip[] {
  const chips: ProductFilterChip[] = [];

  if (state.q !== '') {
    chips.push({ key: 'q', label: `Поиск: ${state.q}`, patch: { q: '', page: 1 } });
  }
  if (state.status !== 'all') {
    chips.push({
      key: 'status',
      label: `Статус: ${state.status === 'active' ? 'Активные' : 'Архивные'}`,
      patch: { status: 'all', page: 1 },
    });
  }
  if (state.sku !== '') {
    chips.push({ key: 'sku', label: `SKU: ${state.sku}`, patch: { sku: '', page: 1 } });
  }
  if (state.article !== '') {
    chips.push({
      key: 'article',
      label: `Артикул: ${state.article}`,
      patch: { article: '', page: 1 },
    });
  }
  if (state.code !== '') {
    chips.push({ key: 'code', label: `Код: ${state.code}`, patch: { code: '', page: 1 } });
  }
  if (state.barcode !== '') {
    chips.push({
      key: 'barcode',
      label: `Штрихкод: ${state.barcode}`,
      patch: { barcode: '', page: 1 },
    });
  }
  if (state.warehouseId !== null) {
    chips.push({
      key: 'warehouseId',
      label: `Склад: ${context.warehouseName ?? `#${state.warehouseId}`}`,
      patch: { warehouseId: null, page: 1 },
    });
  }
  if (state.inStock !== null) {
    chips.push({
      key: 'inStock',
      label: `Наличие: ${state.inStock ? 'В наличии' : 'Нет в наличии'}`,
      patch: { inStock: null, page: 1 },
    });
  }
  if (state.quantityFrom !== null || state.quantityTo !== null) {
    chips.push({
      key: 'quantity',
      label: formatRange('Количество', state.quantityFrom, state.quantityTo, formatQuantity),
      patch: { quantityFrom: null, quantityTo: null, page: 1 },
    });
  }
  if (state.minStockState !== '') {
    chips.push({
      key: 'minStockState',
      label: `Остаток: ${
        state.minStockState === 'below' ? 'Ниже минимального' : 'Выше минимального'
      }`,
      patch: { minStockState: '', page: 1 },
    });
  }
  if (state.costFrom !== null || state.costTo !== null) {
    chips.push({
      key: 'cost',
      label: formatRange('Себестоимость', state.costFrom, state.costTo, formatKopecksRangeValue),
      patch: { costFrom: null, costTo: null, page: 1 },
    });
  }
  if (state.saleFrom !== null || state.saleTo !== null) {
    chips.push({
      key: 'sale',
      label: formatRange('Цена', state.saleFrom, state.saleTo, formatKopecksRangeValue),
      patch: { saleFrom: null, saleTo: null, page: 1 },
    });
  }
  if (state.vatEnabled !== null) {
    chips.push({
      key: 'vatEnabled',
      label: `НДС: ${state.vatEnabled ? 'Включён' : 'Выключен'}`,
      patch: { vatEnabled: null, page: 1 },
    });
  }
  if (state.vatRate !== null) {
    chips.push({
      key: 'vatRate',
      label: `Ставка НДС: ${state.vatRate}%`,
      patch: { vatRate: null, page: 1 },
    });
  }
  if (state.unit !== '') {
    chips.push({
      key: 'unit',
      label: `Ед. изм.: ${state.unit}`,
      patch: { unit: '', page: 1 },
    });
  }
  if (state.trackingType !== '') {
    chips.push({
      key: 'trackingType',
      label: `Маркировка: ${
        context.trackingTypeName ?? trackingTypeLabel(state.trackingType)
      }`,
      patch: { trackingType: '', page: 1 },
    });
  }
  if (state.folderId !== null) {
    chips.push({
      key: 'folderId',
      label: `Папка: ${context.folderName ?? `#${state.folderId}`}`,
      patch: { folderId: null, page: 1 },
    });
  }
  if (state.isWeighted !== null) {
    chips.push({
      key: 'isWeighted',
      label: state.isWeighted ? 'Весовой товар' : 'Не весовой товар',
      patch: { isWeighted: null, page: 1 },
    });
  }
  if (state.isSerialTrackable !== null) {
    chips.push({
      key: 'isSerialTrackable',
      label: state.isSerialTrackable ? 'Сериализуемый учёт' : 'Без серийного учёта',
      patch: { isSerialTrackable: null, page: 1 },
    });
  }
  if (state.writeOffStock !== null) {
    chips.push({
      key: 'writeOffStock',
      label: state.writeOffStock ? 'Списывать со склада' : 'Не списывать со склада',
      patch: { writeOffStock: null, page: 1 },
    });
  }

  return chips;
}

export function countActiveProductFilters(
  state: ProductsFilterState,
  context: ProductFilterChipContext = {},
): number {
  return buildProductFilterChips(state, context).length;
}

export type TriStateInput = 'all' | 'true' | 'false';

/** Черновик расширенной панели фильтров (суммы — в рублях, id — строками). */
export interface ProductAdvancedDraft {
  sku: string;
  article: string;
  code: string;
  barcode: string;
  warehouseId: string;
  inStock: TriStateInput;
  quantityFrom: string;
  quantityTo: string;
  minStockState: 'all' | ProductMinStockState;
  costFrom: string;
  costTo: string;
  saleFrom: string;
  saleTo: string;
  vatEnabled: TriStateInput;
  vatRate: string;
  unit: string;
  trackingType: string;
  isWeighted: boolean;
  isSerialTrackable: boolean;
  writeOffStock: boolean;
  folderId: string;
}

export interface ProductAdvancedErrors {
  quantity?: string;
  cost?: string;
  sale?: string;
  vatRate?: string;
}

export type ProductAdvancedParseResult =
  | { ok: true; patch: Partial<ProductsFilterState> }
  | { ok: false; errors: ProductAdvancedErrors };

function boolToTriState(value: boolean | null): TriStateInput {
  if (value === null) return 'all';
  return value ? 'true' : 'false';
}

function triStateToBool(value: TriStateInput): boolean | null {
  if (value === 'true') return true;
  if (value === 'false') return false;
  return null;
}

function kopecksToRublesInput(value: number | null): string {
  return value === null ? '' : minorUnitsToInput(asKopecks(value), 2);
}

export function productAdvancedDraftFromFilters(
  state: ProductsFilterState,
): ProductAdvancedDraft {
  return {
    sku: state.sku,
    article: state.article,
    code: state.code,
    barcode: state.barcode,
    warehouseId: state.warehouseId === null ? 'all' : String(state.warehouseId),
    inStock: boolToTriState(state.inStock),
    quantityFrom: state.quantityFrom === null ? '' : String(state.quantityFrom),
    quantityTo: state.quantityTo === null ? '' : String(state.quantityTo),
    minStockState: state.minStockState === '' ? 'all' : state.minStockState,
    costFrom: kopecksToRublesInput(state.costFrom),
    costTo: kopecksToRublesInput(state.costTo),
    saleFrom: kopecksToRublesInput(state.saleFrom),
    saleTo: kopecksToRublesInput(state.saleTo),
    vatEnabled: boolToTriState(state.vatEnabled),
    vatRate: state.vatRate === null ? '' : String(state.vatRate),
    unit: state.unit === '' ? 'all' : state.unit,
    trackingType: state.trackingType === '' ? 'all' : state.trackingType,
    isWeighted: state.isWeighted === true,
    isSerialTrackable: state.isSerialTrackable === true,
    writeOffStock: state.writeOffStock === true,
    folderId: state.folderId === null ? 'all' : String(state.folderId),
  };
}

function parseOptionalQuantity(value: string): { value: number | null; valid: boolean } {
  const trimmed = value.trim();
  if (trimmed === '') return { value: null, valid: true };
  if (!/^\d+$/.test(trimmed)) return { value: null, valid: false };
  const parsed = Number(trimmed);
  return Number.isSafeInteger(parsed) && parsed >= 0
    ? { value: parsed, valid: true }
    : { value: null, valid: false };
}

function parseOptionalMoney(value: string): { value: number | null; valid: boolean } {
  const trimmed = value.trim();
  if (trimmed === '') return { value: null, valid: true };
  const parsed = parseRublesInput(trimmed);
  return parsed === null
    ? { value: null, valid: false }
    : { value: Number(parsed), valid: true };
}

function parseRange(
  from: string,
  to: string,
  parser: (value: string) => { value: number | null; valid: boolean },
  labels: { invalid: string; order: string },
): { from: number | null; to: number | null; error?: string } {
  const parsedFrom = parser(from);
  const parsedTo = parser(to);
  if (!parsedFrom.valid || !parsedTo.valid) {
    return { from: null, to: null, error: labels.invalid };
  }
  if (
    parsedFrom.value !== null &&
    parsedTo.value !== null &&
    parsedFrom.value > parsedTo.value
  ) {
    return { from: parsedFrom.value, to: parsedTo.value, error: labels.order };
  }
  return { from: parsedFrom.value, to: parsedTo.value };
}

function parseIdValue(value: string): number | null {
  if (!/^[1-9]\d*$/.test(value)) return null;
  const parsed = Number(value);
  return Number.isSafeInteger(parsed) ? parsed : null;
}

/** Проверяет черновик и преобразует рубли в копейки; при ошибках возвращает сообщения по диапазонам. */
export function parseProductAdvancedDraft(
  draft: ProductAdvancedDraft,
): ProductAdvancedParseResult {
  const errors: ProductAdvancedErrors = {};

  const quantity = parseRange(draft.quantityFrom, draft.quantityTo, parseOptionalQuantity, {
    invalid: 'Введите целое неотрицательное число',
    order: 'Значение «от» не может быть больше «до»',
  });
  if (quantity.error) errors.quantity = quantity.error;

  const cost = parseRange(draft.costFrom, draft.costTo, parseOptionalMoney, {
    invalid: 'Введите сумму в рублях, например 1500 или 1500,50',
    order: 'Сумма «от» не может быть больше суммы «до»',
  });
  if (cost.error) errors.cost = cost.error;

  const sale = parseRange(draft.saleFrom, draft.saleTo, parseOptionalMoney, {
    invalid: 'Введите сумму в рублях, например 1500 или 1500,50',
    order: 'Сумма «от» не может быть больше суммы «до»',
  });
  if (sale.error) errors.sale = sale.error;

  const vatRaw = draft.vatRate.trim();
  let vatRate: number | null = null;
  if (vatRaw !== '') {
    if (!/^\d{1,3}$/.test(vatRaw) || Number(vatRaw) > 100) {
      errors.vatRate = 'Введите ставку НДС целым числом от 0 до 100';
    } else {
      vatRate = Number(vatRaw);
    }
  }

  if (Object.keys(errors).length > 0) {
    return { ok: false, errors };
  }

  return {
    ok: true,
    patch: {
      sku: draft.sku.trim().slice(0, 64),
      article: draft.article.trim().slice(0, 255),
      code: draft.code.trim().slice(0, 64),
      barcode: draft.barcode.trim().slice(0, 128),
      warehouseId: draft.warehouseId === 'all' ? null : parseIdValue(draft.warehouseId),
      inStock: triStateToBool(draft.inStock),
      quantityFrom: quantity.from,
      quantityTo: quantity.to,
      minStockState: draft.minStockState === 'all' ? '' : draft.minStockState,
      costFrom: cost.from,
      costTo: cost.to,
      saleFrom: sale.from,
      saleTo: sale.to,
      vatEnabled: triStateToBool(draft.vatEnabled),
      vatRate,
      unit: draft.unit === 'all' ? '' : draft.unit.slice(0, 16),
      trackingType: (draft.trackingType === 'all'
        ? ''
        : draft.trackingType.slice(0, 32)) as ProductTrackingTypeFilter,
      isWeighted: draft.isWeighted ? true : null,
      isSerialTrackable: draft.isSerialTrackable ? true : null,
      writeOffStock: draft.writeOffStock ? true : null,
      folderId: draft.folderId === 'all' ? null : parseIdValue(draft.folderId),
      page: 1,
    },
  };
}
