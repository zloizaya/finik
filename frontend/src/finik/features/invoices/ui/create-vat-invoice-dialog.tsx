'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Select, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import {
  invoiceTotalAmount,
  invoiceVatAmount,
  type Invoice,
} from '../../../entities/invoice';
import { VAT_INVOICE_KIND_LABELS, type VatInvoice } from '../../../entities/vat-invoice';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import {
  asKopecks,
  formatKopecks,
  minorUnitsToInput,
  parseRublesInput,
} from '../../../shared/lib/money';
import { toApiDate, UI_DATE_FORMAT } from '../../../shared/lib/date';
import { notifyError, notifySuccessLink } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import { useCreateVatInvoiceMutation } from '../api/vat-invoices-api';
import { percentOf } from '../model/invoice-totals';
import styles from './invoice-documents-tab.module.css';

const schema = z.object({
  number: z.string().trim().min(1, 'Укажите номер').max(64, 'Не более 64 символов'),
  kind: z.enum(['sale', 'purchase']),
  issuedAt: z.string().min(1, 'Укажите дату'),
  vatRate: z.string().min(1, 'Выберите ставку НДС'),
  netAmount: z
    .string()
    .trim()
    .min(1, 'Введите сумму без НДС')
    .refine((value) => {
      const kopecks = parseRublesInput(value);
      return kopecks !== null && kopecks >= 0;
    }, 'Некорректная сумма'),
});

type FormValues = z.infer<typeof schema>;

function defaultRate(invoice: Invoice): string {
  const total = invoiceTotalAmount(invoice);
  const vat = invoiceVatAmount(invoice);
  const net = total - vat;
  if (vat <= 0 || net <= 0) return '0';
  const approx = Math.round((vat / net) * 100);
  return ['0', '10', '20'].includes(String(approx)) ? String(approx) : '20';
}

function initialValues(invoice: Invoice): FormValues {
  const total = invoiceTotalAmount(invoice);
  const vat = invoiceVatAmount(invoice);
  const net = Math.max(0, total - vat);
  return {
    number: `СФ-${invoice.number}`.slice(0, 64),
    kind: invoice.kind === 'receivable' ? 'sale' : 'purchase',
    issuedAt: invoice.issuedAt,
    vatRate: defaultRate(invoice),
    netAmount: minorUnitsToInput(asKopecks(net), 2),
  };
}

