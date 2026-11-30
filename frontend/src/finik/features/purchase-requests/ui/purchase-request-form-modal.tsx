'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

import { useMemo, useState } from 'react';
import { Button, Dialog, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Plus, TrashBin } from '@gravity-ui/icons';
import type { Product } from '../../../entities/inventory';
import type {
  CreatePurchaseRequestPayload,
  PurchasePriority,
  PurchaseRequestDetail,
} from '../../../entities/purchase-request';
import {
  purchaseRequestDetailFromApi,
  type RawPurchaseRequestDetail,
} from '../../../entities/purchase-request';
import { ApiError } from '../../../shared/api/http-client';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { ProductFormModal } from '../../inventory/ui/product-form-modal';
import { ProjectSelect } from '../../projects/ui/project-select';
import {
  useCreatePurchaseRequestMutation,
  useProductStockLookupQuery,
  useUpdatePurchaseRequestMutation,
} from '../api/purchase-request-api';
import {
  applyProductToDraftLine,
  buildPurchaseRequestPayload,
  createPurchaseRequestDraftLine,
  draftLineTotal,
  draftLinesTotal,
  purchaseRequestDraftLinesFromDetail,
  validatePurchaseRequestDraft,
  type PurchaseRequestDraftErrors,
  type PurchaseRequestDraftLine,
} from '../lib/purchase-request-form';
import { ProductPicker } from './product-picker';
import styles from './purchase-request-form-modal.module.css';

const PRIORITY_OPTIONS = [
  { value: 'low', content: 'Низкий' },
  { value: 'normal', content: 'Обычный' },
  { value: 'high', content: 'Высокий' },
  { value: 'urgent', content: 'Срочный' },
];

export interface PurchaseRequestFormModalProps {
  open: boolean;
  /** Заполненная карточка — режим редактирования. */
  request?: PurchaseRequestDetail | null;
  onClose: () => void;
  onCreated?: (requestId: number) => void;
  onUpdated?: (requestId: number) => void;
}

function initialLines(): PurchaseRequestDraftLine[] {
  return [createPurchaseRequestDraftLine()];
}

/**
 * Диалог монтируется только при открытии: состояние формы инициализируется
 * один раз, а повторное открытие начинается с чистой (или загруженной) заявки.
 */
export function PurchaseRequestFormModal({
  open,
  request = null,
  onClose,
  onCreated,
  onUpdated,
}: PurchaseRequestFormModalProps) {
  if (!open) return null;
  return (
    <PurchaseRequestFormDialog
      request={request}
      onClose={onClose}
      onCreated={onCreated}
      onUpdated={onUpdated}
    />
  );
}

