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
import { Button, Checkbox, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import type { DateTime } from '@gravity-ui/date-utils';
import type { PurchaseBatchKind } from '../../../entities/purchase-batch';
import { ApiError } from '../../../shared/api/http-client';
import { useAllWarehousesQuery } from '../../inventory/api/inventory-api';
import { CounterpartySelect } from '../../counterparties/ui/counterparty-select';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { fromApiDate, toApiDate, UI_DATE_FORMAT } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ErrorState, SectionLoader } from '../../../shared/ui';
import { usePurchaseRequestDetailsQueries } from '../../purchase-requests/api/purchase-request-api';
import {
  batchDraftTotal,
  buildBatchDraftLines,
  buildPurchaseBatchPayload,
  setAllBatchDraftLines,
  updateBatchDraftLine,
  validateBatchDraft,
  type BatchDraftLine,
} from '../lib/batch-draft';
import { useCreatePurchaseBatchMutation } from '../api/purchase-batch-api';
import styles from './create-batch-modal.module.css';

const KIND_OPTIONS = [
  { value: 'purchase', content: 'Закупка' },
  { value: 'rfq', content: 'Запрос предложений' },
];

export interface CreateBatchModalProps {
  open: boolean;
  requestIds: readonly number[];
  onClose: () => void;
  onCreated?: (batchId: number) => void;
}

/** Сборка партии закупки из позиций выбранных согласованных заявок. */
export function CreateBatchModal({ open, requestIds, onClose, onCreated }: CreateBatchModalProps) {
  if (!open) return null;
  return (
    <CreateBatchDialog
      requestIds={requestIds}
      onClose={onClose}
      onCreated={onCreated}
    />
  );
}

