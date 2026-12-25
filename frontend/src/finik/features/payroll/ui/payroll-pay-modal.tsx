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

import { useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Select } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { UI_DATE_FORMAT, formatDateRu, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { usePayPayrollMutation } from '../api/payroll-api';
import type { PayrollPayment } from '../../../entities/employee';
import styles from './payroll-pay-modal.module.css';

const schema = z.object({
  walletId: z.string().min(1, 'Выберите кошелёк'),
  date: z.string().min(1, 'Укажите дату выплаты'),
});

type PayrollPayValues = z.infer<typeof schema>;

function fromPay(): PayrollPayValues {
  return { walletId: '', date: today() };
}

export interface PayrollPayModalProps {
  open: boolean;
  payment: PayrollPayment | null;
  onClose: () => void;
}

/**
 * Pay accrual: POST /payroll/{id}/pay — создаёт расходную операцию на netAmount.
 * Валюта кошелька должна совпадать с валютой начисления, иначе 422.
 */
export function PayrollPayModal({ open, payment, onClose }: PayrollPayModalProps) {
  const payMutation = usePayPayrollMutation();
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });

  const form = useForm<PayrollPayValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromPay(),
  });

  // Диалог переиспользуется для разных начислений — сбрасываем кошелёк и дату.
  useEffect(() => {
    if (open) {
      form.reset(fromPay());
    }
  }, [open, form]);

  const submit = form.handleSubmit(async (values) => {
    if (!payment) return;
    try {
      await payMutation.mutateAsync({
        id: payment.id,
        payload: { walletId: Number(values.walletId), date: values.date },
      });
      notifySuccess(
        'Выплата проведена',
        `${payment.employeeName} · ${formatKopecks(payment.payableAmount ?? payment.netAmount, payment.currency)}`,
      );
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        'Не удалось провести выплату',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  });

  const walletOptions = (walletsQuery.data?.items ?? []).map((wallet) => ({
    value: String(wallet.id),
    content: `${wallet.name} (${wallet.currency})`,
    disabled: payment !== null && wallet.currency !== payment.currency,
  }));
  const hasCompatibleWallet =
    payment === null ||
    walletsQuery.data === undefined ||
    walletsQuery.data.items.some((wallet) => wallet.currency === payment.currency);

  return (
    <Dialog open={open} onClose={onClose} qa="payroll-pay-dialog" size="m">
      <Dialog.Header caption="Выплата начисления" />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма выплаты">
          <div className={styles.stack}>
            <p className={styles.hint}>
              {payment
                ? `${payment.employeeName} · ${formatDateRu(payment.periodStart)} — ${formatDateRu(payment.periodEnd)} · к выплате ${formatKopecks(payment.payableAmount ?? payment.netAmount, payment.currency)}`
                : '—'}
            </p>
            <div className={styles.field}>
              <Select
                label="Кошелёк"
                width="max"
                placeholder="Не выбран"
                value={form.watch('walletId') === '' ? [] : [form.watch('walletId')] /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
                options={walletOptions}
                onUpdate={(value) => form.setValue('walletId', value[0] ?? '', { shouldValidate: true })}
                errorMessage={form.formState.errors.walletId?.message}
                qa="payroll-pay-wallet-select"
              />
              {!hasCompatibleWallet ? (
                <p className={styles.error} role="alert">
                  Валюта кошелька не совпадает с валютой начисления
                </p>
              ) : null}
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Дата выплаты</span>
              <DatePicker
                format={UI_DATE_FORMAT}
                value={fromApiDate(form.watch('date'))}
                onUpdate={(value) => {
                  if (value) {
                    form.setValue('date', toApiDate(value), { shouldValidate: true });
                  }
                }}
                className={styles.dateControl}
              />
            </div>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply="Выплатить"
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'payroll-pay-submit', disabled: !hasCompatibleWallet }}
      />
    </Dialog>
  );
}
