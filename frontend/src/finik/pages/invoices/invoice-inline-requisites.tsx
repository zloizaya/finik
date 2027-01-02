'use client';

import { useEffect, useRef, useState, type FocusEvent, type KeyboardEvent } from 'react';
import { Button, TextInput, Tooltip } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import { Pencil, Copy } from '@gravity-ui/icons';
import type { Invoice } from '../../entities/invoice';
import { ApiError } from '../../shared/api/http-client';
import { formatDateRu, fromApiDate, toApiDate, UI_DATE_FORMAT } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { canEditInvoice } from '../../features/invoices/model/invoice-detail-model';
import { useUpdateInvoiceMutation } from '../../features/invoices/api/invoices-api';
import styles from './invoice-detail-page.module.css';

interface InvoiceInlineRequisitesProps {
  invoice: Invoice;
  canUpdate: boolean;
  editDisabledReason?: string | null;
}

type InlineField = 'number' | 'issuedAt';

function fieldError(error: unknown, field: InlineField): string {
  if (error instanceof ApiError) {
    if (error.status === 403) {
      return 'Недостаточно прав для изменения счёта.';
    }
    if (error.status === 422) {
      const serverMessage = error.errorData[field]?.[0];
      if (serverMessage && /[А-Яа-яЁё]/.test(serverMessage)) return serverMessage;
      return field === 'number'
        ? 'Укажите корректный номер счёта (не более 64 символов).'
        : 'Укажите корректную дату счёта.';
    }
    if (error.status === 409) {
      if (/already exists/i.test(error.message)) {
        return 'Счёт с таким номером уже существует у этого контрагента.';
      }
      return 'Оплаченный или отменённый счёт нельзя изменить.';
    }
    if (error.status >= 500 || error.status === 0) {
      return 'Не удалось сохранить изменения. Проверьте соединение и попробуйте ещё раз.';
    }
    return error.message || 'Не удалось сохранить изменения.';
  }
  return error instanceof Error ? error.message : 'Не удалось сохранить изменения.';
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

export function InvoiceInlineRequisites({
  invoice,
  canUpdate,
  editDisabledReason,
}: InvoiceInlineRequisitesProps) {
  const statusEditable = canEditInvoice(invoice);
  const editable = canUpdate && statusEditable;
  const mutation = useUpdateInvoiceMutation();

  const [editing, setEditingState] = useState<InlineField | null>(null);
  const [draftNumber, setDraftNumber] = useState(invoice.number);
  const [draftDate, setDraftDate] = useState(invoice.issuedAt);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSavingState] = useState(false);

  const editingRef = useRef<InlineField | null>(null);
  const savingRef = useRef(false);
  const draftNumberRef = useRef(invoice.number);
  const draftDateRef = useRef(invoice.issuedAt);
  const pickerOpenRef = useRef(false);
  const pendingFocusRef = useRef<InlineField | null>(null);
  const numberFieldRef = useRef<HTMLDivElement>(null);
  const dateFieldRef = useRef<HTMLDivElement>(null);

  const setEditing = (field: InlineField | null) => {
    editingRef.current = field;
    setEditingState(field);
  };

  const setSaving = (value: boolean) => {
    savingRef.current = value;
    setSavingState(value);
  };

  useEffect(() => {
    if (!statusEditable && editingRef.current !== null) {
      setEditing(null);
      setSaving(false);
      setError(null);
    }
  }, [statusEditable]);

  useEffect(() => {
    if (editing !== null || pendingFocusRef.current === null) return;
    const field = pendingFocusRef.current;
    pendingFocusRef.current = null;
    const root = field === 'number' ? numberFieldRef.current : dateFieldRef.current;
    const trigger = root?.querySelector<HTMLElement>('[data-inline-trigger]');
    window.setTimeout(() => trigger?.focus(), 0);
  }, [editing]);

  const focusEditor = (field: InlineField) => {
    const root = field === 'number' ? numberFieldRef.current : dateFieldRef.current;
    window.setTimeout(() => root?.querySelector<HTMLInputElement>('input')?.focus(), 0);
  };

  const startEdit = (field: InlineField) => {
    if (!editable || savingRef.current) return;
    if (field === 'number') {
      setDraftNumber(invoice.number);
      draftNumberRef.current = invoice.number;
    } else {
      setDraftDate(invoice.issuedAt);
      draftDateRef.current = invoice.issuedAt;
    }
    setError(null);
    pickerOpenRef.current = false;
    setEditing(field);
  };

  const finishEdit = (returnFocus = true) => {
    if (returnFocus && editingRef.current !== null) {
      pendingFocusRef.current = editingRef.current;
    }
    setEditing(null);
    setError(null);
    pickerOpenRef.current = false;
  };

  const cancelEdit = () => {
    if (savingRef.current) return;
    finishEdit(true);
  };

  const saveNumber = async () => {
    if (savingRef.current || editingRef.current !== 'number') return;
    const next = draftNumberRef.current.trim();
    if (next === '') {
      setError('Введите номер счёта.');
      focusEditor('number');
      return;
    }
    if (next.length > 64) {
      setError('Номер счёта не должен превышать 64 символа.');
      focusEditor('number');
      return;
    }
    if (next === invoice.number) {
      finishEdit(true);
      return;
    }

    setSaving(true);
    setError(null);
    try {
      const updated = await mutation.mutateAsync({ id: invoice.id, payload: { number: next } });
      notifySuccess('Номер счёта обновлён', updated.number);
      setSaving(false);
      pendingFocusRef.current = 'number';
      finishEdit(true);
    } catch (saveError) {
      const message = fieldError(saveError, 'number');
      setSaving(false);
      setError(message);
      notifyError('Не удалось изменить номер счёта', message);
      focusEditor('number');
    }
  };

  const saveDate = async (value = draftDateRef.current) => {
    if (savingRef.current || editingRef.current !== 'issuedAt') return;
    const next = value.trim();
    if (next === '') {
      setError('Укажите дату счёта.');
      focusEditor('issuedAt');
      return;
    }
    if (fromApiDate(next) === null) {
      setError('Укажите корректную дату счёта.');
      focusEditor('issuedAt');
      return;
    }
    if (next === invoice.issuedAt) {
      finishEdit(true);
      return;
    }

    setSaving(true);
    setError(null);
    try {
      const updated = await mutation.mutateAsync({ id: invoice.id, payload: { issuedAt: next } });
      notifySuccess('Дата счёта обновлена', formatDateRu(updated.issuedAt));
      setSaving(false);
      pendingFocusRef.current = 'issuedAt';
      finishEdit(true);
    } catch (saveError) {
      const message = fieldError(saveError, 'issuedAt');
      setSaving(false);
      setError(message);
      notifyError('Не удалось изменить дату счёта', message);
      focusEditor('issuedAt');
    }
  };

  const handleBlur = (field: InlineField, event: FocusEvent<HTMLDivElement>) => {
    if (savingRef.current || editingRef.current !== field) return;
    const container = event.currentTarget;
    const related = event.relatedTarget;
    if (related instanceof Node && container.contains(related)) return;
    if (field === 'issuedAt' && pickerOpenRef.current) return;
    window.setTimeout(() => {
      if (editingRef.current !== field || savingRef.current) return;
      if (container.contains(document.activeElement)) return;
      if (field === 'issuedAt' && pickerOpenRef.current) return;
      if (field === 'number') void saveNumber();
      else void saveDate();
    }, 0);
  };

  const handleNumberKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      void saveNumber();
    } else if (event.key === 'Escape') {
      event.preventDefault();
      cancelEdit();
    }
  };

  const handleDateKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      void saveDate();
    } else if (event.key === 'Escape') {
      event.preventDefault();
      cancelEdit();
    }
  };

  const dateValue = draftDate ? fromApiDate(draftDate) : null;
  const statusDeniedReason =
    canUpdate && !statusEditable
      ? editDisabledReason ?? 'Оплаченный или отменённый счёт нельзя изменить'
      : null;

  const editButton = (field: InlineField, label: string) => {
    if (!canUpdate) return null;
    const button = (
      <Button
        view="flat"
        size="s"
        disabled={!editable || saving}
        onClick={() => startEdit(field)}
        aria-label={label}
        qa={`invoice-inline-${field === 'number' ? 'number' : 'date'}-edit`}
        className={styles.inlineEditButton}
        data-inline-trigger={editable ? 'true' : undefined}
      >
        <Button.Icon>
          <Pencil width={14} height={14} aria-hidden />
        </Button.Icon>
      </Button>
    );
    if (!statusDeniedReason) return button;
    return (
      <Tooltip content={statusDeniedReason} disablePortal>
        <span className={styles.disabledWrap} tabIndex={0}>
          {button}
        </span>
      </Tooltip>
    );
  };

  return (
    <>
      <div className={styles.field} data-qa="invoice-detail-number" ref={numberFieldRef}>
        <dt className={styles.fieldLabel}>Номер</dt>
        <dd className={styles.fieldValue}>
          {editing === 'number' ? (
            <div
              className={styles.inlineEditor}
              onBlur={(event) => handleBlur('number', event)}
            >
              <TextInput
                value={draftNumber}
                onUpdate={(value) => {
                  setDraftNumber(value);
                  draftNumberRef.current = value;
                  if (error) setError(null);
                }}
                onKeyDown={handleNumberKeyDown}
                size="m"
                autoFocus
                disabled={saving}
                aria-label="Номер счёта"
                validationState={error ? 'invalid' : undefined}
                qa="invoice-inline-number-input"
                className={styles.inlineInput}
              />
              <div className={styles.inlineActions}>
                <Button
                  view="outlined"
                  size="s"
                  loading={saving}
                  disabled={saving}
                  onClick={() => void saveNumber()}
                  qa="invoice-inline-number-save"
                >
                  {error ? 'Повторить' : 'Сохранить'}
                </Button>
                <Button
                  view="flat"
                  size="s"
                  disabled={saving}
                  onClick={cancelEdit}
                  qa="invoice-inline-number-cancel"
                >
                  Отмена
                </Button>
              </div>
            </div>
          ) : (
            <>
              <span className={styles.fieldValueText}>
                {editable ? (
                  <button
                    type="button"
                    className={styles.inlineValueButton}
                    onClick={() => startEdit('number')}
                    aria-label={`Редактировать номер счёта: ${invoice.number}`}
                    data-qa="invoice-inline-number-value"
                    data-inline-trigger="true"
                  >
                    <span className={styles.numberValue}>{invoice.number}</span>
                  </button>
                ) : (
                  <span className={styles.numberValue}>{invoice.number}</span>
                )}
              </span>
              {editButton('number', 'Редактировать номер счёта')}
              <CopyButton
                text={invoice.number}
                label="Скопировать номер счёта"
                qa="invoice-detail-number-copy"
              />
            </>
          )}
          {editing === 'number' && error ? (
            <div className={styles.inlineFieldError} role="alert" data-qa="invoice-inline-number-error">
              {error}
            </div>
          ) : null}
        </dd>
      </div>

      <div className={styles.field} data-qa="invoice-detail-issued-at" ref={dateFieldRef}>
        <dt className={styles.fieldLabel}>Дата счёта</dt>
        <dd className={styles.fieldValue}>
          {editing === 'issuedAt' ? (
            <div
              className={styles.inlineEditor}
              onBlur={(event) => handleBlur('issuedAt', event)}
            >
              <div data-qa="invoice-inline-date-input" className={styles.inlineDateInput}>
                <DatePicker
                value={dateValue}
                onUpdate={(value) => {
                  if (value === null) {
                    setDraftDate('');
                    draftDateRef.current = '';
                    if (error) setError(null);
                    return;
                  }
                  if (isDateTimeValid(value)) {
                    const next = toApiDate(value);
                    setDraftDate(next);
                    draftDateRef.current = next;
                    if (error) setError(null);
                  }
                }}
                onOpenChange={(open, reason) => {
                  pickerOpenRef.current = open;
                  if (!open && reason === 'ValueSelected') {
                    window.setTimeout(() => void saveDate(draftDateRef.current), 0);
                  }
                }}
                onKeyDown={handleDateKeyDown}
                format={UI_DATE_FORMAT}
                autoFocus
                disabled={saving}
                aria-label="Дата счёта"
                validationState={error ? 'invalid' : undefined}
                />
              </div>
              <div className={styles.inlineActions}>
                <Button
                  view="outlined"
                  size="s"
                  loading={saving}
                  disabled={saving}
                  onClick={() => void saveDate()}
                  qa="invoice-inline-date-save"
                >
                  {error ? 'Повторить' : 'Сохранить'}
                </Button>
                <Button
                  view="flat"
                  size="s"
                  disabled={saving}
                  onClick={cancelEdit}
                  qa="invoice-inline-date-cancel"
                >
                  Отмена
                </Button>
              </div>
            </div>
          ) : (
            <>
              <span className={styles.fieldValueText}>
                {editable ? (
                  <button
                    type="button"
                    className={styles.inlineValueButton}
                    onClick={() => startEdit('issuedAt')}
                    aria-label={`Редактировать дату счёта: ${formatDateRu(invoice.issuedAt)}`}
                    data-qa="invoice-inline-date-value"
                    data-inline-trigger="true"
                  >
                    {formatDateRu(invoice.issuedAt)}
                  </button>
                ) : (
                  formatDateRu(invoice.issuedAt)
                )}
              </span>
              {editButton('issuedAt', 'Редактировать дату счёта')}
              <CopyButton
                text={formatDateRu(invoice.issuedAt)}
                label="Скопировать дату счёта"
                qa="invoice-detail-issued-at-copy"
              />
            </>
          )}
          {editing === 'issuedAt' && error ? (
            <div className={styles.inlineFieldError} role="alert" data-qa="invoice-inline-date-error">
              {error}
            </div>
          ) : null}
        </dd>
      </div>
    </>
  );
}
