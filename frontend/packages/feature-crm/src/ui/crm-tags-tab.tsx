'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowDown, ArrowUp, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { DealTag } from '@/finik/entities/deal';
import { ApiError } from '@/finik/shared/api/http-client';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { useDealTagsQuery, useDeleteDealTagMutation, useReorderDealTagsMutation } from '@/finik/features/deals/api/deals-api';
import { DealTagFormModal } from './deal-tag-form-modal';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

/** Вкладка «Теги»: CRUD, цвет, активность, usageCount, reorder. */
export function CrmTagsTab() {
  const query = useDealTagsQuery();
  const deleteMutation = useDeleteDealTagMutation();
  const reorderMutation = useReorderDealTagsMutation();
  const [modal, setModal] = useState<{ open: boolean; tag: DealTag | null }>({ open: false, tag: null });
  const [deleting, setDeleting] = useState<DealTag | null>(null);

  const columns: TableColumnConfig<DealTag>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (tag) => (
        <span className={styles.inline}>
          <span className={styles.stageColor} style={{ background: tag.color ?? 'var(--g-color-base-brand)' }} aria-hidden />
          <span>{tag.name}</span>
        </span>
      ),
    },
    { id: 'usage', name: 'Использований', template: (tag) => tag.usageCount },
    {
      id: 'active',
      name: 'Активность',
      template: (tag) => (
        <Label size="xs" theme={tag.isActive ? 'success' : 'normal'}>
          {tag.isActive ? 'активный' : 'выключен'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      template: (tag) => (
        <div className={styles.rowActions}>
          <Button view="flat" size="s" onClick={() => setModal({ open: true, tag })} aria-label="Изменить тег">
            <Pencil width={16} height={16} />
          </Button>
          <Button
            view="flat-danger"
            size="s"
            onClick={() => setDeleting(tag)}
            aria-label="Удалить тег"
            qa={`crm-deal-tag-delete-${tag.id}`}
          >
            <TrashBin width={16} height={16} />
          </Button>
        </div>
      ),
    },
  ];

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  }

  const tags = query.data ?? [];

  const move = async (tagId: number, direction: -1 | 1) => {
    const ids = tags.map((tag) => tag.id);
    const index = ids.indexOf(tagId);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= ids.length) return;
    const next = [...ids];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    try {
      await reorderMutation.mutateAsync(next);
      notifySuccess('Порядок тегов сохранён');
    } catch (error) {
      notifyError('Не удалось изменить порядок', errorToMessage(error));
    }
  };

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Тег удалён', deleting.name);
      setDeleting(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось удалить тег', errorToMessage(error));
    }
  };

  const reorderColumns: TableColumnConfig<DealTag>[] = [
    ...columns.slice(0, 1),
    {
      id: 'order',
      name: 'Порядок',
      template: (tag) => {
        const index = tags.findIndex((item) => item.id === tag.id);
        return (
          <div className={styles.rowActions}>
            <Button
              view="flat"
              size="s"
              disabled={index === 0 || reorderMutation.isPending}
              onClick={() => void move(tag.id, -1)}
              aria-label="Выше"
            >
              <ArrowUp width={14} height={14} />
            </Button>
            <Button
              view="flat"
              size="s"
              disabled={index === tags.length - 1 || reorderMutation.isPending}
              onClick={() => void move(tag.id, 1)}
              aria-label="Ниже"
            >
              <ArrowDown width={14} height={14} />
            </Button>
          </div>
        );
      },
    },
    ...columns.slice(1),
  ];

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Теги сделок</Text>
            <div className={styles.hint}>Порядок тегов влияет на отображение в карточке; используемый тег удалить нельзя.</div>
          </div>
          <Button view="action" onClick={() => setModal({ open: true, tag: null })} qa="crm-deal-tag-create">
            <Plus width={16} height={16} />
            Новый тег
          </Button>
        </div>
        {tags.length === 0 ? (
          <EmptyState title="Тегов пока нет" />
        ) : (
          <Table width="max" data={tags} columns={reorderColumns} getRowId={(tag) => String(tag.id)} qa="crm-deal-tags-table" />
        )}
      </ContentCard>

      <DealTagFormModal open={modal.open} tag={modal.tag} onClose={() => setModal({ open: false, tag: null })} />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить тег?"
        message={<>Тег «{deleting?.name ?? ''}» будет удалён.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
