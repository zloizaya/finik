'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useRef, useState, type MouseEvent } from 'react';
import {
  Button,
  Card,
  Label,
  Select,
  Text,
  TextArea,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { SelectOption } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Plus, TrashBin } from '@gravity-ui/icons';
import type { Product } from '../../entities/inventory';
import type {
  StockReceipt,
  StockReceiptPayload,
} from '../../entities/stock-receipt';
import {
  useAllProductsQuery,
  useAllWarehousesQuery,
  useNextSkuQuery,
} from '../../features/inventory/api/inventory-api';
import { useCounterpartiesQuery } from '../../features/counterparties/api/counterparties-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import {
  createIdempotencyKey,
  useCreateStockReceiptMutation,
  useDeleteStockReceiptMutation,
  usePostStockReceiptMutation,
  useStockReceiptNextNumberQuery,
  useStockReceiptQuery,
  useUpdateStockReceiptMutation,
} from '../../features/stock-receipts/api/stock-receipts-api';
import {
  MAX_COMMENT_LENGTH,
  MAX_RECEIPT_ITEMS,
  MAX_SERIES_LENGTH,
  applyProductToReceiptRow,
  buildStockReceiptPayload,
  createEmptyReceiptRow,
  emptyReceiptErrors,
  initialNewReceiptForm,
  maskIntegerInput,
  parsePositiveInteger,
  receiptRowPricing,
  rowHasData,
  rowKeyFromServerField,
  stockReceiptFormFromReceipt,
  stockReceiptTotals,
  validateStockReceiptForm,
  vatOptionsForRate,
  type StockReceiptFormErrors,
  type StockReceiptFormRow,
  type StockReceiptFormState,
  type StockReceiptRowErrors,
} from '../../features/stock-receipts/model/stock-receipt-form';
import {
  StockReceiptFilesPanel,
  type StockReceiptFilesPanelHandle,
} from '../../features/stock-receipts/ui/stock-receipt-files-panel';
import { ApiError } from '../../shared/api/http-client';
import {
  hashPath,
  isStockReceiptNewPath,
  stockReceiptIdFromPath,
} from '../../app/router';
import {
  UI_DATE_FORMAT,
  formatDateRu,
  fromApiDate,
  toApiDate,
  today,
} from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  MoneyInput,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import styles from './stock-receipt-form-page.module.css';

const RECEIPTS_HASH = '#/stock/receipts';
const STOCK_HASH = '#/stock';

type ReceiptRoute =
  | { mode: 'new'; id: null }
  | { mode: 'edit'; id: number }
  | { mode: 'none'; id: null };

function readReceiptRoute(): ReceiptRoute {
  if (typeof window === 'undefined') return { mode: 'none', id: null };
  const path = hashPath(window.location.hash);
  if (isStockReceiptNewPath(path)) return { mode: 'new', id: null };
  const id = stockReceiptIdFromPath(path);
  if (id !== null) return { mode: 'edit', id };
  return { mode: 'none', id: null };
}

function useReceiptRoute(): ReceiptRoute {
  const [route, setRoute] = useState<ReceiptRoute>(() => readReceiptRoute());
  useEffect(() => {
    const onHashChange = () => setRoute(readReceiptRoute());
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);
  return route;
}

function goToHash(hash: string): void {
  if (typeof window === 'undefined') return;
  if (window.location.hash === hash) return;
  window.location.hash = hash;
}

function formatReceiptDateTime(value: string | null): string {
  if (!value) return '';
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) return formatDateRu(value);
  const pad = (part: number) => String(part).padStart(2, '0');
  const date = `${parsed.getFullYear()}-${pad(parsed.getMonth() + 1)}-${pad(parsed.getDate())}`;
  return `${formatDateRu(date)} ${pad(parsed.getHours())}:${pad(parsed.getMinutes())}`;
}

function FieldError({ message }: { message?: string }) {
  if (!message) return null;
  return (
    <span className={styles.fieldError} role="alert">
      {message}
    </span>
  );
}

function collectValidationIssues(
  errors: StockReceiptFormErrors,
  rows: readonly StockReceiptFormRow[],
): string[] {
  const issues: string[] = [];
  if (errors.number) issues.push('номер приёмки');
  if (errors.date) issues.push('дата');
  if (errors.warehouseId) issues.push('склад');
  if (errors.counterpartyId) issues.push('поставщик');
  if (errors.comment) issues.push('комментарий');
  if (errors.general) issues.push(errors.general.toLowerCase());
  for (const [rowKey, rowErrors] of Object.entries(errors.items)) {
    const rowIndex = rows.findIndex((row) => row.key === rowKey);
    const number = rowIndex >= 0 ? rowIndex + 1 : 1;
    const fields: string[] = [];
    if (rowErrors.productId) fields.push('товар');
    if (rowErrors.quantity) fields.push('количество');
    if (rowErrors.unitCost) fields.push('цена закупки');
    if (rowErrors.vatRate) fields.push('НДС');
    if (rowErrors.series) fields.push('серия');
    if (rowErrors.expiresAt) fields.push('годен до');
    if (fields.length > 0) {
      issues.push(`позиция ${number}: ${fields.join(', ')}`);
    }
  }
  return issues;
}

function describeValidationErrors(
  errors: StockReceiptFormErrors,
  rows: readonly StockReceiptFormRow[],
): string {
  if (rows.length === 0) {
    return errors.general ?? 'Добавьте хотя бы одну позицию';
  }
  const issues = collectValidationIssues(errors, rows);
  if (issues.length === 0) return 'Проверьте корректность полей приёмки';
  return `Заполните обязательные поля: ${issues.join('; ')}`;
}

function Breadcrumbs({
  current,
  onNavigate,
  stockLinkEnabled = true,
}: {
  current: string;
  onNavigate: (event: MouseEvent<HTMLAnchorElement>, hash: string) => void;
  stockLinkEnabled?: boolean;
}) {
  return (
    <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
      {stockLinkEnabled ? (
        <a
          href={STOCK_HASH}
          className={styles.crumb}
          onClick={(event) => onNavigate(event, STOCK_HASH)}
        >
          Склад
        </a>
      ) : (
        <span className={styles.crumb}>Склад</span>
      )}
      <span className={styles.crumbSeparator} aria-hidden>
        →
      </span>
      <a
        href={RECEIPTS_HASH}
        className={styles.crumb}
        onClick={(event) => onNavigate(event, RECEIPTS_HASH)}
      >
        Приёмки
      </a>
      <span className={styles.crumbSeparator} aria-hidden>
        →
      </span>
      <span className={styles.crumbCurrent} aria-current="page">
        {current}
      </span>
    </nav>
  );
}

