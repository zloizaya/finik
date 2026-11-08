'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Dialog, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Plus, TrashBin } from '@gravity-ui/icons';
import { ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ARTICLE_TYPE_LABELS, type Article, type ArticleType } from '../../entities/article';
import {
  useArticlesQuery,
  useCreateArticleMutation,
  useDeleteArticleMutation,
  useUpdateArticleMutation,
  type ArticlePayload,
} from '../../features/articles/api/articles-api';
import { useCategoriesQuery } from '../../features/categories/api/category-api';

const TYPE_OPTIONS = [
  { value: '', content: 'Все типы' },
  { value: 'income', content: 'Доход' },
  { value: 'expense', content: 'Расход' },
];

const ACTIVE_OPTIONS = [
  { value: '', content: 'Все статьи' },
  { value: '1', content: 'Активные' },
  { value: '0', content: 'Неактивные' },
];

export function ArticlesPage() {
  const [search, setSearch] = useState('');
  const [type, setType] = useState('');
  const [active, setActive] = useState('1');
  const [createOpen, setCreateOpen] = useState(false);
  const query = useArticlesQuery({
    search,
    type: type === '' ? null : (type as ArticleType),
    isActive: active === '' ? null : active === '1',
  });
  const create = useCreateArticleMutation();
  const update = useUpdateArticleMutation();
  const remove = useDeleteArticleMutation();

  const columns: TableColumnConfig<Article>[] = [
    { id: 'name', name: 'Название', template: (article) => article.name },
    {
      id: 'type',
      name: 'Тип',
      template: (article) => (
        <Label size="xs" theme={article.type === 'income' ? 'success' : 'warning'}>
          {ARTICLE_TYPE_LABELS[article.type]}
        </Label>
      ),
    },
    {
      id: 'category',
      name: 'Категория',
      template: (article) => article.categoryName ?? 'Любая категория',
    },
    {
      id: 'active',
      name: 'Статус',
      template: (article) => (
        <Label size="xs" theme={article.isActive ? 'success' : 'utility'}>
          {article.isActive ? 'Активна' : 'Неактивна'}
        </Label>
      ),
    },
    {
      id: 'description',
      name: 'Описание',
      template: (article) => article.description ?? '—',
    },
    {
      id: 'actions',
      name: '',
      template: (article) => (
        <div style={{ display: 'flex', gap: 4 }}>
          <Button
            view="flat"
            size="s"
            onClick={() => update.mutate(
              { id: article.id, payload: { isActive: !article.isActive } },
              {
                onSuccess: () => notifySuccess(article.isActive ? 'Статья деактивирована' : 'Статья активирована'),
                onError: (error) => notifyError('Не удалось изменить статью', error.message),
              },
            )}
            qa={`article-toggle-${article.id}`}
          >
            {article.isActive ? 'Деактивировать' : 'Активировать'}
          </Button>
          <Button
            view="flat-danger"
            size="s"
            onClick={() => remove.mutate(article.id, {
              onSuccess: () => notifySuccess('Статья удалена'),
              onError: (error) => notifyError('Не удалось удалить статью', error.message),
            })}
            qa={`article-delete-${article.id}`}
          >
            <TrashBin width={16} height={16} aria-hidden />
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div>
      <PageHeader
        title="Статьи"
        subtitle="Управленческая аналитика доходов и расходов"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="article-create">
            <Plus width={16} height={16} aria-hidden /> Новая статья
          </Button>
        }
      />

      <ContentCard ariaLabel="Фильтры статей">
        <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'flex-end' }}>
          <TextInput label="Поиск" value={search} onUpdate={setSearch} hasClear qa="article-search" />
          <div style={{ width: 180 }}>
            <Select label="Тип" value={[type]} options={TYPE_OPTIONS} onUpdate={(value) => setType(value[0] ?? '')} width="max" />
          </div>
          <div style={{ width: 180 }}>
            <Select label="Статус" value={[active]} options={ACTIVE_OPTIONS} onUpdate={(value) => setActive(value[0] ?? '')} width="max" />
          </div>
        </div>
      </ContentCard>

      {query.isLoading ? (
        <SectionLoader />
      ) : query.isError ? (
        <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
      ) : (query.data?.items.length ?? 0) === 0 ? (
        <EmptyState title="Статей нет" description="Создайте статью для аналитики доходов и расходов" />
      ) : (
        <ContentCard ariaLabel="Список статей">
          <Table columns={columns} data={query.data?.items ?? []} qa="articles-table" width="max" />
        </ContentCard>
      )}

      <CreateArticleDialog
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        onCreate={(payload) => create.mutate(payload, {
          onSuccess: () => { notifySuccess('Статья создана'); setCreateOpen(false); },
          onError: (error) => notifyError('Не удалось создать статью', error.message),
        })}
      />
    </div>
  );
}

function CreateArticleDialog({
  open,
  onClose,
  onCreate,
}: {
  open: boolean;
  onClose: () => void;
  onCreate: (payload: ArticlePayload) => void;
}) {
  const [name, setName] = useState('');
  const [type, setType] = useState<ArticleType>('expense');
  const [categoryId, setCategoryId] = useState('');
  const [description, setDescription] = useState('');
  const categories = useCategoriesQuery(type);
  const categoryOptions = useMemo(
    () => [
      { value: '', content: 'Любая категория' },
      ...(categories.data?.items ?? []).map((category) => ({
        value: String(category.id),
        content: category.name,
      })),
    ],
    [categories.data],
  );

  return (
    <Dialog open={open} onClose={onClose} size="s" aria-label="Новая статья">
      <Dialog.Header caption="Новая статья" />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <TextInput label="Название" value={name} onUpdate={setName} qa="article-name" />
          <Select
            label="Тип"
            value={[type]}
            options={[
              { value: 'expense', content: 'Расход' },
              { value: 'income', content: 'Доход' },
            ]}
            onUpdate={(value) => { setType(value[0] as ArticleType); setCategoryId(''); }}
          />
          <Select
            label="Категория"
            value={[categoryId]}
            options={categoryOptions}
            onUpdate={(value) => setCategoryId(value[0] ?? '')}
          />
          <TextInput label="Описание" value={description} onUpdate={setDescription} />
          <Text color="secondary">
            Статья без категории подходит к операциям с любой категорией.
          </Text>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => onCreate({
          name: name.trim(),
          type,
          categoryId: categoryId === '' ? null : Number(categoryId),
          description: description.trim() === '' ? null : description.trim(),
        })}
        textButtonApply="Создать"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
