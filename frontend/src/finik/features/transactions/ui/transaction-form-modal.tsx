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
import { useForm, useWatch } from 'react-hook-form';
import { standardSchemaResolver } from '@hookform/resolvers/standard-schema';
import type { UseFormSetError } from 'react-hook-form';
import { z } from 'zod';
import { Button, Checkbox, NumberInput, SegmentedRadioGroup, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ChevronDown, ChevronUp } from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import { ApiError } from '../../../shared/api/http-client';
import { asKopecks, parseRublesInput } from '../../../shared/lib/money';
import { fromApiDate, toApiDate, today } from '../../../shared/lib/date';
import { applyServerErrors } from '../../../shared/lib/form';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { MoneyInput } from '../../../shared/ui';
import type { Transaction } from '../../../entities/transaction';
import { transactionTemplateToFormPatch } from '../../../entities/transaction-template';
import type {
  CreateTransactionPayload,
  UpdateTransactionPayload,
} from '../api/transaction-api';
import {
  useCreateTransactionMutation,
  useUpdateTransactionMutation,
} from '../api/transaction-api';
import { useWalletsQuery } from '../../wallets/api/wallet-api';
import { MoneyWithBase } from '../../currency/ui/money-with-base';
import { useCategoriesQuery } from '../../categories/api/category-api';
import { useCounterpartiesQuery } from '../../counterparties/api/counterparties-api';
import { ProjectSelect } from '../../projects/ui/project-select';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import { useAllArticlesQuery } from '../../articles/api/articles-api';
import { filterArticlesForCategory } from '../../../entities/article';
import { useAllProductsQuery } from '../../inventory/api/inventory-api';
import { useAllEmployeesQuery } from '../../payroll/api/payroll-api';
import { DepartmentSelect } from '../../departments/ui/department-select';
import {
  useCreateTransactionTemplateMutation,
  useTransactionTemplatesQuery,
} from '../../transaction-templates/api/transaction-templates-api';
import styles from './transaction-form-modal.module.css';

const MAX_TEXT_LENGTH = 500;
const AMOUNT_HINT = 'Введите сумму в рублях, например 1500 или 1500,50';

const transactionSchema = z.object({
  walletId: z.string().min(1, 'Выберите кошелёк'),
  amount: z
    .string()
    .trim()
    .min(1, 'Введите сумму')
    .refine((value) => parseRublesInput(value) !== null, AMOUNT_HINT),
  date: z.string().min(1, 'Укажите дату'),
  categoryId: z.string(),
  description: z.string().max(MAX_TEXT_LENGTH, `Не больше ${MAX_TEXT_LENGTH} символов`),
  counterpartyId: z.string(),
  projectId: z.string(),
  articleId: z.string(),
  productId: z.string(),
  employeeId: z.string(),
  departmentId: z.string(),
  vatRate: z
    .number()
    .int('Ставка НДС — целое число')
    .min(0, 'Не меньше 0')
    .max(100, 'Не больше 100')
    .nullable(),
});

type TransactionFormValues = z.infer<typeof transactionSchema>;

/** Kopecks -> editable ruble string ("150050" -> "1500,50"). */
function amountToInput(amount: number): string {
  return (amount / 100).toFixed(2).replace('.', ',');
}

/** Applies 422 error_data or shows a toast. */
function reportSubmitError(
  error: unknown,
  setError: UseFormSetError<TransactionFormValues>,
): void {
  if (error instanceof ApiError && error.isValidationError) {
    applyServerErrors(error, setError);
    return;
  }
  notifyError('Не удалось сохранить операцию', error instanceof Error ? error.message : undefined);
}

export interface TransactionFormModalProps {
  open: boolean;
  mode: 'create' | 'edit';
  type: 'income' | 'expense';
  transaction?: Transaction | null;
  initialProjectId?: number | null;
  initialWalletId?: number | null;
  onClose: () => void;
}

/**
 * Create/edit income or expense dialog.
 * Create: POST /transactions (wallet + category + counterparty are editable).
 * Edit: PATCH /transactions/{id} — only amount/date/description/vatRate
 * (wallet/counterparty are fixed by the API, category is changed via a dedicated dialog).
 */
