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

import { useCallback, useEffect, useId, useMemo, useState } from 'react';
import { Button, Loader, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { ArrowLeft, CircleInfo, Plus, TrashBin } from '@gravity-ui/icons';
import type { Product } from '../../entities/inventory';
import type {
  CreatePurchaseRequestPayload,
  PurchasePriority,
  PurchaseRequestDetail,
} from '../../entities/purchase-request';
import {
  purchaseRequestDetailFromApi,
  type RawPurchaseRequestDetail,
} from '../../entities/purchase-request';
import { ApiError } from '../../shared/api/http-client';
import { formatKopecks } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { DepartmentSelect } from '../../features/departments/ui/department-select';
import { ProductFormModal } from '../../features/inventory/ui/product-form-modal';
import { ProjectSelect } from '../../features/projects/ui/project-select';
import {
  useCreatePurchaseRequestMutation,
  useProductStockLookupQuery,
  usePurchaseRequestQuery,
  useUpdatePurchaseRequestMutation,
} from '../../features/purchase-requests/api/purchase-request-api';
import {
  JUSTIFICATION_MAX,
  NOTE_MAX,
  applyProductToDraftLine,
  buildPurchaseRequestPayload,
  createPurchaseRequestDraftLine,
  maskDraftQuantityInput,
  purchaseRequestDraftLineHasData,
  purchaseRequestDraftLinePricing,
  purchaseRequestDraftLinesFromDetail,
  purchaseRequestDraftTotals,
  validatePurchaseRequestDraft,
  vatRateLabel,
  type PurchaseRequestDraftLine,
} from '../../features/purchase-requests/lib/purchase-request-form';
import { ProductPicker } from '../../features/purchase-requests/ui/product-picker';
import {
  currentPurchaseRequestEditId,
  navigate,
  navigateToPurchaseRequest,
} from '../../app/router';
import { PERMISSIONS, usePermission } from '../../shared/lib/permissions';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import styles from './purchase-request-form-page.module.css';

const PRIORITY_OPTIONS = [
  { value: 'low', content: 'Низкий' },
  { value: 'normal', content: 'Обычный' },
  { value: 'high', content: 'Высокий' },
  { value: 'urgent', content: 'Срочный' },
];

function initialLines(): PurchaseRequestDraftLine[] {
  return [createPurchaseRequestDraftLine()];
}

/** Новая заявка (`#/purchase-requests/new`). */
export function PurchaseRequestCreatePage() {
  const canCreate = usePermission(PERMISSIONS.purchaseRequestCreate);

  if (!canCreate) {
    return (
      <div className={styles.page} data-qa="purchase-request-form-page">
        <PageHeader title="Новая заявка на закупку" />
        <ContentCard ariaLabel="Новая заявка на закупку">
          <EmptyState
            title="Недостаточно прав"
            description="У вашей роли нет права создавать заявки на закупку."
            action={
              <Button view="outlined" onClick={() => navigate('purchase-requests')}>
                К списку заявок
              </Button>
            }
          />
        </ContentCard>
      </div>
    );
  }

  return <PurchaseRequestForm request={null} />;
}

/** Редактирование заявки (`#/purchase-requests/{id}/edit`). */
export function PurchaseRequestEditPage() {
  const [, setTick] = useState(0);

  // RouteName не меняется при переходе между /{id}/edit — перечитываем id на hashchange.
  useEffect(() => {
    const onHashChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const id = currentPurchaseRequestEditId();
  const requestQuery = usePurchaseRequestQuery(id);
  const canUpdate = usePermission(PERMISSIONS.purchaseRequestUpdate);
  const backRoute = () => (id === null ? navigate('purchase-requests') : navigateToPurchaseRequest(id));

  if (id === null) {
    return (
      <div className={styles.page} data-qa="purchase-request-form-page">
        <ErrorState
          message="Заявка не найдена в адресе"
          onRetry={() => navigate('purchase-requests')}
        />
      </div>
    );
  }

  if (requestQuery.isLoading) {
    return (
      <div className={styles.page} data-qa="purchase-request-form-page">
        <SectionLoader label="Загрузка заявки на закупку" />
      </div>
    );
  }

  if (requestQuery.isError || !requestQuery.data) {
    return (
      <div className={styles.page} data-qa="purchase-request-form-page">
        <ErrorState
          message="Не удалось загрузить заявку. Проверьте соединение и повторите попытку."
          onRetry={() => void requestQuery.refetch()}
        />
        <div className={styles.actions}>
          <Button view="outlined" onClick={() => navigate('purchase-requests')}>
            К списку заявок
          </Button>
        </div>
      </div>
    );
  }

  const request = requestQuery.data;
  const hasDecisions = request.approvals.some((approval) => approval.status !== 'pending');
  const editable = request.status === 'new' && !hasDecisions;

  if (!canUpdate || !editable) {
    return (
      <div className={styles.page} data-qa="purchase-request-form-page">
        <PageHeader title={`Заявка ${request.number}`} />
        <ContentCard ariaLabel="Редактирование заявки">
          <EmptyState
            title={!canUpdate ? 'Недостаточно прав' : 'Заявку нельзя изменить'}
            description={
              !canUpdate
                ? 'У вашей роли нет права изменять заявки на закупку.'
                : 'Изменять можно только новую заявку, пока по ней не принято ни одного решения.'
            }
            action={
              <Button view="outlined" onClick={backRoute}>
                Открыть карточку
              </Button>
            }
          />
        </ContentCard>
      </div>
    );
  }

  return <PurchaseRequestForm key={request.id} request={request} />;
}

interface PurchaseRequestFormProps {
  /** null — создание новой заявки. */
  request: PurchaseRequestDetail | null;
}

const QUANTITY_CONTROL_STYLE = {
  textAlign: 'right',
  fontVariantNumeric: 'tabular-nums',
} as const;

const AMOUNT_CONTROL_STYLE = {
  textAlign: 'right',
  fontFamily: 'var(--g-font-family-monospace)',
  fontVariantNumeric: 'tabular-nums',
} as const;

function PurchaseRequestForm({ request }: PurchaseRequestFormProps) {
  const createMutation = useCreatePurchaseRequestMutation();
  const updateMutation = useUpdatePurchaseRequestMutation();
  const stockQuery = useProductStockLookupQuery(true);
  const canCreateProduct = usePermission(PERMISSIONS.productCreate);
  const isEdit = request !== null;
  const currency = request?.currency ?? 'RUB';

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
  const [touchedLines, setTouchedLines] = useState<Record<string, boolean>>({});
  const [justificationTouched, setJustificationTouched] = useState(false);
  const [submitAttempted, setSubmitAttempted] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [productTargetKey, setProductTargetKey] = useState<string | null>(null);
  const [productLoadingByLine, setProductLoadingByLine] = useState<Record<string, boolean>>({});
  const [removeTarget, setRemoveTarget] = useState<{ key: string; index: number } | null>(null);
  const [dirty, setDirty] = useState(false);
  const [confirmCloseOpen, setConfirmCloseOpen] = useState(false);
  const justificationId = useId();
  const justificationInputId = `${justificationId}-input`;
  const justificationCounterId = `${justificationId}-counter`;

  const stockByProductId = useMemo(() => {
    if (!stockQuery.data) return null;
    const map = new Map<number, number>();
    for (const balance of stockQuery.data) {
      map.set(balance.productId, (map.get(balance.productId) ?? 0) + balance.quantity);
    }
    return map;
  }, [stockQuery.data]);

  const validation = useMemo(
    () => validatePurchaseRequestDraft(lines, justification),
    [justification, lines],
  );
  const totals = useMemo(() => purchaseRequestDraftTotals(lines), [lines]);
  const busy = createMutation.isPending || updateMutation.isPending;

  useEffect(() => {
    if (!dirty || busy) return;

    const handleBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };

    window.addEventListener('beforeunload', handleBeforeUnload);
    return () => window.removeEventListener('beforeunload', handleBeforeUnload);
  }, [busy, dirty]);

  const backRoute = () => {
    if (request !== null) {
      navigateToPurchaseRequest(request.id);
      return;
    }
    navigate('purchase-requests');
  };

  const touch = () => {
    setDirty(true);
    setFormError(null);
  };

  const markLineTouched = (key: string) => {
    setTouchedLines((current) => (current[key] ? current : { ...current, [key]: true }));
  };

  const handleProductLoading = useCallback((key: string, loading: boolean) => {
    setProductLoadingByLine((current) =>
      current[key] === loading ? current : { ...current, [key]: loading },
    );
  }, []);

  const patchLine = (key: string, patch: Partial<PurchaseRequestDraftLine>) => {
    setLines((current) =>
      current.map((line) => (line.key === key ? { ...line, ...patch } : line)),
    );
    touch();
  };

  const selectProduct = (key: string, product: Product) => {
    setLines((current) =>
      current.map((line) =>
        line.key === key ? applyProductToDraftLine(line, product) : line,
      ),
    );
    markLineTouched(key);
    touch();
  };

  const clearProduct = (key: string) => {
    patchLine(key, { product: null, unit: '' });
    setTouchedLines((current) => {
      if (!current[key]) return current;
      const next = { ...current };
      delete next[key];
      return next;
    });
  };

  const addLine = () => {
    const nextIndex = lines.length;
    setLines((current) => [...current, createPurchaseRequestDraftLine()]);
    touch();
    window.setTimeout(() => {
      document
        .querySelector<HTMLInputElement>(
          `[data-qa="purchase-request-product-search-${nextIndex}"] input`,
        )
        ?.focus();
    }, 0);
  };

  const removeLine = (key: string) => {
    setLines((current) => current.filter((line) => line.key !== key));
    setTouchedLines((current) => {
      if (!(key in current)) return current;
      const next = { ...current };
      delete next[key];
      return next;
    });
    setProductLoadingByLine((current) => {
      if (!(key in current)) return current;
      const next = { ...current };
      delete next[key];
      return next;
    });
    touch();
    // Кнопка удаления исчезает вместе со строкой — уводим фокус на добавление.
    window.setTimeout(() => {
      document
        .querySelector<HTMLButtonElement>('[data-qa="purchase-request-add-line"]')
        ?.focus();
    }, 0);
  };

  const requestRemoveLine = (line: PurchaseRequestDraftLine, index: number) => {
    if (purchaseRequestDraftLineHasData(line)) {
      setRemoveTarget({ key: line.key, index });
      return;
    }
    removeLine(line.key);
  };

  const requestClose = () => {
    if (busy) return;
    if (dirty) {
      setConfirmCloseOpen(true);
      return;
    }
    backRoute();
  };

  const showLineErrors = (key: string) => submitAttempted || touchedLines[key] === true;

  const submit = async () => {
    setSubmitAttempted(true);
    setJustificationTouched(true);
    setTouchedLines(Object.fromEntries(lines.map((line) => [line.key, true])));

    const result = validatePurchaseRequestDraft(lines, justification);
    if (!result.valid) {
      setFormError(
        result.formError === 'Добавьте хотя бы одну позицию' ? null : result.formError,
      );
      return;
    }

    let payload: CreatePurchaseRequestPayload;
    try {
      payload = buildPurchaseRequestPayload(priority, justification, lines, {
        projectId,
        departmentId: departmentId === '' ? null : Number(departmentId),
        currency,
      });
    } catch {
      setFormError('Проверьте позиции заявки');
      return;
    }

    try {
      if (isEdit && request !== null) {
        const raw = await updateMutation.mutateAsync({ id: request.id, payload });
        const updated = purchaseRequestDetailFromApi(raw as RawPurchaseRequestDetail);
        setDirty(false);
        notifySuccess('Заявка на закупку обновлена', updated.number);
        navigateToPurchaseRequest(updated.id);
      } else {
        const raw = await createMutation.mutateAsync(payload);
        const created = purchaseRequestDetailFromApi(raw as RawPurchaseRequestDetail);
        setDirty(false);
        notifySuccess('Заявка на закупку создана', created.number);
        navigateToPurchaseRequest(created.id);
      }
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
        if (error.isValidationError) {
          const messages = Object.values(error.errorData ?? {}).flat();
          setFormError(messages[0] ?? 'Проверьте выделенные поля');
          return;
        }
        setFormError(
          isEdit
            ? 'Не удалось сохранить изменения. Повторите попытку'
            : 'Не удалось создать заявку. Повторите попытку',
        );
        notifyError(
          isEdit ? 'Не удалось изменить заявку' : 'Не удалось создать заявку',
          error.message,
        );
        return;
      }
      setFormError(
        isEdit
          ? 'Не удалось сохранить изменения. Повторите попытку'
          : 'Не удалось создать заявку. Повторите попытку',
      );
      notifyError(
        isEdit ? 'Не удалось изменить заявку' : 'Не удалось создать заявку',
        error instanceof Error ? error.message : undefined,
      );
    }
  };

  return (
    <div className={styles.page} data-qa="purchase-request-form-page">
      <PageHeader
        title={
          request !== null
            ? `Изменение заявки ${request.number}`
            : 'Новая заявка на закупку'
        }
        subtitle="Цена и НДС позиций рассчитываются из карточек товаров."
        actions={
          <Button view="flat" onClick={requestClose} disabled={busy} aria-label="Назад">
            <Button.Icon>
              <ArrowLeft width={16} height={16} aria-hidden />
            </Button.Icon>
            {isEdit ? 'К заявке' : 'К списку'}
          </Button>
        }
      />

      <ContentCard className={styles.formCard} ariaLabel="Форма заявки на закупку">
        <form
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
          noValidate
          aria-label="Форма заявки на закупку"
          aria-busy={busy}
        >
          <div className={styles.stack}>
            <section
              className={styles.section}
              aria-labelledby="purchase-request-parameters-title"
            >
              <Text
                variant="subheader-2"
                as="h2"
                id="purchase-request-parameters-title"
                className={styles.sectionTitle}
              >
                Параметры заявки
              </Text>

              <div className={styles.parametersGrid}>
                <Select
                  label="Приоритет"
                  width="max"
                  value={[priority]}
                  options={PRIORITY_OPTIONS}
                  onUpdate={(value) => {
                    setPriority((value[0] as PurchasePriority) ?? 'normal');
                    touch();
                  }}
                  disabled={busy}
                  qa="purchase-request-priority-select"
                />
                <ProjectSelect
                  label="Проект (необязательно)"
                  value={projectId}
                  onChange={(value) => {
                    setProjectId(value);
                    touch();
                  }}
                  emptyLabel="Без проекта"
                  qa="purchase-request-project-select"
                  disabled={busy}
                />
                <DepartmentSelect
                  label="Подразделение (необязательно)"
                  value={departmentId}
                  onUpdate={(value) => {
                    setDepartmentId(value);
                    touch();
                  }}
                  placeholder="Без подразделения"
                  qa="purchase-request-department-select"
                  disabled={busy}
                />
              </div>

              <div className={styles.infoRow} role="note">
                <CircleInfo
                  width={16}
                  height={16}
                  className={styles.infoIcon}
                  aria-hidden
                />
                <Text variant="body-2" color="secondary">
                  Склад, желаемую дату и поставщика определяет закупщик при
                  формировании партии — в заявке эти поля не заполняются.
                </Text>
              </div>
            </section>

            <section className={styles.section} aria-labelledby="purchase-request-lines-title">
              <div className={styles.sectionHeader}>
                <Text
                  variant="subheader-2"
                  as="h2"
                  id="purchase-request-lines-title"
                  className={styles.sectionTitle}
                >
                  Позиции
                </Text>
                <Text variant="caption-2" color="secondary">
                  Всего позиций: {lines.length}
                </Text>
              </div>

              {lines.length === 0 ? (
                <div className={styles.emptyLines}>
                  <Text color="danger" role="alert" qa="purchase-request-lines-error">
                    Добавьте хотя бы одну позицию
                  </Text>
                  <Text variant="caption-2" color="secondary">
                    Без позиции заявку создать нельзя.
                  </Text>
                </div>
              ) : (
                <div className={styles.lines}>
                  {lines.map((line, index) => {
                    const errors =
                      showLineErrors(line.key)
                        ? (validation.lineErrors[line.key] ?? {})
                        : {};
                    const pricing = purchaseRequestDraftLinePricing(line);
                    const lineTitleId = `purchase-request-line-title-${line.key}`;
                    const noteId = `purchase-request-note-${line.key}`;
                    const noteCounterId = `purchase-request-note-counter-${line.key}`;
                    const noteOverLimit = line.note.length > NOTE_MAX;
                    const priceLoading = productLoadingByLine[line.key] === true;

                    return (
                      <article
                        key={line.key}
                        className={styles.lineCard}
                        aria-labelledby={lineTitleId}
                        data-qa={`purchase-request-line-${index}`}
                      >
                        <div className={styles.lineHeader}>
                          <Text
                            variant="subheader-3"
                            as="h3"
                            id={lineTitleId}
                            className={styles.lineTitle}
                          >
                            Позиция {index + 1}
                          </Text>
                          <Button
                            view="flat"
                            size="s"
                            onClick={() => requestRemoveLine(line, index)}
                            disabled={busy}
                            aria-label={`Удалить позицию ${index + 1}`}
                            qa={`purchase-request-remove-line-${index}`}
                          >
                            <Button.Icon>
                              <TrashBin width={16} height={16} aria-hidden />
                            </Button.Icon>
                          </Button>
                        </div>

                        <ProductPicker
                          index={index}
                          product={line.product}
                          onSelect={(product) => selectProduct(line.key, product)}
                          onClear={() => clearProduct(line.key)}
                          onCreateProduct={() => setProductTargetKey(line.key)}
                          canCreateProduct={canCreateProduct}
                          stockByProductId={stockByProductId}
                          stockLoading={stockQuery.isLoading}
                          stockError={stockQuery.isError}
                          error={errors.product}
                          disabled={busy}
                          onBlur={() => markLineTouched(line.key)}
                          onLoadingChange={(loading) =>
                            handleProductLoading(line.key, loading)
                          }
                        />

                        <div className={styles.lineGrid}>
                          <TextInput
                            label="Количество"
                            value={line.quantity}
                            onUpdate={(value) => {
                              patchLine(line.key, {
                                quantity: maskDraftQuantityInput(value),
                              });
                              markLineTouched(line.key);
                            }}
                            onBlur={() => markLineTouched(line.key)}
                            validationState={errors.quantity ? 'invalid' : undefined}
                            errorMessage={
                              errors.quantity ? (
                                <span role="alert">{errors.quantity}</span>
                              ) : undefined
                            }
                            controlProps={{
                              inputMode: 'numeric',
                              pattern: '[0-9]*',
                              autoComplete: 'off',
                              style: QUANTITY_CONTROL_STYLE,
                            }}
                            disabled={busy}
                            qa={`purchase-request-quantity-${index}`}
                          />
                          <TextInput
                            label="Единица"
                            value={line.product?.unit ?? ''}
                            readOnly
                            placeholder="Из товара"
                            validationState={errors.unit ? 'invalid' : undefined}
                            errorMessage={
                              errors.unit ? (
                                <span role="alert">{errors.unit}</span>
                              ) : undefined
                            }
                            disabled={busy}
                            qa={`purchase-request-unit-${index}`}
                          />
                          <TextInput
                            label="Цена за единицу"
                            value={
                              pricing === null
                                ? ''
                                : formatKopecks(pricing.unitPrice, currency)
                            }
                            readOnly
                            placeholder="Цена не задана"
                            endContent={
                              priceLoading ? (
                                <Loader size="s" aria-hidden />
                              ) : undefined
                            }
                            controlProps={{ style: AMOUNT_CONTROL_STYLE }}
                            disabled={busy}
                            qa={`purchase-request-line-price-${index}`}
                          />
                          <TextInput
                            label="НДС"
                            value={
                              line.product === null
                                ? ''
                                : vatRateLabel(line.product.vatRate)
                            }
                            readOnly
                            placeholder="—"
                            controlProps={{ style: QUANTITY_CONTROL_STYLE }}
                            disabled={busy}
                            qa={`purchase-request-line-vat-${index}`}
                          />
                          <TextInput
                            label="Сумма"
                            value={
                              pricing === null
                                ? ''
                                : formatKopecks(pricing.amount, currency)
                            }
                            readOnly
                            placeholder="—"
                            controlProps={{ style: AMOUNT_CONTROL_STYLE }}
                            disabled={busy}
                            qa={`purchase-request-line-total-${index}`}
                          />
                        </div>

                        <div className={styles.field}>
                          <label className={styles.fieldLabel} htmlFor={noteId}>
                            Примечание к позиции (необязательно)
                          </label>
                          <TextArea
                            id={noteId}
                            placeholder="Комментарий к позиции"
                            value={line.note}
                            onUpdate={(value) => {
                              patchLine(line.key, { note: value });
                              markLineTouched(line.key);
                            }}
                            rows={3}
                            validationState={errors.note ? 'invalid' : undefined}
                            errorMessage={
                              errors.note ? (
                                <span role="alert">{errors.note}</span>
                              ) : undefined
                            }
                            note={
                              <Text
                                as="span"
                                variant="caption-2"
                                color={noteOverLimit ? 'danger' : 'secondary'}
                                id={noteCounterId}
                              >
                                {line.note.length} / {NOTE_MAX}
                              </Text>
                            }
                            controlProps={{ 'aria-describedby': noteCounterId }}
                            disabled={busy}
                            qa={`purchase-request-note-${index}`}
                          />
                        </div>
                      </article>
                    );
                  })}
                </div>
              )}

              <div className={styles.addLineRow}>
                <Button
                  view="outlined"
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

              <div
                className={styles.totals}
                data-qa="purchase-request-totals"
                aria-live="polite"
                aria-atomic="true"
              >
                <div className={styles.totalsGrid}>
                  <Text as="span" variant="body-2" color="secondary">
                    Сумма без НДС
                  </Text>
                  <Text as="span" variant="body-2" className={styles.totalValue}>
                    {totals.pricedLines === 0
                      ? '—'
                      : formatKopecks(totals.amount, currency)}
                  </Text>
                  <Text as="span" variant="body-2" color="secondary">
                    НДС
                  </Text>
                  <Text as="span" variant="body-2" className={styles.totalValue}>
                    {totals.pricedLines === 0
                      ? '—'
                      : formatKopecks(totals.vatAmount, currency)}
                  </Text>
                </div>
                <div className={styles.grandTotal}>
                  <Text as="span" variant="subheader-2">
                    Итого с НДС
                  </Text>
                  <Text
                    as="span"
                    variant="subheader-2"
                    className={styles.totalValue}
                  >
                    {totals.pricedLines === 0
                      ? '—'
                      : formatKopecks(totals.totalAmount, currency)}
                  </Text>
                </div>
                <Text
                  as="p"
                  variant="caption-2"
                  color="secondary"
                  className={styles.totalsNote}
                >
                  Позиции без цены не входят в итог. Итоговую сумму без НДС
                  рассчитывает сервер.
                </Text>
              </div>
            </section>

            <section
              className={styles.section}
              aria-labelledby="purchase-request-justification-title"
            >
              <Text
                variant="subheader-2"
                as="h2"
                id="purchase-request-justification-title"
                className={styles.sectionTitle}
              >
                Обоснование
              </Text>
              <div className={styles.field}>
                <label className={styles.fieldLabel} htmlFor={justificationInputId}>
                  Текст обоснования (необязательно)
                </label>
                <TextArea
                  id={justificationInputId}
                  placeholder="Зачем нужна закупка"
                  value={justification}
                  onUpdate={(value) => {
                    setJustification(value);
                    setJustificationTouched(true);
                    touch();
                  }}
                  rows={4}
                  validationState={
                    validation.justificationError &&
                    (justificationTouched || submitAttempted)
                      ? 'invalid'
                      : undefined
                  }
                  errorMessage={
                    validation.justificationError &&
                    (justificationTouched || submitAttempted) ? (
                      <span role="alert">{validation.justificationError}</span>
                    ) : undefined
                  }
                  note={
                    <Text
                      as="span"
                      variant="caption-2"
                      color={
                        justification.length > JUSTIFICATION_MAX
                          ? 'danger'
                          : 'secondary'
                      }
                      id={justificationCounterId}
                    >
                      {justification.length} / {JUSTIFICATION_MAX}
                    </Text>
                  }
                  controlProps={{ 'aria-describedby': justificationCounterId }}
                  disabled={busy}
                  qa="purchase-request-justification-input"
                />
              </div>
            </section>

            {formError ? (
              <Text
                variant="body-2"
                color="danger"
                role="alert"
                qa="purchase-request-form-error"
                className={styles.formError}
              >
                {formError}
              </Text>
            ) : null}

            <div className={styles.footer}>
              <Button
                view="outlined"
                size="l"
                onClick={requestClose}
                disabled={busy}
                qa="purchase-request-cancel"
              >
                Отмена
              </Button>
              <Button
                view="action"
                size="l"
                type="submit"
                loading={busy}
                disabled={busy || !validation.valid}
                qa="purchase-request-submit"
              >
                {isEdit ? 'Сохранить изменения' : 'Создать заявку'}
              </Button>
            </div>
          </div>
        </form>
      </ContentCard>

      <ProductFormModal
        open={productTargetKey !== null}
        onClose={() => setProductTargetKey(null)}
        onCreated={(product) => {
          if (productTargetKey !== null) {
            selectProduct(productTargetKey, product);
            setProductTargetKey(null);
          }
        }}
      />

      <ConfirmDialog
        open={removeTarget !== null}
        title="Удалить позицию?"
        message={
          removeTarget === null
            ? ''
            : `Позиция ${removeTarget.index + 1} содержит данные. Если удалить её сейчас, они будут потеряны.`
        }
        confirmLabel="Удалить позицию"
        cancelLabel="Оставить"
        danger
        onConfirm={() => {
          if (removeTarget !== null) removeLine(removeTarget.key);
          setRemoveTarget(null);
        }}
        onClose={() => setRemoveTarget(null)}
      />

      <ConfirmDialog
        open={confirmCloseOpen}
        title="Выйти без сохранения?"
        message="Изменения в заявке не сохранены. Если выйти сейчас, они будут потеряны."
        confirmLabel="Выйти без сохранения"
        cancelLabel="Остаться"
        danger
        onConfirm={() => {
          setConfirmCloseOpen(false);
          backRoute();
        }}
        onClose={() => setConfirmCloseOpen(false)}
      />
    </div>
  );
}