function PurchaseRequestFormDialog({
  request = null,
  onClose,
  onCreated,
  onUpdated,
}: Omit<PurchaseRequestFormModalProps, 'open'>) {
  const createMutation = useCreatePurchaseRequestMutation();
  const updateMutation = useUpdatePurchaseRequestMutation();
  const stockQuery = useProductStockLookupQuery(true);
  const isEdit = request !== null;

  const [priority, setPriority] = useState<PurchasePriority>(request?.priority ?? 'normal');
  const [justification, setJustification] = useState(request?.justification ?? '');
  const [departmentId, setDepartmentId] = useState(
    request?.departmentId === null || request?.departmentId === undefined
      ? ''
      : String(request.departmentId),
  );
  const [projectId, setProjectId] = useState<number | null>(request?.projectId ?? null);
  const [lines, setLines] = useState<PurchaseRequestDraftLine[]>(() =>
    request === null ? initialLines() : purchaseRequestDraftLinesFromDetail(request),
  );
  const [lineErrors, setLineErrors] = useState<PurchaseRequestDraftErrors>({});
  const [justificationError, setJustificationError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [productTargetKey, setProductTargetKey] = useState<string | null>(null);

  const stockByProductId = useMemo(() => {
    if (!stockQuery.data) return null;
    const map = new Map<number, number>();
    for (const balance of stockQuery.data) {
      map.set(balance.productId, (map.get(balance.productId) ?? 0) + balance.quantity);
    }
    return map;
  }, [stockQuery.data]);

  const total = draftLinesTotal(lines);
  const busy = createMutation.isPending || updateMutation.isPending;

  const patchLine = (key: string, patch: Partial<PurchaseRequestDraftLine>) => {
    setLines((current) =>
      current.map((line) => (line.key === key ? { ...line, ...patch } : line)),
    );
    setLineErrors({});
    setFormError(null);
  };

  const selectProduct = (key: string, product: Product) => {
    setLines((current) =>
      current.map((line) =>
        line.key === key ? applyProductToDraftLine(line, product) : line,
      ),
    );
    setLineErrors({});
    setFormError(null);
  };

  const addLine = () => {
    setLines((current) => [...current, createPurchaseRequestDraftLine()]);
    setLineErrors({});
    setFormError(null);
  };

  const removeLine = (key: string) => {
    setLines((current) => current.filter((line) => line.key !== key));
    setLineErrors({});
    setFormError(null);
  };

  const closeProductDialog = () => setProductTargetKey(null);

  const handleProductCreated = (product: Product) => {
    if (productTargetKey !== null) {
      selectProduct(productTargetKey, product);
      setProductTargetKey(null);
    }
  };

  const submit = async () => {
    const validation = validatePurchaseRequestDraft(lines, justification);
    setLineErrors(validation.lineErrors);
    setJustificationError(validation.justificationError);
    setFormError(validation.formError);

    if (!validation.valid) return;

    let payload: CreatePurchaseRequestPayload;
    try {
      payload = buildPurchaseRequestPayload(priority, justification, lines, {
        projectId,
        departmentId: departmentId === '' ? null : Number(departmentId),
      });
    } catch {
      setFormError('Проверьте позиции заявки');
      return;
    }

    try {
      if (isEdit && request !== null) {
        const raw = await updateMutation.mutateAsync({ id: request.id, payload });
        const updated = purchaseRequestDetailFromApi(raw as RawPurchaseRequestDetail);
        notifySuccess('Заявка на закупку обновлена', updated.number);
        onUpdated?.(updated.id);
      } else {
        const raw = await createMutation.mutateAsync(payload);
        const created = purchaseRequestDetailFromApi(raw as RawPurchaseRequestDetail);
        notifySuccess('Заявка на закупку создана', created.number);
        onCreated?.(created.id);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 403) {
          setFormError(
            isEdit
              ? 'Недостаточно прав для изменения заявки на закупку.'
              : 'Недостаточно прав для создания заявки на закупку.',
          );
          return;
        }
        const messages = Object.values(error.errorData ?? {}).flat();
        setFormError(messages[0] ?? error.message);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось изменить заявку' : 'Не удалось создать заявку',
        error instanceof Error ? error.message : undefined,
      );
    }
  };

  return (
    <>
      <Dialog
        open
        onClose={busy ? () => undefined : onClose}
        qa="purchase-request-form-dialog"
        size="l"
      >
        <Dialog.Header caption={isEdit ? 'Изменить заявку на закупку' : 'Новая заявка на закупку'} />
        <Dialog.Body>
          <form
            onSubmit={(event) => {
              event.preventDefault();
              void submit();
            }}
            noValidate
            aria-label="Форма заявки на закупку"
          >
            <div className={styles.stack}>
              <div className={styles.topGrid}>
                <Select
                  label="Приоритет"
                  width="max"
                  value={[priority]}
                  options={PRIORITY_OPTIONS}
                  onUpdate={(value) => setPriority((value[0] as PurchasePriority) ?? 'normal')}
                  qa="purchase-request-priority-select"
                />
                <ProjectSelect
                  label="Проект (необязательно)"
                  value={projectId}
                  onChange={(value) => setProjectId(value)}
                  emptyLabel="Без проекта"
                  qa="purchase-request-project-select"
                  disabled={busy}
                />
                <DepartmentSelect
                  label="Подразделение (необязательно)"
                  value={departmentId}
                  onUpdate={setDepartmentId}
                  placeholder="Без подразделения"
                  qa="purchase-request-department-select"
                  disabled={busy}
                />
                <Text variant="caption-2" color="secondary" className={styles.hint}>
                  Склад, желаемую дату и поставщика определяет закупщик при формировании партии.
                </Text>
              </div>

              <section className={styles.section} aria-labelledby="purchase-request-lines-title">
                <div className={styles.sectionHeader}>
                  <Text variant="subheader-2" id="purchase-request-lines-title">
                    Позиции
                  </Text>
                  <Button
                    view="outlined"
                    size="s"
                    onClick={addLine}
                    disabled={busy}
                    qa="purchase-request-add-line"
                  >
                    <Button.Icon>
                      <Plus width={16} height={16} aria-hidden />
                    </Button.Icon>
                    Добавить позицию
                  </Button>
                </div>

                {lines.length === 0 ? (
                  <div className={styles.emptyLines}>
                    <Text color="secondary">Позиций пока нет</Text>
                    <Button view="action" size="s" onClick={addLine}>
                      Добавить позицию
                    </Button>
                  </div>
                ) : null}

                {lines.map((line, index) => {
                  const errors = lineErrors[line.key] ?? {};
                  const lineTotal = draftLineTotal(line);

                  return (
                    <div
                      key={line.key}
                      className={styles.lineCard}
                      data-qa={`purchase-request-line-${index}`}
                    >
                      <div className={styles.lineHeader}>
                        <Text variant="body-2" className={styles.lineTitle}>
                          Позиция {index + 1}
                        </Text>
                        {lines.length > 1 ? (
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => removeLine(line.key)}
                            disabled={busy}
                            aria-label={`Удалить позицию ${index + 1}`}
                            qa={`purchase-request-remove-line-${index}`}
                          >
                            <Button.Icon>
                              <TrashBin width={16} height={16} aria-hidden />
                            </Button.Icon>
                          </Button>
                        ) : null}
                      </div>

                      <ProductPicker
                        index={index}
                        product={line.product}
                        onSelect={(product) => selectProduct(line.key, product)}
                        onClear={() => patchLine(line.key, { product: null })}
                        onCreateProduct={() => setProductTargetKey(line.key)}
                        stockByProductId={stockByProductId}
                        stockLoading={stockQuery.isLoading}
                        stockError={stockQuery.isError}
                        error={errors.product}
                        disabled={busy}
                      />

                      <div className={styles.grid}>
                        <TextInput
                          label="Количество"
                          value={line.quantity}
                          onUpdate={(value) => patchLine(line.key, { quantity: value })}
                          validationState={errors.quantity ? 'invalid' : undefined}
                          errorMessage={errors.quantity}
                          controlProps={{ inputMode: 'numeric' }}
                          disabled={busy}
                          qa={`purchase-request-quantity-${index}`}
                        />
                        <TextInput
                          label="Ед. изм."
                          value={line.unit}
                          onUpdate={(value) => patchLine(line.key, { unit: value })}
                          validationState={errors.unit ? 'invalid' : undefined}
                          errorMessage={errors.unit}
                          disabled={busy}
                          qa={`purchase-request-unit-${index}`}
                        />
                        <MoneyInput
                          label="Оценочная цена, ₽"
                          value={line.estimatedPrice}
                          onUpdate={(value) => patchLine(line.key, { estimatedPrice: value })}
                          validationState={errors.estimatedPrice ? 'invalid' : undefined}
                          errorMessage={errors.estimatedPrice}
                          disabled={busy}
                          qa={`purchase-request-price-${index}`}
                        />
                        <TextInput
                          label="НДС, %"
                          value={line.vatRate}
                          onUpdate={(value) => patchLine(line.key, { vatRate: value })}
                          validationState={errors.vatRate ? 'invalid' : undefined}
                          errorMessage={errors.vatRate}
                          placeholder="Без НДС"
                          controlProps={{ inputMode: 'numeric' }}
                          disabled={busy}
                          qa={`purchase-request-vat-${index}`}
                        />
                      </div>

                      <div className={styles.grid}>
                        <TextInput
                          label="Примечание к позиции"
                          value={line.note}
                          onUpdate={(value) => patchLine(line.key, { note: value })}
                          validationState={errors.note ? 'invalid' : undefined}
                          errorMessage={errors.note}
                          disabled={busy}
                          qa={`purchase-request-note-${index}`}
                        />
                        <div className={styles.lineTotal}>
                          <span className={styles.lineTotalLabel}>Сумма позиции</span>
                          <span className={styles.lineTotalValue}>
                            {lineTotal === null ? '—' : formatKopecks(lineTotal)}
                          </span>
                        </div>
                      </div>
                    </div>
                  );
                })}
              </section>

              <div className={styles.field}>
                <span className={styles.label}>Обоснование (необязательно)</span>
                <TextArea
                  placeholder="Зачем нужна закупка"
                  aria-label="Обоснование заявки"
                  value={justification}
                  onUpdate={(value) => {
                    setJustification(value);
                    setJustificationError(null);
                  }}
                  rows={3}
                  validationState={justificationError ? 'invalid' : undefined}
                  errorMessage={justificationError ?? undefined}
                  disabled={busy}
                  qa="purchase-request-justification-input"
                />
              </div>

              <div className={styles.totalCard} data-qa="purchase-request-total">
                <span className={styles.totalLabel}>Итого по заявке</span>
                <span className={styles.totalValue}>{formatKopecks(total)}</span>
                <Text variant="caption-2" color="secondary">
                  Сумма рассчитана на сервере по количеству и оценочной цене, без НДС.
                </Text>
              </div>

              {formError ? (
                <Text variant="body-2" color="danger" role="alert" qa="purchase-request-form-error">
                  {formError}
                </Text>
              ) : null}
            </div>
          </form>
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={busy ? () => undefined : onClose}
          onClickButtonApply={() => void submit()}
          textButtonCancel="Отмена"
          textButtonApply={isEdit ? 'Сохранить изменения' : 'Создать заявку'}
          loading={busy}
          propsButtonApply={{ view: 'action', disabled: busy, qa: 'purchase-request-submit' }}
        />
      </Dialog>

      <ProductFormModal
        open={productTargetKey !== null}
        onClose={closeProductDialog}
        onCreated={handleProductCreated}
      />
    </>
  );
}
