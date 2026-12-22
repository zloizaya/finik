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
import { Select, TextArea } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { useForm } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import { z } from 'zod';
import { ApiError } from '../../../shared/api/http-client';
import { formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { toApiDate, today } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { applyServerErrors } from '../../../shared/lib/form';
import { MoneyInput } from '../../../shared/ui';
import { ProjectSelect } from '../../projects/ui/project-select';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useBudgetsQuery } from '../../budgets/api/budget-api';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCategoriesQuery } from '../../categories/api/category-api';
import {
  useCreatePaymentRequestMutation,
  useTrafficLightPreviewQuery,
  useUpdatePaymentRequestMutation,
} from '../api/payment-request-api';
import { TrafficLightBadge } from './traffic-light-badge';
import type {
  CreatePaymentRequestPayload,
  PaymentRequest,
  PaymentRequestCurrency,
} from '../../../entities/payment-request';
import styles from './payment-request-form-modal.module.css';

const CURRENCIES = [
  { value: 'RUB', content: 'RUB' },
  { value: 'USD', content: 'USD' },
  { value: 'EUR', content: 'EUR' },
];

const schema = z.object({
  amount: z.string().min(1, 'Укажите сумму'),
  currency: z.enum(['RUB', 'USD', 'EUR']),
  dueDate: z.string().min(1, 'Укажите дату'),
  projectId: z.string(),
  budgetId: z.string(),
  counterpartyId: z.string(),
  walletId: z.string(),
  categoryId: z.string(),
  description: z.string(),
});

type FormValues = z.infer<typeof schema>;

const EMPTY_VALUES: FormValues = {
  amount: '',
  currency: 'RUB',
  dueDate: today(),
  projectId: '',
  budgetId: '',
  counterpartyId: '',
  walletId: '',
  categoryId: '',
  description: '',
};

function fromRequest(request: PaymentRequest): FormValues {
  return {
    amount: (request.amount / 100).toFixed(2).replace('.', ',').replace(/,00$/, ''),
    currency: request.currency,
    dueDate: request.dueDate,
    projectId: request.projectId === null ? '' : String(request.projectId),
    budgetId: request.budgetId === null ? '' : String(request.budgetId),
    counterpartyId: request.counterpartyId === null ? '' : String(request.counterpartyId),
    walletId: request.walletId === null ? '' : String(request.walletId),
    categoryId: request.categoryId === null ? '' : String(request.categoryId),
    description: request.description ?? '',
  };
}

/**
 * Модалка создания/редактирования заявки на оплату. Показывает живой
 * «бюджетный светофор»: выбрали бюджет и сумму — уровень резерва виден
 * прямо в форме до отправки.
 */
