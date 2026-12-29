'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState, type ReactNode } from 'react';
import { Button, Checkbox, Select, Text, TextInput } from '@gravity-ui/uikit';
import { MoneyInput } from '../../../shared/ui';
import {
  PRODUCTS_DEFAULT_FILTERS,
  TRACKING_TYPE_FALLBACK_OPTIONS,
  countActiveProductFilters,
  parseProductAdvancedDraft,
  productAdvancedDraftFromFilters,
  trackingTypeLabel,
  type ProductAdvancedDraft,
  type ProductAdvancedErrors,
  type ProductFilterOptions,
  type ProductsFilterState,
  type TriStateInput,
} from '../model/product-filters';
import styles from './product-filters-panel.module.css';

export interface ProductFiltersPanelProps {
  value: ProductsFilterState;
  options?: ProductFilterOptions;
  optionsLoading?: boolean;
  inline?: boolean;
  onApply: (patch: Partial<ProductsFilterState>) => void;
  onReset: () => void;
  onClose?: () => void;
}

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      {children}
    </div>
  );
}

const IN_STOCK_OPTIONS = [
  { value: 'all', content: 'Все' },
  { value: 'true', content: 'В наличии' },
  { value: 'false', content: 'Нет в наличии' },
];

const MIN_STOCK_OPTIONS = [
  { value: 'all', content: 'Не важно' },
  { value: 'below', content: 'Ниже минимального' },
  { value: 'above', content: 'Выше минимального' },
];

const VAT_ENABLED_OPTIONS = [
  { value: 'all', content: 'Все' },
  { value: 'true', content: 'С НДС' },
  { value: 'false', content: 'Без НДС' },
];

