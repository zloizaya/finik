'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Button, Select, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Plus, TrashBin } from '@gravity-ui/icons';
import type { CurrencyCode } from '../../../entities/currency';
import type { DealItem } from '../../../entities/deal';
import type { Product } from '../../../entities/inventory';
import { errorToMessage } from '../../../shared/lib/form';
import { asKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MEDIA_MOBILE, useMediaQuery } from '../../../shared/lib/use-media-query';
import { ConfirmDialog, ErrorState, MoneyInput } from '../../../shared/ui';
import { TableSkeleton } from '../../../shared/ui/data-table';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useAllProductsQuery } from '../../inventory/api/inventory-api';
import {
  useDealItemsQuery,
  useReplaceDealItemsMutation,
} from '../api/deals-api';
import {
  calculateDealItemsTotals,
  createEmptyDealItemDraft,
  dealVatLabel,
  dealVatOptions,
  draftFromDealItem,
  draftFromProduct,
  draftToDealItemPayload,
  hasDealItemErrors,
  serializeDealItemDrafts,
  validateDealItemDraft,
  type DealItemDraft,
  type DealItemDraftErrors,
} from '../lib/deal-items';
import { dealMinorUnits, formatDealAmount } from './deal-money';
import { DealEmptyState } from './deal-empty-state';
import styles from './deal-detail.module.css';

interface Props {
  dealId: number;
  currency: string;
  dealAmount: number;
  canManage: boolean;
  currencyCodes?: CurrencyCode[];
  minorUnits?: number;
  onDirtyChange?: (dirty: boolean) => void;
}

function FieldError({ message, qa }: { message?: string; qa?: string }) {
  if (!message) return null;
  return (
    <span className={styles.fieldError} role="alert" data-qa={qa}>
      {message}
    </span>
  );
}

function CatalogProductSelect({
  onSelect,
  enabled,
}: {
  onSelect: (product: Product) => void;
  enabled: boolean;
}) {
  const productsQuery = useAllProductsQuery({ isActive: true }, enabled);
  const products = productsQuery.data ?? [];

  return (
    <Select
      value={[]}
      placeholder="Добавить из справочника"
      width={260}
      loading={productsQuery.isLoading}
      disabled={!enabled || productsQuery.isError}
      options={products.map((product) => ({
        value: String(product.id),
        content: `${product.sku} · ${product.name}`,
      }))}
      onUpdate={(values) => {
        const selected = values[0];
        if (!selected) return;
        const product = products.find((candidate) => String(candidate.id) === selected);
        if (product) onSelect(product);
      }}
      renderEmptyOptions={() => (
        <span>{productsQuery.isError ? 'Не удалось загрузить каталог' : 'Товары не найдены'}</span>
      )}
      aria-label="Добавить товар из справочника"
      qa="deal-item-product"
    />
  );
}

