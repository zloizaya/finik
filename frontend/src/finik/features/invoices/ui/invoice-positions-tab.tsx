/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Button, Select, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { ArrowDown, ArrowUp, FileText, Plus, TrashBin } from '@gravity-ui/icons';
import {
  invoiceDiscountPercent,
  invoiceItemFromApi,
  invoiceSubtotal,
  type Invoice,
  type InvoiceItem,
} from '../../../entities/invoice';
import type { Product } from '../../../entities/inventory';
import { ApiError } from '../../../shared/api/http-client';
import { formatKopecks, asKopecks } from '../../../shared/lib/money';
import { useDebouncedValue } from '../../../shared/lib/use-debounced-value';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { ConfirmDialog, ErrorState, MoneyInput } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useProductsQuery } from '../../inventory/api/inventory-api';
import { useDealItemsQuery } from '../../deals/api/deals-api';
import {
  useInvoiceItemsQuery,
  useReplaceInvoiceItemsMutation,
  useUpdateInvoiceMutation,
} from '../api/invoices-api';
import {
  VAT_RATE_PRESETS,
  calculateDraftPreview,
  calculateManualInvoicePreview,
  createEmptyDraftLine,
  draftLineFromProduct,
  draftLineFromServerItem,
  draftLineToApiPayload,
  hasLineErrors,
  parseDiscountInputForPreview,
  validateInvoiceDiscountInput,
  validateInvoiceLineDraft,
  type InvoiceLineDraft,
  type InvoiceLineDraftErrors,
} from '../model/invoice-totals';
import { draftLineFromDealItem, invoiceDraftRowStats } from '../model/invoice-positions-model';
import type { InvoiceDraftPreview } from '../model/invoice-detail-model';
import styles from './invoice-positions-tab.module.css';

interface InvoicePositionsTabProps {
  invoice: Invoice;
  canEdit: boolean;
  readOnlyReason?: string | null;
  onDirtyChange?: (dirty: boolean) => void;
  onDraftPreviewChange?: (preview: InvoiceDraftPreview | null) => void;
}

const VAT_EXTRA_OPTIONS = VAT_RATE_PRESETS;

function serializeLines(lines: readonly InvoiceLineDraft[]): string {
  return JSON.stringify(
    lines.map((line) => ({
      productId: line.productId,
      name: line.name,
      unit: line.unit,
      quantity: line.quantity,
      priceInput: line.priceInput,
      vatRate: line.vatRate,
      discountPercentInput: line.discountPercentInput,
    })),
  );
}

function vatOptions(rate: number | null): Array<{ value: string; content: string }> {
  const options = [...VAT_EXTRA_OPTIONS];
  if (rate !== null && !['', '0', '10', '20'].includes(String(rate))) {
    options.push({ value: String(rate), content: `НДС ${rate}%` });
  }
  return options;
}

function vatLabel(rate: number | null): string {
  return rate === null ? 'Без НДС' : `${rate}%`;
}

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    const details = Object.values(error.errorData ?? {}).flat();
    if (details.length > 0) return `${error.message}: ${details.join('; ')}`;
    return error.message;
  }
  if (error instanceof Error) return error.message;
  return 'Не удалось сохранить позиции';
}

function CatalogProductSelect({ onSelect }: { onSelect: (product: Product) => void }) {
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search, 300);
  const term = debouncedSearch.trim();
  const effectiveSearch = term.length >= 2 ? term : undefined;
  const productsQuery = useProductsQuery(
    { search: effectiveSearch, isActive: true },
    1,
    30,
    effectiveSearch !== undefined,
  );
  const products = productsQuery.data?.items ?? [];

  return (
    <Select
      value={[]}
      placeholder="Добавить из каталога"
      width={260}
      filterable
      filter={search}
      onFilterChange={setSearch}
      filterOption={() => true}
      loading={productsQuery.isLoading || productsQuery.isFetching}
      options={products.map((product) => ({
        value: String(product.id),
        content: `${product.sku} · ${product.name} · ${product.unit}`,
        text: `${product.sku} ${product.name}`,
      }))}
      onUpdate={(values) => {
        const selected = values[0];
        if (!selected) return;
        const product = products.find((candidate) => String(candidate.id) === selected);
        if (product) {
          onSelect(product);
          setSearch('');
        }
      }}
      renderEmptyOptions={() => {
        if (productsQuery.isLoading) return <span>Загрузка…</span>;
        if (productsQuery.isError) return <span>Не удалось загрузить каталог</span>;
        if (effectiveSearch === undefined) return <span>Введите минимум 2 символа</span>;
        return <span>Товары не найдены</span>;
      }}
      qa="invoice-item-product"
      aria-label="Добавить позицию из каталога товаров"
    />
  );
}

