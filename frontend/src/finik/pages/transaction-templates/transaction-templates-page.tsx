'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Dialog, Label, Text, TextInput } from '@gravity-ui/uikit';
import { Plus, TrashBin } from '@gravity-ui/icons';
import { ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { formatKopecks, parseRublesInput } from '../../shared/lib/money';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  TRANSACTION_TEMPLATE_TYPE_LABELS,
  templateCategoryIdForType,
  templateTypeHasCategory,
  type TransactionTemplate,
  type TransactionTemplateType,
} from '../../entities/transaction-template';
import {
  useApplyTransactionTemplateMutation,
  useCreateTransactionTemplateMutation,
  useDeleteTransactionTemplateMutation,
  useTransactionTemplatesQuery,
} from '../../features/transaction-templates/api/transaction-templates-api';
import { useWalletsQuery } from '../../features/wallets/api/wallet-api';
import { useCategoriesQuery } from '../../features/categories/api/category-api';

export function TransactionTemplatesPage() {
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [applyTemplate, setApplyTemplate] = useState<TransactionTemplate | null>(null);
  const query = useTransactionTemplatesQuery({ search });
  const wallets = useWalletsQuery();
  const categories = useCategoriesQuery();
  const create = useCreateTransactionTemplateMutation();
  const remove = useDeleteTransactionTemplateMutation();
  const apply = useApplyTransactionTemplateMutation();

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) return <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />;

  const templates = query.data?.items ?? [];

  return (
    <div>
      <PageHeader
        title="Шаблоны операций"
        subtitle="Быстрое создание повторяющихся доходов, расходов и переводов"
        actions={
          <>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="transaction-template-create">
              <Plus width={16} height={16} aria-hidden /> Новый шаблон
            </Button>
            <TextInput label="Поиск" value={search} onUpdate={setSearch} hasClear qa="transaction-template-search" />
          </>
        }
      />
      {templates.length === 0 ? (
        <EmptyState title="Шаблонов пока нет" description="Сохраните параметры регулярной операции" />
      ) : (
        <div style={{ display: 'grid', gap: 12 }}>
          {templates.map((template) => (
            <ContentCard key={template.id} ariaLabel={template.name}>
              <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, alignItems: 'center', flexWrap: 'wrap' }}>
                <div>
                  <Text variant="subheader-2">{template.name}</Text>
                  <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 6 }}>
                    <Label size="xs" theme={template.type === 'income' ? 'success' : template.type === 'expense' ? 'warning' : 'info'}>
                      {TRANSACTION_TEMPLATE_TYPE_LABELS[template.type]}
                    </Label>
                    {template.walletName && <Label size="xs">{template.walletName}</Label>}
                    {template.toWalletName && <Label size="xs">→ {template.toWalletName}</Label>}
                    {template.categoryName && <Label size="xs">{template.categoryName}</Label>}
                    {template.amount !== null && <Label size="xs">{formatKopecks(template.amount)}</Label>}
                    {template.isShared && <Label size="xs" theme="utility">Общий</Label>}
                  </div>
                  {template.description && <Text color="secondary" style={{ marginTop: 6 }}>{template.description}</Text>}
                </div>
                <div style={{ display: 'flex', gap: 8 }}>
                  <Button view="action" onClick={() => setApplyTemplate(template)} qa={`transaction-template-apply-${template.id}`}>
                    Применить
                  </Button>
                  <Button
                    view="flat-danger"
                    onClick={() => remove.mutate(template.id, {
                      onSuccess: () => notifySuccess('Шаблон удалён'),
                      onError: (error) => notifyError('Не удалось удалить шаблон', error.message),
                    })}
                    qa={`transaction-template-delete-${template.id}`}
                  >
                    <TrashBin width={16} height={16} aria-hidden />
                  </Button>
                </div>
              </div>
            </ContentCard>
          ))}
        </div>
      )}
      <CreateTemplateDialog
        open={createOpen}
        walletOptions={(wallets.data?.items ?? []).map((wallet) => ({ value: wallet.id, label: wallet.name }))}
        categoryOptions={(categories.data?.items ?? []).map((category) => ({ value: category.id, label: category.name }))}
        onClose={() => setCreateOpen(false)}
        onCreate={(payload) => create.mutate(payload, {
          onSuccess: () => { notifySuccess('Шаблон создан'); setCreateOpen(false); },
          onError: (error) => notifyError('Не удалось создать шаблон', error.message),
        })}
      />
      <ApplyTemplateDialog
        template={applyTemplate}
        onClose={() => setApplyTemplate(null)}
        onApply={(payload) => {
          if (!applyTemplate) return;
          apply.mutate({ id: applyTemplate.id, payload }, {
            onSuccess: () => { notifySuccess('Операция создана по шаблону'); setApplyTemplate(null); },
            onError: (error) => notifyError('Не удалось применить шаблон', error.message),
          });
        }}
      />
    </div>
  );
}

