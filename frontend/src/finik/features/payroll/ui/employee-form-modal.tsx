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

import { useEffect, useMemo, useState } from 'react';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Button, Dialog, Select, Text, TextInput } from '@gravity-ui/uikit';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput, moneyErrorOrNull } from '../../../shared/ui';
import {
  useAllEmployeesQuery,
  useCreateEmployeeMutation,
  useUpdateEmployeeMutation,
  useUpdateEmployeeUserMutation,
} from '../api/payroll-api';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { UserViewModal } from '../../users/ui/user-view-modal';
import { DepartmentSelect } from '../../departments/ui/department-select';
import type { Employee } from '../../../entities/employee';
import type { User } from '../../../entities/user';
import styles from './employee-form-modal.module.css';

const schema = z.object({
  fullName: z.string().trim().min(1, 'Введите ФИО').max(255, 'Не больше 255 символов'),
  position: z.string().trim().min(1, 'Введите должность').max(255, 'Не больше 255 символов'),
  hireDate: z.string().min(1, 'Укажите дату приёма'),
  salary: z
    .string()
    .refine((value) => {
      const parsed = parseRublesInput(value);
      return parsed !== null && parsed > 0;
    }, 'Укажите оклад больше нуля'),
  currency: z
    .string()
    .trim()
    .regex(/^[A-Za-z]{3}$/, 'Трёхбуквенный код валюты'),
  paymentDay: z.string().refine(
    (value) => value.trim() === '' || (Number(value) >= 1 && Number(value) <= 31),
    'День выплаты — от 1 до 31',
  ),
  status: z.enum(['active', 'on_leave']),
  departmentId: z.string(),
});

type EmployeeFormValues = z.infer<typeof schema>;

function fromEmployee(employee?: Employee | null): EmployeeFormValues {
  return {
    fullName: employee?.fullName ?? '',
    position: employee?.position ?? '',
    hireDate: employee?.hireDate ?? today(),
    salary: employee ? kopecksToRubles(employee.salary).toFixed(2).replace('.', ',') : '',
    currency: employee?.currency ?? 'RUB',
    paymentDay: employee ? String(employee.paymentDay) : '',
    status: employee?.status === 'on_leave' ? 'on_leave' : 'active',
    departmentId: employee?.departmentId ? String(employee.departmentId) : '',
  };
}

export interface EmployeeFormModalProps {
  open: boolean;
  employee?: Employee | null;
  onClose: () => void;
}

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim();
  return name !== '' ? name : user.email;
}