export function TransactionFormModal({
  open,
  mode,
  type: initialType,
  transaction,
  initialProjectId = null,
  initialWalletId = null,
  onClose,
}: TransactionFormModalProps) {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const isEdit = mode === 'edit' && transaction !== null && transaction !== undefined;
  const [type, setType] = useState<'income' | 'expense'>(initialType);

  // Модалка смонтирована постоянно: при открытии дочерней формы тип приходит
  // пропом, а локальный state хранит последний выбор пользователя. Синхронизируем
  // его, иначе после расхода форма дохода продолжит показывать expense-категории.
  useEffect(() => {
    setType(initialType);
  }, [initialType]);
  const [advancedOpen, setAdvancedOpen] = useState(false);

  const walletsQuery = useWalletsQuery(undefined, { enabled: open });
  const categoriesQuery = useCategoriesQuery(type);
  const counterpartiesQuery = useCounterpartiesQuery({}, open && counterpartyEnabled);
  const articlesQuery = useAllArticlesQuery(type, open);
  const productsQuery = useAllProductsQuery({}, open);
  const employeesQuery = useAllEmployeesQuery(open);
  const createMutation = useCreateTransactionMutation();
  const updateMutation = useUpdateTransactionMutation();
  const templatesQuery = useTransactionTemplatesQuery({ type }, { enabled: open && !isEdit });
  const createTemplateMutation = useCreateTransactionTemplateMutation();
  const [templateDialogOpen, setTemplateDialogOpen] = useState(false);
  const [templateName, setTemplateName] = useState('');
  const [templateShared, setTemplateShared] = useState(false);

  const form = useForm<TransactionFormValues>({
    resolver: standardSchemaResolver(transactionSchema),
    defaultValues: {
      walletId: '',
      amount: '',
      date: today(),
      categoryId: '',
      description: '',
      counterpartyId: '',
      projectId: '',
      articleId: '',
      productId: '',
      employeeId: '',
      departmentId: '',
      vatRate: null,
    },
  });

  useEffect(() => {
    if (!open) return;
    if (isEdit && transaction) {
      form.reset({
        walletId: String(transaction.walletId),
        amount: amountToInput(transaction.amount),
        date: transaction.date,
        categoryId: transaction.categoryId === null ? '' : String(transaction.categoryId),
        description: transaction.description ?? '',
        counterpartyId:
          transaction.counterpartyId === null ? '' : String(transaction.counterpartyId),
        projectId: transaction.projectId === null ? '' : String(transaction.projectId),
        articleId: transaction.articleId === null ? '' : String(transaction.articleId),
        productId: transaction.productId === null ? '' : String(transaction.productId),
        employeeId: transaction.employeeId === null ? '' : String(transaction.employeeId),
        departmentId: transaction.departmentId === null ? '' : String(transaction.departmentId),
        vatRate: transaction.vatRate,
      });
    } else {
      form.reset({
        walletId: initialWalletId === null ? '' : String(initialWalletId),
        amount: '',
        date: today(),
        categoryId: '',
        description: '',
        counterpartyId: '',
        projectId: initialProjectId === null ? '' : String(initialProjectId),
        articleId: '',
        productId: '',
        employeeId: '',
        departmentId: '',
        vatRate: null,
      });
    }
  }, [open, isEdit, transaction, initialProjectId, initialWalletId, form]);

  // eslint-disable-next-line react-hooks/incompatible-library -- RHF watch() drives controlled Gravity inputs; useWatch migration is tracked separately.
  const selectedCategoryId = form.watch('categoryId');

  const walletOptions = useMemo(
    () =>
      (walletsQuery.data?.items ?? []).map((wallet) => ({
        value: String(wallet.id),
        content: `${wallet.name} · ${wallet.currency}`,
      })),
    [walletsQuery.data],
  );

  const categoryOptions = useMemo(
    () => [
      { value: '', content: 'Без категории' },
      ...(categoriesQuery.data?.items ?? []).map((category) => ({
        value: String(category.id),
        content: category.name,
      })),
    ],
    [categoriesQuery.data],
  );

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

  const templateOptions = useMemo(
    () => [
      { value: '', content: 'Без шаблона' },
      ...(templatesQuery.data?.items ?? []).map((template) => ({
        value: String(template.id),
        content: template.name,
      })),
    ],
    [templatesQuery.data],
  );

  const applyTemplate = (templateId: string): void => {
    const template = templatesQuery.data?.items.find((item) => String(item.id) === templateId);
    if (!template) return;
    form.reset({
      ...transactionTemplateToFormPatch(template, today()),
      articleId: '',
      productId: '',
      employeeId: '',
      departmentId: '',
    });
  };

  const saveAsTemplate = (): void => {
    const name = templateName.trim();
    if (name === '') {
      notifyError('Укажите название шаблона');
      return;
    }

    const values = form.getValues();
    const amount = parseRublesInput(values.amount);
    createTemplateMutation.mutate({
      name,
      type,
      walletId: values.walletId === '' ? null : Number(values.walletId),
      categoryId: values.categoryId === '' ? null : Number(values.categoryId),
      counterpartyId: values.counterpartyId === '' ? null : Number(values.counterpartyId),
      projectId: values.projectId === '' ? null : Number(values.projectId),
      amount,
      description: values.description.trim() === '' ? null : values.description.trim(),
      vatRate: values.vatRate,
      isShared: templateShared,
    }, {
      onSuccess: () => {
        notifySuccess('Шаблон сохранён');
        setTemplateDialogOpen(false);
      },
      onError: (error) => notifyError('Не удалось сохранить шаблон', error.message),
    });
  };

  const articleOptions = useMemo(
    () => [
      { value: '', content: 'Без статьи' },
      ...filterArticlesForCategory(
        articlesQuery.data ?? [],
        selectedCategoryId === '' ? null : Number(selectedCategoryId),
        type,
      ).map((article) => ({
        value: String(article.id),
        content: article.name,
      })),
    ],
    [articlesQuery.data, selectedCategoryId, type],
  );

  const productOptions = useMemo(
    () => [
      { value: '', content: 'Без товара' },
      ...(productsQuery.data ?? []).map((product) => ({
        value: String(product.id),
        content: product.name,
      })),
    ],
    [productsQuery.data],
  );

  const employeeOptions = useMemo(
    () => [
      { value: '', content: 'Без сотрудника' },
      ...(employeesQuery.data ?? []).map((employee) => ({
        value: String(employee.id),
        content: employee.fullName,
      })),
    ],
    [employeesQuery.data],
  );

  const submit = form.handleSubmit(async (values) => {
    const parsed = parseRublesInput(values.amount);
    if (parsed === null) {
      form.setError('amount', { type: 'manual', message: AMOUNT_HINT });
      return;
    }
    // parseRublesInput already returns integer kopecks — no further conversion
    const amount = asKopecks(parsed);
    const description = values.description.trim();

    try {
      if (isEdit && transaction) {
        const payload: UpdateTransactionPayload = {
          amount,
          date: values.date,
          description: description === '' ? null : description,
          vatRate: values.vatRate,
          projectId: values.projectId === '' ? null : Number(values.projectId),
          articleId: values.articleId === '' ? null : Number(values.articleId),
          productId: values.productId === '' ? null : Number(values.productId),
          employeeId: values.employeeId === '' ? null : Number(values.employeeId),
          departmentId: values.departmentId === '' ? null : Number(values.departmentId),
        };
        await updateMutation.mutateAsync({ id: transaction.id, payload });
        notifySuccess('Операция обновлена', `#${transaction.id}`);
      } else {
        const payload: CreateTransactionPayload = {
          type,
          walletId: Number(values.walletId),
          amount,
          date: values.date,
          categoryId: values.categoryId === '' ? null : Number(values.categoryId),
          description: description === '' ? null : description,
          counterpartyId:
            values.counterpartyId === '' ? null : Number(values.counterpartyId),
          vatRate: values.vatRate,
          projectId: values.projectId === '' ? null : Number(values.projectId),
          articleId: values.articleId === '' ? null : Number(values.articleId),
          productId: values.productId === '' ? null : Number(values.productId),
          employeeId: values.employeeId === '' ? null : Number(values.employeeId),
          departmentId: values.departmentId === '' ? null : Number(values.departmentId),
        };
        await createMutation.mutateAsync(payload);
        notifySuccess(type === 'income' ? 'Доход создан' : 'Расход создан');
      }
      onClose();
    } catch (error) {
      reportSubmitError(error, form.setError);
    }
  });

  const walletId = form.watch('walletId');
  const categoryId = form.watch('categoryId');
  const date = form.watch('date');
  const vatRate = form.watch('vatRate');

  const dateValue = useMemo(() => (date ? fromApiDate(date) : null), [date]);

  const amountValue = useWatch({ control: form.control, name: 'amount' });
  const amountKopecks = useMemo(() => parseRublesInput(amountValue), [amountValue]);
  const walletCurrency = useMemo(
    () => walletsQuery.data?.items.find((wallet) => String(wallet.id) === walletId)?.currency ?? null,
    [walletsQuery.data, walletId],
  );

  const amountInputValue = form.watch('amount');
  const parsedAmount = parseRublesInput(amountInputValue);
  const canSubmit = parsedAmount !== null && parsedAmount > 0;

  return (
    <>
    <Dialog open={open} onClose={onClose} size="l" aria-labelledby="transaction-form-title" className={styles.dialog}>
      <Dialog.Header
        id="transaction-form-title"
        caption={
          isEdit
            ? `Изменить операцию #${transaction?.id ?? ''}`
            : type === 'income'
              ? 'Новый доход'
              : 'Новый расход'
        }
      />
      <Dialog.Body>
        <form
          onSubmit={submit}
          noValidate
          aria-label={
            isEdit
              ? 'Форма изменения операции'
              : type === 'income'
                ? 'Форма создания дохода'
                : 'Форма создания расхода'
          }
        >
          <div className={styles.stack}>
            {!isEdit ? (
              <SegmentedRadioGroup
                size="m"
                width="max"
                value={type}
                onUpdate={(value) => setType(value as 'income' | 'expense')}
                qa="transaction-type-select"
              >
                <SegmentedRadioGroup.Option value="expense" content="Расход" />
                <SegmentedRadioGroup.Option value="income" content="Доход" />
              </SegmentedRadioGroup>
            ) : null}

            <div className={styles.amountField}>
              <MoneyInput
                label="Сумма"
                placeholder="0,00"
                size="l"
                value={amountInputValue}
                onUpdate={(value) => form.setValue('amount', value, { shouldValidate: true })}
                validationState={form.formState.errors.amount ? 'invalid' : undefined}
                errorMessage={form.formState.errors.amount?.message}
                qa="transaction-amount-input"
              />
            </div>

            <MoneyWithBase
              amount={amountKopecks}
              currency={walletCurrency}
              date={date || null}
              qa="transaction-amount-base"
            />

            <Select
              label="Кошелёк"
              placeholder="Выберите кошелёк"
              value={walletId === '' ? [] : [walletId]}
              options={walletOptions}
              loading={walletsQuery.isLoading}
              disabled={isEdit}
              onUpdate={(value) => {
                form.setValue('walletId', value[0] ?? '', { shouldValidate: true });
              }}
              validationState={form.formState.errors.walletId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.walletId?.message}
              width="max"
              qa="transaction-wallet-select"
            />

            <Select
              label="Категория"
              placeholder="Без категории"
              value={[categoryId]}
              options={categoryOptions}
              loading={categoriesQuery.isLoading}
              disabled={isEdit}
              onUpdate={(value) => {
                const next = value[0] ?? '';
                if (next !== form.getValues('categoryId')) form.setValue('articleId', '');
                form.setValue('categoryId', next);
              }}
              validationState={form.formState.errors.categoryId ? 'invalid' : undefined}
              errorMessage={form.formState.errors.categoryId?.message}
              width="max"
              qa="transaction-category-select"
            />

            <div className={styles.dateField} data-qa="transaction-date-picker">
              <DatePicker
                label="Дата"
                format="DD.MM.YYYY"
                className={styles.stretch}
                value={dateValue}
                onUpdate={(value) =>
                  form.setValue('date', value ? toApiDate(value) : '', { shouldValidate: true })
                }
                validationState={form.formState.errors.date ? 'invalid' : undefined}
                errorMessage={form.formState.errors.date?.message}
              />
            </div>

            <TextArea
              placeholder="Например, обед с клиентом"
              minRows={2}
              maxRows={5}
              value={form.watch('description')}
              onUpdate={(value) => form.setValue('description', value)}
              validationState={form.formState.errors.description ? 'invalid' : undefined}
              errorMessage={form.formState.errors.description?.message}
              qa="transaction-description-input"
            />

            <Button
              view="flat"
              size="s"
              onClick={() => setAdvancedOpen((value) => !value)}
              qa="transaction-advanced-toggle"
            >
              {advancedOpen ? <ChevronUp width={16} height={16} /> : <ChevronDown width={16} height={16} />}
              {advancedOpen ? 'Скрыть дополнительно' : 'Показать ещё'}
            </Button>

            {advancedOpen ? (
              <div className={styles.advanced}>
                {counterpartyEnabled ? (
                  <Select
                    label="Контрагент"
                    placeholder="Без контрагента"
                    value={form.watch('counterpartyId') === '' ? [] : [form.watch('counterpartyId')]}
                    options={counterpartyOptions}
                    loading={counterpartiesQuery.isLoading}
                    filterable
                    disabled={isEdit}
                    onUpdate={(value) => form.setValue('counterpartyId', value[0] ?? '')}
                    width="max"
                    qa="transaction-counterparty-select"
                  />
                ) : null}

                <ProjectSelect
                  label="Проект"
                  placeholder="Без проекта"
                  emptyLabel="Без проекта"
                  value={form.watch('projectId') === '' ? null : Number(form.watch('projectId'))}
                  onChange={(value) =>
                    form.setValue('projectId', value === null ? '' : String(value))
                  }
                  enabled={open}
                  qa="transaction-project-select"
                />

                <Select
                  label="Статья"
                  placeholder="Без статьи"
                  value={form.watch('articleId') === '' ? [] : [form.watch('articleId')]}
                  options={articleOptions}
                  loading={articlesQuery.isLoading}
                  filterable
                  onUpdate={(value) => form.setValue('articleId', value[0] ?? '')}
                  width="max"
                  qa="transaction-article-select"
                />

                <Select
                  label="Товар"
                  placeholder="Без товара"
                  value={form.watch('productId') === '' ? [] : [form.watch('productId')]}
                  options={productOptions}
                  loading={productsQuery.isLoading}
                  filterable
                  onUpdate={(value) => form.setValue('productId', value[0] ?? '')}
                  width="max"
                  qa="transaction-product-select"
                />

                <Select
                  label="Сотрудник"
                  placeholder="Без сотрудника"
                  value={form.watch('employeeId') === '' ? [] : [form.watch('employeeId')]}
                  options={employeeOptions}
                  loading={employeesQuery.isLoading}
                  filterable
                  onUpdate={(value) => form.setValue('employeeId', value[0] ?? '')}
                  width="max"
                  qa="transaction-employee-select"
                />

                <DepartmentSelect
                  value={form.watch('departmentId')}
                  onUpdate={(value) => form.setValue('departmentId', value)}
                  qa="transaction-department-select"
                />

                <NumberInput
                  label="Ставка НДС, %"
                  placeholder="Необязательно"
                  min={0}
                  max={100}
                  step={1}
                  value={vatRate}
                  onUpdate={(value) => form.setValue('vatRate', value, { shouldValidate: true })}
                  validationState={form.formState.errors.vatRate ? 'invalid' : undefined}
                  errorMessage={form.formState.errors.vatRate?.message}
                  qa="transaction-vat-input"
                />
              </div>
            ) : null}

            {!isEdit ? (
              <div className={styles.templates}>
                <Select
                  label="Применить шаблон"
                  size="s"
                  value={['']}
                  options={templateOptions}
                  onUpdate={(value) => applyTemplate(value[0] ?? '')}
                  width="max"
                  qa="transaction-template-select"
                />
                <Button
                  view="flat"
                  size="s"
                  onClick={() => {
                    setTemplateName('');
                    setTemplateShared(false);
                    setTemplateDialogOpen(true);
                  }}
                  loading={createTemplateMutation.isPending}
                  qa="transaction-save-template"
                >
                  Сохранить как шаблон
                </Button>
              </div>
            ) : null}
          </div>
        </form>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Отмена"
        textButtonApply={isEdit ? 'Сохранить' : 'Создать'}
        onClickButtonApply={() => void submit()}
        loading={form.formState.isSubmitting}
        propsButtonApply={{ qa: 'transaction-submit', disabled: !canSubmit }}
      />
    </Dialog>

    <Dialog
      open={templateDialogOpen}
      onClose={() => setTemplateDialogOpen(false)}
      size="s"
      aria-label="Сохранить как шаблон"
    >
      <Dialog.Header caption="Сохранить как шаблон" />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <TextInput
            label="Название шаблона"
            value={templateName}
            onUpdate={setTemplateName}
            qa="transaction-template-name"
            autoFocus
          />
          <Checkbox
            checked={templateShared}
            onUpdate={setTemplateShared}
            content="Общий шаблон для других пользователей"
            qa="transaction-template-shared"
          />
          <Text color="secondary">
            В шаблон попадут текущие кошелёк, сумма, категория, контрагент, проект и ставка НДС.
          </Text>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={() => setTemplateDialogOpen(false)}
        onClickButtonApply={saveAsTemplate}
        textButtonApply="Сохранить"
        textButtonCancel="Отмена"
        loading={createTemplateMutation.isPending}
      />
    </Dialog>
    </>
  );
}
