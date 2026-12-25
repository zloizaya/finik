'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useRef, useState } from 'react';
import { Button, Checkbox, Icon, SegmentedRadioGroup, Select, Text, TextArea, TextInput } from '@gravity-ui/uikit';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { Lock, Xmark } from '@gravity-ui/icons';
import { ConfirmDialog, MoneyInput } from '../../../shared/ui';
import { CategorySelect } from '../../categories/ui/category-select';
import { minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';
import {
  TRANSACTION_TEMPLATE_TYPE_LABELS,
  templateCategoryIdForType,
  templateTypeHasCategory,
  type TransactionTemplate,
  type TransactionTemplateType,
} from '../../../entities/transaction-template';
import type { TransactionTemplatePayload } from '../api/transaction-templates-api';
import styles from './transaction-templates.module.css';

export type TemplateFormMode = 'create' | 'edit' | 'duplicate';

export interface TemplateOption {
  value: string;
  content: string;
}

interface TemplateFormDialogProps {
  open: boolean;
  mode: TemplateFormMode;
  template?: TransactionTemplate | null;
  walletOptions: TemplateOption[];
  canShare?: boolean;
  loading?: boolean;
  onClose: () => void;
  onSubmit: (payload: TransactionTemplatePayload) => void;
}

interface FormState {
  name: string;
  type: TransactionTemplateType;
  walletId: string;
  toWalletId: string;
  categoryId: string;
  amount: string;
  description: string;
  vatRate: string;
  vatIncluded: boolean;
  isShared: boolean;
}

const TYPE_OPTIONS = (Object.entries(TRANSACTION_TEMPLATE_TYPE_LABELS) as Array<
  [TransactionTemplateType, string]
>).map(([value, content]) => ({ value, content }));

const VAT_OPTIONS = [
  { value: 'none', content: 'Без НДС' },
  { value: '0', content: 'НДС 0%' },
  { value: '5', content: 'НДС 5%' },
  { value: '7', content: 'НДС 7%' },
  { value: '10', content: 'НДС 10%' },
  { value: '20', content: 'НДС 20%' },
];

function emptyState(): FormState {
  return {
    name: '',
    type: 'expense',
    walletId: '',
    toWalletId: '',
    categoryId: '',
    amount: '',
    description: '',
    vatRate: 'none',
    vatIncluded: true,
    isShared: false,
  };
}

function stateFromTemplate(template: TransactionTemplate, mode: TemplateFormMode): FormState {
  return {
    name: mode === 'duplicate' ? `Копия — ${template.name}` : template.name,
    type: template.type,
    walletId: template.walletId === null ? '' : String(template.walletId),
    toWalletId: template.toWalletId === null ? '' : String(template.toWalletId),
    categoryId: template.categoryId === null ? '' : String(template.categoryId),
    amount: template.amount === null ? '' : minorUnitsToInput(template.amount, 2),
    description: template.description ?? '',
    vatRate: template.vatRate === null ? 'none' : String(template.vatRate),
    vatIncluded: template.vatIncluded,
    isShared: mode === 'duplicate' ? false : template.isShared,
  };
}

function statesEqual(left: FormState, right: FormState): boolean {
  return (
    left.name === right.name &&
    left.type === right.type &&
    left.walletId === right.walletId &&
    left.toWalletId === right.toWalletId &&
    left.categoryId === right.categoryId &&
    left.amount === right.amount &&
    left.description === right.description &&
    left.vatRate === right.vatRate &&
    left.vatIncluded === right.vatIncluded &&
    left.isShared === right.isShared
  );
}

export function TemplateFormDialog({
  open,
  mode,
  template,
  walletOptions,
  canShare = true,
  loading = false,
  onClose,
  onSubmit,
}: TemplateFormDialogProps) {
  const [initial] = useState<FormState>(() =>
    template && mode !== 'create' ? stateFromTemplate(template, mode) : emptyState(),
  );
  const [form, setForm] = useState<FormState>(initial);
  const [errors, setErrors] = useState<Partial<Record<keyof FormState, string>>>({});
  const [confirmClose, setConfirmClose] = useState(false);
  const nameRef = useRef<HTMLInputElement>(null);

  const dirty = useMemo(() => !statesEqual(form, initial), [form, initial]);
  const drawerSize = typeof window === 'undefined' ? 520 : Math.min(520, window.innerWidth);

  const requestClose = () => {
    if (loading) return;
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

  const changeType = (value: string) => {
    const nextType = value as TransactionTemplateType;
    setForm((current) => ({
      ...current,
      type: nextType,
      toWalletId: nextType === 'transfer' ? current.toWalletId : '',
      categoryId: nextType === 'transfer' ? '' : current.categoryId,
    }));
    setErrors((current) => ({ ...current, type: undefined, toWalletId: undefined, categoryId: undefined }));
  };

  const validate = (): boolean => {
    const next: Partial<Record<keyof FormState, string>> = {};
    const name = form.name.trim();
    if (!name) next.name = 'Введите название шаблона.';
    else if (name.length < 2) next.name = 'Название должно содержать минимум 2 символа.';
    else if (name.length > 80) next.name = 'Сократите название до 80 символов.';

    if (!form.walletId) next.walletId = 'Выберите кошелёк.';

    if (form.type === 'transfer') {
      if (!form.toWalletId) next.toWalletId = 'Выберите кошелёк зачисления.';
      else if (form.toWalletId === form.walletId) {
        next.toWalletId = 'Кошелёк зачисления должен отличаться от кошелька списания.';
      }
    }

    if (!form.amount.trim()) next.amount = 'Введите сумму.';
    else if (parseRublesInput(form.amount) === null) {
      next.amount = 'Введите сумму больше 0, например 1500 или 1500,50.';
    }

    if (form.description.length > 500) next.description = 'Сократите описание до 500 символов.';

    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const submit = () => {
    if (loading || !validate()) return;
    const amount = parseRublesInput(form.amount);
    onSubmit({
      name: form.name.trim(),
      type: form.type,
      walletId: form.walletId ? Number(form.walletId) : null,
      toWalletId: form.type === 'transfer' && form.toWalletId ? Number(form.toWalletId) : null,
      categoryId: templateTypeHasCategory(form.type)
        ? templateCategoryIdForType(form.type, form.categoryId ? Number(form.categoryId) : null)
        : null,
      amount,
      description: form.description.trim() || null,
      vatRate: form.vatRate === 'none' ? null : Number(form.vatRate),
      vatIncluded: form.vatIncluded,
      isShared: form.isShared,
    });
  };

  const title = mode === 'edit' ? 'Редактировать шаблон' : 'Новый шаблон';
  const subtitle =
    mode === 'edit'
      ? template?.name ?? ''
      : mode === 'duplicate'
        ? `Копия шаблона «${template?.name ?? ''}»`
        : 'Сохраните повторяющуюся операцию, чтобы создавать её в один клик.';
  const submitLabel = mode === 'edit' ? 'Сохранить изменения' : 'Создать шаблон';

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
        contentClassName={`${styles.drawerPanel} ${styles.drawerPanelWide}`}
        className={styles.drawerRoot}
        disableEscapeKeyDown={loading}
        disableOutsideClick={loading}
        initialFocus={nameRef}
        aria-label={title}
        qa="transaction-template-form"
      >
        <div className={styles.drawerHeader}>
          <div>
            <div className={styles.drawerTitle}>{title}</div>
            <div className={styles.drawerSubtitle}>{subtitle}</div>
          </div>
          <Button
            view="flat"
            size="m"
            onClick={requestClose}
            disabled={loading}
            aria-label="Закрыть"
          >
            <Icon data={Xmark} size={16} />
          </Button>
        </div>

        <div className={styles.drawerBody}>
          <div className={styles.form}>
            <TextInput
              label="Название"
              value={form.name}
              onUpdate={(value) => update('name', value)}
              validationState={errors.name ? 'invalid' : undefined}
              errorMessage={errors.name}
              controlRef={nameRef}
              placeholder="Например, Аренда офиса"
              qa="transaction-template-name"
            />

            <div>
              <Text variant="body-2" color="secondary">
                Тип операции
              </Text>
              <div className={styles.typeControl}>
                <SegmentedRadioGroup
                  value={form.type}
                  onUpdate={changeType}
                  disabled={mode === 'edit' || loading}
                  width="max"
                  qa="transaction-template-type"
                >
                  {TYPE_OPTIONS.map((option) => (
                    <SegmentedRadioGroup.Option key={option.value} value={option.value}>
                      {option.content}
                    </SegmentedRadioGroup.Option>
                  ))}
                </SegmentedRadioGroup>
              </div>
              {mode === 'edit' && (
                <div className={styles.typeLock}>
                  <Icon data={Lock} size={14} />
                  <Text variant="caption-2" color="secondary">
                    Тип нельзя изменить после создания шаблона.
                  </Text>
                </div>
              )}
            </div>

            <Select
              label="Кошелёк"
              value={form.walletId ? [form.walletId] : []}
              options={walletOptions}
              onUpdate={(value) => update('walletId', value[0] ?? '')}
              placeholder="Выберите кошелёк"
              validationState={errors.walletId ? 'invalid' : undefined}
              errorMessage={errors.walletId}
              width="max"
              qa="transaction-template-wallet"
            />

            {form.type === 'transfer' ? (
              <Select
                label="Кошелёк зачисления"
                value={form.toWalletId ? [form.toWalletId] : []}
                options={walletOptions}
                onUpdate={(value) => update('toWalletId', value[0] ?? '')}
                placeholder="Выберите кошелёк"
                validationState={errors.toWalletId ? 'invalid' : undefined}
                errorMessage={errors.toWalletId}
                width="max"
                qa="transaction-template-to-wallet"
              />
            ) : (
              <CategorySelect
                label="Категория"
                type={form.type === 'income' ? 'income' : 'expense'}
                value={form.categoryId === '' ? null : Number(form.categoryId)}
                onChange={(next) =>
                  update('categoryId', next === null ? '' : String(next))
                }
                placeholder="Без категории"
                width="max"
                qa="transaction-template-category"
              />
            )}

            <MoneyInput
              label="Сумма"
              value={form.amount}
              onUpdate={(value) => update('amount', value)}
              validationState={errors.amount ? 'invalid' : undefined}
              errorMessage={errors.amount}
              placeholder="0,00"
              qa="transaction-template-amount"
            />

            <div>
              <div className={styles.fieldLabelRow}>
                <Text variant="body-2" color="secondary">
                  Описание
                </Text>
                <Text variant="caption-2" color="secondary">
                  {form.description.length}/500
                </Text>
              </div>
              <TextArea
                value={form.description}
                onUpdate={(value) => update('description', value)}
                validationState={errors.description ? 'invalid' : undefined}
                errorMessage={errors.description}
                minRows={2}
                maxRows={4}
                aria-label="Описание шаблона"
                qa="transaction-template-description"
              />
            </div>

            <div className={styles.formGrid}>
              <Select
                label="НДС"
                value={[form.vatRate]}
                options={VAT_OPTIONS}
                onUpdate={(value) => update('vatRate', value[0] ?? 'none')}
                width="max"
                qa="transaction-template-vat"
              />
              <div className={styles.checkboxCell}>
                <Checkbox
                  checked={form.vatIncluded}
                  onUpdate={(value) => update('vatIncluded', value)}
                  disabled={form.vatRate === 'none'}
                  content="НДС включён в сумму"
                  qa="transaction-template-vat-included"
                />
              </div>
            </div>

            <div>
              <Checkbox
                checked={form.isShared}
                onUpdate={(value) => update('isShared', value)}
                disabled={!canShare || loading}
                content="Доступен всем сотрудникам"
                qa="transaction-template-shared"
              />
              <Text variant="caption-2" color="secondary">
                {!canShare
                  ? 'Только администратор или менеджер может открыть общий доступ.'
                  : form.isShared
                    ? 'Шаблон смогут применять все сотрудники текущего юрлица.'
                    : 'Личный шаблон виден только вам.'}
              </Text>
            </div>
          </div>
        </div>

        <div className={styles.drawerFooter}>
          <Button view="outlined" size="m" onClick={requestClose} disabled={loading}>
            Отмена
          </Button>
          <Button view="action" size="m" onClick={submit} loading={loading}>
            {submitLabel}
          </Button>
        </div>
      </Drawer>

      <ConfirmDialog
        open={confirmClose}
        title="Закрыть без сохранения?"
        message="Изменения в шаблоне не сохранятся."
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