function ReceiptForbiddenPage() {
  return (
    <div className={styles.page} data-qa="stock-receipt-form-page">
      <Breadcrumbs current="Новая приёмка" onNavigate={(event) => event.preventDefault()} />
      <PageHeader title="Приёмка товара" />
      <ContentCard ariaLabel="Нет доступа">
        <div data-qa="stock-receipt-forbidden">
          <EmptyState
            title="Недостаточно прав"
            description="У вашей роли нет прав на создание приёмки товаров."
            action={
              <Button view="outlined" href={RECEIPTS_HASH}>
                К списку приёмок
              </Button>
            }
          />
        </div>
      </ContentCard>
    </div>
  );
}

function ReceiptLoadError({ onRetry }: { onRetry?: () => void }) {
  return (
    <div className={styles.page} data-qa="stock-receipt-form-page">
      <Breadcrumbs current="Приёмка" onNavigate={(event) => event.preventDefault()} />
      <ErrorState
        message="Не удалось загрузить приёмку. Проверьте соединение и повторите попытку."
        onRetry={onRetry}
      />
      <div>
        <Button view="outlined" href={RECEIPTS_HASH} qa="stock-receipt-back">
          К списку приёмок
        </Button>
      </div>
    </div>
  );
}

function ReceiptEditLoader({
  id,
  canManage,
}: {
  id: number;
  canManage: boolean;
}) {
  const receiptQuery = useStockReceiptQuery(id);
  if (receiptQuery.isLoading) {
    return (
      <div className={styles.page} data-qa="stock-receipt-form-page">
        <SectionLoader label="Загрузка приёмки" />
      </div>
    );
  }
  if (receiptQuery.isError || !receiptQuery.data) {
    return <ReceiptLoadError onRetry={() => void receiptQuery.refetch()} />;
  }
  return (
    <StockReceiptForm
      key={receiptQuery.data.id}
      receipt={receiptQuery.data}
      canManage={canManage}
    />
  );
}

export function StockReceiptFormPage() {
  const route = useReceiptRoute();
  const canManage = usePermission(PERMISSIONS.inventoryMovementCreate);

  if (route.mode === 'none') {
    return <ReceiptLoadError />;
  }
  if (route.mode === 'new') {
    if (!canManage) return <ReceiptForbiddenPage />;
    return <StockReceiptForm key="new" receipt={null} canManage={canManage} />;
  }
  return <ReceiptEditLoader key={route.id} id={route.id} canManage={canManage} />;
}

interface StockReceiptFormProps {
  receipt: StockReceipt | null;
  canManage: boolean;
}