/** Create/edit employee dialog: POST /employees, PATCH /employees/{id}. */
export function EmployeeFormModal({ open, employee, onClose }: EmployeeFormModalProps) {
  const isEdit = employee !== undefined && employee !== null;
  const isTerminated = employee?.status === 'terminated';
  const isAdmin = useAuthStore((state) => state.roles.includes('admin'));
  const canManageUser = open && isEdit && isAdmin;
  const createMutation = useCreateEmployeeMutation();
  const updateMutation = useUpdateEmployeeMutation();
  const updateUserMutation = useUpdateEmployeeUserMutation();
  const usersQuery = useUsersQuery(canManageUser);
  const employeesQuery = useAllEmployeesQuery(canManageUser);
  const [mappedUserId, setMappedUserId] = useState<number | null>(employee?.userId ?? null);
  const [assigningUser, setAssigningUser] = useState(false);
  const [viewingUser, setViewingUser] = useState<User | null>(null);

  const form = useForm<EmployeeFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromEmployee(employee),
  });

  useEffect(() => {
    if (open) {
      form.reset(fromEmployee(employee));
    }
  }, [open, employee, form]);

  useEffect(() => {
    if (open) {
      setMappedUserId(employee?.userId ?? null);
      setAssigningUser(false);
      setViewingUser(null);
    }
  }, [open, employee]);

  const mappedUserIds = useMemo(() => {
    const ids = new Set<number>();
    for (const item of employeesQuery.data ?? []) {
      if (item.id !== employee?.id && item.userId !== null) {
        ids.add(item.userId);
      }
    }
    return ids;
  }, [employeesQuery.data, employee?.id]);

  const mappedUser = useMemo<User | null>(() => {
    if (mappedUserId === null) return null;

    const fromList = (usersQuery.data ?? []).find((user) => Number(user.userId) === mappedUserId);
    if (fromList) return fromList;

    return {
      userId: String(mappedUserId),
      email: employee?.userEmail ?? '',
      firstName: employee?.userName ?? null,
      lastName: null,
      middleName: null,
      phone: null,
      roles: [],
    };
  }, [mappedUserId, usersQuery.data, employee?.userEmail, employee?.userName]);

  const userOptions = useMemo(
    () =>
      (usersQuery.data ?? []).map((user) => ({
        value: user.userId,
        content: `${userDisplayName(user)} (${user.email})`,
        disabled: Number(user.userId) !== mappedUserId && mappedUserIds.has(Number(user.userId)),
      })),
    [usersQuery.data, mappedUserIds, mappedUserId],
  );

  const changeUser = (userId: number | null): void => {
    if (!employee) return;

    updateUserMutation
      .mutateAsync({ id: employee.id, userId })
      .then((updated) => {
        setMappedUserId(updated.userId ?? null);
        setAssigningUser(false);
        notifySuccess(
          userId === null ? 'Пользователь отвязан' : 'Пользователь привязан',
          employee.fullName,
        );
      })
      .catch((error: unknown) =>
        notifyError(
          userId === null ? 'Не удалось отвязать пользователя' : 'Не удалось привязать пользователя',
          error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
        ),
      );
  };

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      fullName: values.fullName,
      position: values.position,
      hireDate: values.hireDate,
      salary: parseRublesInput(values.salary) ?? 0,
      currency: values.currency.toUpperCase(),
      paymentDay: values.paymentDay.trim() === '' ? 1 : Number(values.paymentDay),
      status: values.status,
      departmentId: values.departmentId === '' ? null : Number(values.departmentId),
    };

    try {
      if (isEdit && employee) {
        await updateMutation.mutateAsync({ id: employee.id, payload });
        notifySuccess('Сотрудник сохранён', values.fullName);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Сотрудник добавлен', values.fullName);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось сохранить сотрудника' : 'Не удалось добавить сотрудника',
        error instanceof Error ? error.message : 'Не удалось выполнить операцию. Повторите попытку.',
      );
    }
  });

  const textProps = (field: 'fullName' | 'position') => ({
    // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
    value: form.watch(field),
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  });

  return (
    <>
      <Dialog open={open} onClose={onClose} qa="employee-form-dialog" size="l">
      <Dialog.Header caption={isEdit && employee ? employee.fullName : 'Новый сотрудник'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма сотрудника">
          <div className={styles.stack}>
            <TextInput
              label="ФИО"
              placeholder="Иванов Иван Иванович"
              {...textProps('fullName')}
              qa="employee-name-input"
            />
            <div className={styles.grid}>
              <TextInput
                label="Должность"
                placeholder="Менеджер по продажам"
                {...textProps('position')}
                qa="employee-position-input"
              />
              <div className={styles.field}>
                <span className={styles.label}>Дата приёма</span>
                <DatePicker
                  format={UI_DATE_FORMAT}
                  value={fromApiDate(form.watch('hireDate'))}
                  onUpdate={(value) => {
                    if (value) {
                      form.setValue('hireDate', toApiDate(value), { shouldValidate: true });
                    }
                  }}
                  className={styles.dateControl}
                />
              </div>
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Оклад</span>
                <MoneyInput
                  value={form.watch('salary')}
                  onUpdate={(value) => form.setValue('salary', value, { shouldValidate: true })}
                  errorMessage={moneyErrorOrNull(form.watch('salary')) ?? form.formState.errors.salary?.message ?? undefined}
                  qa="employee-salary-input"
                />
              </div>
              <TextInput
                label="Валюта"
                placeholder="RUB"
                value={form.watch('currency')}
                onUpdate={(value) => form.setValue('currency', value, { shouldValidate: true })}
                validationState={form.formState.errors.currency ? 'invalid' : undefined}
                errorMessage={form.formState.errors.currency?.message}
                qa="employee-currency-input"
              />
              <TextInput
                label="День выплаты"
                placeholder="1–31"
                value={form.watch('paymentDay')}
                onUpdate={(value) => form.setValue('paymentDay', value, { shouldValidate: true })}
                validationState={form.formState.errors.paymentDay ? 'invalid' : undefined}
                errorMessage={form.formState.errors.paymentDay?.message}
                qa="employee-payment-day-input"
              />
            </div>
            <div className={styles.field}>
              <Select
                label="Статус"
                width="max"
                value={[form.watch('status')]}
                options={[
                  { value: 'active', content: 'Работает' },
                  { value: 'on_leave', content: 'В отпуске' },
                ]}
                onUpdate={(value) =>
                  form.setValue('status', (value[0] ?? 'active') as 'active' | 'on_leave', {
                    shouldValidate: true,
                  })
                }
                qa="employee-status-select"
              />
            </div>
            <div className={styles.field}>
              <DepartmentSelect
                value={form.watch('departmentId')}
                onUpdate={(value) => form.setValue('departmentId', value)}
                qa="employee-department-select"
              />
            </div>
            {isEdit && isAdmin ? (
              <div className={styles.userMapping}>
                <span className={styles.sectionTitle}>Доступ в систему</span>
                {mappedUserId === null ? (
                  <>
                    <Text color="secondary">Пользователь не привязан</Text>
                    {isTerminated ? null : assigningUser ? (
                      <Select
                        label="Пользователь"
                        placeholder="Выберите пользователя"
                        value={[]}
                        options={userOptions}
                        onUpdate={(values) => {
                          const value = values[0];
                          if (value !== undefined) changeUser(Number(value));
                        }}
                        loading={usersQuery.isLoading || employeesQuery.isLoading}
                        filterable
                        qa="employee-user-select"
                      />
                    ) : (
                      <div>
                        <Button
                          view="outlined"
                          size="s"
                          onClick={() => setAssigningUser(true)}
                          qa="employee-user-assign"
                        >
                          Привязать сотрудника
                        </Button>
                      </div>
                    )}
                  </>
                ) : (
                  <>
                    <div className={styles.userMappingInfo}>
                      <Text qa="employee-user-name">
                        {mappedUser ? userDisplayName(mappedUser) : '—'}
                      </Text>
                      <Text color="secondary" qa="employee-user-email">
                        {mappedUser?.email || '—'}
                      </Text>
                    </div>
                    <div className={styles.userMappingActions}>
                      <Button
                        view="outlined"
                        size="s"
                        onClick={() => mappedUser && setViewingUser(mappedUser)}
                        disabled={mappedUser === null}
                        qa="employee-user-open-profile"
                      >
                        Открыть профиль
                      </Button>
                      {isTerminated ? null : assigningUser ? (
                        <Select
                          label="Пользователь"
                          placeholder="Выберите пользователя"
                          value={[]}
                          options={userOptions}
                          onUpdate={(values) => {
                            const value = values[0];
                            if (value !== undefined) changeUser(Number(value));
                          }}
                          loading={usersQuery.isLoading || employeesQuery.isLoading}
                          filterable
                          qa="employee-user-select"
                        />
                      ) : (
                        <Button
                          view="outlined"
                          size="s"
                          onClick={() => setAssigningUser(true)}
                          qa="employee-user-change"
                        >
                          Изменить привязку
                        </Button>
                      )}
                      <Button
                        view="outlined-danger"
                        size="s"
                        onClick={() => changeUser(null)}
                        loading={updateUserMutation.isPending}
                        qa="employee-user-unassign"
                      >
                        Отвязать
                      </Button>
                    </div>
                  </>
                )}
                {isTerminated ? (
                  <Text color="secondary" qa="employee-user-terminated-hint">
                    Сотрудник уволен: привязать нового пользователя нельзя, отвязка доступна.
                  </Text>
                ) : null}
              </div>
            ) : null}
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Добавить'}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'employee-submit' }}
      />
      </Dialog>
      <UserViewModal
        open={viewingUser !== null}
        user={viewingUser}
        onClose={() => setViewingUser(null)}
      />
    </>
  );
}
