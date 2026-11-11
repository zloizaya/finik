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
import { useForm } from 'react-hook-form';
import type { UseFormSetError } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { Dialog, NumberInput, Select, Text } from '@gravity-ui/uikit';
import { RangeDatePicker } from '@gravity-ui/date-components';
import type { RangeValue } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { API_DATE_FORMAT, UI_DATE_FORMAT, isRangeValid, toApiDate } from '../../../shared/lib/date';
import { kopecksToRubles, parseRublesInput } from '../../../shared/lib/money';
import { applyServerErrors } from '../../../shared/lib/form';
import { ApiError } from '../../../shared/api/http-client';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type { Budget } from '../../../entities/budget';
import { useCategoriesQuery } from '../../categories/api/category-api';
import { useAllProjectsQuery } from '../../projects/api/projects-api';
import { DepartmentSelect } from '../../departments/ui/department-select';
import { useCreateBudgetMutation, useUpdateBudgetMutation } from '../api/budget-api';
import styles from './budget-form-modal.module.css';

const DEFAULT_THRESHOLD = 80;
const LIMIT_HINT = 'Введите сумму в рублях, например 1500 или 1500,50';

/**
 * Local API-date parser: shared/lib/date.ts still calls dateTime(value, format)
 * positionally, which @gravity-ui/date-utils 2.7 ignores (parses as "now") —
 * use object-signature call until the shared helper is fixed.
 */
function fromApiDate(value: string): DateTime | null {
  const parsed = dateTime({ input: value, format: API_DATE_FORMAT });
  return parsed.isValid() ? parsed : null;
}

const budgetFormSchema = z
  .object({
    /** '' — all expenses (categoryId: null), otherwise a numeric category id. */
    categoryId: z.string(),
    /** '' — no project (projectId: null), otherwise a numeric project id. */
    projectId: z.string(),
    departmentId: z.string(),
    limit: z.string(),
    /** [periodStart, periodEnd] as API `Y-m-d` strings, null while not picked. */
    period: z.tuple([z.string().nullable(), z.string().nullable()]),
    thresholdPercent: z.number().nullable(),
  })
  .superRefine((values, ctx) => {
    const limitKopecks = parseRublesInput(values.limit);
    if (limitKopecks === null) {
      ctx.addIssue({ code: 'custom', path: ['limit'], message: LIMIT_HINT });
    } else if (limitKopecks <= 0) {
      ctx.addIssue({ code: 'custom', path: ['limit'], message: 'Лимит должен быть больше нуля' });
    }

    const [periodStart, periodEnd] = values.period;
    if (periodStart === null || periodEnd === null) {
      ctx.addIssue({ code: 'custom', path: ['period'], message: 'Укажите начало и конец периода' });
    } else if (!isRangeValid(periodStart, periodEnd) || periodStart === periodEnd) {
      ctx.addIssue({
        code: 'custom',
        path: ['period'],
        message: 'Дата начала должна быть раньше даты окончания',
      });
    }

    if (values.thresholdPercent === null) {
      ctx.addIssue({ code: 'custom', path: ['thresholdPercent'], message: 'Укажите порог' });
    } else if (
      !Number.isInteger(values.thresholdPercent) ||
      values.thresholdPercent < 0 ||
      values.thresholdPercent > 100
    ) {
      ctx.addIssue({
        code: 'custom',
        path: ['thresholdPercent'],
        message: 'Порог — целое число от 0 до 100',
      });
    }
  });

type BudgetFormValues = z.infer<typeof budgetFormSchema>;

/** [start, end] API strings -> picker value; null while the range is incomplete. */
function toPickerValue(
  period: [string | null, string | null],
): { start: DateTime; end: DateTime } | null {
  const start = period[0] ? fromApiDate(period[0]) : null;
  const end = period[1] ? fromApiDate(period[1]) : null;
  if (!start || !end) return null;
  return { start, end };
}

