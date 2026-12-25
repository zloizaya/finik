'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useRef, useState } from 'react';
import { Button, Checkbox, Icon, Label, Select, Text, TextArea } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { Lock, Xmark } from '@gravity-ui/icons';
import { DatePicker } from '@gravity-ui/date-components';
import { dateTime, isValid as isDateTimeValid } from '@gravity-ui/date-utils';
import type { DateTime } from '@gravity-ui/date-utils';
import { ConfirmDialog, MoneyInput } from '../../../shared/ui';
import { CategorySelect } from '../../categories/ui/category-select';
import { formatKopecks, minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';
import { toApiDate, today, UI_DATE_FORMAT } from '../../../shared/lib/date';
import {
  TRANSACTION_TEMPLATE_TYPE_LABELS,
  templateTypeHasCategory,
  type TransactionTemplate,
} from '../../../entities/transaction-template';
import type { ApplyTransactionTemplatePayload } from '../api/transaction-templates-api';
import type { TemplateOption } from './template-form-dialog';
import styles from './transaction-templates.module.css';

interface ApplyTemplateDialogProps {
  open: boolean;
  template: TransactionTemplate | null;
  walletOptions: TemplateOption[];
  loading?: boolean;
  error?: string | null;
  onClose: () => void;
  onSubmit: (payload: ApplyTransactionTemplatePayload) => void;
}

interface FormState {
  date: string;
  amount: string;
  walletId: string;
  toWalletId: string;
  categoryId: string;
  description: string;
  vatRate: string;
  vatIncluded: boolean;
}

const EMPTY: FormState = {
  date: '',
  amount: '',
  walletId: '',
  toWalletId: '',
  categoryId: '',
  description: '',
  vatRate: 'none',
  vatIncluded: true,
};

const VAT_OPTIONS = [
  { value: 'none', content: 'Без НДС' },
  { value: '0', content: 'НДС 0%' },
  { value: '5', content: 'НДС 5%' },
  { value: '7', content: 'НДС 7%' },
  { value: '10', content: 'НДС 10%' },
  { value: '20', content: 'НДС 20%' },
];

function stateFromTemplate(template: TransactionTemplate | null): FormState {
  if (!template) return { ...EMPTY, date: today() };

  return {
    date: today(),
    amount: template.amount === null ? '' : minorUnitsToInput(template.amount, 2),
    walletId: template.walletId ? String(template.walletId) : '',
    toWalletId: template.toWalletId ? String(template.toWalletId) : '',
    categoryId: templateTypeHasCategory(template.type) && template.categoryId ? String(template.categoryId) : '',
    description: template.description ?? '',
    vatRate: template.vatRate === null ? 'none' : String(template.vatRate),
    vatIncluded: template.vatIncluded,
  };
}

function equalState(left: FormState, right: FormState): boolean {
  return (Object.keys(left) as Array<keyof FormState>).every((key) => left[key] === right[key]);
}

export function ApplyTemplateDialog({
  open,
  template,
  walletOptions,
  loading = false,
  error = null,
  onClose,
  onSubmit,
}: ApplyTemplateDialogProps) {
  const [initial] = useState<FormState>(() => stateFromTemplate(template));
  const [form, setForm] = useState<FormState>(initial);
  const [errors, setErrors] = useState<Partial<Record<keyof FormState, string>>>({});
  const [confirmClose, setConfirmClose] = useState(false);
  const amountRef = useRef<HTMLInputElement>(null);

  const dirty = useMemo(() => !equalState(form, initial), [form, initial]);
  const hasVat = form.vatRate !== 'none';
  const dateValue = dateTime({ input: form.date || today(), format: 'YYYY-MM-DD' });

  const requestClose = () => {
    if (dirty) {
      setConfirmClose(true);
      return;
    }
    onClose();
  };

  const update = <K extends keyof FormState>(key: K, value: FormState[K]) => {
    setForm((current) => ({ ...current, [key]: value }));
    setErrors((current) => ({ ...current, [key]: undefined }));
  };

  const validate = (): boolean => {
    if (!template) return false;
    const next: Partial<Record<keyof FormState, string>> = {};

    if (!form.date) next.date = 'Укажите дату операции.';
    else if (!/^\d{4}-\d{2}-\d{2}$/.test(form.date)) next.date = 'Дата должна быть в формате ДД.ММ.ГГГГ.';

    if (!form.amount.trim()) next.amount = 'Введите сумму.';
    else {
      const amount = parseRublesInput(form.amount);
      if (amount === null) next.amount = 'Введите сумму цифрами.';
      else if (amount <= 0) next.amount = 'Сумма должна быть больше 0.';
    }

    if (!form.walletId) next.walletId = 'Выберите кошелёк.';

    if (template.type === 'transfer') {
      if (!form.toWalletId) next.toWalletId = 'Выберите кошелёк зачисления.';
      else if (form.toWalletId === form.walletId) {
        next.toWalletId = 'Кошелёк зачисления должен отличаться от кошелька списания.';
      }
    }

    if (form.description.trim().length > 500) {
      next.description = 'Сократите описание до 500 символов.';
    }

    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const submit = () => {
    if (!template || !validate()) return;
    const amount = parseRublesInput(form.amount);
    if (amount === null || amount <= 0) return;

    onSubmit({
      date: form.date,
      amount,
      walletId: Number(form.walletId),
      ...(template.type === 'transfer' ? { toWalletId: Number(form.toWalletId) } : {}),
      ...(templateTypeHasCategory(template.type) && form.categoryId
        ? { categoryId: Number(form.categoryId) }
        : {}),
      description: form.description.trim() || undefined,
      vatRate: form.vatRate === 'none' ? null : Number(form.vatRate),
      vatIncluded: form.vatIncluded,
    });
  };

  if (!template) return null;

  const typeTheme = template.type === 'income' ? 'success' : template.type === 'expense' ? 'warning' : 'info';
  const amountKopecks = parseRublesInput(form.amount);
  const drawerSize = typeof window === 'undefined' ? 480 : Math.min(480, window.innerWidth);

  return (
    <>
      <Drawer
        open={open}
        onOpenChange={(next) => {
          if (!next) requestClose();
        }}
        placement="right"
        size={drawerSize}
        contentOverflow="visible"
        contentClassName={styles.drawerPanel}
        className={styles.drawerRoot}
        disableEscapeKeyDown={loading}
        disableOutsideClick={loading}
        initialFocus={amountRef}
        aria-label={`Создать операцию по шаблону «${template.name}»`}
        qa="transaction-template-apply-drawer"
      >
        <div className={styles.drawerHeader}>
          <div>
            <h2 className={styles.drawerTitle}>Создать операцию</h2>
            <p className={styles.drawerSubtitle}>По шаблону «{template.name}»</p>
          </div>
          <Button
            view="flat"
            size="m"
            onClick={requestClose}
            disabled={loading}
            aria-label="Закрыть"
          >
            <Icon data={Xmark} size={18} />
          </Button>
        </div>

        <div className={styles.drawerBody}>
          <div className={styles.form}>
            <div className={styles.readonlyType}>
              <Label size="s" theme={typeTheme}>
                {TRANSACTION_TEMPLATE_TYPE_LABELS[template.type]}
              </Label>
              <span className={styles.lockText}>
                <Icon data={Lock} size={14} aria-hidden />
                Тип задан шаблоном и не меняется
              </span>
            </div>

            {error && (
              <div className={styles.drawerError} role="alert">
                {error}
              </div>
            )}

            <div className={styles.formGrid}>
              <div>
                <DatePicker
                  label="Дата операции"
                  value={dateValue}
                  onUpdate={(value: DateTime | null) => {
                    if (value && isDateTimeValid(value)) update('date', toApiDate(value));
                  }}
                  format={UI_DATE_FORMAT}
                />
                {errors.date && (
                  <Text variant="caption-2" color="danger" role="alert">
                    {errors.date}
                  </Text>
                )}
              </div>
              <MoneyInput
                label="Сумма"
                value={form.amount}
                onUpdate={(value) => update('amount', value)}
                validationState={errors.amount ? 'invalid' : undefined}
                errorMessage={errors.amount}
                controlRef={amountRef}
              />
            </div>

            <div className={styles.formGrid}>
              <Select
                label={template.type === 'transfer' ? 'Кошелёк списания' : 'Кошелёк'}
                value={form.walletId ? [form.walletId] : []}
                options={walletOptions}
                onUpdate={(values) => update('walletId', values[0] ?? '')}
                width="max"
                validationState={errors.walletId ? 'invalid' : undefined}
                errorMessage={errors.walletId}
              />
              {template.type === 'transfer' && (
                <Select
                  label="Кошелёк зачисления"
                  value={form.toWalletId ? [form.toWalletId] : []}
                  options={walletOptions}
                  onUpdate={(values) => update('toWalletId', values[0] ?? '')}
                  width="max"
                  validationState={errors.toWalletId ? 'invalid' : undefined}
                  errorMessage={errors.toWalletId}
                />
              )}
            </div>

            {templateTypeHasCategory(template.type) && (
              <CategorySelect
                label="Категория"
                type={template.type === 'income' ? 'income' : 'expense'}
                value={form.categoryId === '' ? null : Number(form.categoryId)}
                onChange={(next) =>
                  update('categoryId', next === null ? '' : String(next))
                }
                placeholder="Без категории"
                width="max"
                qa="transaction-template-apply-category"
              />
            )}

            <div className={styles.formGrid}>
              <Select
                label="НДС"
                value={[form.vatRate]}
                options={VAT_OPTIONS}
                onUpdate={(values) => update('vatRate', values[0] ?? 'none')}
                width="max"
              />
              <Checkbox
                checked={form.vatIncluded}
                onUpdate={(checked) => update('vatIncluded', checked)}
                disabled={!hasVat}
                content="НДС включён в сумму"
              />
            </div>

            <div>
              <Text variant="body-2" color="secondary">
                Описание
              </Text>
              <TextArea
                value={form.description}
                onUpdate={(value) => update('description', value)}
                minRows={3}
                maxRows={5}
                validationState={errors.description ? 'invalid' : undefined}
                errorMessage={errors.description}
                aria-label="Описание операции"
              />
            </div>

            <div className={styles.drawerSummary} aria-live="polite">
              Будет создана операция: {TRANSACTION_TEMPLATE_TYPE_LABELS[template.type]} ·{' '}
              {amountKopecks !== null && amountKopecks > 0 ? formatKopecks(amountKopecks) : '—'} ·{' '}
              {dateValue.format(UI_DATE_FORMAT)}
            </div>
          </div>
        </div>

        <div className={styles.drawerFooter}>
          <Button view="outlined" size="l" onClick={requestClose} disabled={loading}>
            Отмена
          </Button>
          <Button view="action" size="l" onClick={submit} loading={loading}>
            Создать операцию
          </Button>
        </div>
      </Drawer>

      <ConfirmDialog
        open={confirmClose}
        title="Закрыть без создания операции?"
        message="Введённые данные не сохранятся."
        confirmLabel="Закрыть без сохранения"
        cancelLabel="Продолжить редактирование"
        danger
        onConfirm={() => {
          setConfirmClose(false);
          onClose();
        }}
        onClose={() => setConfirmClose(false)}
      />
    </>
  );
}