export function CreateVatInvoiceDialog({
  open,
  invoice,
  onClose,
}: {
  open: boolean;
  invoice: Invoice;
  onClose: () => void;
}) {
  const createMutation = useCreateVatInvoiceMutation();
  const [serverError, setServerError] = useState<string | null>(null);
  const form = useForm<FormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: initialValues(invoice),
  });

  useEffect(() => {
    if (open) {
      form.reset(initialValues(invoice));
      setServerError(null);
    }
  }, [open, invoice, form]);

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const netRaw = form.watch('netAmount');
  const rateRaw = form.watch('vatRate');
  const netKopecks = parseRublesInput(netRaw) ?? 0;
  const rate = Number(rateRaw);
  const vatPreview = Number.isFinite(rate) ? percentOf(netKopecks, rate) : 0;
  const grossPreview = netKopecks + vatPreview;

  const issuedAtRaw = form.watch('issuedAt');
  const issuedAtValue = issuedAtRaw ? dateTime({ input: issuedAtRaw, format: 'YYYY-MM-DD' }) : null;

  const hasRecipient = invoice.counterpartyId !== null || invoice.contactId !== null;

  const submit = form.handleSubmit(async (values) => {
    setServerError(null);
    if (!hasRecipient) {
      setServerError('У счёта не указан контрагент или контакт — счёт-фактуру создать нельзя.');
      return;
    }
    const netAmount = parseRublesInput(values.netAmount);
    if (netAmount === null) return;
    const vatRate = Number(values.vatRate);
    if (!Number.isInteger(vatRate) || vatRate < 0 || vatRate > 100) return;
    try {
      const created: VatInvoice = await createMutation.mutateAsync({
        number: values.number.trim(),
        kind: values.kind,
        issuedAt: values.issuedAt,
        netAmount,
        vatRate,
        ...(invoice.counterpartyId !== null ? { counterpartyId: invoice.counterpartyId } : {}),
        ...(invoice.contactId !== null ? { contactId: invoice.contactId } : {}),
        ...(invoice.contractId !== null ? { contractId: invoice.contractId } : {}),
        invoiceId: invoice.id,
      });
      notifySuccessLink(
        'Счёт-фактура создан',
        `${created.number} · ${formatKopecks(created.grossAmount)}`,
        { label: 'Документы счёта', href: `#/invoices/${invoice.id}?tab=documents` },
      );
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
      }
      const message = error instanceof Error ? error.message : 'Не удалось создать счёт-фактуру.';
      setServerError(message);
      notifyError('Не удалось создать счёт-фактуру', message);
    }
  });

  const rateOptions = ['0', '10', '20'];
  if (!rateOptions.includes(form.watch('vatRate'))) {
    rateOptions.push(form.watch('vatRate'));
  }

  return (
    <Dialog open={open} onClose={onClose} qa="invoice-vat-create-dialog" size="l">
      <Dialog.Header caption={`Счёт-фактура по счёту ${invoice.number}`} />
      <Dialog.Body>
        {serverError ? (
          <div className={styles.alert} role="alert" data-qa="invoice-vat-create-error">
            {serverError}
          </div>
        ) : null}
        <form onSubmit={submit} noValidate aria-label="Форма счёта-фактуры">
          <div className={styles.dialogGrid}>
            <div>
              <TextInput
                label="Номер"
                value={form.watch('number')}
                onUpdate={(value) => form.setValue('number', value, { shouldValidate: true })}
                errorMessage={form.formState.errors.number?.message}
                validationState={form.formState.errors.number ? 'invalid' : undefined}
                qa="invoice-vat-number-input"
              />
            </div>
            <div>
              <Select
                label="Вид"
                width="max"
                value={[form.watch('kind')]}
                onUpdate={(values) => {
                  const next = values[0];
                  if (next === 'sale' || next === 'purchase') {
                    form.setValue('kind', next, { shouldValidate: true });
                  }
                }}
                qa="invoice-vat-kind-select"
              >
                {Object.entries(VAT_INVOICE_KIND_LABELS).map(([value, label]) => (
                  <Select.Option key={value} value={value}>
                    {label}
                  </Select.Option>
                ))}
              </Select>
            </div>
          </div>
          <div className={styles.dialogGrid}>
            <div>
              <span className={styles.fieldLabel}>Дата выставления</span>
              <DatePicker
                value={issuedAtValue}
                onUpdate={(value: DateTime | null) => {
                  if (value && isDateTimeValid(value)) {
                    form.setValue('issuedAt', toApiDate(value), { shouldValidate: true });
                  }
                }}
                format={UI_DATE_FORMAT}
              />
            </div>
            <div>
              <Select
                label="Ставка НДС"
                width="max"
                value={[form.watch('vatRate')]}
                onUpdate={(values) => {
                  form.setValue('vatRate', values[0] ?? '20', { shouldValidate: true });
                }}
                qa="invoice-vat-rate-select"
              >
                {rateOptions.map((option) => (
                  <Select.Option key={option} value={option}>
                    {option === '0' ? '0%' : `${option}%`}
                  </Select.Option>
                ))}
              </Select>
            </div>
          </div>
          <div className={styles.dialogSpacing}>
            <MoneyInput
              label="Сумма без НДС"
              value={form.watch('netAmount')}
              onUpdate={(value) => form.setValue('netAmount', value, { shouldValidate: true })}
              validationState={form.formState.errors.netAmount ? 'invalid' : undefined}
              errorMessage={form.formState.errors.netAmount?.message}
              qa="invoice-vat-net-input"
            />
          </div>
          <div className={styles.vatPreview} aria-live="polite">
            <span>НДС: {formatKopecks(asKopecks(vatPreview))}</span>
            <span>Итого с НДС: {formatKopecks(asKopecks(grossPreview))}</span>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting || createMutation.isPending}
        textButtonCancel="Отмена"
        textButtonApply="Создать"
        propsButtonApply={{ view: 'action', disabled: !hasRecipient }}
      />
    </Dialog>
  );
}