/** Applies 422 error_data or shows a toast; periodStart/periodEnd fold into the period field. */
function reportSubmitError(error: unknown, setError: UseFormSetError<BudgetFormValues>): void {
  if (error instanceof ApiError && error.isValidationError) {
    applyServerErrors(error, setError);
    const periodMessages = [
      ...(error.errorData.periodStart ?? []),
      ...(error.errorData.periodEnd ?? []),
    ];
    if (periodMessages.length > 0) {
      setError('period', { type: 'server', message: periodMessages[0] ?? 'Некорректный период' });
    }
    return;
  }
  notifyError('Не удалось сохранить бюджет', error instanceof Error ? error.message : undefined);
}

export interface BudgetFormModalProps {
  open: boolean;
  mode: 'create' | 'edit';
  budget?: Budget | null;
  initialProjectId?: number | null;
  onClose: () => void;
}

/**
 * Create/edit budget dialog (POST /budgets, PATCH /budgets/{id}).
 * The period is always submitted as a pair (periodStart + periodEnd) —
 * the API rejects a partial period with 422.
 */
export function BudgetFormModal({ open, mode, budget, initialProjectId = null, onClose }: BudgetFormModalProps) {
  const isEdit = mode === 'edit' && budget !== null && budget !== undefined;

  const categoriesQuery = useCategoriesQuery('expense');
  const projectsQuery = useAllProjectsQuery(open);
  const createMutation = useCreateBudgetMutation();
  const updateMutation = useUpdateBudgetMutation();

  const form = useForm<BudgetFormValues>({
    resolver: standardSchemaResolver(budgetFormSchema),
    defaultValues: {
      categoryId: '',
      projectId: '',
      departmentId: '',
      limit: '',
      period: [null, null],
      thresholdPercent: DEFAULT_THRESHOLD,
    },
  });

  useEffect(() => {
    if (!open) return;
    if (isEdit && budget) {
      form.reset({
        categoryId: budget.categoryId === null ? '' : String(budget.categoryId),
        projectId: budget.projectId === null ? '' : String(budget.projectId),
        departmentId: budget.departmentId === null ? '' : String(budget.departmentId),
        limit: kopecksToRubles(budget.limit).toFixed(2).replace('.', ','),
        period: [budget.periodStart, budget.periodEnd],
        thresholdPercent: budget.thresholdPercent,
      });
    } else {
      form.reset({
        categoryId: '',
        projectId: initialProjectId === null ? '' : String(initialProjectId),
        departmentId: '',
        limit: '',
        period: [null, null],
        thresholdPercent: DEFAULT_THRESHOLD,
      });
    }
  }, [open, isEdit, budget, initialProjectId, form]);

  const categoryOptions = useMemo(
    () => [
      { value: '', content: 'Все расходы' },
      ...(categoriesQuery.data?.items ?? []).map((category) => ({
        value: String(category.id),
        content: category.name,
      })),
    ],
    [categoriesQuery.data],
  );

  const projectOptions = useMemo(
    () => [
      { value: '', content: 'Без проекта' },
      ...(projectsQuery.data ?? []).map((project) => ({
        value: String(project.id),
        content: project.name,
      })),
    ],
    [projectsQuery.data],
  );

  const categoryId = form.watch('categoryId');
  const projectId = form.watch('projectId');
  const limit = form.watch('limit');
  const period = form.watch('period');
  const thresholdPercent = form.watch('thresholdPercent');

  const pickerValue = useMemo(() => toPickerValue(period), [period]);

  // Errors show up after the first submit attempt, then re-validate on every change.
  const shouldRevalidate = form.formState.isSubmitted;

  const submit = form.handleSubmit(async (values) => {
    const [periodStart, periodEnd] = values.period;
    const limitKopecks = parseRublesInput(values.limit);
    if (periodStart === null || periodEnd === null || limitKopecks === null) return; // guarded by schema

    const payload = {
      limit: limitKopecks,
      periodStart,
      periodEnd,
      thresholdPercent: values.thresholdPercent ?? DEFAULT_THRESHOLD,
      categoryId: values.categoryId === '' ? null : Number(values.categoryId),
    };

    try {
      if (isEdit && budget) {
        await updateMutation.mutateAsync({
          id: budget.id,
          payload: { ...payload, projectId: values.projectId === '' ? null : Number(values.projectId), departmentId: values.departmentId === '' ? null : Number(values.departmentId) },
        });
        notifySuccess('Бюджет обновлён');
      } else {
        await createMutation.mutateAsync({
          ...payload,
          ...(values.projectId === '' ? {} : { projectId: Number(values.projectId) }),
          ...(values.departmentId === '' ? {} : { departmentId: Number(values.departmentId) }),
        });
        notifySuccess('Бюджет создан');
      }
      onClose();
    } catch (error) {
      reportSubmitError(error, form.setError);
    }
  });

  const handleRangeUpdate = (value: RangeValue<DateTime> | null) => {
    const start = value?.start && isDateTimeValid(value.start) ? toApiDate(value.start) : null;
    const end = value?.end && isDateTimeValid(value.end) ? toApiDate(value.end) : null;
    form.setValue('period', [start, end], { shouldValidate: shouldRevalidate });
  };

  return (
    <Dialog open={open} onClose={onClose} aria-labelledby="budget-form-title">
      <Dialog.Header
        id="budget-form-title"
        caption={isEdit ? 'Редактирование бюджета' : 'Новый бюджет'}
      />
      <Dialog.Body>
        <form
          onSubmit={submit}
          noValidate
          aria-label={isEdit ? 'Форма редактирования бюджета' : 'Форма создания бюджета'}
        >
          <div className={styles.stack}>
            <Select
              label="Категория расходов"
              placeholder="Выберите категорию"
              value={[categoryId]}
              options={categoryOptions}
              loading={categoriesQuery.isLoading}
              onUpdate={(value) => {
                const next = value[0] ?? '';
                form.setValue('categoryId', next, { shouldValidate: shouldRevalidate });
              }}
              validationState={form.formState.errors.categoryId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.categoryId?.message}
              width="max"
              qa="budget-category-select"
            />

            {categoriesQuery.isError ? (
              <Text variant="body-1" color="danger">
                Не удалось загрузить категории: {categoriesQuery.error.message}
              </Text>
            ) : null}

            <Select
              label="Проект"
              placeholder="Без проекта"
              value={projectId === '' ? [] : [projectId]}
              options={projectOptions}
              loading={projectsQuery.isLoading}
              filterable
              onUpdate={(value) => {
                const next = value[0] ?? '';
                form.setValue('projectId', next, { shouldValidate: shouldRevalidate });
              }}
              validationState={form.formState.errors.projectId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.projectId?.message}
              width="max"
              qa="budget-project-select"
            />

            <DepartmentSelect
              value={form.watch('departmentId')}
              onUpdate={(value) => form.setValue('departmentId', value)}
              qa="budget-department-select"
            />

            <MoneyInput
              label="Лимит"
              placeholder="0,00"
              value={limit}
              onUpdate={(value) => form.setValue('limit', value, { shouldValidate: shouldRevalidate })}
              validationState={form.formState.errors.limit ? 'invalid' : undefined}
              errorMessage={form.formState.errors.limit?.message}
              qa="budget-limit-input"
            />

            <div className={styles.dateField} data-qa="budget-period-picker">
              <RangeDatePicker
                label="Период"
                format={UI_DATE_FORMAT}
                className={styles.stretch}
                value={pickerValue}
                onUpdate={handleRangeUpdate}
                validationState={form.formState.errors.period ? 'invalid' : undefined}
                errorMessage={form.formState.errors.period?.message}
                aria-label="Период бюджета"
              />
            </div>

            <NumberInput
              label="Порог оповещения, %"
              value={thresholdPercent}
              onUpdate={(value) =>
                form.setValue('thresholdPercent', value, { shouldValidate: shouldRevalidate })
              }
              min={0}
              max={100}
              step={1}
              allowDecimal={false}
              validationState={form.formState.errors.thresholdPercent ? 'invalid' : undefined}
              errorMessage={form.formState.errors.thresholdPercent?.message}
              qa="budget-threshold-input"
            />

            <Text variant="caption-1" color="secondary">
              Порог — процент использования лимита, при котором бюджет помечается как
              достигнутый.
            </Text>
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ view: 'action', qa: 'budget-submit' }}
      />
    </Dialog>
  );
}
