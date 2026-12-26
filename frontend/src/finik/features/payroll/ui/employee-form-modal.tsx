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
import { Button, Select, Text, TextInput } from '@gravity-ui/uikit';
import { AppDialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError, apiRequest } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { UI_DATE_FORMAT, fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { asKopecks, formatKopecks, kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, MoneyInput, moneyErrorOrNull } from '../../../shared/ui';
import {
  useAllEmployeesQuery,
  useCreateEmployeeMutation,
  useRecalculatePayrollMutation,
  useUpdateEmployeeMutation,
  useUpdateEmployeeUserMutation,
} from '../api/payroll-api';
import { useEmployeeContractsQuery } from '../../employee/api/employee-hr-api';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { UserViewModal } from '../../users/ui/user-view-modal';
import { DepartmentSelect } from '../../departments/ui/department-select';
import {
  NDFL_PAYER_LABEL,
  PAYOUT_FREQUENCY_LABEL,
  type Employee,
  type NdflPayer,
  type PayoutFrequency,
} from '../../../entities/employee';
import type { User } from '../../../entities/user';
import {
  buildEmployeeFormSchema,
  type EmployeeFormValues,
} from '../lib/employee-form-schema';
import styles from './employee-form-modal.module.css';

function fromEmployee(employee?: Employee | null): EmployeeFormValues {
  return {
    fullName: employee?.fullName ?? '',
    position: employee?.position ?? '',
    hireDate: employee?.hireDate ?? today(),
    salary: employee ? kopecksToRubles(employee.salary).toFixed(2).replace('.', ',') : '',
    currency: employee?.currency ?? 'RUB',
    paymentDay: employee ? String(employee.paymentDay) : '',
    ndflPayer: employee?.ndflPayer ?? 'company',
    payoutFrequency: employee?.payoutFrequency ?? 'monthly',
    paymentDay2: employee?.paymentDay2 ? String(employee.paymentDay2) : '',
    paymentWeekday: employee?.paymentWeekday ? String(employee.paymentWeekday) : '',
    status: employee?.status === 'on_leave' ? 'on_leave' : 'active',
    departmentId: employee?.departmentId ? String(employee.departmentId) : '',
    phone: employee?.phone ?? '',
    email: employee?.email ?? '',
    birthDate: employee?.birthDate ?? '',
    managerId: employee?.managerId ? String(employee.managerId) : '',
    employmentType: employee?.employmentType ?? '',
    schedule: employee?.schedule ?? '',
    probationEndDate: employee?.probationEndDate ?? '',
    address: employee?.address ?? '',
  };
}

function optionalText(value: string): string | null {
  const trimmed = value.trim();
  return trimmed === '' ? null : trimmed;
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
  const recalculateMutation = useRecalculatePayrollMutation();
  const updateUserMutation = useUpdateEmployeeUserMutation();
  const usersQuery = useUsersQuery(canManageUser);
  const employeesQuery = useAllEmployeesQuery(open);
  const contractsQuery = useEmployeeContractsQuery(employee?.id ?? 0, open && isEdit);
  const [mappedUserId, setMappedUserId] = useState<number | null>(employee?.userId ?? null);
  const [assigningUser, setAssigningUser] = useState(false);
  const [viewingUser, setViewingUser] = useState<User | null>(null);
  const [recalcPrompt, setRecalcPrompt] = useState<{
    calculated: Array<{ id: number; periodStart: string; periodEnd: string }>;
    lockedCount: number;
  } | null>(null);

  const schema = useMemo(() => buildEmployeeFormSchema(employee?.id), [employee?.id]);
  const form = useForm<EmployeeFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: fromEmployee(employee),
  });
  const saving = createMutation.isPending || updateMutation.isPending;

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

  useEffect(() => {
    if (!open) {
      setRecalcPrompt(null);
    }
  }, [open]);

  const activeMainContract = useMemo(
    () =>
      (contractsQuery.data ?? []).find(
        (contract) => contract.type === 'main' && contract.status === 'active',
      ) ?? null,
    [contractsQuery.data],
  );
  const salaryMismatch =
    isEdit &&
    employee !== null &&
    employee !== undefined &&
    activeMainContract !== null &&
    activeMainContract.salaryKopecks !== employee.salary;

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

  const managerOptions = useMemo(() => {
    const options = [
      { value: '', content: 'Без руководителя' },
      ...(employeesQuery.data ?? [])
        .filter((item) => item.id !== employee?.id)
        .map((item) => ({
          value: String(item.id),
          content: item.position
            ? `${item.fullName} — ${item.position}`
            : item.fullName,
        })),
    ];

    // Текущий руководитель может не попасть в первые 200 сотрудников.
    if (
      employee?.managerId &&
      !options.some((option) => option.value === String(employee.managerId))
    ) {
      options.push({
        value: String(employee.managerId),
        content: employee.managerName ?? `Сотрудник #${employee.managerId}`,
      });
    }

    return options;
  }, [employeesQuery.data, employee?.id, employee?.managerId, employee?.managerName]);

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
    if (saving) return;

    const payload = {
      fullName: values.fullName,
      position: values.position,
      hireDate: values.hireDate,
      salary: parseRublesInput(values.salary) ?? 0,
      currency: values.currency.toUpperCase(),
      paymentDay: values.paymentDay.trim() === '' ? 1 : Number(values.paymentDay),
      ndflPayer: values.ndflPayer,
      payoutFrequency: values.payoutFrequency,
      paymentDay2:
        values.payoutFrequency === 'twice_monthly' ? Number(values.paymentDay2) : null,
      paymentWeekday:
        values.payoutFrequency === 'weekly' ? Number(values.paymentWeekday) : null,
      status: isTerminated ? undefined : values.status,
      departmentId: values.departmentId === '' ? null : Number(values.departmentId),
      phone: optionalText(values.phone),
      email: optionalText(values.email),
      birthDate: optionalText(values.birthDate),
      managerId: values.managerId === '' ? null : Number(values.managerId),
      employmentType: optionalText(values.employmentType),
      schedule: optionalText(values.schedule),
      probationEndDate: optionalText(values.probationEndDate),
      address: optionalText(values.address),
    };

    try {
      if (isEdit && employee) {
        await updateMutation.mutateAsync({ id: employee.id, payload });
        if (payload.salary !== employee.salary) {
          let calculated: Array<{ id: number; periodStart: string; periodEnd: string }> = [];
          let lockedCount = 0;
          try {
            const raw = await apiRequest<{
              items: Array<{ id: number; status: string; periodStart: string; periodEnd: string }>;
            }>('/payroll', { params: { employeeId: employee.id, page: 1, perPage: 200 } });
            calculated = raw.items
              .filter((item) => item.status === 'calculated')
              .map((item) => ({
                id: item.id,
                periodStart: item.periodStart,
                periodEnd: item.periodEnd,
              }));
            lockedCount = raw.items.filter(
              (item) => item.status === 'paid' || item.status === 'partially_paid',
            ).length;
          } catch {
            // Не блокируем сохранение, если список начислений не загрузился.
          }
          if (calculated.length > 0 || lockedCount > 0) {
            setRecalcPrompt({ calculated, lockedCount });
            notifySuccess('Сотрудник сохранён', values.fullName);
            return;
          }
        }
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
      <AppDialog
        open={open}
        onClose={onClose}
        qa="employee-form-dialog"
        title={isEdit && employee ? employee.fullName : 'Новый сотрудник'}
        variant="offcanvas"
        placement="right"
        size={640}
        footer={
          <>
            <Button
              type="button"
              view="flat"
              size="l"
              width="max"
              onClick={onClose}
              disabled={saving}
            >
              Отмена
            </Button>
            <Button
              type="button"
              view="action"
              size="l"
              width="max"
              onClick={() => void submit()}
              loading={saving}
              disabled={saving}
              qa="employee-submit"
            >
              {isEdit ? 'Сохранить' : 'Добавить'}
            </Button>
          </>
        }
      >
        <form onSubmit={submit} noValidate aria-label="Форма сотрудника">
          <div className={styles.stack}>
            <TextInput
              label="ФИО *"
              placeholder="Иванов Иван Иванович"
              {...textProps('fullName')}
              qa="employee-name-input"
            />
            <div className={styles.grid}>
              <TextInput
                label="Должность *"
                placeholder="Менеджер по продажам"
                {...textProps('position')}
                qa="employee-position-input"
              />
              <div className={styles.field}>
                <span className={styles.label}>Дата приёма *</span>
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

            <span className={styles.sectionTitle}>Личные данные</span>
            <div className={styles.grid}>
              <TextInput
                label="Телефон"
                placeholder="+7XXXXXXXXXX"
                value={form.watch('phone')}
                onUpdate={(value) => form.setValue('phone', value, { shouldValidate: true })}
                validationState={form.formState.errors.phone ? 'invalid' : undefined}
                errorMessage={form.formState.errors.phone?.message}
                qa="employee-phone-input"
              />
              <TextInput
                label="Email"
                placeholder="name@example.com"
                value={form.watch('email')}
                onUpdate={(value) => form.setValue('email', value, { shouldValidate: true })}
                validationState={form.formState.errors.email ? 'invalid' : undefined}
                errorMessage={form.formState.errors.email?.message}
                qa="employee-email-input"
              />
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Дата рождения</span>
                <div data-qa="employee-birth-date">
                  <DatePicker
                    format={UI_DATE_FORMAT}
                    value={fromApiDate(form.watch('birthDate'))}
                    onUpdate={(value) => {
                      form.setValue('birthDate', value ? toApiDate(value) : '', {
                        shouldValidate: true,
                      });
                    }}
                    className={styles.dateControl}
                  />
                </div>
                {form.formState.errors.birthDate?.message ? (
                  <span className={styles.error}>{form.formState.errors.birthDate.message}</span>
                ) : null}
              </div>
              <div className={styles.field}>
                <Select
                  label="Руководитель"
                  width="max"
                  value={[form.watch('managerId')]}
                  options={managerOptions}
                  onUpdate={(values) =>
                    form.setValue('managerId', values[0] ?? '', { shouldValidate: true })
                  }
                  loading={employeesQuery.isLoading}
                  filterable
                  qa="employee-manager-select"
                />
                {form.formState.errors.managerId?.message ? (
                  <span className={styles.error}>{form.formState.errors.managerId.message}</span>
                ) : null}
              </div>
            </div>
            <TextInput
              label="Адрес"
              placeholder="Город, улица, дом"
              value={form.watch('address')}
              onUpdate={(value) => form.setValue('address', value, { shouldValidate: true })}
              validationState={form.formState.errors.address ? 'invalid' : undefined}
              errorMessage={form.formState.errors.address?.message}
              qa="employee-address-input"
            />

            <span className={styles.sectionTitle}>Условия работы</span>
            <div className={styles.grid}>
              <TextInput
                label="Тип занятости"
                placeholder="Полная"
                value={form.watch('employmentType')}
                onUpdate={(value) =>
                  form.setValue('employmentType', value, { shouldValidate: true })
                }
                validationState={form.formState.errors.employmentType ? 'invalid' : undefined}
                errorMessage={form.formState.errors.employmentType?.message}
                qa="employee-employment-type-input"
              />
              <TextInput
                label="График"
                placeholder="5/2"
                value={form.watch('schedule')}
                onUpdate={(value) => form.setValue('schedule', value, { shouldValidate: true })}
                validationState={form.formState.errors.schedule ? 'invalid' : undefined}
                errorMessage={form.formState.errors.schedule?.message}
                qa="employee-schedule-input"
              />
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Окончание испытательного срока</span>
              <div data-qa="employee-probation-end-date">
                <DatePicker
                  format={UI_DATE_FORMAT}
                  value={fromApiDate(form.watch('probationEndDate'))}
                  onUpdate={(value) => {
                    form.setValue('probationEndDate', value ? toApiDate(value) : '', {
                      shouldValidate: true,
                    });
                  }}
                  className={styles.dateControl}
                />
              </div>
              {form.formState.errors.probationEndDate?.message ? (
                <span className={styles.error}>
                  {form.formState.errors.probationEndDate.message}
                </span>
              ) : null}
            </div>

            {salaryMismatch && activeMainContract ? (
              <div className={styles.warningNotice} role="status" data-qa="employee-salary-mismatch">
                <span className={styles.warningTitle}>Оклад в карточке отличается от основного договора</span>
                <span>
                  Сейчас для расчёта ФОТ используется оклад основного договора{' '}
                  {formatKopecks(asKopecks(activeMainContract.salaryKopecks), employee?.currency ?? 'RUB')}
                  , а в карточке указан{' '}
                  {formatKopecks(employee?.salary ?? asKopecks(0), employee?.currency ?? 'RUB')}. При
                  изменении и сохранении оклада в карточке основной договор синхронизируется.
                </span>
              </div>
            ) : null}
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Оклад (гросс, до удержания НДФЛ) *</span>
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
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Плательщик НДФЛ"
                  width="max"
                  value={[form.watch('ndflPayer')]}
                  options={(Object.keys(NDFL_PAYER_LABEL) as NdflPayer[]).map((value) => ({
                    value,
                    content: NDFL_PAYER_LABEL[value],
                  }))}
                  onUpdate={(values) =>
                    form.setValue('ndflPayer', (values[0] ?? 'company') as NdflPayer, {
                      shouldValidate: true,
                    })
                  }
                  qa="employee-ndfl-payer-select"
                />
              </div>
              <div className={styles.field}>
                <Select
                  label="Периодичность выплат"
                  width="max"
                  value={[form.watch('payoutFrequency')]}
                  options={(Object.keys(PAYOUT_FREQUENCY_LABEL) as PayoutFrequency[]).map((value) => ({
                    value,
                    content: PAYOUT_FREQUENCY_LABEL[value],
                  }))}
                  onUpdate={(values) =>
                    form.setValue(
                      'payoutFrequency',
                      (values[0] ?? 'monthly') as PayoutFrequency,
                      { shouldValidate: true },
                    )
                  }
                  qa="employee-payout-frequency-select"
                />
              </div>
            </div>
            {form.watch('payoutFrequency') === 'twice_monthly' ? (
              <TextInput
                label="Второй день выплаты"
                placeholder="1–31"
                value={form.watch('paymentDay2')}
                onUpdate={(value) => form.setValue('paymentDay2', value, { shouldValidate: true })}
                validationState={form.formState.errors.paymentDay2 ? 'invalid' : undefined}
                errorMessage={form.formState.errors.paymentDay2?.message}
                qa="employee-payment-day2-input"
              />
            ) : null}
            {form.watch('payoutFrequency') === 'weekly' ? (
              <TextInput
                label="День недели выплаты (1=пн … 7=вс)"
                placeholder="1–7"
                value={form.watch('paymentWeekday')}
                onUpdate={(value) => form.setValue('paymentWeekday', value, { shouldValidate: true })}
                validationState={form.formState.errors.paymentWeekday ? 'invalid' : undefined}
                errorMessage={form.formState.errors.paymentWeekday?.message}
                qa="employee-payment-weekday-input"
              />
            ) : null}
            <div className={styles.field}>
              {isTerminated ? (
                <>
                  <span className={styles.label}>Статус</span>
                  <Text color="secondary">Уволен</Text>
                </>
              ) : (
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
              )}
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
      </AppDialog>
      <ConfirmDialog
        open={recalcPrompt !== null}
        title={
          recalcPrompt && recalcPrompt.calculated.length > 0
            ? 'Пересчитать начисления?'
            : 'Есть выплаченные начисления'
        }
        message={
          recalcPrompt ? (
            <div className={styles.recalcMessage}>
              {recalcPrompt.calculated.length > 0 ? (
                <p>
                  Оклад изменён. Пересчитать открытые начисления со статусом «Начислено» (
                  {recalcPrompt.calculated.length}) с учётом нового оклада?
                </p>
              ) : null}
              {recalcPrompt.lockedCount > 0 ? (
                <p className={styles.warningText}>
                  Выплаченные и частично выплаченные начисления ({recalcPrompt.lockedCount}) не будут
                  пересчитаны — новый оклад применится к будущим периодам.
                </p>
              ) : null}
            </div>
          ) : null
        }
        confirmLabel={recalcPrompt && recalcPrompt.calculated.length > 0 ? 'Пересчитать' : 'Понятно'}
        cancelLabel={recalcPrompt && recalcPrompt.calculated.length > 0 ? 'Позже' : 'Закрыть'}
        loading={recalculateMutation.isPending}
        onConfirm={() => {
          const prompt = recalcPrompt;
          if (!prompt || prompt.calculated.length === 0) {
            setRecalcPrompt(null);
            onClose();
            return;
          }
          void (async () => {
            try {
              for (const payment of prompt.calculated) {
                await recalculateMutation.mutateAsync(payment.id);
              }
              notifySuccess('Начисления пересчитаны', `Обновлено: ${prompt.calculated.length}`);
            } catch (error) {
              notifyError(
                'Не удалось пересчитать начисления',
                error instanceof Error ? error.message : 'Повторите попытку позже.',
              );
            } finally {
              setRecalcPrompt(null);
              onClose();
            }
          })();
        }}
        onClose={() => {
          if (recalculateMutation.isPending) return;
          setRecalcPrompt(null);
          onClose();
        }}
        qa="employee-recalc-dialog"
      />
      <UserViewModal
        open={viewingUser !== null}
        user={viewingUser}
        onClose={() => setViewingUser(null)}
        variant="offcanvas"
      />
    </>
  );
}
