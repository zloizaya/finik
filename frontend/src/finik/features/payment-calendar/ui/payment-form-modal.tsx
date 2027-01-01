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
import { z } from 'zod';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { toApiDate } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import type { ScheduledPayment, ScheduledPaymentDirection } from '../../../entities/payment';
import {
  useCreateScheduledPaymentMutation,
  useUpdateScheduledPaymentMutation,
} from '../api/payment-calendar-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { ProjectSelect } from '../../projects/ui/project-select';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { CounterpartySelect } from '../../counterparties/ui/counterparty-select';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import styles from './payment-form-modal.module.css';

const schema = z
  .object({
    dueDate: z.string().min(1, 'Укажите дату'),
    amount: z.string().min(1, 'Укажите сумму'),
    direction: z.enum(['in', 'out']),
    walletId: z.string(),
    counterpartyId: z.string(),
    projectId: z.string(),
    departmentId: z.string(),
    description: z.string().max(1000, 'Не больше 1000 символов'),
  });

type PaymentFormValues = z.infer<typeof schema>;

const EMPTY_VALUES: PaymentFormValues = {
  dueDate: '',
  amount: '',
  direction: 'out',
  walletId: '',
  counterpartyId: '',
  projectId: '',
  departmentId: '',
  description: '',
};

function fromPayment(payment: ScheduledPayment): PaymentFormValues {
  return {
    dueDate: payment.dueDate,
    amount: String(payment.amount / 100).replace('.', ','),
    direction: payment.direction,
    walletId: payment.walletId === null ? '' : String(payment.walletId),
    counterpartyId: payment.counterpartyId === null ? '' : String(payment.counterpartyId),
    projectId: payment.projectId === null ? '' : String(payment.projectId),
    departmentId: payment.departmentId ? String(payment.departmentId) : '',
    description: payment.description ?? '',
  };
}

export function PaymentFormModal({
  open,
  mode,
  payment,
  onClose,
}: {
  open: boolean;
  mode: 'create' | 'edit';
  payment: ScheduledPayment | null;
  onClose: () => void;
}) {
  const isEdit = mode === 'edit';
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const createMutation = useCreateScheduledPaymentMutation();
  const updateMutation = useUpdateScheduledPaymentMutation();
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });

  const form = useForm<PaymentFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(isEdit && payment ? fromPayment(payment) : EMPTY_VALUES);
    }
  }, [open, isEdit, payment, form]);

  const walletOptions = [
    { value: '', content: 'Без кошелька' },
    ...(walletsQuery.data?.items ?? []).map((wallet) => ({ value: String(wallet.id), content: wallet.name })),
  ];

  const submit = form.handleSubmit(async (values) => {
    const amount = parseRublesInput(values.amount);
    if (amount === null) {
      form.setError('amount', { type: 'manual', message: 'Введите корректную сумму в рублях' });
      return;
    }
    const payload = {
      dueDate: values.dueDate,
      amount,
      direction: values.direction as ScheduledPaymentDirection,
      walletId: values.walletId === '' ? null : Number(values.walletId),
      ...(counterpartyEnabled
        ? { counterpartyId: values.counterpartyId === '' ? null : Number(values.counterpartyId) }
        : {}),
      projectId: values.projectId === '' ? null : Number(values.projectId),
      departmentId: values.departmentId === '' ? null : Number(values.departmentId),
      description: values.description.trim() === '' ? null : values.description.trim(),
    };
    try {
      if (isEdit && payment) {
        await updateMutation.mutateAsync({
          id: payment.id,
          payload: payload as unknown as Record<string, unknown>,
        });
        notifySuccess('Платёж обновлён', formatKopecks(amount));
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Платёж создан', formatKopecks(amount));
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить платёж' : 'Не удалось создать платёж',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const dueDateValue = form.watch('dueDate')
    ? dateTime({ input: form.watch('dueDate'), format: 'YYYY-MM-DD' })
    : null;
  const handleDateUpdate = (value: DateTime | null): void => {
    if (value && isDateTimeValid(value)) {
      form.setValue('dueDate', toApiDate(value), { shouldValidate: true });
    }
  };

  const submitting = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} qa="scheduled-payment-dialog">
      <Dialog.Header caption={isEdit ? 'Изменить платёж' : 'Новый плановый платёж'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма планового платежа">
          <div className={styles.stack}>
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Дата</span>
                <DatePicker
                  format="DD.MM.YYYY"
                  value={dueDateValue}
                  onUpdate={handleDateUpdate}
                  className={styles.dateControl}
                />
              </div>
              <div className={styles.field}>
                <TextInput
                  label="Сумма (₽)"
                  placeholder="100000"
                  value={form.watch('amount')}
                  onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
                  validationState={form.formState.errors.amount ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.amount?.message}
                  qa="scheduled-payment-amount-input"
                />
              </div>
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Направление"
                  width="max"
                  value={[form.watch('direction')]}
                  options={[
                    { value: 'in', content: 'Входящий' },
                    { value: 'out', content: 'Исходящий' },
                  ]}
                  onUpdate={(value) =>
                    form.setValue('direction', value[0] as 'in' | 'out', { shouldValidate: true })
                  }
                  qa="scheduled-payment-direction-input"
                />
              </div>
              <div className={styles.field}>
                <Select
                  label="Кошелёк"
                  width="max"
                  value={[form.watch('walletId')]}
                  options={walletOptions}
                  onUpdate={(value) => form.setValue('walletId', value[0] ?? '', { shouldValidate: true })}
                  qa="scheduled-payment-wallet-input"
                />
              </div>
            </div>
            {counterpartyEnabled && (
              <CounterpartySelect
                label="Контрагент"
                placeholder="Выберите контрагента"
                emptyLabel="Без контрагента"
                emptyText="Контрагенты не найдены"
                errorPrefix="Не удалось загрузить контрагентов"
                role={null}
                value={form.watch('counterpartyId') === '' ? null : Number(form.watch('counterpartyId'))}
                onChange={(value) =>
                  form.setValue('counterpartyId', value === null ? '' : String(value), {
                    shouldValidate: true,
                  })
                }
                enabled={open && counterpartyEnabled}
                qa="scheduled-payment-counterparty-select"
              />
            )}
            <ProjectSelect
              label="Проект"
              placeholder="Без проекта"
              emptyLabel="Без проекта"
              value={form.watch('projectId') === '' ? null : Number(form.watch('projectId'))}
              onChange={(value) =>
                form.setValue('projectId', value === null ? '' : String(value), {
                  shouldValidate: true,
                })
              }
              enabled={open}
              qa="scheduled-payment-project-input"
            />
            <DepartmentSelect
              value={form.watch('departmentId')}
              onUpdate={(value) => form.setValue('departmentId', value, { shouldValidate: true })}
              qa="scheduled-payment-department-select"
            />
            <TextInput
              label="Описание"
              placeholder="Назначение платежа"
              value={form.watch('description')}
              onUpdate={(value) => form.setValue('description', value)}
              validationState={form.formState.errors.description ? 'invalid' : undefined}
              errorMessage={form.formState.errors.description?.message}
              qa="scheduled-payment-description-input"
            />
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonApply={() => void submit()}
        onClickButtonCancel={onClose}
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        textButtonCancel="Отмена"
        loading={submitting}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}