/** Вкладка «Товары»: позиции со скидками, черновик и атомарное сохранение через PUT. */
export function DealItemsTab({
  dealId,
  currency,
  dealAmount,
  canManage,
  currencyCodes,
  minorUnits = dealMinorUnits(currency, currencyCodes),
  onDirtyChange,
}: Props) {
  const itemsQuery = useDealItemsQuery(dealId);
  const replaceMutation = useReplaceDealItemsMutation(dealId);
  const inventoryEnabled = useModuleEnabled('inventory');
  const isMobile = useMediaQuery(MEDIA_MOBILE);

  const [lines, setLines] = useState<DealItemDraft[]>([]);
  const [baseline, setBaseline] = useState('[]');
  const [synced, setSynced] = useState(false);
  const [attemptedSave, setAttemptedSave] = useState(false);
  const [touched, setTouched] = useState<Set<string>>(new Set());
  const [saveError, setSaveError] = useState<string | null>(null);
  const [pendingDelete, setPendingDelete] = useState<DealItemDraft | null>(null);
  const keyCounter = useRef(0);

  const nextKey = useCallback(() => {
    keyCounter.current += 1;
    return `new-${Date.now()}-${keyCounter.current}`;
  }, []);

  const dirty = synced && serializeDealItemDrafts(lines) !== baseline;
  const dirtyRef = useRef(dirty);
  useEffect(() => {
    dirtyRef.current = dirty;
  }, [dirty]);

  useEffect(() => {
    if (!itemsQuery.data) return;
    if (dirtyRef.current) return;
    const serverLines = itemsQuery.data.map((item) => draftFromDealItem(item, minorUnits));
    setLines(serverLines);
    setBaseline(serializeDealItemDrafts(serverLines));
    setSynced(true);
    setAttemptedSave(false);
    setTouched(new Set());
    setSaveError(null);
  }, [itemsQuery.data, minorUnits]);

  useEffect(() => {
    onDirtyChange?.(dirty);
  }, [dirty, onDirtyChange]);

  useEffect(() => {
    return () => onDirtyChange?.(false);
  }, [onDirtyChange]);

  const totals = useMemo(() => calculateDealItemsTotals(lines, minorUnits), [lines, minorUnits]);
  const lineErrors = useMemo(
    () => lines.map((line) => validateDealItemDraft(line, minorUnits)),
    [lines, minorUnits],
  );
  const pending = replaceMutation.isPending;

  const updateLine = (key: string, patch: Partial<DealItemDraft>) => {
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
    line: DealItemDraft,
    index: number,
    field: keyof DealItemDraftErrors,
  ): string | undefined => {
    if (!attemptedSave && !touched.has(`${line.key}:${field}`)) return undefined;
    return lineErrors[index]?.[field];
  };

  const nextSortOrder = () => {
    const max = lines.reduce((acc, line) => Math.max(acc, line.sortOrder), -10);
    return max + 10;
  };

  const addEmptyRow = () => {
    const line = createEmptyDealItemDraft(nextKey(), nextSortOrder());
    setLines((previous) => [...previous, line]);
    setSaveError(null);
    setAttemptedSave(false);
  };

  const addProductRow = (product: Product) => {
    const line = draftFromProduct(product, nextKey(), nextSortOrder(), minorUnits);
    setLines((previous) => [...previous, line]);
    setSaveError(null);
    setAttemptedSave(false);
  };

  const confirmRemove = () => {
    if (!pendingDelete) return;
    const key = pendingDelete.key;
    setLines((previous) => previous.filter((line) => line.key !== key));
    setTouched((previous) => {
      const next = new Set(previous);
      for (const item of [...next]) {
        if (item.startsWith(`${key}:`)) next.delete(item);
      }
      return next;
    });
    setPendingDelete(null);
    setSaveError(null);
  };

  const discardChanges = () => {
    const serverLines = (itemsQuery.data ?? []).map((item) =>
      draftFromDealItem(item, minorUnits),
    );
    setLines(serverLines);
    setBaseline(serializeDealItemDrafts(serverLines));
    setAttemptedSave(false);
    setTouched(new Set());
    setSaveError(null);
  };

  const handleSave = async () => {
    setAttemptedSave(true);
    setSaveError(null);
    setTouched((previous) => {
      const next = new Set(previous);
      for (const line of lines) {
        for (const field of ['name', 'unit', 'quantity', 'price', 'discountPercent', 'vatRate']) {
          next.add(`${line.key}:${field}`);
        }
      }
      return next;
    });
    if (lineErrors.some(hasDealItemErrors)) return;
    if (!dirty) return;

    const payload = lines.map((line, index) =>
      draftToDealItemPayload(line, index * 10, minorUnits),
    );
    try {
      const saved: DealItem[] | null = await replaceMutation.mutateAsync({ items: payload });
      const nextLines = saved !== null
        ? saved.map((item) => draftFromDealItem(item, minorUnits))
        : lines;
      setLines(nextLines);
      setBaseline(serializeDealItemDrafts(nextLines));
      setAttemptedSave(false);
      setTouched(new Set());
      notifySuccess(
        'Позиции сделки сохранены',
        `Итого: ${formatDealAmount(totals.totalAmount, currency, currencyCodes)}`,
      );
    } catch (error) {
      const message = errorToMessage(error);
      setSaveError(message);
      notifyError('Не удалось сохранить позиции', message);
    }
  };

  if (!synced && itemsQuery.isLoading) {
    return (
      <div className={styles.tabContent} data-qa="deal-items-tab">
        <TableSkeleton rows={4} columns={7} label="Загрузка позиций сделки" />
      </div>
    );
  }

  if (itemsQuery.isError) {
    return (
      <div className={styles.tabContent} data-qa="deal-items-tab">
        <ErrorState
          message={`Не удалось загрузить позиции сделки: ${errorToMessage(itemsQuery.error)}`}
          onRetry={() => void itemsQuery.refetch()}
        />
      </div>
    );
  }

  if (!synced) {
    return (
      <div className={styles.tabContent} data-qa="deal-items-tab">
        <TableSkeleton rows={4} columns={7} label="Загрузка позиций сделки" />
      </div>
    );
  }

  const renderNameInput = (line: DealItemDraft, index: number) => {
    if (!canManage) return <span className={styles.readValue}>{line.name || '—'}</span>;
    const error = fieldError(line, index, 'name');
    return (
      <div className={styles.controlWrap}>
        <TextInput
          size="s"
          value={line.name}
          onUpdate={(value) => updateLine(line.key, { name: value })}
          onBlur={() => markTouched(line.key, 'name')}
          placeholder="Наименование товара или услуги"
          aria-label={`Наименование позиции ${index + 1}`}
          validationState={error ? 'invalid' : undefined}
          qa={`deal-item-name-${index}`}
        />
        <FieldError message={error} />
      </div>
    );
  };

  const renderQuantityInputs = (line: DealItemDraft, index: number) => {
    if (!canManage) {
      return (
        <span className={styles.numericValue}>
          {line.quantity} {line.unit}
        </span>
      );
    }
    const qtyError = fieldError(line, index, 'quantity');
    const unitError = fieldError(line, index, 'unit');
    return (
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
            validationState={qtyError ? 'invalid' : undefined}
            qa={`deal-item-quantity-${index}`}
            className={styles.qtyInput}
          />
          <FieldError message={qtyError} />
        </div>
        <div className={styles.controlWrap}>
          <TextInput
            size="s"
            value={line.unit}
            onUpdate={(value) => updateLine(line.key, { unit: value })}
            onBlur={() => markTouched(line.key, 'unit')}
            aria-label={`Единица позиции ${index + 1}`}
            validationState={unitError ? 'invalid' : undefined}
            qa={`deal-item-unit-${index}`}
            className={styles.unitInput}
          />
          <FieldError message={unitError} />
        </div>
      </div>
    );
  };

  const renderPriceInput = (line: DealItemDraft, index: number) => {
    if (!canManage) {
      return (
        <span className={styles.numericValue}>
          {formatDealAmount(
            asKopecks(totals.lines[index]?.price ?? 0),
            currency,
            currencyCodes,
          )}
        </span>
      );
    }
    const error = fieldError(line, index, 'price');
    return (
      <div className={styles.controlWrap}>
        <MoneyInput
          size="s"
          value={line.priceInput}
          onUpdate={(value) => updateLine(line.key, { priceInput: value })}
          onBlur={() => markTouched(line.key, 'price')}
          currency={currency}
          align="end"
          aria-label={`Цена позиции ${index + 1}`}
          validationState={error ? 'invalid' : undefined}
          qa={`deal-item-price-${index}`}
          className={styles.priceInput}
        />
        <FieldError message={error} />
      </div>
    );
  };

  const renderDiscountInput = (line: DealItemDraft, index: number) => {
    if (!canManage) {
      return (
        <span className={styles.numericValue}>{totals.lines[index]?.discountPercent ?? 0}%</span>
      );
    }
    const error = fieldError(line, index, 'discountPercent');
    return (
      <div className={styles.controlWrap}>
        <TextInput
          size="s"
          value={line.discountPercentInput}
          onUpdate={(value) => updateLine(line.key, { discountPercentInput: value })}
          onBlur={() => markTouched(line.key, 'discountPercent')}
          controlProps={{
            inputMode: 'numeric',
            'aria-label': `Скидка позиции ${index + 1}, %`,
          }}
          endContent={<span aria-hidden>%</span>}
          validationState={error ? 'invalid' : undefined}
          qa={`deal-item-discount-${index}`}
          className={styles.discountInput}
        />
        <FieldError message={error} />
      </div>
    );
  };

  const renderVatInput = (line: DealItemDraft, index: number) => {
    if (!canManage) {
      return <span>{dealVatLabel(line.vatRate)}</span>;
    }
    const error = fieldError(line, index, 'vatRate');
    return (
      <div className={styles.controlWrap}>
        <Select
          size="s"
          value={line.vatRate === null ? [''] : [String(line.vatRate)]}
          options={dealVatOptions(line.vatRate)}
          onUpdate={(values) => {
            const value = values[0] ?? '';
            updateLine(line.key, { vatRate: value === '' ? null : Number(value) });
            markTouched(line.key, 'vatRate');
          }}
          width={112}
          validationState={error ? 'invalid' : undefined}
          aria-label={`Ставка НДС позиции ${index + 1}`}
          qa={`deal-item-vat-${index}`}
        />
        <FieldError message={error} />
      </div>
    );
  };

  const renderAmount = (index: number) => {
    const previewLine = totals.lines[index];
    if (!previewLine) return <span>—</span>;
    const tooltip = `Подытог ${formatDealAmount(previewLine.subtotal, currency, currencyCodes)} · скидка ${formatDealAmount(previewLine.discountAmount, currency, currencyCodes)} · НДС ${formatDealAmount(previewLine.vatAmount, currency, currencyCodes)}`;
    return (
      <Tooltip content={tooltip} placement="top" openDelay={300}>
        <span className={`${styles.amountValue}`} data-qa={`deal-item-amount-${index}`}>
          {formatDealAmount(previewLine.amount, currency, currencyCodes)}
        </span>
      </Tooltip>
    );
  };

  const deleteButton = (line: DealItemDraft, index: number) =>
    canManage ? (
      <Button
        view="flat-danger"
        size="s"
        onClick={() => setPendingDelete(line)}
        aria-label={`Удалить позицию ${index + 1}`}
        qa={`deal-item-delete-${line.id ?? line.key}`}
      >
        <TrashBin width={14} height={14} aria-hidden />
      </Button>
    ) : null;

  return (
    <div className={styles.tabContent} data-qa="deal-items-tab">
      {canManage ? (
        <div className={styles.itemsToolbar}>
          <div className={styles.itemsToolbarMain}>
            <Button view="outlined" onClick={addEmptyRow} qa="deal-item-add" disabled={pending}>
              <Plus width={16} height={16} aria-hidden />
              Добавить строку
            </Button>
            {inventoryEnabled ? (
              <CatalogProductSelect onSelect={addProductRow} enabled={!pending} />
            ) : null}
            {dirty ? (
              <span className={styles.dirtyIndicator} role="status" data-qa="deal-items-dirty">
                Есть несохранённые изменения
              </span>
            ) : null}
          </div>
          <div className={styles.itemsToolbarActions}>
            <Button
              view="outlined"
              onClick={discardChanges}
              disabled={!dirty || pending}
              qa="deal-items-discard"
            >
              Отменить
            </Button>
            <Button
              view="outlined"
              onClick={() => void handleSave()}
              loading={pending}
              disabled={!dirty || pending}
              qa="deal-items-save"
            >
              Сохранить
            </Button>
          </div>
        </div>
      ) : (
        <div className={styles.readOnlyHint} role="note">
          Только просмотр: редактирование позиций недоступно.
        </div>
      )}

      {lines.length === 0 ? (
        <DealEmptyState
          title="Позиций пока нет"
          description="Добавьте товар или услугу — суммы, скидки и НДС пересчитаются автоматически."
          action={
            canManage ? (
              <Button view="outlined" onClick={addEmptyRow} qa="deal-item-add-empty">
                <Plus width={16} height={16} aria-hidden />
                Добавить товар или услугу
              </Button>
            ) : undefined
          }
          qa="deal-items-empty"
        />
      ) : (
        <div className={styles.itemsLayout}>
          <div className={styles.itemsEditor}>
            {isMobile ? (
              <ul className={styles.itemCards} aria-label="Позиции сделки" data-qa="deal-items-cards">
                {lines.map((line, index) => (
                  <li key={line.key} className={styles.itemCard} data-qa={`deal-item-card-${index}`}>
                    <div className={styles.itemCardHead}>
                      <span className={styles.itemIndex}>Позиция {index + 1}</span>
                      {deleteButton(line, index)}
                    </div>
                    <div className={styles.cardField}>
                      <span className={styles.cardFieldLabel}>Товар/услуга</span>
                      {renderNameInput(line, index)}
                    </div>
                    <div className={styles.cardFieldGrid}>
                      <div className={styles.cardField}>
                        <span className={styles.cardFieldLabel}>Количество</span>
                        {renderQuantityInputs(line, index)}
                      </div>
                      <div className={styles.cardField}>
                        <span className={styles.cardFieldLabel}>Цена</span>
                        {renderPriceInput(line, index)}
                      </div>
                      <div className={styles.cardField}>
                        <span className={styles.cardFieldLabel}>Скидка, %</span>
                        {renderDiscountInput(line, index)}
                      </div>
                      <div className={styles.cardField}>
                        <span className={styles.cardFieldLabel}>НДС</span>
                        {renderVatInput(line, index)}
                      </div>
                    </div>
                    <div className={styles.itemCardTotal}>
                      <span className={styles.cardFieldLabel}>Сумма</span>
                      {renderAmount(index)}
                    </div>
                  </li>
                ))}
              </ul>
            ) : (
              <div className={styles.tableScroll}>
                <table className={styles.dataTable} data-qa="deal-items-table">
                  <caption className={styles.srOnly}>Позиции сделки</caption>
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
                        Скидка, %
                      </th>
                      <th scope="col">НДС</th>
                      <th scope="col" className={styles.colNumeric}>
                        Сумма
                      </th>
                      {canManage ? (
                        <th scope="col" className={styles.colActions}>
                          <span className={styles.srOnly}>Действия</span>
                        </th>
                      ) : null}
                    </tr>
                  </thead>
                  <tbody>
                    {lines.map((line, index) => (
                      <tr key={line.key} data-qa={`deal-item-row-${index}`}>
                        <td className={styles.colName}>
                          <div className={styles.nameCell}>
                            <span className={styles.itemIndex} aria-hidden>
                              {index + 1}
                            </span>
                            {renderNameInput(line, index)}
                          </div>
                        </td>
                        <td className={styles.colNumeric}>{renderQuantityInputs(line, index)}</td>
                        <td className={styles.colNumeric}>{renderPriceInput(line, index)}</td>
                        <td className={styles.colNumeric}>{renderDiscountInput(line, index)}</td>
                        <td>{renderVatInput(line, index)}</td>
                        <td className={`${styles.colNumeric} ${styles.amountCell}`}>
                          {renderAmount(index)}
                        </td>
                        {canManage ? <td className={styles.colActions}>{deleteButton(line, index)}</td> : null}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          <aside className={styles.itemsTotals} aria-label="Итоги позиций" data-qa="deal-items-totals">
            <h3 className={styles.totalsTitle}>Итоги</h3>
            <dl className={styles.totalsList}>
              <div className={styles.totalsRow}>
                <dt>Подытог</dt>
                <dd>{formatDealAmount(totals.subtotal, currency, currencyCodes)}</dd>
              </div>
              <div className={styles.totalsRow}>
                <dt>Скидка</dt>
                <dd>{formatDealAmount(totals.discountAmount, currency, currencyCodes)}</dd>
              </div>
              <div className={styles.totalsRow}>
                <dt>НДС (в т.ч.)</dt>
                <dd>{formatDealAmount(totals.vatAmount, currency, currencyCodes)}</dd>
              </div>
              <div className={styles.totalsRowTotal}>
                <dt>Итого</dt>
                <dd data-qa="deal-items-total">
                  {formatDealAmount(totals.totalAmount, currency, currencyCodes)}
                </dd>
              </div>
            </dl>
            {totals.totalAmount !== dealAmount && dirty ? (
              <Text variant="caption-2" color="secondary">
                Сумма сделки обновится после сохранения
              </Text>
            ) : null}
            {saveError ? (
              <div className={styles.inlineAlert} role="alert" data-qa="deal-items-error">
                {saveError}
              </div>
            ) : null}
          </aside>
        </div>
      )}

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
        onConfirm={confirmRemove}
        onClose={() => setPendingDelete(null)}
        qa="deal-item-delete-dialog"
      />
    </div>
  );
}
