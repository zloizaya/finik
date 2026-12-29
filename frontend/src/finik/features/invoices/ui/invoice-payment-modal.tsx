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

import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Select, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../../shared/api/http-client';
import { MoneyInput } from '../../../shared/ui';
import { formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { toApiDate, UI_DATE_FORMAT, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { applyServerErrors } from '../../../shared/lib/form';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useRegisterPaymentMutation } from '../api/invoices-api';
import type { Invoice } from '../../../entities/invoice';
import type { Wallet } from '../../../entities/wallet';
import styles from './invoice-payment-modal.module.css';

const schema = z
  .object({
    amount: z
      .string()
      .trim()
      .min(1, 'Введите сумму')
      .max(20, 'Слишком большое значение')
      .refine((value) => {
        const kopecks = parseRublesInput(value);
        return kopecks !== null && kopecks > 0;
      }, { message: 'Сумма должна быть больше нуля' }),
    walletId: z.string().min(1, 'Выберите кошелёк'),
    date: z.string().min(1, 'Укажите дату'),
  });

type PaymentFormValues = z.infer<typeof schema>;

const EMPTY_VALUES: PaymentFormValues = {
  amount: '',
  walletId: '',
  date: today(),
};

function paymentErrorMessage(error: unknown, invoice: Invoice): string {
  if (error instanceof ApiError) {
    const message = error.message.toLowerCase();
    if (message.includes('exceeds') || message.includes('outstanding') || message.includes('остат')) {
      return `Сумма превышает остаток к оплате (${formatKopecks(invoice.outstanding, invoice.currency)}).`;
    }
    if (error.status === 409) {
      return 'Счёт уже оплачен или отменён — платёж не может быть зарегистрирован.';
    }
    return error.message;
  }
  if (error instanceof Error) return error.message;
  return 'Не удалось зарегистрировать платёж.';
}

export function InvoicePaymentModal({
  open,
  invoice,
  onClose,
}: {
  open: boolean;
  invoice: Invoice | null;
  onClose: () => void;
}) {
  const registerMutation = useRegisterPaymentMutation();
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const wallets = walletsQuery.data?.items ?? [];
  const [serverError, setServerError] = useState<string | null>(null);

  const form = useForm<PaymentFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset({ ...EMPTY_VALUES, date: today() });
      setServerError(null);
    }
  }, [open, form]);

  const submit = form.handleSubmit(async (values) => {
    if (!invoice) return;
    setServerError(null);
    const amount = parseRublesInput(values.amount);
    if (amount === null) return;
    if (amount <= 0) {
      form.setError('amount', { type: 'manual', message: 'Сумма должна быть больше нуля' });
      return;
    }
    if (invoice.outstanding <= 0) {
      form.setError('amount', { type: 'manual', message: 'Счёт полностью оплачен' });
      return;
    }
    if (amount > invoice.outstanding) {
      form.setError('amount', {
        type: 'manual',
        message: `Сумма превышает остаток к оплате (${formatKopecks(invoice.outstanding, invoice.currency)})`,
      });
      return;
    }
    try {
      await registerMutation.mutateAsync({
        id: invoice.id,
        payload: {
          amount,
          walletId: Number(values.walletId),
          date: values.date,
        },
      });
      notifySuccess('Платёж зарегистрирован', `Счёт ${invoice.number}`);
      onClose();
    } catch (error) {
      const message = paymentErrorMessage(error, invoice);
      setServerError(message);
      if (error instanceof ApiError && error.status === 422) {
        if (Object.keys(error.errorData).length > 0) {
          applyServerErrors(error, form.setError);
        }
        return;
      }
      notifyError('Не удалось зарегистрировать платёж', message);
    }
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const dateValue = dateTime({ input: form.watch('date') || today(), format: 'YYYY-MM-DD' });

  return (
    <Dialog open={open} onClose={onClose} qa="invoice-payment-dialog" size="l">
      <Dialog.Header caption={`Платёж по счёту ${invoice?.number ?? ''}`} />
      <Dialog.Body>
        {invoice ? (
          <div className={styles.outstanding} data-qa="invoice-payment-outstanding">
            <Text variant="caption-1" color="secondary">
              Остаток к оплате
            </Text>
            <Text variant="subheader-2">
              {formatKopecks(invoice.outstanding, invoice.currency)}
            </Text>
            <Text variant="caption-2" color="secondary">
              Максимальная сумма платежа — остаток по счёту
            </Text>
          </div>
        ) : null}
        {serverError ? (
          <div className={styles.errorBanner} role="alert" data-qa="invoice-payment-error">
            {serverError}
          </div>
        ) : null}
        <form onSubmit={submit} noValidate aria-label="Форма платежа по счёту">
          <div className={styles.grid}>
            <MoneyInput
              label="Сумма"
              currency={invoice?.currency ?? 'RUB'}
              value={form.watch('amount')}
              onUpdate={(value) => {
                setServerError(null);
                form.setValue('amount', value, { shouldValidate: true });
              }}
              validationState={form.formState.errors.amount ? 'invalid' : undefined}
              errorMessage={form.formState.errors.amount?.message}
              qa="invoice-payment-amount-input"
            />
            <DatePicker
              label="Дата"
              value={dateValue}
              onUpdate={(value: DateTime | null) => {
                if (value && isDateTimeValid(value)) {
                  form.setValue('date', toApiDate(value), { shouldValidate: true });
                }
              }}
              format={UI_DATE_FORMAT}
            />
          </div>
          <div className={styles.spacing}>
            <Select
              label="Кошелёк"
              width="max"
              placeholder="Выберите кошелёк"
              value={form.watch('walletId') ? [form.watch('walletId')] : []}
              loading={walletsQuery.isLoading}
              onUpdate={(values) => form.setValue('walletId', values[0] ?? '', { shouldValidate: true })}
              validationState={form.formState.errors.walletId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.walletId?.message}
              qa="invoice-payment-wallet-select"
            >
              {wallets.map((wallet: Wallet) => (
                <Select.Option key={wallet.id} value={String(wallet.id)}>
                  {wallet.name} ({wallet.currency})
                </Select.Option>
              ))}
            </Select>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting || registerMutation.isPending}
        textButtonCancel="Отмена"
        textButtonApply="Зарегистрировать"
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}
