'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { Button, DropdownMenu, Label, Popover, Select, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { DropdownMenuItem, SelectOption, TableColumnConfig } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import { Box, Clock, Copy, EllipsisVertical, Pencil, TrashBin } from '@gravity-ui/icons';
import { currentProductId, navigate } from '../../app/router';
import {
  useDeleteProductMutation,
  useAllWarehousesQuery,
  useInventoryMovementsQuery,
  useInventoryStockQuery,
  useProductQuery,
} from '../../features/inventory/api/inventory-api';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import { StockMovementFormModal } from '../../features/inventory/ui/stock-movement-form-modal';
import type { StockBalance, StockMovement, StockMovementType } from '../../entities/inventory';
import { formatDateRu, fromApiDate, toApiDate } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import type { SortOrder } from '../../shared/lib/use-hash-filters';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
} from '../../shared/ui';
import {
  DataCard,
  DataCardList,
  DataCardRow,
  NumberCell,
  SortableHeader,
  StatusLabel,
  TableSkeleton,
} from '../../shared/ui/data-table';
import styles from './product-detail-page.module.css';

const MOVEMENT_TYPE_LABELS: Record<StockMovementType, string> = {
  in: 'Приход',
  out: 'Расход',
  adjustment: 'Инвентаризация',
  supply: 'Поставка',
  demand: 'Отгрузка',
  move: 'Перемещение',
  loss: 'Списание',
  enter: 'Ввод остатков',
  inventory: 'Инвентаризация',
  purchase_return: 'Возврат поставщику',
  sales_return: 'Возврат от покупателя',
};

const MOVEMENT_TYPE_THEMES: Record<string, 'success' | 'warning' | 'info'> = {
  in: 'success',
  supply: 'success',
  enter: 'success',
  sales_return: 'success',
  out: 'warning',
  demand: 'warning',
  loss: 'warning',
  purchase_return: 'warning',
  move: 'info',
  adjustment: 'info',
  inventory: 'info',
};

const MOVEMENT_TYPE_OPTIONS: SelectOption[] = Object.entries(MOVEMENT_TYPE_LABELS).map(
  ([value, content]) => ({ value, content }),
);

type SectionId = 'identification' | 'units' | 'pricing' | 'description' | 'stock' | 'movements';

const SECTION_TABS: Array<{ id: SectionId; label: string; elementId: string }> = [
  { id: 'identification', label: 'Идентификация', elementId: 'product-identification' },
  { id: 'units', label: 'Единицы и остатки', elementId: 'product-units' },
  { id: 'pricing', label: 'Цены и налоги', elementId: 'product-pricing' },
  { id: 'description', label: 'Описание', elementId: 'product-description' },
  { id: 'stock', label: 'Остатки по складам', elementId: 'product-stock' },
  { id: 'movements', label: 'История движений', elementId: 'product-movements' },
];

type PeriodPreset = 'all' | 'today' | 'week' | 'month' | 'quarter' | 'custom';

const PERIOD_PRESETS: Array<{ value: Exclude<PeriodPreset, 'all' | 'custom'>; label: string }> = [
  { value: 'today', label: 'Сегодня' },
  { value: 'week', label: 'Неделя' },
  { value: 'month', label: 'Месяц' },
  { value: 'quarter', label: 'Квартал' },
];

const SECTION_IDS = new Set<SectionId>(SECTION_TABS.map((tab) => tab.id));
const PERIOD_VALUES = new Set<PeriodPreset>(['all', 'today', 'week', 'month', 'quarter', 'custom']);
const PER_PAGE_OPTIONS = [20, 50, 100, 200];
const ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

interface ProductDetailQueryState {
  section: SectionId;
  warehouse: string;
  type: string;
  period: PeriodPreset;
  from: string;
  to: string;
  page: number;
  perPage: number;
}

function parseProductDetailQuery(): ProductDetailQueryState {
  const fallback: ProductDetailQueryState = {
    section: 'identification',
    warehouse: 'all',
    type: 'all',
    period: 'all',
    from: '',
    to: '',
    page: 1,
    perPage: 20,
  };
  if (typeof window === 'undefined') return fallback;
  const queryPart = window.location.hash.split('?')[1] ?? '';
  const params = new URLSearchParams(queryPart);

  const sectionRaw = params.get('section') ?? '';
  const section = SECTION_IDS.has(sectionRaw as SectionId)
    ? (sectionRaw as SectionId)
    : fallback.section;
  const warehouseRaw = params.get('warehouse') ?? '';
  const warehouse = /^\d+$/.test(warehouseRaw) && Number(warehouseRaw) > 0 ? warehouseRaw : 'all';
  const typeRaw = params.get('type') ?? '';
  const type = typeRaw in MOVEMENT_TYPE_LABELS ? typeRaw : 'all';
  const periodRaw = (params.get('period') ?? 'all') as PeriodPreset;
  const period = PERIOD_VALUES.has(periodRaw) ? periodRaw : 'all';
  const fromRaw = params.get('from') ?? '';
  const toRaw = params.get('to') ?? '';
  const validRange =
    ISO_DATE_RE.test(fromRaw) && ISO_DATE_RE.test(toRaw) && fromRaw <= toRaw;
  const from = validRange ? fromRaw : '';
  const to = validRange ? toRaw : '';
  const pageRaw = Number(params.get('page'));
  const perPageRaw = Number(params.get('perPage'));

  return {
    section,
    warehouse,
    type,
    period: validRange ? period : 'all',
    from,
    to,
    page: Number.isInteger(pageRaw) && pageRaw > 0 ? pageRaw : 1,
    perPage: PER_PAGE_OPTIONS.includes(perPageRaw) ? perPageRaw : 20,
  };
}

