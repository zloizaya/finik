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
import { Select, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { toApiDate, UI_DATE_FORMAT } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { parseRublesInput, type Kopecks } from '../../../shared/lib/money';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import {
  PROJECT_STATUSES,
  PROJECT_STATUS_LABELS,
  type Project,
  type ProjectStatus,
} from '../../../entities/project';
import { useCreateProjectMutation, useUpdateProjectMutation } from '../api/projects-api';
import styles from './project-form-modal.module.css';

const CURRENCY_OPTIONS = ['RUB', 'USD', 'EUR'];

const schema = z
  .object({
    name: z.string().trim().min(1, 'Введите название проекта').max(255, 'Не больше 255 символов'),
    code: z.string().trim().max(64, 'Не больше 64 символов').optional(),
    status: z.enum(['active', 'paused', 'completed', 'archived']),
    startsAt: z.string().optional(),
    endsAt: z.string().optional(),
    budgetAmount: z
      .string()
      .trim()
      .max(20, 'Слишком большое значение')
      .refine((value) => value === '' || parseRublesInput(value) !== null, {
        message: 'Некорректная сумма',
      }),
    currency: z.string().min(1, 'Выберите валюту'),
    customerId: z.string().optional(),
    responsibleUserId: z.string().optional(),
    description: z.string().trim().max(1000, 'Не больше 1000 символов').optional(),
  })
  .refine((values) => values.endsAt === '' || values.endsAt === undefined || values.startsAt === '' || values.startsAt === undefined || values.endsAt >= values.startsAt, {
    message: 'Дата окончания раньше даты начала',
    path: ['endsAt'],
  });

type ProjectFormValues = z.infer<typeof schema>;

type ProjectFieldKey =
  | 'name'
  | 'code'
  | 'startsAt'
  | 'endsAt'
  | 'budgetAmount'
  | 'customerId'
  | 'responsibleUserId'
  | 'description';

function fieldProps(form: ReturnType<typeof useForm<ProjectFormValues>>, field: ProjectFieldKey) {
  return {
    value: form.watch(field) ?? '',
    onUpdate: (value: string) => form.setValue(field, value, { shouldValidate: true }),
    validationState: form.formState.errors[field] ? ('invalid' as const) : undefined,
    errorMessage: form.formState.errors[field]?.message,
  };
}

const EMPTY_VALUES: ProjectFormValues = {
  name: '',
  code: '',
  status: 'active',
  startsAt: '',
  endsAt: '',
  budgetAmount: '',
  currency: 'RUB',
  customerId: '',
  responsibleUserId: '',
  description: '',
};

function fromProject(project: Project): ProjectFormValues {
  return {
    name: project.name,
    code: project.code ?? '',
    status: project.status,
    startsAt: project.startsAt ?? '',
    endsAt: project.endsAt ?? '',
    budgetAmount:
      project.budgetAmount === null ? '' : String(project.budgetAmount / 100).replace('.', ','),
    currency: project.currency,
    customerId: project.customerId === null ? '' : String(project.customerId),
    responsibleUserId: project.responsibleUserId === null ? '' : String(project.responsibleUserId),
    description: project.description ?? '',
  };
}

function userLabel(user: { firstName: string | null; lastName: string | null; middleName: string | null; email: string }): string {
  const name = [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim();
  return name === '' ? user.email : name;
}

/** Форма создания/правки проекта. */
export function ProjectFormModal({
  open,
  project,
  onClose,
}: {
  open: boolean;
  project: Project | null;
  onClose: () => void;
}) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const isEdit = project !== null;
  const createMutation = useCreateProjectMutation();
  const updateMutation = useUpdateProjectMutation();
  const canPickUsers = useAuthStore((s) => s.grants.users === true);

  const form = useForm<ProjectFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(project ? fromProject(project) : EMPTY_VALUES);
    }
  }, [open, project, form]);

  const counterpartiesQuery = useCounterpartiesQuery({}, open && counterpartyEnabled);
  const usersQuery = useUsersQuery(open && canPickUsers);
  const counterparties = counterpartiesQuery.data?.items ?? [];
  const users = usersQuery.data ?? [];

  const submit = form.handleSubmit(async (values) => {
    const payload = {
      name: values.name,
      code: values.code === '' ? null : values.code,
      status: values.status,
      startsAt: values.startsAt === '' ? null : values.startsAt,
      endsAt: values.endsAt === '' ? null : values.endsAt,
      budgetAmount: values.budgetAmount === '' ? null : (parseRublesInput(values.budgetAmount) as Kopecks),
      currency: values.currency,
      customerId: values.customerId === '' ? null : Number(values.customerId),
      responsibleUserId: values.responsibleUserId === '' ? null : Number(values.responsibleUserId),
      description: values.description === '' ? null : values.description,
    };
    try {
      if (isEdit && project) {
        await updateMutation.mutateAsync({ id: project.id, payload });
        notifySuccess('Проект обновлён', payload.name);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Проект создан', payload.name);
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить проект' : 'Не удалось создать проект',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const toDateValue = (value: string) => (value ? dateTime({ input: value, format: 'YYYY-MM-DD' }) : null);
  const handleDateUpdate = (field: 'startsAt' | 'endsAt') => (value: DateTime | null) => {
    if (value && isDateTimeValid(value)) {
      form.setValue(field, toApiDate(value), { shouldValidate: true });
    } else {
      form.setValue(field, '', { shouldValidate: true });
    }
  };

  return (
    <Dialog open={open} onClose={onClose} qa="project-form-dialog" size="l">
      <Dialog.Header caption={isEdit ? 'Изменить проект' : 'Новый проект'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма проекта">
          <div className={styles.grid}>
            <TextInput label="Название" placeholder="Внедрение ERP" {...fieldProps(form, 'name')} qa="project-name-input" />
            <TextInput label="Код" placeholder="PRJ-001" {...fieldProps(form, 'code')} qa="project-code-input" />
          </div>
          <div className={styles.row}>
            <div className={styles.field}>
              <Select
                label="Статус"
                width="max"
                value={[form.watch('status')] /* eslint-disable-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately. */}
                onUpdate={(value) =>
                  form.setValue('status', (value[0] ?? 'active') as ProjectStatus, { shouldValidate: true })
                }
                qa="project-status-select"
              >
                {PROJECT_STATUSES.map((status) => (
                  <Select.Option key={status} value={status}>
                    {PROJECT_STATUS_LABELS[status]}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.field}>
              <Select
                label="Валюта"
                width="max"
                value={[form.watch('currency') || 'RUB']}
                onUpdate={(value) => form.setValue('currency', value[0] ?? 'RUB', { shouldValidate: true })}
                qa="project-currency-select"
              >
                {CURRENCY_OPTIONS.map((currency) => (
                  <Select.Option key={currency} value={currency}>
                    {currency}
                  </Select.Option>
                ))}
              </Select>
            </div>
          </div>
          <div className={styles.row}>
            <div className={styles.field}>
              <span className={styles.label}>Дата начала</span>
              <DatePicker value={toDateValue(form.watch('startsAt') ?? '')} onUpdate={handleDateUpdate('startsAt')} format={UI_DATE_FORMAT} hasClear />
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Дата окончания</span>
              <DatePicker value={toDateValue(form.watch('endsAt') ?? '')} onUpdate={handleDateUpdate('endsAt')} format={UI_DATE_FORMAT} hasClear />
            </div>
            <div className={styles.field}>
              <TextInput label="Бюджет, ₽ (необязательно)" placeholder="1 500 000" {...fieldProps(form, 'budgetAmount')} qa="project-budget-input" />
            </div>
          </div>
          <div className={styles.grid}>
            {counterpartyEnabled ? (
              <div className={styles.selectWrap}>
                <Select
                  label="Заказчик"
                  width="max"
                  value={form.watch('customerId') ? [form.watch('customerId') as string] : []}
                  filterable
                  filterPlaceholder="Поиск по названию"
                  loading={counterpartiesQuery.isLoading}
                  hasClear
                  onUpdate={(value) => form.setValue('customerId', value[0] ?? '', { shouldValidate: true })}
                  qa="project-customer-select"
                >
                  {counterparties.map((counterparty) => (
                    <Select.Option key={counterparty.id} value={String(counterparty.id)}>
                      {counterparty.name}
                    </Select.Option>
                  ))}
                </Select>
              </div>
            ) : null}
            {canPickUsers ? (
              <div className={styles.selectWrap}>
                <Select
                  label="Ответственный"
                  width="max"
                  value={form.watch('responsibleUserId') ? [form.watch('responsibleUserId') as string] : []}
                  filterable
                  filterPlaceholder="Поиск по ФИО"
                  loading={usersQuery.isLoading}
                  hasClear
                  onUpdate={(value) => form.setValue('responsibleUserId', value[0] ?? '', { shouldValidate: true })}
                  qa="project-responsible-select"
                >
                  {users.map((user) => (
                    <Select.Option key={user.userId} value={user.userId}>
                      {userLabel(user)}
                    </Select.Option>
                  ))}
                </Select>
              </div>
            ) : null}
          </div>
          <div className={styles.spacing}>
            <span className={styles.label}>Описание</span>
            <TextArea placeholder="Комментарий к проекту" rows={3} {...fieldProps(form, 'description')} qa="project-description-input" />
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        propsButtonApply={{ view: 'action' }}
      />
    </Dialog>
  );
}