interface Option {
  value: number;
  label: string;
}

function CreateTemplateDialog({ open, walletOptions, categoryOptions, onClose, onCreate }: {
  open: boolean;
  walletOptions: Option[];
  categoryOptions: Option[];
  onClose: () => void;
  onCreate: (payload: {
    name: string;
    type: TransactionTemplateType;
    walletId: number | null;
    toWalletId: number | null;
    categoryId: number | null;
    amount: number | null;
    description: string | null;
    isShared: boolean;
  }) => void;
}) {
  const [name, setName] = useState('');
  const [type, setType] = useState<TransactionTemplateType>('expense');
  const [walletId, setWalletId] = useState('');
  const [toWalletId, setToWalletId] = useState('');
  const [categoryId, setCategoryId] = useState('');
  const [amount, setAmount] = useState('');
  const [description, setDescription] = useState('');
  const [isShared, setIsShared] = useState(false);

  return (
    <Dialog open={open} onClose={onClose} size="m" aria-label="Новый шаблон операции">
      <Dialog.Header caption="Новый шаблон операции" />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <TextInput label="Название" value={name} onUpdate={setName} qa="template-name" />
          <label>
            Тип{' '}
            <select value={type} onChange={(event) => setType(event.target.value as TransactionTemplateType)}>
              {Object.entries(TRANSACTION_TEMPLATE_TYPE_LABELS).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
          <label>
            Кошелёк{' '}
            <select value={walletId} onChange={(event) => setWalletId(event.target.value)}>
              <option value="">Не указан</option>
              {walletOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
          </label>
          {!templateTypeHasCategory(type) && (
            <label>
              Кошелёк получателя{' '}
              <select value={toWalletId} onChange={(event) => setToWalletId(event.target.value)}>
                <option value="">Не указан</option>
                {walletOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
            </label>
          )}
          {templateTypeHasCategory(type) && (
            <label>
              Категория{' '}
              <select value={categoryId} onChange={(event) => setCategoryId(event.target.value)}>
                <option value="">Без категории</option>
                {categoryOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
              </select>
            </label>
          )}
          <TextInput label="Сумма, ₽" value={amount} onUpdate={setAmount} qa="template-amount" />
          <TextInput label="Описание" value={description} onUpdate={setDescription} />
          <label>
            <input type="checkbox" checked={isShared} onChange={(event) => setIsShared(event.target.checked)} /> Доступен другим пользователям
          </label>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => onCreate({
          name,
          type,
          walletId: walletId ? Number(walletId) : null,
          toWalletId: type === 'transfer' && toWalletId ? Number(toWalletId) : null,
          categoryId: templateCategoryIdForType(type, categoryId ? Number(categoryId) : null),
          amount: amount ? parseRublesInput(amount) : null,
          description: description || null,
          isShared,
        })}
        textButtonApply="Создать"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}

function ApplyTemplateDialog({ template, onClose, onApply }: {
  template: TransactionTemplate | null;
  onClose: () => void;
  onApply: (payload: { amount?: number; date?: string }) => void;
}) {
  const [amount, setAmount] = useState('');
  const [date, setDate] = useState('');

  return (
    <Dialog open={template !== null} onClose={onClose} size="s" aria-label="Применить шаблон">
      <Dialog.Header caption={template ? `Применить: ${template.name}` : 'Применить шаблон'} />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <Text>Пустые поля берутся из шаблона. Сумма обязательна, если она не задана в шаблоне.</Text>
          <TextInput label="Сумма, ₽" value={amount} onUpdate={setAmount} qa="apply-template-amount" />
          <TextInput label="Дата (ГГГГ-ММ-ДД)" value={date} onUpdate={setDate} qa="apply-template-date" />
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => onApply({
          ...(amount ? { amount: parseRublesInput(amount) ?? undefined } : {}),
          ...(date ? { date } : {}),
        })}
        textButtonApply="Создать операцию"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