function StockReceiptForm({ receipt, canManage }: StockReceiptFormProps) {
  const queryClient = useQueryClient();
  const createMutation = useCreateStockReceiptMutation();
  const updateMutation = useUpdateStockReceiptMutation();
  const deleteMutation = useDeleteStockReceiptMutation();
  const postMutation = usePostStockReceiptMutation();

  const canCreateProduct = usePermission(PERMISSIONS.productCreate);
  const stockGrant = useAuthStore((state) => state.grants?.stock);
  // Справочники нужны только для редактирования: у бухгалтера есть просмотр
  // приёмок, но может не быть доступа к /products и /warehouses.
  const warehousesQuery = useAllWarehousesQuery(canManage);
  const productsQuery = useAllProductsQuery({}, canManage);
  const counterpartiesQuery = useCounterpartiesQuery({ page: 1, perPage: 200 }, canManage);
  const nextSkuQuery = useNextSkuQuery(canManage && canCreateProduct);

  const [receiptId, setReceiptId] = useState<number | null>(receipt?.id ?? null);
  const [receiptInfo, setReceiptInfo] = useState<StockReceipt | null>(receipt);
  const [form, setForm] = useState<StockReceiptFormState>(() =>
    receipt ? stockReceiptFormFromReceipt(receipt) : initialNewReceiptForm(today()),
  );
  const [numberTouched, setNumberTouched] = useState(false);
  const [dirty, setDirty] = useState(false);
  const [errors, setErrors] = useState<StockReceiptFormErrors>(() => emptyReceiptErrors());
  const [formError, setFormError] = useState<string | null>(null);
  const [lastFailedAction, setLastFailedAction] = useState<'save' | 'post' | null>(null);
  const [savingAction, setSavingAction] = useState<'save' | 'post' | 'delete' | null>(null);
  const [confirmPostOpen, setConfirmPostOpen] = useState(false);
  const [postPayload, setPostPayload] = useState<StockReceiptPayload | null>(null);
  const [confirmLeaveOpen, setConfirmLeaveOpen] = useState(false);
  const [leaveTarget, setLeaveTarget] = useState(RECEIPTS_HASH);
  const [confirmDeleteOpen, setConfirmDeleteOpen] = useState(false);
  const [productTargetKey, setProductTargetKey] = useState<string | null>(null);
  const [removeTarget, setRemoveTarget] = useState<{ key: string; index: number } | null>(null);
  const [duplicatePrompt, setDuplicatePrompt] = useState<{
    rowKey: string;
    existingKey: string;
    product: Product;
  } | null>(null);

  const filesRef = useRef<StockReceiptFilesPanelHandle>(null);
  const leavingRef = useRef(false);
  const browserBackArmedRef = useRef(false);
  const expectedHashRef = useRef('');

  const isPosted = receiptInfo?.status === 'posted';
  const readOnly = !canManage || isPosted;
  const busy = savingAction !== null;

  const nextNumberQuery = useStockReceiptNextNumberQuery(
    form.date,
    receiptId === null && !readOnly && !numberTouched,
  );
  const effectiveNumber =
    receiptId === null && !numberTouched && nextNumberQuery.data !== undefined
      ? nextNumberQuery.data
      : form.number;
  const effectiveForm = useMemo<StockReceiptFormState>(
    () => (effectiveNumber === form.number ? form : { ...form, number: effectiveNumber }),
    [effectiveNumber, form],
  );

  useEffect(() => {
    if (!dirty || busy || readOnly) return;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [busy, dirty, readOnly]);

  useEffect(() => {
    if (!dirty || busy || readOnly) return;
    const expectedHash = window.location.hash;
    expectedHashRef.current = expectedHash;
    if (!browserBackArmedRef.current) {
      window.history.pushState(
        { ...(window.history.state ?? {}), __stockReceiptDirtyGuard: true },
        '',
        window.location.href,
      );
      browserBackArmedRef.current = true;
    }
    const handlePopState = () => {
      if (leavingRef.current) return;
      if (window.location.hash !== expectedHash) {
        window.history.pushState(
          { ...(window.history.state ?? {}), __stockReceiptDirtyGuard: true },
          '',
          expectedHash,
        );
      }
      setLeaveTarget(RECEIPTS_HASH);
      setConfirmLeaveOpen(true);
    };
    window.addEventListener('popstate', handlePopState);
    return () => window.removeEventListener('popstate', handlePopState);
  }, [busy, dirty, readOnly]);

  const productsById = useMemo(() => {
    const map = new Map<number, Product>();
    for (const product of productsQuery.data ?? []) {
      map.set(product.id, product);
    }
    return map;
  }, [productsQuery.data]);

  const productOptions = useMemo<SelectOption[]>(
    () =>
      (productsQuery.data ?? []).map((product) => ({
        value: String(product.id),
        content: `${product.name} · ${product.sku}`,
        text: `${product.name} ${product.sku}`,
      })),
    [productsQuery.data],
  );

  const productOptionsForRow = (row: StockReceiptFormRow): SelectOption[] => {
    if (row.productId === '' || productOptions.some((option) => option.value === row.productId)) {
      return productOptions;
    }
    return [
      ...productOptions,
      {
        value: row.productId,
        content: `${row.name || 'Товар'} · ${row.sku || `#${row.productId}`}`,
        text: `${row.name ?? ''} ${row.sku ?? ''}`,
      },
    ];
  };

  const warehouseOptions = useMemo<SelectOption[]>(() => {
    const options: SelectOption[] = (warehousesQuery.data ?? []).map((warehouse) => ({
      value: String(warehouse.id),
      content: warehouse.name,
      text: warehouse.name,
    }));
    if (
      receiptInfo?.warehouseId &&
      receiptInfo.warehouseName &&
      !options.some((option) => option.value === String(receiptInfo.warehouseId))
    ) {
      options.push({
        value: String(receiptInfo.warehouseId),
        content: receiptInfo.warehouseName,
        text: receiptInfo.warehouseName,
      });
    }
    return options;
  }, [receiptInfo, warehousesQuery.data]);

  const counterpartyOptions = useMemo<SelectOption[]>(() => {
    const options: SelectOption[] = [
      { value: 'none', content: 'Без поставщика', text: 'Без поставщика' },
    ];
    for (const counterparty of counterpartiesQuery.data?.items ?? []) {
      options.push({
        value: String(counterparty.id),
        content: counterparty.name,
        text: `${counterparty.name} ${counterparty.inn ?? ''}`,
      });
    }
    if (
      receiptInfo?.counterpartyId &&
      receiptInfo.counterpartyName &&
      !options.some((option) => option.value === String(receiptInfo.counterpartyId))
    ) {
      options.push({
        value: String(receiptInfo.counterpartyId),
        content: receiptInfo.counterpartyName,
        text: receiptInfo.counterpartyName,
      });
    }
    return options;
  }, [counterpartiesQuery.data, receiptInfo]);

  const totals = useMemo(() => stockReceiptTotals(form.items), [form.items]);

  const liveValidation = useMemo(
    () => validateStockReceiptForm(effectiveForm),
    [effectiveForm],
  );
  const postDisabled = busy || !liveValidation.valid;
  const postDisabledReason = busy
    ? savingAction === 'post'
      ? 'Приёмка проводится…'
      : 'Дождитесь завершения операции'
    : describeValidationErrors(liveValidation.errors, effectiveForm.items);

  const clearErrors = () => {
    setFormError(null);
    setLastFailedAction(null);
  };

  const updateField = <
    K extends 'number' | 'date' | 'warehouseId' | 'counterpartyId' | 'comment',
  >(
    field: K,
    value: StockReceiptFormState[K],
  ) => {
    if (readOnly || busy) return;
    setForm((current) => ({ ...current, [field]: value }));
    if (field === 'number') setNumberTouched(true);
    setErrors((current) => ({ ...current, [field]: undefined, general: undefined }));
    clearErrors();
    setDirty(true);
  };

  const clearRowError = (rowKey: string) => {
    setErrors((current) => {
      if (!(rowKey in current.items)) {
        return current.general ? { ...current, general: undefined } : current;
      }
      const nextItems = { ...current.items };
      delete nextItems[rowKey];
      return { ...current, items: nextItems, general: undefined };
    });
  };

  const patchRow = (
    rowKey: string,
    patch: Partial<StockReceiptFormRow>,
  ) => {
    if (readOnly || busy) return;
    setForm((current) => ({
      ...current,
      items: current.items.map((row) =>
        row.key === rowKey ? { ...row, ...patch } : row,
      ),
    }));
    clearRowError(rowKey);
    clearErrors();
    setDirty(true);
  };

  const applyProductToRow = (rowKey: string, product: Product) => {
    setForm((current) => ({
      ...current,
      items: current.items.map((row) =>
        row.key === rowKey ? applyProductToReceiptRow(row, product) : row,
      ),
    }));
    clearRowError(rowKey);
    clearErrors();
    setDirty(true);
  };

  const selectProductForRow = (rowKey: string, productId: string) => {
    if (readOnly || busy) return;
    if (productId === '') return;
    const product = productsById.get(Number(productId));
    if (!product) return;
    const existing = form.items.find(
      (row) => row.key !== rowKey && row.productId === String(product.id),
    );
    applyProductToRow(rowKey, product);
    if (existing) {
      setDuplicatePrompt({ rowKey, existingKey: existing.key, product });
    }
  };

  const confirmDuplicateMerge = () => {
    if (!duplicatePrompt) return;
    const { rowKey, existingKey, product } = duplicatePrompt;
    setForm((current) => {
      const row = current.items.find((item) => item.key === rowKey);
      const existing = current.items.find((item) => item.key === existingKey);
      if (!row || !existing) return current;
      const mergedQuantity =
        (parsePositiveInteger(row.quantity) ?? 0) +
        (parsePositiveInteger(existing.quantity) ?? 0);
      const mergedCost =
        existing.unitCost.trim() === '' && row.unitCost.trim() !== ''
          ? row.unitCost
          : existing.unitCost;
      const nextItems = current.items
        .filter((item) => item.key !== rowKey)
        .map((item) =>
          item.key === existingKey
            ? {
                ...item,
                quantity: mergedQuantity > 0 ? String(mergedQuantity) : item.quantity,
                unitCost: mergedCost,
              }
            : item,
        );
      return { ...current, items: nextItems };
    });
    clearRowError(rowKey);
    clearErrors();
    setDirty(true);
    setDuplicatePrompt(null);
    notifySuccess('Позиции объединены', `${product.name}: количество суммировано`);
  };

  const keepDuplicateSeparate = () => {
    setDuplicatePrompt(null);
  };

  const addRow = () => {
    if (readOnly || busy || form.items.length >= MAX_RECEIPT_ITEMS) return;
    const nextIndex = form.items.length;
    setForm((current) => ({
      ...current,
      items: [...current.items, createEmptyReceiptRow()],
    }));
    clearErrors();
    setDirty(true);
    window.setTimeout(() => {
      document
        .querySelector<HTMLElement>(`[data-qa="stock-receipt-item-product-${nextIndex}"]`)
        ?.focus();
    }, 0);
  };

  const removeRow = (rowKey: string) => {
    setForm((current) => ({
      ...current,
      items: current.items.filter((row) => row.key !== rowKey),
    }));
    clearRowError(rowKey);
    clearErrors();
    setDirty(true);
    setRemoveTarget(null);
  };

  const requestRemoveRow = (row: StockReceiptFormRow, index: number) => {
    if (readOnly || busy) return;
    if (!rowHasData(row)) {
      removeRow(row.key);
      return;
    }
    setRemoveTarget({ key: row.key, index });
  };

  const handleProductCreated = (product: Product) => {
    const targetKey = productTargetKey;
    void queryClient.invalidateQueries({ queryKey: ['products', 'next-sku'] });
    if (targetKey !== null) {
      applyProductToRow(targetKey, product);
    }
    setProductTargetKey(null);
  };

  const validateAndBuild = (): StockReceiptPayload | null => {
    clearErrors();
    const result = validateStockReceiptForm(effectiveForm);
    if (!result.valid) {
      setErrors(result.errors);
      const summary = describeValidationErrors(result.errors, effectiveForm.items);
      setFormError(summary);
      notifyError(
        'Проверьте форму приёмки',
        result.errors.general ?? summary,
      );
      return null;
    }
    try {
      const payload = buildStockReceiptPayload(effectiveForm);
      setErrors(emptyReceiptErrors());
      return payload;
    } catch (error) {
      setFormError(
        error instanceof Error ? error.message : 'Проверьте корректность полей приёмки',
      );
      return null;
    }
  };

  const handleSubmitError = (error: unknown, fallbackTitle: string) => {
    if (error instanceof ApiError) {
      if (error.status === 403) {
        const message = 'Недостаточно прав для выполнения операции с приёмкой.';
        setFormError(message);
        notifyError(fallbackTitle, message);
        return;
      }
      if (error.isValidationError) {
        const nextErrors = emptyReceiptErrors();
        let general: string | undefined;
        const entries = Object.entries(error.errorData ?? {});
        for (const [field, messages] of entries) {
          const message = messages[0] ?? 'Некорректное значение';
          if (field === 'number') nextErrors.number = message;
          else if (field === 'date') nextErrors.date = message;
          else if (field === 'warehouseId') nextErrors.warehouseId = message;
          else if (field === 'counterpartyId') nextErrors.counterpartyId = message;
          else if (field === 'comment') nextErrors.comment = message;
          else if (field === 'items') {
            general = general ? `${general}; ${message}` : message;
          } else {
            const mapped = rowKeyFromServerField(field, form.items);
            if (mapped) {
              const rowErrors = nextErrors.items[mapped.rowKey] ?? {};
              rowErrors[mapped.rowField] = message;
              nextErrors.items[mapped.rowKey] = rowErrors;
            } else {
              general = general ? `${general}; ${message}` : message;
            }
          }
        }
        if (general) nextErrors.general = general;
        if (entries.length === 0 && /номер/i.test(error.message)) {
          nextErrors.number = error.message;
        }
        setErrors(nextErrors);
        const displayMessage =
          general ??
          entries[0]?.[1]?.[0] ??
          error.message ??
          'Проверьте выделенные поля';
        setFormError(displayMessage);
        notifyError(fallbackTitle, displayMessage);
        return;
      }
      setFormError(error.message);
      notifyError(fallbackTitle, error.message);
      return;
    }
    const message = 'Не удалось выполнить операцию. Повторите попытку.';
    setFormError(message);
    notifyError(fallbackTitle, error instanceof Error ? error.message : message);
  };

  const syncSavedReceipt = (saved: StockReceipt, resetForm: boolean) => {
    setReceiptId(saved.id);
    setReceiptInfo(saved);
    if (resetForm && saved.items.length > 0) {
      setForm(stockReceiptFormFromReceipt(saved));
    } else if (resetForm) {
      setForm((current) => ({
        ...current,
        number: saved.number || current.number,
        date: saved.date || current.date,
      }));
    }
    setDirty(false);
    setErrors(emptyReceiptErrors());
    setFormError(null);
    setLastFailedAction(null);
  };

  const handleSave = async () => {
    if (readOnly || busy) return;
    const payload = validateAndBuild();
    if (!payload) return;
    setSavingAction('save');
    try {
      if (receiptId !== null) {
        const saved = await updateMutation.mutateAsync({ id: receiptId, payload });
        syncSavedReceipt(saved, false);
        notifySuccess('Приёмка сохранена', `№ ${saved.number}`);
      } else {
        const created = await createMutation.mutateAsync(payload);
        syncSavedReceipt(created, true);
        window.history.replaceState(null, '', `#/stock/receipts/${created.id}`);
        notifySuccess('Черновик приёмки создан', `№ ${created.number}`);
        await filesRef.current?.uploadPending(created.id);
      }
    } catch (error) {
      setLastFailedAction('save');
      handleSubmitError(error, 'Не удалось сохранить приёмку');
    } finally {
      setSavingAction(null);
    }
  };

  const requestPost = () => {
    if (readOnly || busy) return;
    const payload = validateAndBuild();
    if (!payload) return;
    setPostPayload(payload);
    setConfirmPostOpen(true);
  };

  const retryLastAction = () => {
    if (readOnly || busy) return;
    if (lastFailedAction === 'save') {
      void handleSave();
    } else if (lastFailedAction === 'post') {
      requestPost();
    }
  };

  const handlePostConfirm = async () => {
    if (!postPayload) return;
    const payload = postPayload;
    setConfirmPostOpen(false);
    setSavingAction('post');
    try {
      let targetId: number;
      if (receiptId !== null) {
        if (dirty) {
          const updated = await updateMutation.mutateAsync({ id: receiptId, payload });
          syncSavedReceipt(updated, false);
        }
        targetId = receiptId;
      } else {
        const created = await createMutation.mutateAsync(payload);
        syncSavedReceipt(created, true);
        window.history.replaceState(null, '', `#/stock/receipts/${created.id}`);
        targetId = created.id;
        await filesRef.current?.uploadPending(created.id);
      }
      const posted = await postMutation.mutateAsync({
        id: targetId,
        idempotencyKey: createIdempotencyKey(),
      });
      syncSavedReceipt(posted, posted.items.length > 0);
      notifySuccess(
        'Приёмка проведена',
        `№ ${posted.number}. Товары оприходованы на склад.`,
      );
    } catch (error) {
      setLastFailedAction('post');
      handleSubmitError(error, 'Не удалось провести приёмку');
    } finally {
      setPostPayload(null);
      setSavingAction(null);
    }
  };

  const handleDelete = async () => {
    if (receiptId === null || readOnly || busy) return;
    setSavingAction('delete');
    try {
      await deleteMutation.mutateAsync(receiptId);
      setConfirmDeleteOpen(false);
      setDirty(false);
      notifySuccess(
        'Черновик приёмки удалён',
        `№ ${receiptInfo?.number ?? form.number}`,
      );
      leavingRef.current = true;
      goToHash(RECEIPTS_HASH);
    } catch (error) {
      setConfirmDeleteOpen(false);
      handleSubmitError(error, 'Не удалось удалить приёмку');
    } finally {
      setSavingAction(null);
    }
  };

  const performLeave = (targetHash: string) => {
    leavingRef.current = true;
    setDirty(false);
    goToHash(targetHash);
  };

  const requestLeave = (targetHash = RECEIPTS_HASH) => {
    if (busy) return;
    if (dirty && !readOnly) {
      setLeaveTarget(targetHash);
      setConfirmLeaveOpen(true);
      return;
    }
    performLeave(targetHash);
  };

  const confirmLeave = () => {
    setConfirmLeaveOpen(false);
    performLeave(leaveTarget);
  };

  const handleBreadcrumbNavigate = (
    event: MouseEvent<HTMLAnchorElement>,
    hash: string,
  ) => {
    event.preventDefault();
    requestLeave(hash);
  };

  const isNewUnsaved = receiptInfo === null;
  const currentLabel = isNewUnsaved
    ? 'Новая приёмка'
    : `Приёмка №${receiptInfo?.number || form.number || ''}`;
  const statusLabel = receiptInfo?.statusLabel ?? 'Черновик';
  const postedByName = receiptInfo?.postedByName ?? receiptInfo?.createdByName ?? null;
  const postedAt = receiptInfo?.postedAt ?? null;
  const warehouseName =
    receiptInfo?.warehouseName ??
    (warehousesQuery.data ?? []).find(
      (warehouse) => String(warehouse.id) === form.warehouseId,
    )?.name ??
    'склад не выбран';

  const fieldError = (field: keyof StockReceiptFormState): string | undefined => {
    if (field === 'items') return undefined;
    return errors[field as keyof Omit<StockReceiptFormErrors, 'items'>];
  };

  const rowError = (
    rowKey: string,
    field: keyof StockReceiptRowErrors,
  ): string | undefined => errors.items[rowKey]?.[field];

  const hasSerialFields = (row: StockReceiptFormRow): boolean => {
    if (row.isSerialTrackable || row.series !== '' || row.expiresAt !== '') return true;
    if (row.productId === '') return false;
    return productsById.get(Number(row.productId))?.isSerialTrackable === true;
  };

  return (
    <div className={styles.page} data-qa="stock-receipt-form-page">
      <Breadcrumbs
        current={currentLabel}
        onNavigate={handleBreadcrumbNavigate}
        stockLinkEnabled={stockGrant !== false}
      />

      <PageHeader
        title="Приёмка товара"
        titleAddon={
          <span data-qa="stock-receipt-status">
            <Label theme={isPosted ? 'success' : 'warning'} size="s">
              {statusLabel}
            </Label>
          </span>
        }
        subtitle={
          isPosted
            ? 'Проведённый документ доступен только для просмотра'
            : 'Черновик приёмки: укажите склад, товары и закупочные цены'
        }
        actions={
          <div className={styles.headerActions}>
            <Button
              type="button"
              view="normal"
              onClick={() => requestLeave()}
              disabled={busy}
              qa="stock-receipt-back"
            >
              <Button.Icon>
                <ArrowLeft width={16} height={16} aria-hidden />
              </Button.Icon>
              К списку
            </Button>
          </div>
        }
      />

      {isPosted ? (
        <div className={styles.postedBanner} data-qa="stock-receipt-posted-info">
          <Text variant="body-2">
            Приёмка проведена{postedAt ? ` ${formatReceiptDateTime(postedAt)}` : ''}
            {postedByName ? ` · ${postedByName}` : ''}. Изменение и удаление недоступны.
          </Text>
        </div>
      ) : !canManage ? (
        <div className={styles.readonlyBanner} role="status" data-qa="stock-receipt-readonly-banner">
          <Text variant="body-2">
            Режим просмотра: у вашей роли нет прав на изменение приёмки.
          </Text>
        </div>
      ) : null}

      {formError || errors.general ? (
        <div className={styles.formError} role="alert" data-qa="stock-receipt-form-error">
          <Text color="danger" variant="body-2" className={styles.formErrorText}>
            {formError ?? errors.general}
          </Text>
          {lastFailedAction ? (
            <Button
              type="button"
              view="outlined"
              size="s"
              onClick={retryLastAction}
              disabled={busy}
              qa="stock-receipt-form-retry"
            >
              Повторить
            </Button>
          ) : null}
        </div>
      ) : null}

      <form
        onSubmit={(event) => {
          event.preventDefault();
          if (!readOnly) void handleSave();
        }}
        noValidate
        aria-label="Форма приёмки товара"
        aria-busy={busy}
        className={styles.form}
      >
        <div className={styles.stack}>
          <Card view="raised" className={styles.card}>
            <div className={styles.cardBody}>
              <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
                Основные данные
              </Text>
              <div className={styles.mainGrid}>
                <div className={styles.field}>
                  <label className={styles.fieldLabel} htmlFor="stock-receipt-number-input">
                    Номер приёмки *
                  </label>
                  <TextInput
                    id="stock-receipt-number-input"
                    value={effectiveNumber}
                    onUpdate={(value) => updateField('number', value)}
                    readOnly={readOnly}
                    disabled={busy}
                    placeholder="Например, ПР-000001"
                    validationState={fieldError('number') ? 'invalid' : undefined}
                    errorMessage={fieldError('number')}
                    controlProps={{ maxLength: 64, autoComplete: 'off' }}
                    qa="stock-receipt-number"
                  />
                </div>
                <div className={styles.field}>
                  <label className={styles.fieldLabel} htmlFor="stock-receipt-date-input">
                    Дата *
                  </label>
                  <div className={styles.dateControl} data-qa="stock-receipt-date">
                    <DatePicker
                      id="stock-receipt-date-input"
                      format={UI_DATE_FORMAT}
                      value={fromApiDate(form.date)}
                      onUpdate={(value) =>
                        updateField('date', value ? toApiDate(value) : '')
                      }
                      disabled={readOnly || busy}
                      validationState={fieldError('date') ? 'invalid' : undefined}
                    />
                  </div>
                  <FieldError message={fieldError('date')} />
                </div>
                <div className={styles.field}>
                  <label className={styles.fieldLabel} htmlFor="stock-receipt-warehouse-select">
                    Склад *
                  </label>
                  <Select
                    id="stock-receipt-warehouse-select"
                    width="max"
                    filterable
                    placeholder="Выберите склад"
                    value={form.warehouseId === '' ? [] : [form.warehouseId]}
                    options={warehouseOptions}
                    onUpdate={(values) => updateField('warehouseId', values[0] ?? '')}
                    loading={warehousesQuery.isLoading}
                    disabled={readOnly || busy}
                    validationState={fieldError('warehouseId') ? 'invalid' : undefined}
                    errorMessage={fieldError('warehouseId')}
                    qa="stock-receipt-warehouse"
                  />
                  {warehousesQuery.isError ? (
                    <span className={styles.hintWarning}>
                      Не удалось загрузить справочник складов
                    </span>
                  ) : null}
                </div>
                <div className={styles.field}>
                  <label className={styles.fieldLabel} htmlFor="stock-receipt-counterparty-select">
                    Поставщик
                  </label>
                  <Select
                    id="stock-receipt-counterparty-select"
                    width="max"
                    filterable
                    placeholder="Не выбран"
                    value={[
                      form.counterpartyId === '' ? 'none' : form.counterpartyId,
                    ]}
                    options={counterpartyOptions}
                    onUpdate={(values) => {
                      const next = values[0] ?? 'none';
                      updateField('counterpartyId', next === 'none' ? '' : next);
                    }}
                    loading={counterpartiesQuery.isLoading}
                    disabled={readOnly || busy}
                    validationState={fieldError('counterpartyId') ? 'invalid' : undefined}
                    errorMessage={fieldError('counterpartyId')}
                    qa="stock-receipt-counterparty"
                  />
                  {counterpartiesQuery.isError ? (
                    <span className={styles.hintWarning}>
                      Не удалось загрузить справочник контрагентов
                    </span>
                  ) : null}
                </div>
              </div>
              <div className={styles.field}>
                <label className={styles.fieldLabel} htmlFor="stock-receipt-comment-input">
                  Комментарий
                </label>
                <TextArea
                  id="stock-receipt-comment-input"
                  value={form.comment}
                  onUpdate={(value) => updateField('comment', value)}
                  readOnly={readOnly}
                  disabled={busy}
                  minRows={3}
                  maxRows={6}
                  placeholder="Необязательно"
                  controlProps={{ maxLength: MAX_COMMENT_LENGTH }}
                  validationState={fieldError('comment') ? 'invalid' : undefined}
                  errorMessage={fieldError('comment')}
                  qa="stock-receipt-comment"
                />
              </div>
            </div>
          </Card>

          <div className={styles.workspaceGrid}>
            <div className={styles.positionsColumn}>
          <Card view="raised" className={styles.card}>
            <div className={styles.itemsWrap} data-qa="stock-receipt-items">
              <div className={styles.sectionHeader}>
                <div className={styles.sectionHeading}>
                  <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
                    Позиции приёмки
                  </Text>
                  <Text color="secondary" variant="body-1" className={styles.sectionMeta}>
                    Позиций: {totals.positions} · Единиц: {totals.quantity}
                  </Text>
                </div>
                {!readOnly && form.items.length > 0 ? (
                  <Button
                    type="button"
                    view="outlined"
                    onClick={addRow}
                    disabled={busy || form.items.length >= MAX_RECEIPT_ITEMS}
                    qa="stock-receipt-add-item"
                  >
                    <Button.Icon>
                      <Plus width={16} height={16} aria-hidden />
                    </Button.Icon>
                    Добавить позицию
                  </Button>
                ) : null}
              </div>

              {productsQuery.isError ? (
                <Text color="warning" variant="body-1">
                  Не удалось загрузить справочник товаров — попробуйте обновить страницу.
                </Text>
              ) : null}

              {form.items.length === 0 ? (
                <div className={styles.emptyItems} data-qa="stock-receipt-items-empty">
                  <span className={styles.emptyItemsIcon} aria-hidden>
                    <Plus width={24} height={24} />
                  </span>
                  <Text variant="subheader-2" as="h3" className={styles.emptyItemsTitle}>
                    Позиций пока нет
                  </Text>
                  <Text color="secondary" variant="body-2" className={styles.emptyItemsText}>
                    {readOnly
                      ? 'В приёмке нет позиций.'
                      : 'Добавьте товары, которые поступили по приёмке, чтобы указать количество и закупочную цену.'}
                  </Text>
                  {!readOnly ? (
                    <Button
                      type="button"
                      view="action"
                      onClick={addRow}
                      disabled={busy}
                      qa="stock-receipt-add-item"
                    >
                      <Button.Icon>
                        <Plus width={16} height={16} aria-hidden />
                      </Button.Icon>
                      Добавить позицию
                    </Button>
                  ) : null}
                </div>
              ) : (
                <>
                  <div className={styles.itemsHeader} aria-hidden>
                    <span>Товар *</span>
                    <span>SKU</span>
                    <span>Ед.</span>
                    <span>Количество *</span>
                    <span>Цена закупки без НДС *</span>
                    <span className={styles.headerAmount}>Сумма</span>
                    <span>НДС</span>
                    <span />
                  </div>

                  <div className={styles.itemsList}>
                    {form.items.map((row, index) => {
                      const pricing = receiptRowPricing(row);
                      const serial = hasSerialFields(row);
                      const qtyError = rowError(row.key, 'quantity');
                      const costError = rowError(row.key, 'unitCost');
                      const productError = rowError(row.key, 'productId');
                      const vatError = rowError(row.key, 'vatRate');
                      const seriesError = rowError(row.key, 'series');
                      const expiresError = rowError(row.key, 'expiresAt');
                      const removeDisabled = readOnly || busy;
                      const productFieldId = `stock-receipt-item-product-${row.key}`;
                      const skuFieldId = `stock-receipt-item-sku-${row.key}`;
                      const qtyFieldId = `stock-receipt-item-qty-${row.key}`;
                      const costFieldId = `stock-receipt-item-cost-${row.key}`;
                      const vatFieldId = `stock-receipt-item-vat-${row.key}`;
                      const seriesFieldId = `stock-receipt-item-series-${row.key}`;
                      const expiresFieldId = `stock-receipt-item-expires-${row.key}`;
                      return (
                        <div
                          key={row.key}
                          className={styles.itemRow}
                          data-qa={`stock-receipt-item-${index}`}
                        >
                          <div className={styles.cellProduct}>
                            <label className={styles.cellLabel} htmlFor={productFieldId}>
                              Товар *
                            </label>
                            <Select
                              id={productFieldId}
                              width="max"
                              filterable
                              placeholder="Выберите товар"
                              aria-label="Товар"
                              value={row.productId === '' ? [] : [row.productId]}
                              options={productOptionsForRow(row)}
                              onUpdate={(values) =>
                                selectProductForRow(row.key, values[0] ?? '')
                              }
                              loading={productsQuery.isLoading}
                              disabled={readOnly || busy}
                              validationState={productError ? 'invalid' : undefined}
                              errorMessage={productError}
                              qa={`stock-receipt-item-product-${index}`}
                            />
                            {!readOnly ? (
                              canCreateProduct ? (
                                <Button
                                  type="button"
                                  view="flat"
                                  size="s"
                                  className={styles.createProductButton}
                                  onClick={() => setProductTargetKey(row.key)}
                                  disabled={busy}
                                  qa="stock-receipt-create-product"
                                >
                                  <Button.Icon>
                                    <Plus width={14} height={14} aria-hidden />
                                  </Button.Icon>
                                  Создать товар
                                </Button>
                              ) : (
                                <Tooltip content="Нет прав на создание товара">
                                  <span className={styles.disabledWrap}>
                                    <Button
                                      type="button"
                                      view="flat"
                                      size="s"
                                      className={styles.createProductButton}
                                      disabled
                                      qa="stock-receipt-create-product"
                                    >
                                      <Button.Icon>
                                        <Plus width={14} height={14} aria-hidden />
                                      </Button.Icon>
                                      Создать товар
                                    </Button>
                                  </span>
                                </Tooltip>
                              )
                            ) : null}
                          </div>

                          <div className={styles.cell}>
                            <label className={styles.cellLabel} htmlFor={skuFieldId}>
                              SKU
                            </label>
                            <TextInput
                              id={skuFieldId}
                              className={styles.readonlyInput}
                              value={row.sku}
                              readOnly
                              placeholder="Из товара"
                              disabled={busy}
                              controlProps={{ 'aria-label': 'SKU' }}
                              qa={`stock-receipt-item-sku-${index}`}
                            />
                          </div>

                          <div className={styles.cellUnit}>
                            <span className={styles.cellLabel}>Ед.</span>
                            <span
                              className={styles.unitValue}
                              data-qa={`stock-receipt-item-unit-${index}`}
                            >
                              {row.unit || '—'}
                            </span>
                          </div>

                          <div
                            className={styles.cell}
                            data-qa={`stock-receipt-item-quantity-${index}`}
                          >
                            <label className={styles.cellLabel} htmlFor={qtyFieldId}>
                              Количество *
                            </label>
                            <TextInput
                              id={qtyFieldId}
                              value={row.quantity}
                              onUpdate={(value) =>
                                patchRow(row.key, { quantity: maskIntegerInput(value) })
                              }
                              readOnly={readOnly}
                              disabled={busy}
                              placeholder="0"
                              validationState={qtyError ? 'invalid' : undefined}
                              errorMessage={qtyError}
                              controlProps={{
                                inputMode: 'numeric',
                                pattern: '[0-9]*',
                                autoComplete: 'off',
                                'aria-label': 'Количество',
                              }}
                              qa={`stock-receipt-item-qty-${index}`}
                            />
                          </div>

                          <div className={styles.cell}>
                            <label className={styles.cellLabel} htmlFor={costFieldId}>
                              Цена закупки без НДС *
                            </label>
                            <MoneyInput
                              id={costFieldId}
                              value={row.unitCost}
                              onUpdate={(value) => patchRow(row.key, { unitCost: value })}
                              readOnly={readOnly}
                              disabled={busy}
                              placeholder="0,00"
                              validationState={costError ? 'invalid' : undefined}
                              errorMessage={costError}
                              controlProps={{ 'aria-label': 'Цена закупки без НДС' }}
                              qa={`stock-receipt-item-cost-${index}`}
                            />
                          </div>

                          <div className={`${styles.cell} ${styles.cellAmount}`}>
                            <span className={styles.cellLabel}>Сумма</span>
                            <span
                              className={styles.amountValue}
                              data-qa={`stock-receipt-item-amount-${index}`}
                            >
                              {pricing ? formatKopecks(pricing.amount) : '—'}
                            </span>
                          </div>

                          <div className={styles.cell}>
                            <label className={styles.cellLabel} htmlFor={vatFieldId}>
                              НДС
                            </label>
                            <Select
                              id={vatFieldId}
                              width="max"
                              aria-label="НДС"
                              value={[row.vatRate || 'none']}
                              options={vatOptionsForRate(row.vatRate).map((option) => ({
                                value: option.value,
                                content: option.label,
                              }))}
                              onUpdate={(values) =>
                                patchRow(row.key, { vatRate: values[0] ?? 'none' })
                              }
                              disabled={readOnly || busy}
                              validationState={vatError ? 'invalid' : undefined}
                              errorMessage={vatError}
                              qa={`stock-receipt-item-vat-${index}`}
                            />
                          </div>

                          <div className={styles.cellRemove}>
                            <Button
                              type="button"
                              view="flat"
                              size="m"
                              onClick={() => requestRemoveRow(row, index)}
                              disabled={removeDisabled}
                              aria-label={`Удалить позицию ${index + 1}`}
                              title="Удалить позицию"
                              qa={`stock-receipt-item-remove-${index}`}
                            >
                              <TrashBin width={16} height={16} aria-hidden />
                            </Button>
                          </div>

                          {serial ? (
                            <div className={styles.serialRow}>
                              <div className={styles.cell}>
                                <label className={styles.cellLabel} htmlFor={seriesFieldId}>
                                  Серия
                                </label>
                                <TextInput
                                  id={seriesFieldId}
                                  value={row.series}
                                  onUpdate={(value) => patchRow(row.key, { series: value })}
                                  readOnly={readOnly}
                                  disabled={busy}
                                  placeholder="Необязательно"
                                  validationState={seriesError ? 'invalid' : undefined}
                                  errorMessage={seriesError}
                                  controlProps={{
                                    maxLength: MAX_SERIES_LENGTH,
                                    'aria-label': 'Серия',
                                  }}
                                  qa={`stock-receipt-item-series-${index}`}
                                />
                              </div>
                              <div className={styles.cell}>
                                <label className={styles.cellLabel} htmlFor={expiresFieldId}>
                                  Годен до
                                </label>
                                <div
                                  className={styles.dateControl}
                                  data-qa={`stock-receipt-item-expires-${index}`}
                                >
                                  <DatePicker
                                    id={expiresFieldId}
                                    format={UI_DATE_FORMAT}
                                    value={fromApiDate(row.expiresAt)}
                                    onUpdate={(value) =>
                                      patchRow(row.key, {
                                        expiresAt: value ? toApiDate(value) : '',
                                      })
                                    }
                                    disabled={readOnly || busy}
                                  />
                                </div>
                                <FieldError message={expiresError} />
                              </div>
                            </div>
                          ) : null}
                        </div>
                      );
                    })}
                  </div>
                </>
              )}
            </div>
          </Card>

          <div className={styles.totalsSection}>
            <Card view="raised" className={styles.totalsCard}>
              <div
                className={styles.totals}
                data-qa="stock-receipt-totals"
                aria-live="polite"
                aria-atomic="true"
              >
                <div className={styles.totalsRow}>
                  <span>Позиций</span>
                  <span className={styles.totalValue}>{totals.positions}</span>
                </div>
                <div className={styles.totalsRow}>
                  <span>Общее количество</span>
                  <span className={styles.totalValue}>{totals.quantity}</span>
                </div>
                <div className={styles.totalsRow}>
                  <span>Сумма поставки</span>
                  <span className={styles.totalValue}>{formatKopecks(totals.amount)}</span>
                </div>
                <div className={styles.totalsRow}>
                  <span>НДС</span>
                  <span className={styles.totalValue}>{formatKopecks(totals.vat)}</span>
                </div>
                <div className={`${styles.totalsRow} ${styles.grandTotal}`}>
                  <span>Итого с НДС</span>
                  <span className={styles.totalValue}>{formatKopecks(totals.total)}</span>
                </div>
              </div>
            </Card>
          </div>
          </div>

          <div className={styles.documentsColumn}>
            <Card view="raised" className={styles.card}>
              <div className={styles.cardBody}>
                <Text variant="subheader-2" as="h2" className={styles.sectionTitle}>
                  Документы
                </Text>
                <StockReceiptFilesPanel
                  ref={filesRef}
                  receiptId={receiptId}
                  canManage={canManage}
                  readOnly={readOnly}
                />
              </div>
            </Card>
          </div>
          </div>

          <div className={styles.stickyActions} data-qa="stock-receipt-actions">
            {!readOnly ? (
              <>
                {receiptId !== null ? (
                  <Button
                    type="button"
                    view="outlined-danger"
                    onClick={() => setConfirmDeleteOpen(true)}
                    disabled={busy}
                    qa="stock-receipt-delete"
                  >
                    <Button.Icon>
                      <TrashBin width={16} height={16} aria-hidden />
                    </Button.Icon>
                    Удалить черновик
                  </Button>
                ) : (
                  <span className={styles.actionsHint}>
                    {dirty ? 'Есть несохранённые изменения' : 'Заполните данные приёмки'}
                  </span>
                )}
                <div className={styles.actionsRight}>
                  <Button
                    type="button"
                    view="normal"
                    onClick={() => requestLeave()}
                    disabled={busy}
                    qa="stock-receipt-cancel"
                  >
                    Отмена
                  </Button>
                  <Button
                    type="button"
                    view="outlined"
                    onClick={() => void handleSave()}
                    loading={savingAction === 'save'}
                    disabled={busy}
                    qa="stock-receipt-save"
                  >
                    Сохранить черновик
                  </Button>
                  {postDisabled ? (
                    <Tooltip content={postDisabledReason}>
                      <span className={styles.disabledWrap}>
                        <Button
                          type="button"
                          view="action"
                          onClick={requestPost}
                          loading={savingAction === 'post'}
                          disabled
                          qa="stock-receipt-post"
                        >
                          Провести приёмку
                        </Button>
                      </span>
                    </Tooltip>
                  ) : (
                    <Button
                      type="button"
                      view="action"
                      onClick={requestPost}
                      loading={savingAction === 'post'}
                      disabled={busy}
                      qa="stock-receipt-post"
                    >
                      Провести приёмку
                    </Button>
                  )}
                </div>
              </>
            ) : (
              <div className={styles.actionsRight}>
                <Button
                  type="button"
                  view="action"
                  onClick={() => requestLeave()}
                  qa="stock-receipt-cancel"
                >
                  К списку
                </Button>
              </div>
            )}
          </div>
          <div className={styles.bottomSpacer} aria-hidden />
        </div>
      </form>

      <ProductFormModal
        open={productTargetKey !== null}
        variant="offcanvas"
        initialSku={nextSkuQuery.data?.sku ?? null}
        zeroCostDefaults
        onClose={() => setProductTargetKey(null)}
        onCreated={handleProductCreated}
      />

      <ConfirmDialog
        open={duplicatePrompt !== null}
        title="Товар уже есть в приёмке"
        message={
          duplicatePrompt ? (
            <>
              Товар <b>{duplicatePrompt.product.name}</b> уже добавлен в другой позиции.
              Объединить количества в одну позицию или оставить отдельными строками?
            </>
          ) : (
            ''
          )
        }
        confirmLabel="Объединить"
        cancelLabel="Оставить отдельно"
        onConfirm={confirmDuplicateMerge}
        onClose={keepDuplicateSeparate}
      />

      <ConfirmDialog
        open={removeTarget !== null}
        title="Удалить позицию?"
        message={
          removeTarget
            ? `Позиция ${removeTarget.index + 1} содержит данные. Если удалить её сейчас, они будут потеряны.`
            : ''
        }
        confirmLabel="Удалить позицию"
        cancelLabel="Оставить"
        danger
        onConfirm={() => {
          if (removeTarget) removeRow(removeTarget.key);
        }}
        onClose={() => setRemoveTarget(null)}
      />

      <ConfirmDialog
        open={confirmPostOpen}
        title="Провести приёмку?"
        message={
          <>
            Провести приёмку{effectiveNumber.trim() ? ` №${effectiveNumber.trim()}` : ''} от{' '}
            {formatDateRu(form.date)} на склад «{warehouseName}»? Сумма поставки:{' '}
            <b>{formatKopecks(totals.amount)}</b>, НДС: <b>{formatKopecks(totals.vat)}</b>, итого:{' '}
            <b>{formatKopecks(totals.total)}</b>. После проведения документ нельзя изменить.
          </>
        }
        confirmLabel="Провести"
        cancelLabel="Отмена"
        loading={savingAction === 'post'}
        onConfirm={() => void handlePostConfirm()}
        onClose={() => {
          if (savingAction !== 'post') {
            setConfirmPostOpen(false);
            setPostPayload(null);
          }
        }}
      />

      <ConfirmDialog
        open={confirmLeaveOpen}
        title="Выйти без сохранения?"
        message="В приёмке есть несохранённые изменения. Если выйти сейчас, они будут потеряны."
        confirmLabel="Выйти"
        cancelLabel="Остаться"
        danger
        onConfirm={confirmLeave}
        onClose={() => setConfirmLeaveOpen(false)}
      />

      <ConfirmDialog
        open={confirmDeleteOpen}
        title="Удалить черновик приёмки?"
        message={
          <>
            Черновик приёмки <b>№{receiptInfo?.number ?? effectiveNumber}</b> будет удалён без
            возможности восстановления. Документы, прикреплённые к приёмке, также будут удалены.
          </>
        }
        confirmLabel="Удалить"
        cancelLabel="Отмена"
        danger
        loading={savingAction === 'delete'}
        onConfirm={() => void handleDelete()}
        onClose={() => {
          if (savingAction !== 'delete') setConfirmDeleteOpen(false);
        }}
      />
    </div>
  );
}