/** Панель расширенных фильтров товаров: черновик применяется по кнопке «Применить». */
export function ProductFiltersPanel({
  value,
  options,
  optionsLoading = false,
  inline = false,
  onApply,
  onReset,
  onClose,
}: ProductFiltersPanelProps) {
  const [draft, setDraft] = useState<ProductAdvancedDraft>(() =>
    productAdvancedDraftFromFilters(value),
  );
  const [errors, setErrors] = useState<ProductAdvancedErrors>({});

  const updateDraft = (patch: Partial<ProductAdvancedDraft>) => {
    setDraft((current) => ({ ...current, ...patch }));
    setErrors({});
  };

  const handleApply = () => {
    const parsed = parseProductAdvancedDraft(draft);
    if (!parsed.ok) {
      setErrors(parsed.errors);
      return;
    }
    setErrors({});
    onApply(parsed.patch);
    onClose?.();
  };

  const handleReset = () => {
    setDraft(productAdvancedDraftFromFilters(PRODUCTS_DEFAULT_FILTERS));
    setErrors({});
    onReset();
    onClose?.();
  };

  const warehouses = options?.warehouses ?? [];
  const folders = options?.folders ?? [];
  const units = options?.units ?? [];
  const trackingTypes =
    options?.trackingTypes && options.trackingTypes.length > 0
      ? options.trackingTypes
      : TRACKING_TYPE_FALLBACK_OPTIONS;

  const warehouseOptions = [
    { value: 'all', content: 'Все склады' },
    ...warehouses.map((warehouse) => ({
      value: String(warehouse.id),
      content: warehouse.name,
    })),
  ];
  if (
    draft.warehouseId !== 'all' &&
    !warehouseOptions.some((option) => option.value === draft.warehouseId)
  ) {
    warehouseOptions.push({
      value: draft.warehouseId,
      content: `Склад #${draft.warehouseId}`,
    });
  }

  const folderOptions = [
    { value: 'all', content: 'Все папки' },
    ...folders.map((folder) => ({ value: String(folder.id), content: folder.name })),
  ];
  if (
    draft.folderId !== 'all' &&
    !folderOptions.some((option) => option.value === draft.folderId)
  ) {
    folderOptions.push({ value: draft.folderId, content: `Папка #${draft.folderId}` });
  }

  const unitOptions = [
    { value: 'all', content: 'Все единицы' },
    ...units.map((unit) => ({ value: unit, content: unit })),
  ];
  if (draft.unit !== 'all' && !unitOptions.some((option) => option.value === draft.unit)) {
    unitOptions.push({ value: draft.unit, content: draft.unit });
  }

  const trackingOptions = [
    { value: 'all', content: 'Все типы' },
    ...trackingTypes.map((trackingType) => ({
      value: trackingType.value,
      content: trackingType.label,
    })),
  ];
  if (
    draft.trackingType !== 'all' &&
    !trackingOptions.some((option) => option.value === draft.trackingType)
  ) {
    trackingOptions.push({
      value: draft.trackingType,
      content: trackingTypeLabel(draft.trackingType),
    });
  }

  const activeCount = countActiveProductFilters(value);

  return (
    <div
      className={inline ? `${styles.panel} ${styles.panelInline}` : styles.panel}
      role={inline ? 'region' : 'dialog'}
      aria-label="Все фильтры товаров"
      data-qa="products-advanced-filters"
    >
      <div className={styles.panelHeader}>
        <Text as="h2" variant="subheader-2">
          Все фильтры
        </Text>
        <Text variant="caption-1" color="secondary">
          Активно: {activeCount}
        </Text>
      </div>

      <div className={styles.groups}>
        <fieldset className={styles.group}>
          <legend className={styles.groupTitle}>Идентификаторы</legend>
          <div className={styles.fields}>
            <Field label="SKU">
              <TextInput
                value={draft.sku}
                onUpdate={(next) => updateDraft({ sku: next })}
                placeholder="SKU-001"
                hasClear
                controlProps={{ 'aria-label': 'SKU' }}
                qa="products-filter-sku"
              />
            </Field>
            <Field label="Артикул">
              <TextInput
                value={draft.article}
                onUpdate={(next) => updateDraft({ article: next })}
                placeholder="ART-001"
                hasClear
                controlProps={{ 'aria-label': 'Артикул' }}
                qa="products-filter-article"
              />
            </Field>
            <Field label="Код">
              <TextInput
                value={draft.code}
                onUpdate={(next) => updateDraft({ code: next })}
                placeholder="00042"
                hasClear
                controlProps={{ 'aria-label': 'Код' }}
                qa="products-filter-code"
              />
            </Field>
            <Field label="Штрихкод">
              <TextInput
                value={draft.barcode}
                onUpdate={(next) => updateDraft({ barcode: next })}
                placeholder="4600000000000"
                hasClear
                controlProps={{ 'aria-label': 'Штрихкод' }}
                qa="products-filter-barcode"
              />
            </Field>
          </div>
        </fieldset>

        <fieldset className={styles.group}>
          <legend className={styles.groupTitle}>Наличие</legend>
          <div className={styles.fields}>
            <Field label="Склад">
              <Select
                width="max"
                value={[draft.warehouseId]}
                options={warehouseOptions}
                loading={optionsLoading}
                onUpdate={(values) => updateDraft({ warehouseId: values[0] ?? 'all' })}
                aria-label="Склад"
                qa="products-filter-warehouse"
              />
            </Field>
            <Field label="В наличии">
              <Select
                width="max"
                value={[draft.inStock]}
                options={IN_STOCK_OPTIONS}
                onUpdate={(values) =>
                  updateDraft({ inStock: (values[0] ?? 'all') as TriStateInput })
                }
                aria-label="В наличии"
                qa="products-filter-in-stock"
              />
            </Field>
            <Field label="Минимальный остаток">
              <Select
                width="max"
                value={[draft.minStockState]}
                options={MIN_STOCK_OPTIONS}
                onUpdate={(values) =>
                  updateDraft({
                    minStockState: (values[0] ?? 'all') as ProductAdvancedDraft['minStockState'],
                  })
                }
                aria-label="Минимальный остаток"
                qa="products-filter-min-stock-state"
              />
            </Field>
            <div className={`${styles.fieldFull} ${styles.rangeBlock}`}>
              <div className={styles.rangeFields}>
                <Field label="Остаток от">
                  <TextInput
                    value={draft.quantityFrom}
                    onUpdate={(next) => updateDraft({ quantityFrom: next })}
                    placeholder="0"
                    validationState={errors.quantity ? 'invalid' : undefined}
                    controlProps={{ inputMode: 'numeric', 'aria-label': 'Остаток от' }}
                    qa="products-filter-quantity-from"
                  />
                </Field>
                <Field label="Остаток до">
                  <TextInput
                    value={draft.quantityTo}
                    onUpdate={(next) => updateDraft({ quantityTo: next })}
                    placeholder="0"
                    validationState={errors.quantity ? 'invalid' : undefined}
                    controlProps={{ inputMode: 'numeric', 'aria-label': 'Остаток до' }}
                    qa="products-filter-quantity-to"
                  />
                </Field>
              </div>
              {errors.quantity ? (
                <Text color="danger" variant="caption-2" role="alert" className={styles.errorText}>
                  {errors.quantity}
                </Text>
              ) : null}
            </div>
          </div>
        </fieldset>

        <fieldset className={styles.group}>
          <legend className={styles.groupTitle}>Цены</legend>
          <div className={styles.fields}>
            <div className={`${styles.fieldFull} ${styles.rangeBlock}`}>
              <div className={styles.rangeFields}>
                <Field label="Себестоимость от">
                  <MoneyInput
                    value={draft.costFrom}
                    onUpdate={(next) => updateDraft({ costFrom: next })}
                    validationState={errors.cost ? 'invalid' : undefined}
                    controlProps={{ 'aria-label': 'Себестоимость от' }}
                    qa="products-filter-cost-from"
                  />
                </Field>
                <Field label="Себестоимость до">
                  <MoneyInput
                    value={draft.costTo}
                    onUpdate={(next) => updateDraft({ costTo: next })}
                    validationState={errors.cost ? 'invalid' : undefined}
                    controlProps={{ 'aria-label': 'Себестоимость до' }}
                    qa="products-filter-cost-to"
                  />
                </Field>
              </div>
              {errors.cost ? (
                <Text color="danger" variant="caption-2" role="alert" className={styles.errorText}>
                  {errors.cost}
                </Text>
              ) : null}
            </div>

            <div className={`${styles.fieldFull} ${styles.rangeBlock}`}>
              <div className={styles.rangeFields}>
                <Field label="Цена продажи от">
                  <MoneyInput
                    value={draft.saleFrom}
                    onUpdate={(next) => updateDraft({ saleFrom: next })}
                    validationState={errors.sale ? 'invalid' : undefined}
                    controlProps={{ 'aria-label': 'Цена продажи от' }}
                    qa="products-filter-sale-from"
                  />
                </Field>
                <Field label="Цена продажи до">
                  <MoneyInput
                    value={draft.saleTo}
                    onUpdate={(next) => updateDraft({ saleTo: next })}
                    validationState={errors.sale ? 'invalid' : undefined}
                    controlProps={{ 'aria-label': 'Цена продажи до' }}
                    qa="products-filter-sale-to"
                  />
                </Field>
              </div>
              {errors.sale ? (
                <Text color="danger" variant="caption-2" role="alert" className={styles.errorText}>
                  {errors.sale}
                </Text>
              ) : null}
            </div>
          </div>
        </fieldset>

        <fieldset className={styles.group}>
          <legend className={styles.groupTitle}>НДС и учёт</legend>
          <div className={styles.fields}>
            <Field label="НДС">
              <Select
                width="max"
                value={[draft.vatEnabled]}
                options={VAT_ENABLED_OPTIONS}
                onUpdate={(values) =>
                  updateDraft({ vatEnabled: (values[0] ?? 'all') as TriStateInput })
                }
                aria-label="НДС"
                qa="products-filter-vat-enabled"
              />
            </Field>
            <Field label="Ставка НДС, %">
              <TextInput
                value={draft.vatRate}
                onUpdate={(next) => updateDraft({ vatRate: next })}
                placeholder="20"
                validationState={errors.vatRate ? 'invalid' : undefined}
                errorMessage={errors.vatRate}
                controlProps={{ inputMode: 'numeric', 'aria-label': 'Ставка НДС, %' }}
                qa="products-filter-vat-rate"
              />
            </Field>
            <Field label="Единица измерения">
              <Select
                width="max"
                value={[draft.unit]}
                options={unitOptions}
                loading={optionsLoading}
                onUpdate={(values) => updateDraft({ unit: values[0] ?? 'all' })}
                aria-label="Единица измерения"
                qa="products-filter-unit"
              />
            </Field>
            <Field label="Тип маркировки">
              <Select
                width="max"
                value={[draft.trackingType]}
                options={trackingOptions}
                loading={optionsLoading}
                onUpdate={(values) => updateDraft({ trackingType: values[0] ?? 'all' })}
                aria-label="Тип маркировки"
                qa="products-filter-tracking-type"
              />
            </Field>
            <Field label="Папка">
              <Select
                width="max"
                value={[draft.folderId]}
                options={folderOptions}
                loading={optionsLoading}
                onUpdate={(values) => updateDraft({ folderId: values[0] ?? 'all' })}
                aria-label="Папка"
                qa="products-filter-folder"
              />
            </Field>
            <div className={styles.checkboxes} role="group" aria-label="Признаки учёта товара">
              <Checkbox
                checked={draft.isWeighted}
                onUpdate={(checked) => updateDraft({ isWeighted: checked })}
                qa="products-filter-weighted"
              >
                Весовой товар
              </Checkbox>
              <Checkbox
                checked={draft.isSerialTrackable}
                onUpdate={(checked) => updateDraft({ isSerialTrackable: checked })}
                qa="products-filter-serial-trackable"
              >
                Сериализуемый учёт
              </Checkbox>
              <Checkbox
                checked={draft.writeOffStock}
                onUpdate={(checked) => updateDraft({ writeOffStock: checked })}
                qa="products-filter-write-off-stock"
              >
                Списывать со склада
              </Checkbox>
            </div>
          </div>
        </fieldset>
      </div>

      <div className={styles.actions}>
        <Button view="outlined" onClick={handleReset} qa="products-filters-reset">
          Сбросить
        </Button>
        <Button view="action" onClick={handleApply} qa="products-filters-apply">
          Применить
        </Button>
      </div>
    </div>
  );
}
