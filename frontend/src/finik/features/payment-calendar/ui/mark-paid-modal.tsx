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

import { useEffect, useMemo } from 'react';
import { z } from 'zod';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { Select, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { formatDateRu } from '../../../shared/lib/date';
import { formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { ScheduledPayment } from '../../../entities/payment';
import { useMarkScheduledPaymentPaidMutation } from '../api/payment-calendar-api';
import { useTransactionsQuery } from '../../transactions/api/transaction-api';
import { EMPTY_TRANSACTION_FILTERS } from '../../../entities/transaction-filters';
import styles from './mark-paid-modal.module.css';

const schema = z.object({
  transactionId: z.string().min(1, 'Выберите транзакцию'),
  amount: z.string().min(1, 'Укажите сумму'),
});

type MarkPaidValues = z.infer<typeof schema>;

const EMPTY_VALUES: MarkPaidValues = { transactionId: '', amount: '' };

export function MarkPaidModal({
  payment,
  onClose,
}: {
  payment: ScheduledPayment | null;
  onClose: () => void;
}) {
  const markMutation = useMarkScheduledPaymentPaidMutation();
  const transactionsQuery = useTransactionsQuery(EMPTY_TRANSACTION_FILTERS);

  const form = useForm<MarkPaidValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  const expectedType = payment?.direction === 'in' ? 'income' : 'expense';

  const candidates = useMemo(
    () =>
      (transactionsQuery.data?.items ?? [])
        .filter((tx) => tx.type === expectedType)
        .sort((a, b) => (a.date < b.date ? 1 : -1)),
    [transactionsQuery.data, expectedType],
  );

  useEffect(() => {
    if (payment) {
      form.reset({
        transactionId: '',
        amount: payment.outstanding > 0 ? String(payment.outstanding / 100).replace('.', ',') : '',
      });
    }
  }, [payment, form]);

  if (!payment) return null;

  const transactionOptions = [
    { value: '', content: 'Выберите транзакцию' },
    ...candidates.map((tx) => ({
      value: String(tx.id),
      content: `${formatDateRu(tx.date)} · ${tx.description ?? tx.walletName} · ${formatKopecks(tx.amount)}`,
    })),
  ];

  const submit = form.handleSubmit(async (values) => {
    const amount = parseRublesInput(values.amount);
    if (amount === null) {
      form.setError('amount', { type: 'manual', message: 'Введите корректную сумму' });
      return;
    }
    try {
      await markMutation.mutateAsync({
        id: payment.id,
        payload: { transactionId: Number(values.transactionId), amount },
      });
      notifySuccess('Оплата отмечена', `платёж от ${formatDateRu(payment.dueDate)}`);
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError('Не удалось отметить оплату', error instanceof Error ? error.message : undefined);
    }
  });

  return (
    <Dialog open onClose={onClose} qa="mark-paid-dialog">
      <Dialog.Header caption={`Отметить оплату · ${formatDateRu(payment.dueDate)}`} />
      <Dialog.Body>
        <div className={styles.stack}>
          <Text variant="body-2" color="secondary" className={styles.outstanding}>
            Остаток к оплате: {formatKopecks(payment.outstanding)} из {formatKopecks(payment.amount)}
          </Text>
          <form onSubmit={submit} noValidate aria-label="Форма отметки оплаты">
            <div className={styles.stack}>
              <Select
                label="Транзакция"
                width="max"
                filterable
                filterPlaceholder="Поиск по описанию"
                value={form.watch('transactionId') ? [form.watch('transactionId')] : [] /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
                options={transactionOptions}
                onUpdate={(value) =>
                  form.setValue('transactionId', value[0] ?? '', { shouldValidate: true })
                }
                validationState={form.formState.errors.transactionId ? 'invalid' : undefined}
                errorMessage={form.formState.errors.transactionId?.message}
                qa="mark-paid-transaction-input"
              />
              <TextInput
                label="Сумма (₽)"
                placeholder="100000"
                value={form.watch('amount')}
                onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
                validationState={form.formState.errors.amount ? 'invalid' : undefined}
                errorMessage={form.formState.errors.amount?.message}
                qa="mark-paid-amount-input"
              />
            </div>
          </form>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void submit()}
        onClickButtonCancel={onClose}
        textButtonApply="Отметить"
        textButtonCancel="Отмена"
        loading={markMutation.isPending}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}