export function PaymentRequestFormModal({
  open,
  request,
  initialProjectId = null,
  onClose,
}: {
  open: boolean;
  request: PaymentRequest | null;
  initialProjectId?: number | null;
  onClose: () => void;
}) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const budgetEnabled = useModuleEnabled('budget');
  const isEdit = request !== null;
  const createMutation = useCreatePaymentRequestMutation();
  const updateMutation = useUpdatePaymentRequestMutation();

  const form = useForm<FormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(
        isEdit && request
          ? fromRequest(request)
          : { ...EMPTY_VALUES, projectId: initialProjectId === null ? '' : String(initialProjectId) },
      );
    }
  }, [open, isEdit, request, initialProjectId, form]);

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const projectId = form.watch('projectId');
  const amountValue = form.watch('amount');

  const budgetsQuery = useBudgetsQuery(undefined, open && budgetEnabled);
  const counterpartiesQuery = useCounterpartiesQuery({}, open && counterpartyEnabled);
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const categoriesQuery = useCategoriesQuery('expense');

  const budgetOptions = useMemo(() => {
    const projects = budgetsQuery.data?.items ?? [];
    const visible =
      projectId === ''
        ? projects
        : projects.filter(
            (budget) => budget.projectId === null || budget.projectId === Number(projectId),
          );
    return [
      { value: '', content: 'Без бюджета' },
      ...visible.map((budget) => ({
        value: String(budget.id),
        content: `${budget.categoryName ?? 'Все расходы'} · ${formatKopecks(budget.limit)}`,
      })),
    ];
  }, [budgetsQuery.data, projectId]);

  const counterpartyOptions = useMemo(
    () => [
      { value: '', content: 'Без контрагента' },
      ...(counterpartiesQuery.data?.items ?? []).map((counterparty) => ({
        value: String(counterparty.id),
        content: counterparty.name,
      })),
    ],
    [counterpartiesQuery.data],
  );

  const walletOptions = useMemo(
    () => [
      { value: '', content: 'Без кошелька' },
      ...(walletsQuery.data?.items ?? []).map((wallet) => ({
        value: String(wallet.id),
        content: `${wallet.name}${wallet.currency !== 'RUB' ? ` (${wallet.currency})` : ''}`,
      })),
    ],
    [walletsQuery.data],
  );

  const categoryOptions = useMemo(
    () => [
      { value: '', content: 'Без категории' },
      ...(categoriesQuery.data?.items ?? [])
        .filter((category) => category.type === 'expense')
        .map((category) => ({ value: String(category.id), content: category.name })),
    ],
    [categoriesQuery.data],
  );

  const amountKopecks = useMemo(() => parseRublesInput(amountValue), [amountValue]);
  const previewBudgetId =
    form.watch('budgetId') === '' ? null : Number(form.watch('budgetId'));
  const previewQuery = useTrafficLightPreviewQuery(
    amountKopecks,
    previewBudgetId,
    form.watch('dueDate'),
  );
  const preview = previewQuery.isSuccess ? previewQuery.data ?? null : null;

  const submit = form.handleSubmit(async (values) => {
    const amount = parseRublesInput(values.amount);
    if (amount === null || amount <= 0) {
      form.setError('amount', { type: 'manual', message: 'Введите корректную сумму' });
      return;
    }
    const payload: CreatePaymentRequestPayload = {
      amount,
      currency: values.currency as PaymentRequestCurrency,
      dueDate: values.dueDate,
      projectId: values.projectId === '' ? null : Number(values.projectId),
      budgetId: values.budgetId === '' ? null : Number(values.budgetId),
      counterpartyId: values.counterpartyId === '' ? null : Number(values.counterpartyId),
      walletId: values.walletId === '' ? null : Number(values.walletId),
      categoryId: values.categoryId === '' ? null : Number(values.categoryId),
      description: values.description.trim() === '' ? null : values.description.trim(),
    };
    try {
      if (isEdit && request) {
        await updateMutation.mutateAsync({ id: request.id, payload });
        notifySuccess('Заявка обновлена', `${request.number}: ${formatKopecks(amount)}`);
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Заявка создана', formatKopecks(amount));
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить заявку' : 'Не удалось создать заявку',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const dueDateValue = form.watch('dueDate')
    ? dateTime({ input: form.watch('dueDate'), format: 'YYYY-MM-DD' })
    : null;
  const handleDueDateUpdate = (value: DateTime | null): void => {
    if (value && isDateTimeValid(value)) {
      form.setValue('dueDate', toApiDate(value), { shouldValidate: true });
    }
  };

  const submitting = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} qa="payment-request-dialog">
      <Dialog.Header
        caption={isEdit ? `Заявка ${request?.number ?? ''}` : 'Новая заявка на оплату'}
      />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма заявки на оплату">
          <div className={styles.stack}>
            <div className={styles.grid}>
              <div className={styles.field}>
                <MoneyInput
                  label="Сумма (₽)"
                  placeholder="100000"
                  value={form.watch('amount')}
                  onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
                  validationState={form.formState.errors.amount ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.amount?.message}
                  qa="payment-request-amount-input"
                />
              </div>
              <div className={styles.field}>
                <Select
                  label="Валюта"
                  width="max"
                  value={[form.watch('currency')]}
                  options={CURRENCIES}
                  onUpdate={(value) =>
                    form.setValue('currency', value[0] as FormValues['currency'], {
                      shouldValidate: true,
                    })
                  }
                  qa="payment-request-currency-select"
                />
              </div>
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Дата платежа</span>
                <DatePicker
                  format="DD.MM.YYYY"
                  value={dueDateValue}
                  onUpdate={handleDueDateUpdate}
                  className={styles.dateControl}
                />
              </div>
              <div className={styles.field}>
                <ProjectSelect
                  label="Проект"
                  emptyLabel="Без проекта"
                  value={projectId === '' ? null : Number(projectId)}
                  onChange={(value) =>
                    form.setValue('projectId', value === null ? '' : String(value), {
                      shouldValidate: true,
                    })
                  }
                  enabled={open}
                  qa="payment-request-project-select"
                />
              </div>
            </div>
            <div className={styles.grid}>
              {budgetEnabled ? (
                <div className={styles.field}>
                  <Select
                    label="Бюджет"
                    width="max"
                    value={form.watch('budgetId') === '' ? [] : [form.watch('budgetId')]}
                    options={budgetOptions}
                    loading={budgetsQuery.isLoading}
                    onUpdate={(value) =>
                      form.setValue('budgetId', value[0] ?? '', { shouldValidate: true })
                    }
                    qa="payment-request-budget-select"
                  />
                </div>
              ) : null}
              {counterpartyEnabled ? (
                <div className={styles.field}>
                  <Select
                    label="Контрагент"
                    width="max"
                    value={
                      form.watch('counterpartyId') === ''
                        ? []
                        : [form.watch('counterpartyId')]
                    }
                    options={counterpartyOptions}
                    loading={counterpartiesQuery.isLoading}
                    onUpdate={(value) =>
                      form.setValue('counterpartyId', value[0] ?? '', { shouldValidate: true })
                    }
                    filterable
                    qa="payment-request-counterparty-select"
                  />
                </div>
              ) : null}
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Кошелёк"
                  width="max"
                  value={form.watch('walletId') === '' ? [] : [form.watch('walletId')]}
                  options={walletOptions}
                  loading={walletsQuery.isLoading}
                  onUpdate={(value) =>
                    form.setValue('walletId', value[0] ?? '', { shouldValidate: true })
                  }
                  qa="payment-request-wallet-select"
                />
              </div>
              <div className={styles.field}>
                <Select
                  label="Категория (расход)"
                  width="max"
                  value={form.watch('categoryId') === '' ? [] : [form.watch('categoryId')]}
                  options={categoryOptions}
                  loading={categoriesQuery.isLoading}
                  onUpdate={(value) =>
                    form.setValue('categoryId', value[0] ?? '', { shouldValidate: true })
                  }
                  qa="payment-request-category-select"
                />
              </div>
            </div>
            <div className={styles.field}>
              <span className={styles.label}>Описание</span>
              <TextArea
                placeholder="Назначение платежа"
                value={form.watch('description')}
                onUpdate={(value) => form.setValue('description', value)}
                validationState={form.formState.errors.description ? 'invalid' : undefined}
                errorMessage={form.formState.errors.description?.message}
                qa="payment-request-description-input"
                rows={3}
              />
            </div>
            {budgetEnabled ? (
              <div className={styles.previewCard} data-qa="payment-request-traffic-preview">
                <div className={styles.previewTitle}>Бюджетный светофор</div>
                {previewBudgetId === null ? (
                  <span className={styles.previewHint}>
                    Выберите бюджет, чтобы увидеть резерв.
                  </span>
                ) : preview === null ? (
                  <span className={styles.previewHint}>
                    {previewQuery.isFetching ? 'Расчёт…' : 'Укажите сумму и дату.'}
                  </span>
                ) : (
                  <TrafficLightBadge trafficLight={preview} />
                )}
              </div>
            ) : null}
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