function FieldError({ message }: { message?: string }) {
  if (!message) return null;
  return (
    <span className={styles.fieldError} role="alert">
      {message}
    </span>
  );
}

/** Секция позиций счёта: строки, скидки, НДС, живой пересчёт и сохранение через PUT. */
export function InvoicePositionsTab({
  invoice,
  canEdit,
  readOnlyReason,
  onDirtyChange,
  onDraftPreviewChange,
}: InvoicePositionsTabProps) {
  const canViewItems = usePermission(PERMISSIONS.invoiceItemIndex);
  const itemsQuery = useInvoiceItemsQuery(invoice.id, {
    enabled: canViewItems,
    silentForbidden: true,
  });
  const replaceItemsMutation = useReplaceInvoiceItemsMutation(invoice.id);
  const updateInvoiceMutation = useUpdateInvoiceMutation();
  const inventoryEnabled = useModuleEnabled('inventory');
  const canReadProducts = usePermission(PERMISSIONS.productRead);
  const canCatalog = inventoryEnabled && canReadProducts;

  const [lines, setLines] = useState<InvoiceLineDraft[]>([]);
  const [invoiceDiscountInput, setInvoiceDiscountInput] = useState(
    String(invoiceDiscountPercent(invoice)),
  );
  const [baseline, setBaseline] = useState<{ lines: string; discount: string }>({
    lines: '[]',
    discount: String(invoiceDiscountPercent(invoice)),
  });
  const [synced, setSynced] = useState(false);
  const [forcedDirty, setForcedDirty] = useState(false);
  const [attemptedSave, setAttemptedSave] = useState(false);
  const [touched, setTouched] = useState<Set<string>>(new Set());
  const [saveError, setSaveError] = useState<string | null>(null);
  const [pendingDelete, setPendingDelete] = useState<InvoiceLineDraft | null>(null);
  const [dealDialogOpen, setDealDialogOpen] = useState(false);
  const keyCounter = useRef(0);
  const nextKey = useCallback(() => {
    keyCounter.current += 1;
    return `new-${Date.now()}-${keyCounter.current}`;
  }, []);

  const dealId = invoice.dealId ?? null;
  const dealItemsQuery = useDealItemsQuery(dealId, {
    enabled: canEdit && dealId !== null && dealDialogOpen,
  });

  const dirty =
    synced &&
    (forcedDirty ||
      serializeLines(lines) !== baseline.lines ||
      invoiceDiscountInput.trim() !== baseline.discount);
  const dirtyRef = useRef(dirty);
  useEffect(() => {
    dirtyRef.current = dirty;
  }, [dirty]);

  // Синхронизация черновика с сервером, пока пользователь не начал правки.
  useEffect(() => {
    if (!itemsQuery.data) return;
    if (dirtyRef.current) return;
    const serverLines = itemsQuery.data.map((item) => draftLineFromServerItem(item));
    const serverDiscount = String(invoiceDiscountPercent(invoice));
    setLines(serverLines);
    setInvoiceDiscountInput(serverDiscount);
    setBaseline({ lines: serializeLines(serverLines), discount: serverDiscount });
    setSynced(true);
    setForcedDirty(false);
    setAttemptedSave(false);
    setTouched(new Set());
    setSaveError(null);
  }, [itemsQuery.data, invoice]);

  useEffect(() => {
    onDirtyChange?.(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => {
    return () => onDirtyChange?.(false);
  }, [onDirtyChange]);

  useEffect(() => {
    if (!dirty) return undefined;
    const handler = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', handler);
    return () => window.removeEventListener('beforeunload', handler);
  }, [dirty]);

  const serverSubtotal = invoiceSubtotal(invoice);
  const preview = useMemo(
    () => calculateDraftPreview(lines, invoiceDiscountInput),
    [lines, invoiceDiscountInput],
  );
  const serverHasLines = (itemsQuery.data?.length ?? 0) > 0;
  const manualMode = lines.length === 0 && !serverHasLines;
  const manualPreview = useMemo(
    () =>
      manualMode
        ? calculateManualInvoicePreview(
            serverSubtotal,
            parseDiscountInputForPreview(invoiceDiscountInput),
          )
        : null,
    [manualMode, serverSubtotal, invoiceDiscountInput],
  );
  const activePreview = manualPreview ?? preview;

  useEffect(() => {
    onDraftPreviewChange?.(
      dirty
        ? {
            subtotal: activePreview.subtotal,
            lineDiscountAmount: activePreview.lineDiscountAmount,
            invoiceDiscountAmount: activePreview.invoiceDiscountAmount,
            vatAmount: activePreview.vatAmount,
            totalAmount: activePreview.totalAmount,
          }
        : null,
    );
  }, [dirty, activePreview, onDraftPreviewChange]);

  useEffect(() => {
    return () => onDraftPreviewChange?.(null);
  }, [onDraftPreviewChange]);

  const lineErrors = useMemo(() => lines.map(validateInvoiceLineDraft), [lines]);
  const discountError = validateInvoiceDiscountInput(invoiceDiscountInput);
  const draftStats = useMemo(() => invoiceDraftRowStats(lines), [lines]);

  const total = activePreview.totalAmount;
  const subtotal = activePreview.subtotal;
  const lineDiscount = activePreview.lineDiscountAmount;
  const invoiceDiscount = activePreview.invoiceDiscountAmount;
  const vatAmount = activePreview.vatAmount;
  const paidAmount = invoice.paidAmount;
  const remainingAmount = asKopecks(Math.max(0, total - paidAmount));

  const belowPaid = total < paidAmount;
  const pending = replaceItemsMutation.isPending || updateInvoiceMutation.isPending;
  const currency = invoice.currency;

  const updateLine = (key: string, patch: Partial<InvoiceLineDraft>) => {
    setLines((previous) =>
      previous.map((line) => (line.key === key ? { ...line, ...patch } : line)),
    );
    setSaveError(null);
  };

  const markTouched = (key: string, field: string) => {
    setTouched((previous) => {
      const next = new Set(previous);
      next.add(`${key}:${field}`);
      return next;
    });
  };

  const fieldError = (
    key: string,
    field: keyof InvoiceLineDraftErrors,
    error?: string,
  ): string | undefined => {
    if (!error) return undefined;
    if (!attemptedSave && !touched.has(`${key}:${field}`)) return undefined;
    return error;
  };

  const addManualLine = () => {
    setLines((previous) => [...previous, createEmptyDraftLine(nextKey())]);
    setSaveError(null);
  };

  const addProductLine = (product: Product) => {
    setLines((previous) => [...previous, draftLineFromProduct(product, nextKey())]);
    setSaveError(null);
  };

  const removeLine = (key: string) => {
    setLines((previous) => previous.filter((line) => line.key !== key));
    setTouched((previous) => {
      const next = new Set(previous);
      for (const item of next) {
        if (item.startsWith(`${key}:`)) next.delete(item);
      }
      return next;
    });
    setPendingDelete(null);
    setSaveError(null);
  };

  const moveLine = (index: number, delta: number) => {
    setLines((previous) => {
      const target = index + delta;
      if (target < 0 || target >= previous.length) return previous;
      const next = [...previous];
      const [moved] = next.splice(index, 1);
      next.splice(target, 0, moved);
      return next;
    });
    setSaveError(null);
  };

  const discardChanges = () => {
    const serverLines = (itemsQuery.data ?? []).map((item) => draftLineFromServerItem(item));
    const serverDiscount = String(invoiceDiscountPercent(invoice));
    setLines(serverLines);
    setInvoiceDiscountInput(serverDiscount);
    setBaseline({ lines: serializeLines(serverLines), discount: serverDiscount });
    setForcedDirty(false);
    setAttemptedSave(false);
    setTouched(new Set());
    setSaveError(null);
    setPendingDelete(null);
  };

  const confirmDealLoad = () => {
    const dealItems = dealItemsQuery.data ?? [];
    if (dealItemsQuery.isLoading || dealItemsQuery.isError) return;
    if (dealItems.length === 0) {
      setDealDialogOpen(false);
      return;
    }
    setLines(dealItems.map((item) => draftLineFromDealItem(item, nextKey())));
    setForcedDirty(true);
    setAttemptedSave(false);
    setTouched(new Set());
    setSaveError(null);
    setDealDialogOpen(false);
  };

  const handleSave = async () => {
    setAttemptedSave(true);
    setSaveError(null);
    setTouched((previous) => {
      const next = new Set(previous);
      for (const line of lines) {
        for (const field of ['name', 'unit', 'quantity', 'price', 'vatRate', 'discountPercent']) {
          next.add(`${line.key}:${field}`);
        }
      }
      next.add('invoice:discount');
      return next;
    });

    if (lineErrors.some(hasLineErrors) || discountError !== null) return;
    if (belowPaid) {
      setSaveError(
        `Итого (${formatKopecks(asKopecks(total), currency)}) меньше оплаченной суммы (${formatKopecks(invoice.paidAmount, currency)}). Уменьшите скидку или измените позиции.`,
      );
      return;
    }

    const nextDiscount = Number(invoiceDiscountInput.trim());
    const itemsChanged = forcedDirty || serializeLines(lines) !== baseline.lines;
    const discountChanged = invoiceDiscountInput.trim() !== baseline.discount;
    if (!itemsChanged && !discountChanged) return;

    try {
      if (discountChanged) {
        await updateInvoiceMutation.mutateAsync({
          id: invoice.id,
          payload: { discountPercent: nextDiscount },
        });
      }
      let savedItems: InvoiceItem[] | null = null;
      if (itemsChanged) {
        const response = await replaceItemsMutation.mutateAsync({
          items: lines.map((line, index) => draftLineToApiPayload(line, index * 10)),
        });
        if (Array.isArray(response)) {
          savedItems = response.map(invoiceItemFromApi);
        }
      }
      const nextLines = savedItems
        ? savedItems.map((item) => draftLineFromServerItem(item))
        : lines;
      const nextDiscountValue = invoiceDiscountInput.trim();
      if (savedItems) setLines(nextLines);
      setBaseline({ lines: serializeLines(nextLines), discount: nextDiscountValue });
      setForcedDirty(false);
      setAttemptedSave(false);
      setTouched(new Set());
      notifySuccess(
        'Позиции счёта сохранены',
        `Итого: ${formatKopecks(asKopecks(total), currency)}`,
      );
    } catch (error) {
      const message = errorMessage(error);
      setSaveError(message);
      notifyError('Не удалось сохранить позиции', message);
    }
  };

  if (!canViewItems) {
    return (
      <section className={styles.section} data-qa="invoice-positions-tab">
        <div className={styles.readOnlyHint} role="note">
          Нет доступа к позициям счёта.
        </div>
      </section>
    );
  }

  if (itemsQuery.isLoading || (itemsQuery.data !== undefined && !synced)) {
    return (
      <section className={styles.section} data-qa="invoice-positions-tab">
        <TableSkeleton rows={4} columns={7} label="Загрузка позиций счёта" />
      </section>
    );
  }

  if (itemsQuery.isError) {
    return (
      <section className={styles.section} data-qa="invoice-positions-tab">
        <ErrorState
          message={`Не удалось загрузить позиции: ${itemsQuery.error.message}`}
          onRetry={() => void itemsQuery.refetch()}
        />
      </section>
    );
  }

  const discountErrorVisible = discountError
    ? attemptedSave || touched.has('invoice:discount')
    : false;

  return (
    <section
      className={styles.section}
      aria-labelledby="invoice-positions-title"
      data-qa="invoice-positions-tab"
    >
      <header className={styles.header}>
        <div className={styles.headerTitle}>
          <h2 id="invoice-positions-title" className={styles.title}>
            Позиции
          </h2>
          <span className={styles.count} data-qa="invoice-positions-count">
            Позиций: {draftStats.positions} · Единиц: {draftStats.unitsText}
          </span>
        </div>

        {canEdit ? (
          <div className={styles.headerActions}>
            {lines.length > 0 ? (
              <Button view="outlined" onClick={addManualLine} qa="invoice-item-add">
                <Plus width={16} height={16} aria-hidden />
                Добавить позицию
              </Button>
            ) : null}
            {canCatalog ? <CatalogProductSelect onSelect={addProductLine} /> : null}
            {dealId !== null ? (
              <Button
                view="outlined"
                onClick={() => setDealDialogOpen(true)}
                qa="invoice-deal-load-button"
              >
                Загрузить из сделки
              </Button>
            ) : null}
            {dirty ? (
              <>
                <Button
                  view="outlined"
                  onClick={discardChanges}
                  disabled={pending}
                  qa="invoice-items-discard"
                >
                  Отменить
                </Button>
                <Button
                  view="action"
                  onClick={() => void handleSave()}
                  loading={pending}
                  disabled={!synced || pending}
                  qa="invoice-items-save"
                >
                  Сохранить
                </Button>
              </>
            ) : null}
          </div>
        ) : null}
      </header>

      {!canEdit ? (
        <div className={styles.readOnlyHint} role="note" data-qa="invoice-positions-readonly">
          {readOnlyReason ?? 'Редактирование позиций недоступно.'}
        </div>
      ) : null}

      <div className={styles.layout}>
        <div className={styles.editor}>
          {lines.length === 0 ? (
            <div className={styles.empty} role="status" data-qa="invoice-items-empty">
              <span className={styles.emptyIcon} aria-hidden>
                <FileText width={28} height={28} />
              </span>
              <h3 className={styles.emptyTitle}>Позиций пока нет</h3>
              <p className={styles.emptyDescription}>
                Добавьте товар или услугу вручную или выберите из каталога — суммы, скидки и НДС
                пересчитаются автоматически.
              </p>
              {canEdit ? (
                <div className={styles.emptyActions}>
                  <Button view="action" onClick={addManualLine} qa="invoice-items-empty-add">
                    <Plus width={16} height={16} aria-hidden />
                    Добавить позицию
                  </Button>
                </div>
              ) : null}
            </div>
          ) : (
            <div className={styles.tableScroll}>
              <table className={styles.table} data-qa="invoice-items-table">
                <caption className={styles.srOnly}>Позиции счёта</caption>
                <thead>
                  <tr>
                    <th scope="col" className={styles.colName}>
                      Товар/услуга
                    </th>
                    <th scope="col" className={styles.colNumeric}>
                      Количество
                    </th>
                    <th scope="col" className={styles.colNumeric}>
                      Цена
                    </th>
                    <th scope="col" className={styles.colNumeric}>
                      Скидка
                    </th>
                    <th scope="col">НДС</th>
                    <th scope="col" className={styles.colNumeric}>
                      Сумма
                    </th>
                    {canEdit ? (
                      <th scope="col" className={styles.colActions}>
                        <span className={styles.srOnly}>Действия</span>
                      </th>
                    ) : null}
                  </tr>
                </thead>
                <tbody>
                  {lines.map((line, index) => {
                    const previewLine = preview.lines[index];
                    const errors = lineErrors[index] ?? {};
                    const amount = previewLine?.amount ?? 0;
                    const tooltip = previewLine
                      ? `Подытог ${formatKopecks(previewLine.subtotal, currency)} · скидка позиции ${formatKopecks(previewLine.discountAmount, currency)} · скидка счёта ${formatKopecks(previewLine.allocatedDiscount, currency)} · НДС ${formatKopecks(previewLine.vatAmount, currency)}`
                      : undefined;
                    return (
                      <tr key={line.key} data-qa={`invoice-item-row-${index}`}>
                        <td className={styles.colName}>
                          <div className={styles.nameCell}>
                            <span className={styles.index} aria-hidden>
                              {index + 1}
                            </span>
                            {canEdit ? (
                              <div className={styles.controlWrap}>
                                <TextInput
                                  size="s"
                                  value={line.name}
                                  onUpdate={(value) => updateLine(line.key, { name: value })}
                                  onBlur={() => markTouched(line.key, 'name')}
                                  placeholder="Наименование товара или услуги"
                                  aria-label={`Наименование позиции ${index + 1}`}
                                  validationState={
                                    fieldError(line.key, 'name', errors.name) ? 'invalid' : undefined
                                  }
                                  qa={`invoice-item-name-${index}`}
                                />
                                <FieldError message={fieldError(line.key, 'name', errors.name)} />
                              </div>
                            ) : (
                              <span className={styles.readValue}>{line.name || '—'}</span>
                            )}
                          </div>
                        </td>
                        <td className={styles.colNumeric}>
                          {canEdit ? (
                            <div className={styles.quantityCell}>
                              <div className={styles.controlWrap}>
                                <TextInput
                                  size="s"
                                  value={line.quantity}
                                  onUpdate={(value) => updateLine(line.key, { quantity: value })}
                                  onBlur={() => markTouched(line.key, 'quantity')}
                                  controlProps={{
                                    inputMode: 'decimal',
                                    'aria-label': `Количество позиции ${index + 1}`,
                                  }}
                                  validationState={
                                    fieldError(line.key, 'quantity', errors.quantity)
                                      ? 'invalid'
                                      : undefined
                                  }
                                  qa={`invoice-item-quantity-${index}`}
                                  className={styles.qtyInput}
                                />
                                <FieldError
                                  message={fieldError(line.key, 'quantity', errors.quantity)}
                                />
                              </div>
                              <div className={styles.controlWrap}>
                                <TextInput
                                  size="s"
                                  value={line.unit}
                                  onUpdate={(value) => updateLine(line.key, { unit: value })}
                                  onBlur={() => markTouched(line.key, 'unit')}
                                  aria-label={`Единица позиции ${index + 1}`}
                                  validationState={
                                    fieldError(line.key, 'unit', errors.unit)
                                      ? 'invalid'
                                      : undefined
                                  }
                                  qa={`invoice-item-unit-${index}`}
                                  className={styles.unitInput}
                                />
                                <FieldError message={fieldError(line.key, 'unit', errors.unit)} />
                              </div>
                            </div>
                          ) : (
                            <span className={styles.numeric}>
                              {line.quantity} {line.unit}
                            </span>
                          )}
                        </td>
                        <td className={styles.colNumeric}>
                          {canEdit ? (
                            <div className={styles.controlWrap}>
                              <MoneyInput
                                size="s"
                                value={line.priceInput}
                                onUpdate={(value) => updateLine(line.key, { priceInput: value })}
                                onBlur={() => markTouched(line.key, 'price')}
                                currency={currency}
                                align="end"
                                aria-label={`Цена позиции ${index + 1}`}
                                validationState={
                                  fieldError(line.key, 'price', errors.price) ? 'invalid' : undefined
                                }
                                qa={`invoice-item-price-${index}`}
                                className={styles.priceInput}
                              />
                              <FieldError message={fieldError(line.key, 'price', errors.price)} />
                            </div>
                          ) : (
                            <span className={styles.numeric}>
                              {formatKopecks(asKopecks(previewLine?.price ?? 0), currency)}
                            </span>
                          )}
                        </td>
                        <td className={styles.colNumeric}>
                          {canEdit ? (
                            <div className={styles.controlWrap}>
                              <TextInput
                                size="s"
                                value={line.discountPercentInput}
                                onUpdate={(value) =>
                                  updateLine(line.key, { discountPercentInput: value })
                                }
                                onBlur={() => markTouched(line.key, 'discountPercent')}
                                controlProps={{
                                  inputMode: 'numeric',
                                  'aria-label': `Скидка позиции ${index + 1}, %`,
                                }}
                                endContent={<span aria-hidden>%</span>}
                                validationState={
                                  fieldError(line.key, 'discountPercent', errors.discountPercent)
                                    ? 'invalid'
                                    : undefined
                                }
                                qa={`invoice-item-discount-${index}`}
                                className={styles.discountInput}
                              />
                              <FieldError
                                message={fieldError(
                                  line.key,
                                  'discountPercent',
                                  errors.discountPercent,
                                )}
                              />
                            </div>
                          ) : (
                            <span className={styles.numeric}>
                              {previewLine?.discountPercent ?? 0}%
                            </span>
                          )}
                        </td>
                        <td>
                          {canEdit ? (
                            <div className={styles.controlWrap}>
                              <Select
                                size="s"
                                value={line.vatRate === null ? [''] : [String(line.vatRate)]}
                                options={vatOptions(line.vatRate)}
                                onUpdate={(values) => {
                                  const value = values[0] ?? '';
                                  updateLine(line.key, {
                                    vatRate: value === '' ? null : Number(value),
                                  });
                                  markTouched(line.key, 'vatRate');
                                }}
                                width={116}
                                validationState={
                                  fieldError(line.key, 'vatRate', errors.vatRate)
                                    ? 'invalid'
                                    : undefined
                                }
                                aria-label={`Ставка НДС позиции ${index + 1}`}
                                qa={`invoice-item-vat-${index}`}
                              />
                              <FieldError message={fieldError(line.key, 'vatRate', errors.vatRate)} />
                            </div>
                          ) : (
                            <span>{vatLabel(line.vatRate)}</span>
                          )}
                        </td>
                        <td className={styles.colNumeric}>
                          {tooltip ? (
                            <Tooltip content={tooltip} placement="top" openDelay={300}>
                              <span className={styles.amount} data-qa={`invoice-item-amount-${index}`}>
                                {formatKopecks(asKopecks(amount), currency)}
                              </span>
                            </Tooltip>
                          ) : (
                            <span className={styles.amount}>—</span>
                          )}
                        </td>
                        {canEdit ? (
                          <td className={styles.colActions}>
                            <div className={styles.rowActions}>
                              <Button
                                view="flat"
                                size="s"
                                disabled={index === 0}
                                onClick={() => moveLine(index, -1)}
                                aria-label={`Переместить позицию ${index + 1} выше`}
                                qa={`invoice-item-up-${index}`}
                              >
                                <ArrowUp width={14} height={14} aria-hidden />
                              </Button>
                              <Button
                                view="flat"
                                size="s"
                                disabled={index === lines.length - 1}
                                onClick={() => moveLine(index, 1)}
                                aria-label={`Переместить позицию ${index + 1} ниже`}
                                qa={`invoice-item-down-${index}`}
                              >
                                <ArrowDown width={14} height={14} aria-hidden />
                              </Button>
                              <Button
                                view="flat-danger"
                                size="s"
                                onClick={() => setPendingDelete(line)}
                                aria-label={`Удалить позицию ${index + 1}`}
                                qa={`invoice-item-delete-${index}`}
                              >
                                <TrashBin width={14} height={14} aria-hidden />
                              </Button>
                            </div>
                          </td>
                        ) : null}
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>

        <aside className={styles.totals} aria-label="Итоги счёта" data-qa="invoice-totals-panel">
          <h3 className={styles.totalsTitle}>Итоги</h3>
          <dl className={styles.totalsList}>
            <div className={styles.totalsRow}>
              <dt>Подытог</dt>
              <dd className={styles.numeric} data-qa="invoice-totals-subtotal">
                {formatKopecks(subtotal, currency)}
              </dd>
            </div>
            <div className={styles.totalsRow}>
              <dt>Скидка по позициям</dt>
              <dd className={styles.numeric} data-qa="invoice-totals-line-discount">
                {lineDiscount > 0
                  ? `−${formatKopecks(lineDiscount, currency)}`
                  : formatKopecks(asKopecks(0), currency)}
              </dd>
            </div>
            <div className={styles.totalsRowDiscount}>
              <dt>
                <label className={styles.discountLabel} htmlFor="invoice-discount-percent">
                  Скидка на счёт
                </label>
              </dt>
              <dd className={styles.discountControl}>
                {canEdit ? (
                  <TextInput
                    id="invoice-discount-percent"
                    size="s"
                    value={invoiceDiscountInput}
                    onUpdate={(value) => {
                      setInvoiceDiscountInput(value);
                      setSaveError(null);
                    }}
                    onBlur={() => markTouched('invoice', 'discount')}
                    controlProps={{ inputMode: 'numeric' }}
                    endContent={<span aria-hidden>%</span>}
                    validationState={discountErrorVisible ? 'invalid' : undefined}
                    aria-label="Скидка на счёт, %"
                    qa="invoice-discount-percent"
                    className={styles.discountPercentInput}
                  />
                ) : (
                  <span>{invoiceDiscountInput || '0'}%</span>
                )}
                <span className={styles.numeric} data-qa="invoice-totals-invoice-discount">
                  {invoiceDiscount > 0
                    ? `−${formatKopecks(invoiceDiscount, currency)}`
                    : formatKopecks(asKopecks(0), currency)}
                </span>
              </dd>
            </div>
            {discountErrorVisible && discountError ? (
              <div className={styles.totalsError} role="alert">
                {discountError}
              </div>
            ) : null}
            <div className={styles.totalsRow}>
              <dt>НДС</dt>
              <dd className={styles.numeric} data-qa="invoice-totals-vat">
                {formatKopecks(vatAmount, currency)}
              </dd>
            </div>
            <div className={styles.totalRow}>
              <dt>Итого</dt>
              <dd className={styles.numeric} data-qa="invoice-totals-total">
                {formatKopecks(total, currency)}
              </dd>
            </div>
          </dl>

          <div className={styles.totalsMeta}>
            <div>
              <Text variant="caption-2" color="secondary">
                Оплачено
              </Text>
              <span className={styles.numeric} data-qa="invoice-totals-paid">
                {formatKopecks(paidAmount, currency)}
              </span>
            </div>
            <div>
              <Text variant="caption-2" color="secondary">
                Остаток
              </Text>
              <span
                className={belowPaid ? `${styles.numeric} ${styles.remainingDanger}` : styles.numeric}
                data-qa="invoice-totals-remaining"
              >
                {formatKopecks(remainingAmount, currency)}
              </span>
            </div>
          </div>

          {belowPaid ? (
            <div className={styles.alert} role="alert" data-qa="invoice-totals-below-paid">
              Итого меньше оплаченной суммы ({formatKopecks(paidAmount, currency)}). Уменьшите
              скидку или измените позиции.
            </div>
          ) : null}
          {saveError ? (
            <div className={styles.alert} role="alert" data-qa="invoice-items-error">
              {saveError}
            </div>
          ) : null}
        </aside>
      </div>

      <ConfirmDialog
        open={pendingDelete !== null}
        title="Удалить позицию?"
        message={
          <>
            Позиция «{pendingDelete?.name.trim() || 'без названия'}» будет убрана из черновика.
            Изменения применятся после нажатия «Сохранить».
          </>
        }
        confirmLabel="Удалить"
        danger
        onConfirm={() => {
          if (pendingDelete) removeLine(pendingDelete.key);
        }}
        onClose={() => setPendingDelete(null)}
        qa="invoice-item-delete-dialog"
      />

      <ConfirmDialog
        open={dealDialogOpen}
        title="Загрузить позиции из сделки?"
        message={
          dealItemsQuery.isLoading || (dealItemsQuery.isFetching && dealItemsQuery.data === undefined) ? (
            'Загружаем позиции сделки…'
          ) : dealItemsQuery.isError ? (
            <div className={styles.dealDialogError}>
              <span>
                Не удалось загрузить позиции сделки: {dealItemsQuery.error.message}
              </span>
              <Button
                view="flat"
                size="s"
                onClick={() => void dealItemsQuery.refetch()}
                qa="invoice-deal-items-retry"
              >
                Повторить
              </Button>
            </div>
          ) : (dealItemsQuery.data?.length ?? 0) === 0 ? (
            'В сделке нет позиций для загрузки.'
          ) : (
            <>
              Текущие позиции счёта будут заменены позициями сделки{' '}
              {dealId !== null ? `№ ${dealId}` : ''} ({dealItemsQuery.data?.length ?? 0} поз.).
              Черновик не сохранится автоматически — проверьте состав и нажмите «Сохранить».
            </>
          )
        }
        confirmLabel="Загрузить"
        onConfirm={confirmDealLoad}
        onClose={() => setDealDialogOpen(false)}
        qa="invoice-deal-items-dialog"
      />
    </section>
  );
}
