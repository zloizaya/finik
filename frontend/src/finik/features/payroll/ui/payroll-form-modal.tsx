'use client';

/* eslint-disable react-hooks/set-state-in-effect -- форма сбрасывается при открытии/смене начисления */

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import { Button, Checkbox, Select } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ApiError } from '../../../shared/api/http-client';
import { formatKopecks } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  useAllEmployeesQuery,
  useCreatePayrollMutation,
  useUpdatePayrollMutation,
} from '../api/payroll-api';
import type { PayrollPayment } from '../../../entities/employee';
import { humanizePayrollError, type PayrollSetupTab } from '../lib/payroll-errors';
import { EmployeeSearchSelect, PayrollField, PayrollNotice } from './payroll-ui';
import styles from './payroll-ui.module.css';

function pad(value: number): string {
  return String(value).padStart(2, '0');
}

function monthName(monthIndex: number): string {
  const raw = new Intl.DateTimeFormat('ru-RU', { month: 'long' }).format(new Date(2026, monthIndex, 1));
  return raw.charAt(0).toUpperCase() + raw.slice(1);
}

function periodForMonth(year: number, monthIndex: number): { start: string; end: string } {
  const lastDay = new Date(year, monthIndex + 1, 0).getDate();
  return {
    start: `${year}-${pad(monthIndex + 1)}-01`,
    end: `${year}-${pad(monthIndex + 1)}-${pad(lastDay)}`,
  };
}

export interface PayrollFormModalProps {
  open: boolean;
  payment?: PayrollPayment | null;
  defaultEmployeeId?: number | null;
  onClose: () => void;
  onOpenSetupTab?: (tab: PayrollSetupTab) => void;
}

/**
 * Создание начисления (сотрудник + месяц) или изменение периода невыплаченного
 * начисления. Период всегда лежит в пределах одного календарного месяца.
 */
