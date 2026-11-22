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
import { Dialog, Select } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useAllEmployeesQuery, useCreatePayrollMutation, useUpdatePayrollMutation } from '../api/payroll-api';
import type { PayrollPayment } from '../../../entities/employee';
import styles from './payroll-form-modal.module.css';

const schema = z
  .object({
    employeeId: z.string().min(1, 'Выберите сотрудника'),
    periodStart: z.string().min(1, 'Укажите начало периода'),
    periodEnd: z.string().min(1, 'Укажите конец периода'),
  })
  .superRefine((values, context) => {
    if (values.periodStart === '' || values.periodEnd === '') return;
    if (values.periodEnd < values.periodStart) {
      context.addIssue({
        code: 'custom',
        message: 'Конец периода раньше начала',
        path: ['periodEnd'],
      });
      return;
    }
    if (values.periodStart.slice(0, 7) !== values.periodEnd.slice(0, 7)) {
      context.addIssue({
        code: 'custom',
        message: 'Период начисления должен лежать в пределах одного календарного месяца',
        path: ['periodEnd'],
      });
    }
  });

type PayrollFormValues = z.infer<typeof schema>;

function fromPayment(payment?: PayrollPayment | null, defaultEmployeeId?: number | null): PayrollFormValues {
  return {
    employeeId:
      payment?.employeeId !== undefined
        ? String(payment.employeeId)
        : defaultEmployeeId
          ? String(defaultEmployeeId)
          : '',
    periodStart: payment?.periodStart ?? today(),
    periodEnd: payment?.periodEnd ?? today(),
  };
}

export interface PayrollFormModalProps {
  open: boolean;
  payment?: PayrollPayment | null;
  defaultEmployeeId?: number | null;
  onClose: () => void;
}

/**
 * Create/edit payroll accrual: POST /payroll, PATCH /payroll/{id}.
 * Период обязан лежать внутри одного календарного месяца — это проверяет сервис.
 */
export function PayrollFormModal({ open, payment, defaultEmployeeId, onClose }: PayrollFormModalProps) {
  const isEdit = payment !== undefined && payment !== null;
  const createMutation = useCreatePayrollMutation();
  const updateMutation = useUpdatePayrollMutation();
  const employeesQuery = useAllEmployeesQuery(open);

  const form = useForm<PayrollFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromPayment(payment, defaultEmployeeId),
  });

  useEffect(() => {
    if (open) {
      form.reset(fromPayment(payment, defaultEmployeeId));
    }
  }, [open, payment, defaultEmployeeId, form]);

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      employeeId: Number(values.employeeId),
      periodStart: values.periodStart,
      periodEnd: values.periodEnd,
    };

    try {
      if (isEdit && payment) {
        await updateMutation.mutateAsync({ id: payment.id, payload });
        notifySuccess('Начисление сохранено');
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Начисление создано');
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить начисление' : 'Не удалось создать начисление',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  });

  const employeeOptions = (employeesQuery.data ?? [])
    .filter((employee) => employee.status !== 'terminated' || employee.id === payment?.employeeId)
    .map((employee) => ({
      value: String(employee.id),
      content: `${employee.fullName} · ${employee.position}`,
    }));

  return (
    <Dialog open={open} onClose={onClose} qa="payroll-form-dialog" size="m">
      <Dialog.Header caption={isEdit ? 'Изменить начисление' : 'Новое начисление'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма начисления">
          <div className={styles.stack}>
            <div className={styles.field}>
              <Select
                label="Сотрудник"
                width="max"
                filterable
                placeholder="Не выбран"
                value={form.watch('employeeId') === '' ? [] : [form.watch('employeeId')] /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
                options={employeeOptions}
                onUpdate={(value) => form.setValue('employeeId', value[0] ?? '', { shouldValidate: true })}
                errorMessage={form.formState.errors.employeeId?.message}
                qa="payroll-employee-select"
              />
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Начало периода</span>
                <DatePicker
                  format={UI_DATE_FORMAT}
                  value={fromApiDate(form.watch('periodStart'))}
                  onUpdate={(value) => {
                    if (value) {
                      form.setValue('periodStart', toApiDate(value), { shouldValidate: true });
                    }
                  }}
                  className={styles.dateControl}
                />
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Конец периода</span>
                <DatePicker
                  format={UI_DATE_FORMAT}
                  value={fromApiDate(form.watch('periodEnd'))}
                  onUpdate={(value) => {
                    if (value) {
                      form.setValue('periodEnd', toApiDate(value), { shouldValidate: true });
                    }
                  }}
                  className={styles.dateControl}
                />
              </div>
            </div>
            {form.formState.errors.periodStart?.message || form.formState.errors.periodEnd?.message ? (
              <p className={styles.error} role="alert">
                {form.formState.errors.periodStart?.message ?? form.formState.errors.periodEnd?.message}
              </p>
            ) : null}
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'payroll-submit' }}
      />
    </Dialog>
  );
}