function formatLocalDate(value: Date): string {
  const year = value.getFullYear();
  const month = String(value.getMonth() + 1).padStart(2, '0');
  const day = String(value.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function addDays(value: Date, days: number): Date {
  const next = new Date(value);
  next.setDate(next.getDate() + days);
  return next;
}

function buildPeriodRange(preset: Exclude<PeriodPreset, 'all' | 'custom'>): { from: string; to: string } {
  const now = new Date();
  switch (preset) {
    case 'today':
      return { from: formatLocalDate(now), to: formatLocalDate(now) };
    case 'week':
      return { from: formatLocalDate(addDays(now, -6)), to: formatLocalDate(now) };
    case 'month':
      return { from: formatLocalDate(addDays(now, -29)), to: formatLocalDate(now) };
    case 'quarter': {
      const quarterStartMonth = Math.floor(now.getMonth() / 3) * 3;
      const start = new Date(now.getFullYear(), quarterStartMonth, 1);
      return { from: formatLocalDate(start), to: formatLocalDate(now) };
    }
  }
}

function CopyButton({ text, label, qa }: { text: string; label: string; qa?: string }) {
  const handleCopy = async () => {
    try {
      if (typeof navigator === 'undefined' || !navigator.clipboard) {
        throw new Error('Clipboard unavailable');
      }
      await navigator.clipboard.writeText(text);
      notifySuccess('Скопировано', text);
    } catch {
      notifyError('Не удалось скопировать', text);
    }
  };

  return (
    <Tooltip content={label} disablePortal>
      <Button
        type="button"
        view="flat"
        size="s"
        aria-label={label}
        onClick={() => void handleCopy()}
        qa={qa}
      >
        <Button.Icon>
          <Copy width={14} height={14} aria-hidden />
        </Button.Icon>
      </Button>
    </Tooltip>
  );
}

function InfoField({
  label,
  value,
  copyText,
  qa,
}: {
  label: string;
  value: ReactNode;
  copyText?: string;
  qa?: string;
}) {
  const blank =
    value === null ||
    value === undefined ||
    (typeof value === 'string' && value.trim() === '');
  const tooltipText = typeof value === 'string' && !blank ? value : undefined;

  return (
    <div className={styles.infoField}>
      <dt className={styles.infoLabel}>{label}</dt>
      <dd className={styles.infoValue} data-qa={qa}>
        {blank ? (
          <Tooltip content="Поле не заполнено — нажмите «Редактировать» в заголовке раздела" disablePortal>
            <span className={styles.emptyValue}>Не заполнено</span>
          </Tooltip>
        ) : (
          <>
            {tooltipText ? (
              <Tooltip content={tooltipText} disablePortal>
                <span className={styles.valueText}>{value}</span>
              </Tooltip>
            ) : (
              <span className={styles.valueText}>{value}</span>
            )}
            {copyText ? (
              <CopyButton
                text={copyText}
                label={`Скопировать поле «${label}»`}
                qa={qa ? `${qa}-copy` : undefined}
              />
            ) : null}
          </>
        )}
      </dd>
    </div>
  );
}

function SectionHeader({
  id,
  title,
  emptyCount,
  onEdit,
  qa,
}: {
  id: string;
  title: string;
  emptyCount: number;
  onEdit?: () => void;
  qa?: string;
}) {
  return (
    <div className={styles.sectionTitleRow}>
      <div className={styles.sectionTitleWrap}>
        <h2 id={id} className={styles.sectionTitle}>
          {title}
        </h2>
        {emptyCount > 0 ? (
          <span className={styles.sectionHint}>
            {emptyCount > 1 ? `Не заполнено полей: ${emptyCount}` : 'Есть незаполненное поле'}
          </span>
        ) : null}
      </div>
      {onEdit ? (
        <Tooltip content="Редактировать раздел" disablePortal>
          <Button
            type="button"
            view="flat"
            size="s"
            aria-label={`Редактировать раздел «${title}»`}
            onClick={onEdit}
            qa={qa}
          >
            <Button.Icon>
              <Pencil width={16} height={16} aria-hidden />
            </Button.Icon>
          </Button>
        </Tooltip>
      ) : null}
    </div>
  );
}

function KpiCard({
  label,
  value,
  unit,
  empty = false,
  emptyHint,
}: {
  label: string;
  value: string;
  unit?: string;
  empty?: boolean;
  emptyHint?: string;
}) {
  const content = (
    <span className={empty ? styles.kpiValueEmpty : styles.kpiValue}>
      {value}
      {unit && !empty ? <span className={styles.kpiUnit}>{unit}</span> : null}
    </span>
  );
  return (
    <article className={styles.kpiCard} aria-label={label}>
      <span className={styles.kpiLabel}>{label}</span>
      {empty ? (
        <Tooltip content={emptyHint ?? 'Значение не указано'} disablePortal>
          {content}
        </Tooltip>
      ) : (
        content
      )}
    </article>
  );
}

function EmptyPanel({
  icon,
  title,
  description,
  actions,
  qa,
}: {
  icon: ReactNode;
  title: string;
  description: string;
  actions?: ReactNode;
  qa?: string;
}) {
  return (
    <div className={styles.emptyPanel} role="status" data-qa={qa}>
      <span className={styles.emptyIcon} aria-hidden>
        {icon}
      </span>
      <h3 className={styles.emptyTitle}>{title}</h3>
      <p className={styles.emptyDescription}>{description}</p>
      {actions ? <div className={styles.emptyActions}>{actions}</div> : null}
    </div>
  );
}

export function ProductDetailPage() {
  const productId = currentProductId();
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const canUpdate = usePermission(PERMISSIONS.productUpdate);
  const canDelete = usePermission(PERMISSIONS.productDelete);
  const canCreateMovement = usePermission(PERMISSIONS.inventoryMovementCreate);

  const [initialQuery] = useState<ProductDetailQueryState>(() => parseProductDetailQuery());
  const [editOpen, setEditOpen] = useState(false);
  const tabsWrapRef = useRef<HTMLDivElement>(null);
  const tabsContainerRef = useRef<HTMLDivElement>(null);
  const programmaticScrollRef = useRef(false);
  const programmaticTimerRef = useRef<number | null>(null);
  const [editFocusField, setEditFocusField] = useState<string | null>(null);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [movementOpen, setMovementOpen] = useState(false);
  const [descriptionExpanded, setDescriptionExpanded] = useState(false);
  const [activeSection, setActiveSection] = useState<SectionId>(initialQuery.section);
  const [rangeError, setRangeError] = useState<string | null>(null);
  const [stockSort, setStockSort] = useState<{ field: string; order: SortOrder }>({
    field: 'warehouse',
    order: 'asc',
  });
  const [movementSort, setMovementSort] = useState<{ field: string; order: SortOrder }>({
    field: 'date',
    order: 'desc',
  });
  const [movementPage, setMovementPage] = useState(initialQuery.page);
  const [movementPerPage, setMovementPerPage] = useState(initialQuery.perPage);
  const [warehouseFilter, setWarehouseFilter] = useState(initialQuery.warehouse);
  const [typeFilter, setTypeFilter] = useState(initialQuery.type);
  const [periodPreset, setPeriodPreset] = useState<PeriodPreset>(initialQuery.period);
  const [fromDate, setFromDate] = useState(initialQuery.from);
  const [toDate, setToDate] = useState(initialQuery.to);
  const scrollRestoredRef = useRef(false);

  const productQuery = useProductQuery(productId, productId !== null);
  const stockQuery = useInventoryStockQuery({ productId }, productId !== null);
  const warehousesQuery = useAllWarehousesQuery(productId !== null);
  const movementsQuery = useInventoryMovementsQuery(
    {
      productId,
      warehouseId: warehouseFilter === 'all' ? null : Number(warehouseFilter),
      type: typeFilter === 'all' ? null : (typeFilter as StockMovementType),
      from: fromDate || null,
      to: toDate || null,
    },
    movementPage,
    movementPerPage,
    productId !== null,
  );
  const deleteMutation = useDeleteProductMutation();

  const product = productQuery.data;
  const stocks = useMemo(() => stockQuery.data ?? [], [stockQuery.data]);
  const warehousesById = useMemo(() => {
    const map = new Map<number, string>();
    for (const warehouse of warehousesQuery.data ?? []) {
      map.set(warehouse.id, warehouse.name);
    }
    for (const stock of stocks) {
      map.set(stock.warehouseId, stock.warehouseName);
    }
    return map;
  }, [warehousesQuery.data, stocks]);

  const totalQuantity = stocks.reduce((sum, stock) => sum + stock.quantity, 0);
  const totalReserve = stocks.reduce((sum, stock) => sum + (stock.reserve ?? 0), 0);
  const totalAvailable = stocks.reduce(
    (sum, stock) => sum + (stock.available ?? stock.quantity - (stock.reserve ?? 0)),
    0,
  );

  const sortedStocks = useMemo(() => {
    const factor = stockSort.order === 'asc' ? 1 : -1;
    return [...stocks].sort((left, right) => {
      let result = 0;
      switch (stockSort.field) {
        case 'quantity':
          result = left.quantity - right.quantity;
          break;
        case 'reserve':
          result = (left.reserve ?? 0) - (right.reserve ?? 0);
          break;
        case 'available':
          result =
            (left.available ?? left.quantity - (left.reserve ?? 0)) -
            (right.available ?? right.quantity - (right.reserve ?? 0));
          break;
        case 'warehouse':
        default:
          result = left.warehouseName.localeCompare(right.warehouseName, 'ru');
      }
      return result === 0 ? left.warehouseId - right.warehouseId : result * factor;
    });
  }, [stocks, stockSort]);

  const movements = useMemo(() => {
    const items = movementsQuery.data?.items ?? [];
    const factor = movementSort.order === 'asc' ? 1 : -1;
    return [...items].sort((left, right) => {
      let result = 0;
      switch (movementSort.field) {
        case 'type':
          result = (MOVEMENT_TYPE_LABELS[left.type] ?? left.type).localeCompare(
            MOVEMENT_TYPE_LABELS[right.type] ?? right.type,
            'ru',
          );
          break;
        case 'warehouse':
          result = left.warehouseName.localeCompare(right.warehouseName, 'ru');
          break;
        case 'quantity':
          result =
            (left.signedQuantity ?? left.quantity) - (right.signedQuantity ?? right.quantity);
          break;
        case 'amount':
          result = (left.totalCost ?? 0) - (right.totalCost ?? 0);
          break;
        case 'date':
        default:
          result = left.date.localeCompare(right.date) || left.id - right.id;
      }
      return result === 0 ? left.id - right.id : result * factor;
    });
  }, [movementsQuery.data, movementSort]);

  const activeFilterCount =
    (warehouseFilter !== 'all' ? 1 : 0) +
    (typeFilter !== 'all' ? 1 : 0) +
    (fromDate || toDate ? 1 : 0);

  const rangeValue: RangeValue<DateTime> | null = useMemo(() => {
    const start = fromDate ? fromApiDate(fromDate) : null;
    const end = toDate ? fromApiDate(toDate) : null;
    return start && end ? { start, end } : null;
  }, [fromDate, toDate]);

  function scrollToSection(section: SectionId) {
    const tab = SECTION_TABS.find((item) => item.id === section);
    if (!tab || typeof window === 'undefined') return;
    const element = document.getElementById(tab.elementId);
    if (!element) return;
    const reduced =
      window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;
    programmaticScrollRef.current = true;
    if (programmaticTimerRef.current !== null) {
      window.clearTimeout(programmaticTimerRef.current);
    }
    const offset = 48 + (tabsWrapRef.current?.offsetHeight ?? 0) + 16;
    const top = Math.max(0, element.getBoundingClientRect().top + window.scrollY - offset);
    try {
      window.scrollTo({ top, behavior: reduced ? 'auto' : 'smooth' });
    } catch {
      element.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
    }
    programmaticTimerRef.current = window.setTimeout(() => {
      programmaticScrollRef.current = false;
      programmaticTimerRef.current = null;
    }, reduced ? 50 : 700);

    const tabElement = document.getElementById(`product-tab-${section}`);
    const container = tabsContainerRef.current;
    if (tabElement && container) {
      const left = tabElement.offsetLeft;
      const right = left + tabElement.offsetWidth;
      if (left < container.scrollLeft || right > container.scrollLeft + container.clientWidth) {
        container.scrollTo({
          left: Math.max(0, left - 16),
          behavior: reduced ? 'auto' : 'smooth',
        });
      }
    }
  }

  useEffect(() => {
    if (typeof window === 'undefined' || productId === null) return;
    const base = window.location.hash.split('?')[0] || `#/products/${productId}`;
    const params = new URLSearchParams();
    if (activeSection !== 'identification') params.set('section', activeSection);
    if (warehouseFilter !== 'all') params.set('warehouse', warehouseFilter);
    if (typeFilter !== 'all') params.set('type', typeFilter);
    if (periodPreset !== 'all') params.set('period', periodPreset);
    if (fromDate) params.set('from', fromDate);
    if (toDate) params.set('to', toDate);
    if (movementPage > 1) params.set('page', String(movementPage));
    if (movementPerPage !== 20) params.set('perPage', String(movementPerPage));
    const query = params.toString();
    const next = query ? `${base}?${query}` : base;
    if (window.location.hash !== next) {
      window.history.replaceState(null, '', next);
    }
  }, [
    productId,
    activeSection,
    warehouseFilter,
    typeFilter,
    periodPreset,
    fromDate,
    toDate,
    movementPage,
    movementPerPage,
  ]);

  useEffect(() => {
    if (!product) return undefined;
    if (!scrollRestoredRef.current) {
      scrollRestoredRef.current = true;
      if (initialQuery.section !== 'identification') {
        const timer = window.setTimeout(() => {
          setActiveSection(initialQuery.section);
          scrollToSection(initialQuery.section);
        }, 50);
        return () => window.clearTimeout(timer);
      }
    }
    return undefined;
  }, [product, initialQuery.section]);

  useEffect(() => {
    if (!product) return undefined;
    let rafId: number | null = null;

    const update = () => {
      rafId = null;
      if (programmaticScrollRef.current) return;
      const sections = SECTION_TABS.map((tab) => ({
        tab,
        el: document.getElementById(tab.elementId),
      })).filter((entry): entry is { tab: (typeof SECTION_TABS)[number]; el: HTMLElement } =>
        entry.el !== null,
      );
      if (sections.length === 0) return;
      const hasLayout = sections.some(({ el }) => {
        const rect = el.getBoundingClientRect();
        return rect.top !== 0 || rect.bottom !== 0 || rect.height !== 0;
      });
      if (!hasLayout) return;

      const offset = 48 + (tabsWrapRef.current?.offsetHeight ?? 0) + 16;
      let current: SectionId = SECTION_TABS[0].id;
      const atBottom =
        window.innerHeight + window.scrollY >=
        document.documentElement.scrollHeight - 2;
      if (atBottom) {
        current = SECTION_TABS[SECTION_TABS.length - 1].id;
      } else {
        for (const { tab, el } of sections) {
          if (el.getBoundingClientRect().top - offset <= 1) {
            current = tab.id;
          }
        }
      }
      setActiveSection((previous) => (previous === current ? previous : current));
    };

    const onScroll = () => {
      if (programmaticScrollRef.current || rafId !== null) return;
      rafId = window.requestAnimationFrame(update);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => {
      window.removeEventListener('scroll', onScroll);
      if (rafId !== null) window.cancelAnimationFrame(rafId);
    };
  }, [product]);

  useEffect(() => {
    return () => {
      if (programmaticTimerRef.current !== null) {
        window.clearTimeout(programmaticTimerRef.current);
      }
    };
  }, []);

  const activateSection = (section: SectionId) => {
    setActiveSection(section);
    scrollToSection(section);
  };

  const handleTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
    let nextIndex = index;
    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
      nextIndex = (index + 1) % SECTION_TABS.length;
    } else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
      nextIndex = (index - 1 + SECTION_TABS.length) % SECTION_TABS.length;
    } else if (event.key === 'Home') {
      nextIndex = 0;
    } else if (event.key === 'End') {
      nextIndex = SECTION_TABS.length - 1;
    } else {
      return;
    }
    event.preventDefault();
    const next = SECTION_TABS[nextIndex];
    activateSection(next.id);
    document.getElementById(`product-tab-${next.id}`)?.focus();
  };

  const toggleStockSort = (field: string) => {
    setStockSort((current) =>
      current.field === field
        ? { field, order: current.order === 'asc' ? 'desc' : 'asc' }
        : { field, order: 'asc' },
    );
  };

  const toggleMovementSort = (field: string) => {
    setMovementSort((current) =>
      current.field === field
        ? { field, order: current.order === 'asc' ? 'desc' : 'asc' }
        : { field, order: 'desc' },
    );
  };

  const resetMovementFilters = () => {
    setWarehouseFilter('all');
    setTypeFilter('all');
    setPeriodPreset('all');
    setFromDate('');
    setToDate('');
    setRangeError(null);
    setMovementPage(1);
  };

  const applyPreset = (preset: Exclude<PeriodPreset, 'all' | 'custom'>) => {
    const range = buildPeriodRange(preset);
    setPeriodPreset(preset);
    setFromDate(range.from);
    setToDate(range.to);
    setRangeError(null);
    setMovementPage(1);
  };

  const updateRange = (next: RangeValue<DateTime> | null) => {
    if (!next) {
      setPeriodPreset('all');
      setFromDate('');
      setToDate('');
      setRangeError(null);
      setMovementPage(1);
      return;
    }
    const start = toApiDate(next.start);
    const end = toApiDate(next.end);
    if (start > end) {
      setRangeError('Дата начала не может быть позже даты окончания');
      return;
    }
    setRangeError(null);
    setPeriodPreset('custom');
    setFromDate(start);
    setToDate(end);
    setMovementPage(1);
  };

  const openEdit = (field: string | null = null) => {
    setEditFocusField(field);
    setEditOpen(true);
  };

  const stockColumns: TableColumnConfig<StockBalance>[] = [
    {
      id: 'warehouse',
      name: () => (
        <SortableHeader
          label="Склад"
          field="warehouse"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
        />
      ),
      template: (stock) => stock.warehouseName,
    },
    {
      id: 'quantity',
      name: () => (
        <SortableHeader
          label="Всего"
          field="quantity"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
          align="end"
        />
      ),
      align: 'end',
      template: (stock) => <NumberCell value={String(stock.quantity)} />,
    },
    {
      id: 'available',
      name: () => (
        <SortableHeader
          label="Доступно"
          field="available"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
          align="end"
        />
      ),
      align: 'end',
      template: (stock) => (
        <NumberCell value={String(stock.available ?? stock.quantity - (stock.reserve ?? 0))} />
      ),
    },
    {
      id: 'reserve',
      name: () => (
        <SortableHeader
          label="В резерве"
          field="reserve"
          sort={stockSort.field}
          order={stockSort.order}
          onSort={toggleStockSort}
          align="end"
        />
      ),
      align: 'end',
      template: (stock) => <NumberCell value={String(stock.reserve ?? 0)} />,
    },
    {
      id: 'unit',
      name: 'Единица',
      template: () => product?.unit ?? '—',
    },
    {
      id: 'stockActions',
      name: '',
      align: 'end',
      template: (stock) => (
        <Button
          type="button"
          view="flat"
          size="s"
          onClick={() => {
            setWarehouseFilter(String(stock.warehouseId));
            setMovementPage(1);
            activateSection('movements');
          }}
          qa={`product-stock-history-${stock.warehouseId}`}
        >
          История
        </Button>
      ),
    },
  ];

  const movementColumns: TableColumnConfig<StockMovement>[] = [
    {
      id: 'date',
      name: () => (
        <SortableHeader
          label="Дата"
          field="date"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
        />
      ),
      template: (movement) => formatDateRu(movement.date),
    },
    {
      id: 'type',
      name: () => (
        <SortableHeader
          label="Тип"
          field="type"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
        />
      ),
      template: (movement) => (
        <StatusLabel theme={MOVEMENT_TYPE_THEMES[movement.type] ?? 'info'}>
          {MOVEMENT_TYPE_LABELS[movement.type] ?? movement.type}
        </StatusLabel>
      ),
    },
    {
      id: 'warehouse',
      name: () => (
        <SortableHeader
          label="Склад"
          field="warehouse"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
        />
      ),
      template: (movement) => {
        if (movement.type === 'move' && movement.toWarehouseId) {
          const destination =
            warehousesById.get(movement.toWarehouseId) ?? `#${movement.toWarehouseId}`;
          return `${movement.warehouseName} → ${destination}`;
        }
        return movement.warehouseName;
      },
    },
    {
      id: 'quantity',
      name: () => (
        <SortableHeader
          label="Количество"
          field="quantity"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
          align="end"
        />
      ),
      align: 'end',
      template: (movement) => {
        const value = movement.signedQuantity ?? movement.quantity;
        return <NumberCell value={`${value > 0 ? '+' : ''}${value}`} />;
      },
    },
    {
      id: 'amount',
      name: () => (
        <SortableHeader
          label="Сумма"
          field="amount"
          sort={movementSort.field}
          order={movementSort.order}
          onSort={toggleMovementSort}
          align="end"
        />
      ),
      align: 'end',
      template: (movement) => <NumberCell value={formatKopecks(movement.totalCost ?? 0)} />,
    },
    {
      id: 'document',
      name: 'Документ / основание',
      template: (movement) =>
        movement.documentNumber || movement.comment ? (
          <span className={styles.movementNote}>
            {movement.documentNumber ? <strong>{movement.documentNumber}</strong> : null}
            {movement.comment ? <span>{movement.comment}</span> : null}
          </span>
        ) : (
          <Text color="secondary">Не указано</Text>
        ),
    },
  ];

  if (productId === null) return null;

  if (productQuery.isLoading) {
    return (
      <div className={styles.page}>
        <TableSkeleton rows={8} columns={4} label="Загрузка товара" />
      </div>
    );
  }

  if (productQuery.isError) {
    return (
      <div className={styles.page}>
        <ErrorState
          message="Не удалось загрузить товар. Проверьте соединение и повторите попытку."
          onRetry={() => void productQuery.refetch()}
        />
      </div>
    );
  }

  if (!product) {
    return (
      <div className={styles.page}>
        <EmptyState
          icon={<Box width={40} height={40} aria-hidden />}
          title="Товар не найден"
          description="Возможно, товар был удалён или ссылка устарела"
          action={
            <Button view="outlined" onClick={() => navigate('products')}>
              К списку товаров
            </Button>
          }
        />
      </div>
    );
  }

  const handleDelete = async () => {
    try {
      await deleteMutation.mutateAsync(product.id);
      notifySuccess('Товар удалён', product.sku);
      setDeleteOpen(false);
      navigate('products');
    } catch (error) {
      notifyError(
        'Не удалось удалить товар',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  };

  const hasMovements = (movementsQuery.data?.total ?? 0) > 0;
  const activeWarehouses = (warehousesQuery.data ?? []).filter(
    (warehouse) => warehouse.isActive !== false,
  );
  const defaultMovementWarehouseId =
    stocks.length === 1
      ? stocks[0]?.warehouseId ?? null
      : activeWarehouses.length === 1
        ? activeWarehouses[0].id
        : null;

  const warehouseOptions: SelectOption[] = activeWarehouses.map((warehouse) => ({
    value: String(warehouse.id),
    content: warehouse.name,
  }));
  for (const stock of stocks) {
    if (!warehouseOptions.some((option) => option.value === String(stock.warehouseId))) {
      warehouseOptions.push({
        value: String(stock.warehouseId),
        content: stock.warehouseName,
      });
    }
  }

  const editButton = (
    <Button
      type="button"
      view="outlined"
      onClick={() => openEdit(null)}
      disabled={!canUpdate}
      qa="product-detail-edit"
    >
      <Button.Icon>
        <Pencil width={16} height={16} aria-hidden />
      </Button.Icon>
      Редактировать
    </Button>
  );

  const deleteItems: DropdownMenuItem[] = [
    {
      text: 'Удалить',
      iconStart: <TrashBin />,
      theme: 'danger',
      action: () => setDeleteOpen(true),
      disabled: !canDelete,
    },
  ];

  const deleteMenu = (
    <DropdownMenu
      items={deleteItems}
      switcher={
        <Button
          type="button"
          view="flat"
          size="m"
          disabled={!canDelete}
          aria-label="Действия с товаром"
          qa="product-detail-actions"
        >
          <Button.Icon>
            <EllipsisVertical width={16} height={16} aria-hidden />
          </Button.Icon>
        </Button>
      }
    />
  );

  const renderCreateMovementButton = (
    label: string,
    qa: string,
    view: 'action' | 'outlined' = 'outlined',
  ) => (
    <Button
      type="button"
      view={view}
      disabled={!canCreateMovement}
      onClick={() => setMovementOpen(true)}
      qa={qa}
    >
      {label}
    </Button>
  );

  const withMovementPermission = (button: ReactNode) =>
    canCreateMovement ? (
      button
    ) : (
      <Tooltip content="Недостаточно прав для создания движения" disablePortal>
        <span className={styles.disabledWrap}>{button}</span>
      </Tooltip>
    );

  const filtersContent = (
    <div className={styles.filtersPanel} data-qa="product-movements-filters">
      <div className={styles.filterField}>
        <Select
          label="Склад"
          placeholder="Все склады"
          value={warehouseFilter === 'all' ? [] : [warehouseFilter]}
          options={warehouseOptions}
          onUpdate={(values) => {
            setWarehouseFilter(values[0] ?? 'all');
            setMovementPage(1);
          }}
          hasClear
          width="max"
          qa="product-movements-warehouse"
        />
      </div>
      <div className={styles.filterField}>
        <Select
          label="Тип движения"
          placeholder="Все типы"
          value={typeFilter === 'all' ? [] : [typeFilter]}
          options={MOVEMENT_TYPE_OPTIONS}
          onUpdate={(values) => {
            setTypeFilter(values[0] ?? 'all');
            setMovementPage(1);
          }}
          hasClear
          width="max"
          qa="product-movements-type"
        />
      </div>
      <div className={styles.periodField}>
        <span className={styles.filterLabel}>Период</span>
        <div className={styles.segmented} role="group" aria-label="Пресеты периода">
          {PERIOD_PRESETS.map((preset) => {
            const active = periodPreset === preset.value;
            return (
              <button
                key={preset.value}
                type="button"
                className={
                  active ? `${styles.segmentButton} ${styles.segmentButtonActive}` : styles.segmentButton
                }
                aria-pressed={active}
                onClick={() => applyPreset(preset.value)}
                data-qa={`product-movements-preset-${preset.value}`}
              >
                {preset.label}
              </button>
            );
          })}
        </div>
        <div data-qa="product-movements-range">
          <RangeDatePicker
            label="Период"
            format="DD.MM.YYYY"
            value={rangeValue}
            onUpdate={updateRange}
            size="m"
            aria-label="Период истории движений"
          />
        </div>
        {rangeError ? (
          <span className={styles.rangeError} role="alert">
            {rangeError}
          </span>
        ) : null}
      </div>
      <div className={styles.filterActions}>
        {activeFilterCount > 0 ? (
          <span className={styles.filterCount} role="status" aria-live="polite">
            Активных фильтров: {activeFilterCount}
          </span>
        ) : null}
        <Button
          type="button"
          view="outlined"
          disabled={activeFilterCount === 0}
          onClick={resetMovementFilters}
          qa="product-movements-reset"
        >
          Сбросить фильтры
        </Button>
      </div>
    </div>
  );

  const descriptionText = product.description ?? '';
  const descriptionEmpty = descriptionText.trim() === '';
  const descriptionLong =
    descriptionText.length > 240 || descriptionText.split('\n').length > 4;

  const identificationEmptyCount = [
    product.code,
    product.article,
    product.trackingType,
  ].filter((value) => value === null || value === undefined || value === '').length;
  const unitsEmptyCount = product.minStock === null || product.minStock === undefined ? 1 : 0;
  const pricingEmptyCount = product.vatRate === null ? 1 : 0;
  const descriptionEmptyCount = descriptionEmpty ? 1 : 0;

  return (
    <div className={styles.page} data-qa="product-detail-page">
      <header className={styles.header}>
        <nav className={styles.breadcrumbs} aria-label="Хлебные крошки" data-qa="product-breadcrumbs">
          <a href="#/products" className={styles.breadcrumbLink}>
            Товары
          </a>
          <span className={styles.breadcrumbSeparator} aria-hidden>
            /
          </span>
          <span className={styles.breadcrumbCurrent} aria-current="page">
            {product.name}
          </span>
        </nav>

        <div className={styles.headerMain}>
          <div className={styles.headerText}>
            <div className={styles.titleRow}>
              <h1 className={styles.title}>{product.name}</h1>
              <Label
                theme={product.isActive ? 'success' : 'unknown'}
                size="m"
                className={styles.statusBadge}
                data-qa="product-status-badge"
              >
                {product.isActive ? 'Активен' : 'Архив'}
              </Label>
            </div>
            <div className={styles.skuRow}>
              <span className={styles.sku}>Артикул: {product.sku}</span>
              <CopyButton text={product.sku} label="Скопировать артикул" qa="product-copy-sku" />
            </div>
          </div>

          <div className={styles.actions}>
            {canUpdate ? (
              editButton
            ) : (
              <Tooltip content="Недостаточно прав для редактирования товара" disablePortal>
                <span className={styles.disabledWrap}>{editButton}</span>
              </Tooltip>
            )}
            {canDelete ? (
              deleteMenu
            ) : (
              <Tooltip content="Недостаточно прав для удаления товара" disablePortal>
                <span className={styles.disabledWrap}>{deleteMenu}</span>
              </Tooltip>
            )}
          </div>
        </div>
      </header>

      <section className={styles.kpiGrid} aria-label="Сводка показателей" data-qa="product-kpi-grid">
        <KpiCard label="Всего на складах" value={String(totalQuantity)} unit={product.unit} />
        <KpiCard label="Доступно" value={String(totalAvailable)} unit={product.unit} />
        <KpiCard label="В резерве" value={String(totalReserve)} unit={product.unit} />
        <KpiCard label="Цена продажи" value={formatKopecks(product.salePrice)} />
      </section>

      <div className={styles.tabsWrap} ref={tabsWrapRef}>
        <div
          ref={tabsContainerRef}
          className={styles.sectionTabs}
          role="tablist"
          aria-label="Разделы карточки товара"
          data-qa="product-section-tabs"
        >
          {SECTION_TABS.map((tab, index) => {
            const active = activeSection === tab.id;
            return (
              <button
                key={tab.id}
                id={`product-tab-${tab.id}`}
                type="button"
                role="tab"
                aria-selected={active}
                aria-controls={tab.elementId}
                tabIndex={active ? 0 : -1}
                className={
                  active ? `${styles.sectionTab} ${styles.sectionTabActive}` : styles.sectionTab
                }
                onClick={() => activateSection(tab.id)}
                onKeyDown={(event) => handleTabKeyDown(event, index)}
              >
                {tab.label}
              </button>
            );
          })}
        </div>
      </div>

      <div className={styles.infoSectionsGrid} data-qa="product-info-sections">
        <section
          id="product-identification"
          className={styles.infoSection}
          role="tabpanel"
          aria-labelledby="product-tab-identification"
        >
          <ContentCard className={styles.card}>
            <SectionHeader
              id="product-identification-title"
              title="Идентификация"
              emptyCount={identificationEmptyCount}
              onEdit={canUpdate ? () => openEdit('sku') : undefined}
              qa="product-edit-identification"
            />
            <dl className={styles.infoList}>
              <InfoField label="Артикул" value={product.sku} copyText={product.sku} qa="product-field-sku" />
              <InfoField
                label="Код"
                value={product.code ?? ''}
                copyText={product.code ?? undefined}
                qa="product-field-code"
              />
              <InfoField label="Артикул поставщика" value={product.article ?? ''} qa="product-field-article" />
              <InfoField
                label="Тип маркировки"
                value={product.trackingType ?? ''}
                qa="product-field-tracking"
              />
            </dl>
          </ContentCard>
        </section>

        <section
          id="product-units"
          className={styles.infoSection}
          role="tabpanel"
          aria-labelledby="product-tab-units"
        >
          <ContentCard className={styles.card}>
            <SectionHeader
              id="product-units-title"
              title="Единицы и остатки"
              emptyCount={unitsEmptyCount}
              onEdit={canUpdate ? () => openEdit('unit') : undefined}
              qa="product-edit-units"
            />
            <dl className={styles.infoList}>
              <InfoField label="Единица измерения" value={product.unit} qa="product-field-unit" />
              <InfoField
                label="Минимальный остаток"
                value={
                  product.minStock === null || product.minStock === undefined
                    ? ''
                    : String(product.minStock)
                }
                qa="product-field-min-stock"
              />
              <InfoField
                label="Списание со склада"
                value={product.writeOffStock === false ? 'Нет' : 'Да'}
                qa="product-field-write-off"
              />
            </dl>
          </ContentCard>
        </section>

        <section
          id="product-pricing"
          className={styles.infoSection}
          role="tabpanel"
          aria-labelledby="product-tab-pricing"
        >
          <ContentCard className={styles.card}>
            <SectionHeader
              id="product-pricing-title"
              title="Цены и налоги"
              emptyCount={pricingEmptyCount}
              onEdit={canUpdate ? () => openEdit('costPrice') : undefined}
              qa="product-edit-pricing"
            />
            <dl className={styles.infoList}>
              <InfoField
                label="Себестоимость (учётная)"
                value={product.costPriceSet === false ? 'Не задана' : formatKopecks(product.costPrice)}
                qa="product-field-cost"
              />
              <InfoField
                label="НДС"
                value={product.vatRate === null ? '' : `${product.vatRate}%`}
                qa="product-field-vat"
              />
            </dl>
          </ContentCard>
        </section>

        <section
          id="product-description"
          className={styles.infoSection}
          role="tabpanel"
          aria-labelledby="product-tab-description"
        >
          <ContentCard className={styles.card}>
            <SectionHeader
              id="product-description-title"
              title="Описание"
              emptyCount={descriptionEmptyCount}
              onEdit={canUpdate ? () => openEdit('description') : undefined}
              qa="product-edit-description"
            />
            <dl className={styles.infoList}>
              {descriptionEmpty ? (
                <InfoField label="Описание товара" value="" qa="product-field-description" />
              ) : (
                <div className={styles.infoField}>
                  <dt className={styles.infoLabel}>Описание товара</dt>
                  <dd
                    className={`${styles.infoValue} ${styles.infoValueMultiline}`}
                    data-qa="product-field-description"
                  >
                    <span
                      className={
                        descriptionLong && !descriptionExpanded
                          ? `${styles.descriptionText} ${styles.descriptionClamped}`
                          : styles.descriptionText
                      }
                    >
                      {descriptionText}
                    </span>
                    {descriptionLong ? (
                      <Button
                        type="button"
                        view="flat"
                        size="s"
                        onClick={() => setDescriptionExpanded((value) => !value)}
                        qa="product-description-toggle"
                      >
                        {descriptionExpanded ? 'Свернуть' : 'Показать полностью'}
                      </Button>
                    ) : null}
                  </dd>
                </div>
              )}
            </dl>
          </ContentCard>
        </section>
      </div>

      <section id="product-stock" className={styles.sectionCard} aria-labelledby="product-stock-title">
        <ContentCard className={styles.card}>
          <div className={styles.sectionHeader}>
            <div>
              <h2 id="product-stock-title" className={styles.sectionTitle}>
                Остатки по складам
              </h2>
              <p className={styles.sectionSubtitle}>Распределение количества товара по складам</p>
            </div>
            <Button
              type="button"
              view="flat"
              onClick={() => activateSection('movements')}
              qa="product-goto-movements"
            >
              История движений
            </Button>
          </div>

          {stockQuery.isLoading ? (
            <TableSkeleton rows={3} columns={5} label="Загрузка остатков" />
          ) : stockQuery.isError ? (
            <ErrorState
              message="Не удалось загрузить остатки"
              onRetry={() => void stockQuery.refetch()}
            />
          ) : stocks.length === 0 ? (
            <EmptyPanel
              icon={<Box width={36} height={36} aria-hidden />}
              title="Остатков пока нет"
              description="Оприходуйте товар, чтобы увидеть остатки на складах."
              qa="product-stock-empty"
              actions={withMovementPermission(
                renderCreateMovementButton('Оприходовать товар', 'product-receive-stock', 'action'),
              )}
            />
          ) : (
            <>
              <div className={styles.tableWrap}>
                <Table
                  columns={stockColumns}
                  data={sortedStocks}
                  getRowId={(stock) => String(stock.warehouseId)}
                  width="max"
                  qa="product-stock-table"
                  aria-label="Остатки по складам"
                />
              </div>
              <div className={styles.stockTotalRow} role="row" data-qa="product-stock-total">
                <span>Итого</span>
                <span>{totalQuantity}</span>
                <span>{totalAvailable}</span>
                <span>{totalReserve}</span>
                <span>{product.unit}</span>
                <span />
              </div>
            </>
          )}
        </ContentCard>
      </section>

      <section
        id="product-movements"
        className={styles.sectionCard}
        aria-labelledby="product-movements-title"
      >
        <ContentCard className={styles.card}>
          <div className={styles.sectionHeader}>
            <div>
              <h2 id="product-movements-title" className={styles.sectionTitle}>
                История движений
              </h2>
              <p className={styles.sectionSubtitle}>Все складские операции по товару</p>
            </div>
          </div>

          {isMobile ? (
            <Popover
              trigger="click"
              placement="bottom-start"
              content={
                <div
                  className={styles.mobileFiltersPopover}
                  role="dialog"
                  aria-label="Фильтры истории движений"
                >
                  {filtersContent}
                </div>
              }
            >
              <Button
                type="button"
                view="outlined"
                qa="product-movements-filters-toggle"
              >
                Фильтры{activeFilterCount > 0 ? ` · ${activeFilterCount}` : ''}
              </Button>
            </Popover>
          ) : (
            filtersContent
          )}

          {movementsQuery.isLoading ? (
            <TableSkeleton rows={5} columns={6} label="Загрузка истории движений" />
          ) : movementsQuery.isError ? (
            <ErrorState
              message="Не удалось загрузить историю движений"
              onRetry={() => void movementsQuery.refetch()}
            />
          ) : movements.length === 0 ? (
            <EmptyPanel
              icon={<Clock width={36} height={36} aria-hidden />}
              title="Движений пока нет"
              description="Создайте движение товара или измените фильтры."
              qa="product-movements-empty"
              actions={
                <>
                  {stocks.length > 0 && canCreateMovement
                    ? renderCreateMovementButton('Создать движение', 'product-movements-create')
                    : null}
                  {stocks.length > 0 && !canCreateMovement ? (
                    <Tooltip content="Недостаточно прав для создания движения" disablePortal>
                      <span className={styles.disabledWrap}>
                        {renderCreateMovementButton('Создать движение', 'product-movements-create')}
                      </span>
                    </Tooltip>
                  ) : null}
                  {activeFilterCount > 0 ? (
                    <Button type="button" view="flat" onClick={resetMovementFilters}>
                      Сбросить фильтры
                    </Button>
                  ) : null}
                </>
              }
            />
          ) : (
            <>
              <div className={styles.tableWrap}>
                <Table
                  columns={movementColumns}
                  data={movements}
                  getRowId={(movement) => String(movement.id)}
                  width="max"
                  qa="product-movements-table"
                  aria-label="История движений товара"
                />
              </div>
              <DataPagination
                page={movementsQuery.data}
                onPageChange={(page, perPage) => {
                  setMovementPage(page);
                  setMovementPerPage(perPage);
                }}
              />
            </>
          )}
        </ContentCard>
      </section>

      <DataCardList label="Товар" busy={false}>
        <DataCard title={product.name} subtitle={product.sku}>
          <DataCardRow label="Количество">{product.quantity ?? totalQuantity}</DataCardRow>
          <DataCardRow label="Ед. изм.">{product.unit}</DataCardRow>
        </DataCard>
      </DataCardList>

      <ProductFormModal
        open={editOpen}
        product={product}
        onClose={() => setEditOpen(false)}
        variant="offcanvas"
        focusField={editFocusField}
      />

      <StockMovementFormModal
        open={movementOpen}
        defaultProductId={product.id}
        defaultWarehouseId={defaultMovementWarehouseId}
        onClose={() => setMovementOpen(false)}
      />

      <ConfirmDialog
        open={deleteOpen}
        title="Удалить товар?"
        message={
          <>
            Товар <b>{product.name}</b> будет удалён без возможности восстановления.
            {hasMovements
              ? ' По товару уже есть складские движения — удаление будет отклонено (409), история сохранится.'
              : ' Складская история по товару отсутствует.'}
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void handleDelete()}
        onClose={() => setDeleteOpen(false)}
      />
    </div>
  );
}