export function PayrollFormModal({
  open,
  payment,
  defaultEmployeeId,
  onClose,
  onOpenSetupTab,
}: PayrollFormModalProps) {
  const isEdit = payment !== undefined && payment !== null;
  const createMutation = useCreatePayrollMutation();
  const updateMutation = useUpdatePayrollMutation();
  const employeesQuery = useAllEmployeesQuery(open);

  const initialDate = useMemo(() => {
    const now = new Date();
    const fallback = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
    const source = payment?.periodStart ?? fallback;
    const [yearText, monthText] = source.split('-');
    const parsedYear = Number(yearText);
    const parsedMonth = Number(monthText);
    return {
      year: Number.isInteger(parsedYear) ? parsedYear : new Date().getFullYear(),
      month: Number.isInteger(parsedMonth) && parsedMonth >= 1 && parsedMonth <= 12
        ? parsedMonth - 1
        : new Date().getMonth(),
    };
  }, [payment?.periodStart]);

  const [employeeId, setEmployeeId] = useState(
    payment ? String(payment.employeeId) : defaultEmployeeId ? String(defaultEmployeeId) : '',
  );
  const [year, setYear] = useState(initialDate.year);
  const [month, setMonth] = useState(initialDate.month);
  const [considerAbsences, setConsiderAbsences] = useState(true);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [serverError, setServerError] = useState<{ message: string; setupTab?: PayrollSetupTab } | null>(null);

  useEffect(() => {
    if (!open) return;
    setEmployeeId(payment ? String(payment.employeeId) : defaultEmployeeId ? String(defaultEmployeeId) : '');
    setYear(initialDate.year);
    setMonth(initialDate.month);
    setConsiderAbsences(
      payment ? payment.breakdown?.absenceAccounting !== 'ignore' : true,
    );
    setErrors({});
    setServerError(null);
  }, [open, payment, defaultEmployeeId, initialDate]);

  const currentYear = new Date().getFullYear();
  const yearOptions = useMemo(() => {
    const values = new Set<number>();
    for (let offset = -5; offset <= 5; offset += 1) values.add(currentYear + offset);
    values.add(initialDate.year);
    return [...values]
      .sort((left, right) => left - right)
      .map((value) => ({ value: String(value), content: String(value) }));
  }, [currentYear, initialDate.year]);

  const monthOptions = useMemo(
    () => Array.from({ length: 12 }, (_, index) => ({ value: String(index), content: monthName(index) })),
    [],
  );

  const employees = employeesQuery.data ?? [];

  const save = async (): Promise<void> => {
    setServerError(null);
    const nextErrors: Record<string, string> = {};
    if (!isEdit && employeeId === '') nextErrors.employee = 'Выберите сотрудника';
    if (Number.isNaN(year) || year < 1900 || year > 2200) nextErrors.year = 'Укажите корректный год';
    if (Number.isNaN(month) || month < 0 || month > 11) nextErrors.month = 'Выберите месяц';
    setErrors(nextErrors);
    if (Object.keys(nextErrors).length > 0) return;

    const period = periodForMonth(year, month);
    try {
      if (isEdit && payment) {
        await updateMutation.mutateAsync({
          id: payment.id,
          payload: {
            periodStart: period.start,
            periodEnd: period.end,
            considerAbsences,
          },
        });
        notifySuccess('Период начисления изменён', payment.employeeName);
      } else {
        await createMutation.mutateAsync({
          employeeId: Number(employeeId),
          periodStart: period.start,
          periodEnd: period.end,
          considerAbsences,
        });
        notifySuccess('Начисление создано', `${monthName(month)} ${year}`);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError && Object.keys(error.errorData).length > 0) {
        const fieldErrors: Record<string, string> = {};
        for (const [field, messages] of Object.entries(error.errorData)) {
          fieldErrors[field] = messages[0] ?? 'Некорректное значение';
        }
        setErrors((previous) => ({ ...previous, ...fieldErrors }));
      }
      const human = humanizePayrollError(
        error,
        isEdit ? 'Не удалось изменить период начисления' : 'Не удалось создать начисление',
      );
      setServerError({ message: human.message, setupTab: human.setupTab });
      if (!human.setupTab) {
        notifyError(human.title, human.message);
      }
    }
  };

  const loading = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} qa="payroll-form-dialog" size="m">
      <Dialog.Header caption={isEdit ? 'Изменить период начисления' : 'Новое начисление'} />
      <Dialog.Body>
        <div className={styles.formStack}>
          {isEdit && payment ? (
            <div className={styles.cardSubtle} style={{ padding: 12, borderRadius: 8 }}>
              <div className={styles.stack} style={{ gap: 2 }}>
                <span className={styles.strong}>{payment.employeeName}</span>
                <span className={styles.hint}>
                  Текущий период: {payment.periodStart.slice(8, 10)}.{payment.periodStart.slice(5, 7)}.
                  {payment.periodStart.slice(0, 4)} — {payment.periodEnd.slice(8, 10)}.
                  {payment.periodEnd.slice(5, 7)}.{payment.periodEnd.slice(0, 4)} · начислено{' '}
                  {formatKopecks(payment.grossAmount, payment.currency)}
                </span>
              </div>
            </div>
          ) : (
            <PayrollField
              label="Сотрудник"
              htmlFor="payroll-employee-select"
              error={errors.employee ?? errors.employeeId}
              required
            >
              <EmployeeSearchSelect
                id="payroll-employee-select"
                employees={employees}
                value={employeeId}
                onChange={(value) => {
                  setEmployeeId(value);
                  setErrors((previous) => ({ ...previous, employee: '' }));
                }}
                errorMessage={errors.employee ?? errors.employeeId}
                qa="payroll-employee-select"
              />
            </PayrollField>
          )}

          <div className={styles.grid2}>
            <PayrollField label="Месяц начисления" htmlFor="payroll-month" error={errors.month} required>
              <Select
                id="payroll-month"
                width="max"
                value={[String(month)]}
                options={monthOptions}
                onUpdate={(value) => {
                  setMonth(Number(value[0] ?? month));
                  setErrors((previous) => ({ ...previous, month: '' }));
                }}
                qa="payroll-month-select"
              />
            </PayrollField>
            <PayrollField label="Год" htmlFor="payroll-year" error={errors.year} required>
              <Select
                id="payroll-year"
                width="max"
                value={[String(year)]}
                options={yearOptions}
                onUpdate={(value) => {
                  setYear(Number(value[0] ?? year));
                  setErrors((previous) => ({ ...previous, year: '' }));
                }}
                qa="payroll-year-select"
              />
            </PayrollField>
          </div>
          <span className={styles.hint}>
            Период начисления: 01.{pad(month + 1)}.{year} —{' '}
            {pad(new Date(year, month + 1, 0).getDate())}.{pad(month + 1)}.{year} (в пределах одного
            календарного месяца). При изменении периода суммы пересчитываются автоматически.
          </span>

          <div className={styles.stack} style={{ gap: 6 }}>
            <Checkbox
              checked={considerAbsences}
              onUpdate={(checked) => setConsiderAbsences(checked)}
              content="Учитывать отсутствия и больничные"
              qa="payroll-consider-absences"
            />
            <span className={styles.hint}>
              Включено — отсутствия и дни больничного уменьшают оклад пропорционально рабочим дням.
              Выключено — оклад выплачивается за полный месяц; пособие по больничному при этом
              рассчитывается отдельно.
            </span>
          </div>
          {serverError ? (
            <PayrollNotice tone="danger" role="alert">
              <div className={styles.stack} style={{ gap: 8 }}>
                <span>{serverError.message}</span>
                {serverError.setupTab && onOpenSetupTab ? (
                  <div>
                    <Button
                      view="outlined"
                      size="s"
                      onClick={() => onOpenSetupTab(serverError.setupTab as PayrollSetupTab)}
                    >
                      {serverError.setupTab === 'policies' ? 'Открыть политики' : 'Открыть календарь'}
                    </Button>
                  </div>
                ) : null}
              </div>
            </PayrollNotice>
          ) : null}
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void save()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        loading={loading}
        propsButtonApply={{ view: 'action', qa: 'payroll-submit' }}
      />
    </Dialog>
  );
}
