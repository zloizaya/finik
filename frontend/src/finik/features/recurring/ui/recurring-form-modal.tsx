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
import { Checkbox, Select, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { ApiError } from '../../../shared/api/http-client';
import { applyServerErrors } from '../../../shared/lib/form';
import { asKopecks, formatKopecks, parseRublesInput } from '../../../shared/lib/money';
import { toApiDate } from '../../../shared/lib/date';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type {
  CreateRecurringRulePayload,
  RecurrenceFrequency,
  RecurringRule,
  TemplateTransactionType,
} from '../../../entities/recurring';
import {
  useCreateRecurringRuleMutation,
  useUpdateRecurringRuleMutation,
} from '../api/recurring-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { useCategoriesQuery } from '../../categories/api/category-api';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import styles from './recurring-form-modal.module.css';

const FREQUENCIES: Array<{ value: RecurrenceFrequency; content: string }> = [
  { value: 'daily', content: 'Ежедневно' },
  { value: 'weekly', content: 'Еженедельно' },
  { value: 'monthly', content: 'Ежемесячно' },
  { value: 'quarterly', content: 'Ежеквартально' },
  { value: 'yearly', content: 'Ежегодно' },
];

const WEEKDAYS: Array<{ value: string; content: string }> = [
  { value: '1', content: 'Понедельник' },
  { value: '2', content: 'Вторник' },
  { value: '3', content: 'Среда' },
  { value: '4', content: 'Четверг' },
  { value: '5', content: 'Пятница' },
  { value: '6', content: 'Суббота' },
  { value: '7', content: 'Воскресенье' },
];

const schema = z.object({
  name: z.string().min(1, 'Укажите название'),
  frequency: z.enum(['daily', 'weekly', 'monthly', 'quarterly', 'yearly']),
  interval: z.string().min(1, 'Укажите период'),
  dayOfWeek: z.string(),
  dayOfMonth: z.string(),
  startDate: z.string().min(1, 'Укажите дату начала'),
  endDate: z.string(),
  type: z.enum(['income', 'expense']),
  amount: z.string().min(1, 'Укажите сумму'),
  walletId: z.string().min(1, 'Выберите кошелёк'),
  categoryId: z.string(),
  counterpartyId: z.string(),
  description: z.string().max(1000, 'Не больше 1000 символов'),
  vatRate: z.string(),
  autoCreate: z.boolean(),
  isActive: z.boolean(),
});

type RecurringFormValues = z.infer<typeof schema>;

const EMPTY_VALUES: RecurringFormValues = {
  name: '',
  frequency: 'monthly',
  interval: '1',
  dayOfWeek: '',
  dayOfMonth: '',
  startDate: '',
  endDate: '',
  type: 'expense',
  amount: '',
  walletId: '',
  categoryId: '',
  counterpartyId: '',
  description: '',
  vatRate: '',
  autoCreate: false,
  isActive: true,
};

function fromRule(rule: RecurringRule): RecurringFormValues {
  return {
    name: rule.name,
    frequency: rule.frequency,
    interval: String(rule.interval),
    dayOfWeek: rule.dayOfWeek === null ? '' : String(rule.dayOfWeek),
    dayOfMonth: rule.dayOfMonth === null ? '' : String(rule.dayOfMonth),
    startDate: rule.startDate,
    endDate: rule.endDate ?? '',
    type: rule.template.type,
    amount: (rule.template.amount / 100).toFixed(2).replace('.', ',').replace(/,00$/, ''),
    walletId: String(rule.template.walletId),
    categoryId: rule.template.categoryId === null ? '' : String(rule.template.categoryId),
    counterpartyId:
      rule.template.counterpartyId === null ? '' : String(rule.template.counterpartyId),
    description: rule.template.description ?? '',
    vatRate: rule.template.vatRate === null ? '' : String(rule.template.vatRate),
    autoCreate: rule.autoCreate,
    isActive: rule.isActive,
  };
}

export function RecurringFormModal({
  open,
  mode,
  rule,
  onClose,
}: {
  open: boolean;
  mode: 'create' | 'edit';
  rule: RecurringRule | null;
  onClose: () => void;
}) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const isEdit = mode === 'edit';
  const createMutation = useCreateRecurringRuleMutation();
  const updateMutation = useUpdateRecurringRuleMutation();
  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const categoriesQuery = useCategoriesQuery(undefined);

  const form = useForm<RecurringFormValues>({
    resolver: standardSchemaResolver(schema),
    defaultValues: EMPTY_VALUES,
  });

  useEffect(() => {
    if (open) {
      form.reset(isEdit && rule ? fromRule(rule) : EMPTY_VALUES);
    }
  }, [open, isEdit, rule, form]);

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const frequency = form.watch('frequency');
  const type = form.watch('type');
  const categories = useMemo(() => categoriesQuery.data?.items ?? [], [categoriesQuery.data]);

  const walletOptions = useMemo(
    () => (walletsQuery.data?.items ?? []).map((wallet) => ({ value: String(wallet.id), content: wallet.name })),
    [walletsQuery.data],
  );

  const categoryOptions = useMemo(
    () => [
      { value: '', content: 'Без категории' },
      ...categories
        .filter((category) => category.type === type)
        .map((category) => ({ value: String(category.id), content: category.name })),
    ],
    [categories, type],
  );

  const counterpartiesQuery = useCounterpartiesQuery({}, open && counterpartyEnabled);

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

  const submit = form.handleSubmit(async (values) => {
    const parsedAmount = parseRublesInput(values.amount);
    if (parsedAmount === null) {
      form.setError('amount', { type: 'manual', message: 'Введите корректную сумму в рублях' });
      return;
    }
    const vatRate =
      values.vatRate.trim() === '' ? null : Number(values.vatRate.replace(',', '.'));
    if (vatRate !== null && (!Number.isInteger(vatRate) || vatRate < 0 || vatRate > 100)) {
      form.setError('vatRate', { type: 'manual', message: 'Ставка НДС — целое число 0..100' });
      return;
    }
    const interval = Number(values.interval);
    if (!Number.isInteger(interval) || interval < 1 || interval > 365) {
      form.setError('interval', { type: 'manual', message: 'Период — целое число 1..365' });
      return;
    }
    const dayOfMonth =
      values.dayOfMonth.trim() === ''
        ? null
        : Number(values.dayOfMonth.replace(',', '.'));
    if (dayOfMonth !== null && (!Number.isInteger(dayOfMonth) || dayOfMonth < 1 || dayOfMonth > 31)) {
      form.setError('dayOfMonth', { type: 'manual', message: 'День месяца — число 1..31' });
      return;
    }

    const payload: CreateRecurringRulePayload = {
      name: values.name.trim(),
      frequency: values.frequency,
      interval,
      dayOfWeek:
        values.frequency === 'weekly' && values.dayOfWeek !== ''
          ? Number(values.dayOfWeek)
          : null,
      dayOfMonth,
      startDate: values.startDate,
      endDate: values.endDate.trim() === '' ? null : values.endDate.trim(),
      template: {
        type: values.type as TemplateTransactionType,
        amount: asKopecks(parsedAmount),
        walletId: Number(values.walletId),
        categoryId: values.categoryId === '' ? null : Number(values.categoryId),
        counterpartyId: values.counterpartyId === '' ? null : Number(values.counterpartyId),
        description: values.description.trim() === '' ? null : values.description.trim(),
        vatRate,
      },
      autoCreate: values.autoCreate,
    };
    try {
      if (isEdit && rule) {
        await updateMutation.mutateAsync({
          id: rule.id,
          payload: { ...payload, isActive: values.isActive } as unknown as Record<string, unknown>,
        });
        notifySuccess('Правило обновлено', formatKopecks(asKopecks(parsedAmount)));
      } else {
        await createMutation.mutateAsync(payload);
        notifySuccess('Правило создано', formatKopecks(asKopecks(parsedAmount)));
      }
      onClose();
    } catch (error) {
      if (error instanceof ApiError && error.isValidationError) {
        applyServerErrors(error, form.setError);
        return;
      }
      notifyError(
        isEdit ? 'Не удалось обновить правило' : 'Не удалось создать правило',
        error instanceof Error ? error.message : undefined,
      );
    }
  });

  const startDateValue = form.watch('startDate')
    ? dateTime({ input: form.watch('startDate'), format: 'YYYY-MM-DD' })
    : null;
  const handleStartDateUpdate = (value: DateTime | null): void => {
    if (value && isDateTimeValid(value)) {
      form.setValue('startDate', toApiDate(value), { shouldValidate: true });
    }
  };
  const endDateValue = form.watch('endDate')
    ? dateTime({ input: form.watch('endDate'), format: 'YYYY-MM-DD' })
    : null;
  const handleEndDateUpdate = (value: DateTime | null): void => {
    if (value && isDateTimeValid(value)) {
      form.setValue('endDate', toApiDate(value), { shouldValidate: true });
    }
  };

  const showDayOfWeek = frequency === 'weekly';
  const showDayOfMonth = ['monthly', 'quarterly', 'yearly'].includes(frequency);

  const submitting = createMutation.isPending || updateMutation.isPending;

  return (
    <Dialog open={open} onClose={onClose} qa="recurring-dialog">
      <Dialog.Header caption={isEdit ? 'Изменить правило' : 'Новое правило повтора'} />
      <Dialog.Body>
        <form onSubmit={submit} noValidate aria-label="Форма правила повтора">
          <div className={styles.stack}>
            <TextInput
              label="Название"
              placeholder="Например, Зарплата"
              value={form.watch('name')}
              onUpdate={(value) => form.setValue('name', value, { shouldValidate: true })}
              validationState={form.formState.errors.name ? 'invalid' : undefined}
              errorMessage={form.formState.errors.name?.message}
              qa="recurring-name-input"
            />
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Периодичность"
                  width="max"
                  value={[frequency]}
                  options={FREQUENCIES}
                  onUpdate={(value) =>
                    form.setValue('frequency', value[0] as RecurrenceFrequency, {
                      shouldValidate: true,
                    })
                  }
                  qa="recurring-frequency-select"
                />
              </div>
              <div className={styles.field}>
                <TextInput
                  label="Каждые N периодов"
                  placeholder="1"
                  value={form.watch('interval')}
                  onUpdate={(value) => form.setValue('interval', value, { shouldValidate: true })}
                  validationState={form.formState.errors.interval ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.interval?.message}
                  qa="recurring-interval-input"
                />
              </div>
            </div>
            {showDayOfWeek ? (
              <div className={styles.grid}>
                <div className={styles.field}>
                  <Select
                    label="День недели"
                    width="max"
                    value={form.watch('dayOfWeek') === '' ? [] : [form.watch('dayOfWeek')]}
                    options={WEEKDAYS}
                    onUpdate={(value) =>
                      form.setValue('dayOfWeek', value[0] ?? '', { shouldValidate: true })
                    }
                    qa="recurring-day-of-week-select"
                  />
                </div>
                <div className={styles.field} />
              </div>
            ) : null}
            {showDayOfMonth ? (
              <div className={styles.grid}>
                <div className={styles.field}>
                  <TextInput
                    label="День месяца"
                    placeholder="5"
                    value={form.watch('dayOfMonth')}
                    onUpdate={(value) => form.setValue('dayOfMonth', value, { shouldValidate: true })}
                    validationState={form.formState.errors.dayOfMonth ? 'invalid' : undefined}
                    errorMessage={form.formState.errors.dayOfMonth?.message}
                    qa="recurring-day-of-month-input"
                  />
                </div>
                <div className={styles.field} />
              </div>
            ) : null}
            <div className={styles.grid}>
              <div className={styles.field}>
                <span className={styles.label}>Дата начала</span>
                <DatePicker
                  format="DD.MM.YYYY"
                  value={startDateValue}
                  onUpdate={handleStartDateUpdate}
                  className={styles.dateControl}
                />
              </div>
              <div className={styles.field}>
                <span className={styles.label}>Дата окончания (необязательно)</span>
                <DatePicker
                  format="DD.MM.YYYY"
                  value={endDateValue}
                  onUpdate={handleEndDateUpdate}
                  className={styles.dateControl}
                  hasClear
                />
              </div>
            </div>

            <div className={styles.sectionTitle}>Шаблон транзакции</div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Тип"
                  width="max"
                  value={[type]}
                  options={[
                    { value: 'income', content: 'Доход' },
                    { value: 'expense', content: 'Расход' },
                  ]}
                  onUpdate={(value) =>
                    form.setValue('type', value[0] as TemplateTransactionType, {
                      shouldValidate: true,
                    })
                  }
                  qa="recurring-type-select"
                />
              </div>
              <div className={styles.field}>
                <MoneyInput
                  label="Сумма (₽)"
                  placeholder="100000"
                  value={form.watch('amount')}
                  onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
                  validationState={form.formState.errors.amount ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.amount?.message}
                  qa="recurring-amount-input"
                />
              </div>
            </div>
            <div className={styles.grid}>
              <div className={styles.field}>
                <Select
                  label="Кошелёк"
                  width="max"
                  value={form.watch('walletId') === '' ? [] : [form.watch('walletId')]}
                  options={walletOptions}
                  loading={walletsQuery.isLoading}
                  onUpdate={(value) => form.setValue('walletId', value[0] ?? '', { shouldValidate: true })}
                  validationState={form.formState.errors.walletId ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.walletId?.message}
                  qa="recurring-wallet-input"
                />
              </div>
              <div className={styles.field}>
                <Select
                  label="Категория"
                  width="max"
                  value={form.watch('categoryId') === '' ? [] : [form.watch('categoryId')]}
                  options={categoryOptions}
                  loading={categoriesQuery.isLoading}
                  onUpdate={(value) => form.setValue('categoryId', value[0] ?? '', { shouldValidate: true })}
                  qa="recurring-category-input"
                />
              </div>
            </div>
            <div className={styles.grid}>
              {counterpartyEnabled ? (
                <div className={styles.field}>
                  <Select
                    label="Контрагент"
                    width="max"
                    value={
                      form.watch('counterpartyId') === '' ? [] : [form.watch('counterpartyId')]
                    }
                    options={counterpartyOptions}
                    loading={counterpartiesQuery.isLoading}
                    onUpdate={(value) =>
                      form.setValue('counterpartyId', value[0] ?? '', { shouldValidate: true })
                    }
                    filterable
                    qa="recurring-counterparty-input"
                  />
                </div>
              ) : null}
              <div className={styles.field}>
                <TextInput
                  label="Ставка НДС, %"
                  placeholder="Без НДС"
                  value={form.watch('vatRate')}
                  onUpdate={(value) => form.setValue('vatRate', value, { shouldValidate: true })}
                  validationState={form.formState.errors.vatRate ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.vatRate?.message}
                  controlProps={{ inputMode: 'numeric' }}
                  qa="recurring-vat-rate-input"
                />
              </div>
            </div>
            <TextInput
              label="Описание"
              placeholder="Назначение платежа"
              value={form.watch('description')}
              onUpdate={(value) => form.setValue('description', value)}
              validationState={form.formState.errors.description ? 'invalid' : undefined}
              errorMessage={form.formState.errors.description?.message}
              qa="recurring-description-input"
            />
            <div className={styles.checkboxes}>
              <Checkbox
                checked={form.watch('autoCreate')}
                onUpdate={(value) => form.setValue('autoCreate', value)}
                content="Автосоздание транзакций по расписанию"
                qa="recurring-auto-create-checkbox"
              />
              {isEdit ? (
                <Checkbox
                  checked={form.watch('isActive')}
                  onUpdate={(value) => form.setValue('isActive', value)}
                  content="Правило активно"
                  qa="recurring-active-checkbox"
                />
              ) : null}
            </div>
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