function CreateBatchDialog({
  requestIds,
  onClose,
  onCreated,
}: Omit<CreateBatchModalProps, 'open'>) {
  const createMutation = useCreatePurchaseBatchMutation();
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const warehousesQuery = useAllWarehousesQuery(true);
  const detailsQueries = usePurchaseRequestDetailsQueries(requestIds, true);

  const [kind, setKind] = useState<PurchaseBatchKind>('purchase');
  const [warehouseId, setWarehouseId] = useState<number | null>(null);
  const [warehouseTouched, setWarehouseTouched] = useState(false);
  const [desiredDate, setDesiredDate] = useState('');
  const [supplierId, setSupplierId] = useState<number | null>(null);
  const [notes, setNotes] = useState('');
  const [errors, setErrors] = useState<Record<number, string>>({});
  const [formError, setFormError] = useState<string | null>(null);

  const detailsLoading = detailsQueries.some((query) => query.isLoading);
  const detailsError = detailsQueries.find((query) => query.isError)?.error ?? null;
  const details = useMemo(
    () =>
      detailsQueries
        .map((query) => query.data)
        .filter((value): value is NonNullable<typeof value> => value !== undefined),
    [detailsQueries],
  );
  const detailsKey = details.map((detail) => `${detail.id}:${detail.updatedAt ?? ''}`).join('|');

  // Черновик «привязан» к загруженным карточкам: как только данные пришли,
  // строки выводятся из них без setState-эффекта. Любая правка сохраняет
  // текущий key, а смена набора заявок автоматически пересобирает строки.
  const [draft, setDraft] = useState<{ key: string; lines: BatchDraftLine[] }>({
    key: '__initial__',
    lines: [],
  });
  const lines = draft.key === detailsKey ? draft.lines : buildBatchDraftLines(details);
  const setLines = (updater: (current: BatchDraftLine[]) => BatchDraftLine[]) => {
    setDraft({ key: detailsKey, lines: updater(lines) });
  };

  const warehouses = warehousesQuery.data ?? [];
  const effectiveWarehouseId = warehouseTouched
    ? warehouseId
    : warehouses.length === 1
      ? warehouses[0].id
      : warehouseId;
  const total = batchDraftTotal(lines);
  const busy = createMutation.isPending;
  const selectedCount = lines.filter((line) => line.selected).length;

  const patchLine = (itemId: number, patch: Partial<Pick<BatchDraftLine, 'selected' | 'quantity'>>) => {
    setLines((current) => updateBatchDraftLine(current, itemId, patch));
    setErrors({});
    setFormError(null);
  };

  const selectAll = (selected: boolean) => {
    setLines((current) => setAllBatchDraftLines(current, selected));
    setErrors({});
    setFormError(null);
  };

  const handleDateUpdate = (value: DateTime | null) => {
    setDesiredDate(value === null ? '' : toApiDate(value));
  };

  const submit = async () => {
    if (requestIds.length === 0) {
      setFormError('Выберите хотя бы одну заявку');
      return;
    }
    if (lines.length === 0) {
      setFormError('В выбранных заявках нет позиций с остатком к закупке');
      return;
    }

    const validation = validateBatchDraft(lines);
    setErrors(validation.errors);
    setFormError(validation.formError);
    if (!validation.valid) return;

    try {
      const payload = buildPurchaseBatchPayload(lines, {
        kind,
        warehouseId: effectiveWarehouseId,
        desiredDate: desiredDate === '' ? null : desiredDate,
        supplierId: counterpartyEnabled ? supplierId : null,
        notes,
      });
      const created = await createMutation.mutateAsync(payload);
      notifySuccess('Партия закупки создана', created.number);
      onCreated?.(created.id);
      onClose();
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 403) {
          setFormError('Недостаточно прав для создания партии закупки.');
          return;
        }
        setFormError(error.message);
        return;
      }
      notifyError(
        'Не удалось создать партию',
        error instanceof Error ? error.message : undefined,
      );
    }
  };

  const warehouseOptions = [
    { value: '', content: 'Не указан — выберется автоматически' },
    ...warehouses.map((warehouse) => ({ value: String(warehouse.id), content: warehouse.name })),
  ];

  return (
    <Dialog
      open
      onClose={busy ? () => undefined : onClose}
      qa="purchase-batch-form-dialog"
      size="l"
    >
      <Dialog.Header caption="Новая партия закупки" />
      <Dialog.Body>
        <div className={styles.stack}>
          {detailsLoading ? (
            <SectionLoader label="Загрузка позиций заявок" />
          ) : detailsError !== null ? (
            <ErrorState
              message="Не удалось загрузить позиции выбранных заявок. Повторите попытку."
              onRetry={() => {
                for (const query of detailsQueries) void query.refetch();
              }}
            />
          ) : (
            <>
              <div className={styles.topGrid}>
                <Select
                  label="Вид"
                  width="max"
                  value={[kind]}
                  options={KIND_OPTIONS}
                  onUpdate={(value) => setKind((value[0] as PurchaseBatchKind) ?? 'purchase')}
                  qa="purchase-batch-kind-select"
                />
                <Select
                  label="Склад"
                  width="max"
                  value={effectiveWarehouseId === null ? [''] : [String(effectiveWarehouseId)]}
                  options={warehouseOptions}
                  loading={warehousesQuery.isLoading}
                  onUpdate={(value) => {
                    setWarehouseTouched(true);
                    setWarehouseId(value[0] ? Number(value[0]) : null);
                  }}
                  qa="purchase-batch-warehouse-select"
                />
                {warehouses.length === 1 ? (
                  <Text variant="caption-2" color="secondary" className={styles.autoHint}>
                    Единственный склад выбран автоматически
                  </Text>
                ) : null}
              </div>

              <div className={styles.topGrid}>
                <div className={styles.field}>
                  <span className={styles.label}>Желаемая дата (необязательно)</span>
                  <DatePicker
                    format={UI_DATE_FORMAT}
                    value={desiredDate === '' ? null : fromApiDate(desiredDate)}
                    onUpdate={handleDateUpdate}
                    hasClear
                    aria-label="Желаемая дата"
                    className={styles.dateControl}
                  />
                </div>
                {counterpartyEnabled ? (
                  <CounterpartySelect
                    label="Поставщик (необязательно)"
                    value={supplierId}
                    onChange={(value) => setSupplierId(value)}
                    emptyLabel="Без поставщика"
                    enabled={counterpartyEnabled}
                    qa="purchase-batch-supplier-select"
                  />
                ) : null}
              </div>

              <section className={styles.section} aria-labelledby="purchase-batch-lines-title">
                <div className={styles.sectionHeader}>
                  <Text variant="subheader-2" id="purchase-batch-lines-title">
                    Позиции заявок
                  </Text>
                  <div className={styles.selectionActions}>
                    <Button view="flat" size="s" onClick={() => selectAll(true)} disabled={busy}>
                      Выбрать все
                    </Button>
                    <Button view="flat" size="s" onClick={() => selectAll(false)} disabled={busy}>
                      Снять все
                    </Button>
                  </div>
                </div>

                {lines.length === 0 ? (
                  <Text color="secondary">
                    В выбранных заявках нет позиций с остатком к закупке.
                  </Text>
                ) : (
                  <div className={styles.lines} role="list" aria-label="Позиции для партии">
                    {lines.map((line) => {
                      const error = errors[line.itemId];
                      return (
                        <div
                          key={line.itemId}
                          role="listitem"
                          className={styles.line}
                          data-qa={`purchase-batch-line-${line.itemId}`}
                        >
                          <Checkbox
                            checked={line.selected}
                            onUpdate={(checked) => patchLine(line.itemId, { selected: checked })}
                            disabled={busy}
                            aria-label={`Включить позицию ${line.productName}`}
                            qa={`purchase-batch-line-checkbox-${line.itemId}`}
                          />
                          <div className={styles.lineMain}>
                            <span className={styles.lineName}>{line.productName}</span>
                            <span className={styles.lineMeta}>
                              {line.productSku ? `${line.productSku} · ` : ''}
                              {line.requestNumber} · остаток {line.remaining} {line.unit}
                            </span>
                          </div>
                          <div className={styles.lineQuantity}>
                            <TextInput
                              size="s"
                              value={line.quantity}
                              onUpdate={(value) => patchLine(line.itemId, { quantity: value })}
                              validationState={error ? 'invalid' : undefined}
                              errorMessage={error}
                              disabled={busy || !line.selected}
                              controlProps={{ inputMode: 'numeric', 'aria-label': `Количество: ${line.productName}` }}
                              qa={`purchase-batch-line-quantity-${line.itemId}`}
                            />
                          </div>
                          <div className={styles.linePrice}>
                            <span>{formatKopecks(line.estimatedUnitPrice)}</span>
                            <span className={styles.lineMeta}>за {line.unit}</span>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                )}
              </section>

              <div className={styles.field}>
                <span className={styles.label}>Примечание к партии (необязательно)</span>
                <TextArea
                  value={notes}
                  onUpdate={setNotes}
                  rows={2}
                  aria-label="Примечание к партии"
                  disabled={busy}
                  qa="purchase-batch-notes"
                />
              </div>

              <div className={styles.totalCard} data-qa="purchase-batch-total">
                <span className={styles.totalLabel}>
                  Итого по партии · выбрано позиций: {selectedCount}
                </span>
                <span className={styles.totalValue}>{formatKopecks(total)}</span>
                <Text variant="caption-2" color="secondary">
                  Сумма рассчитана по оценочной цене позиций заявок, без НДС.
                </Text>
              </div>

              {formError ? (
                <Text variant="body-2" color="danger" role="alert" qa="purchase-batch-form-error">
                  {formError}
                </Text>
              ) : null}
            </>
          )}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={busy ? () => undefined : onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply="Создать партию"
        loading={busy}
        propsButtonApply={{
          view: 'action',
          disabled: busy || detailsLoading || detailsError !== null,
          qa: 'purchase-batch-submit',
        }}
      />
    </Dialog>
  );
}
