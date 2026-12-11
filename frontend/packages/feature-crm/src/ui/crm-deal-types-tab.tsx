'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import type { DealType } from '@/finik/entities/deal';
import { ApiError } from '@/finik/shared/api/http-client';
import { errorToMessage } from '@/finik/shared/lib/form';
import { notifyConflict, notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '@/finik/shared/ui';
import { useDealTypesQuery, useDeleteDealTypeMutation } from '@/finik/features/deals/api/deals-api';
import { DealTypeFormModal } from './deal-type-form-modal';
import styles from '@/finik/shared/ui/crm-dictionaries.module.css';

/** Вкладка «Типы сделок»: CRUD, цвет, активность, usageCount. */
export function CrmDealTypesTab() {
  const query = useDealTypesQuery();
  const deleteMutation = useDeleteDealTypeMutation();
  const [modal, setModal] = useState<{ open: boolean; type: DealType | null }>({ open: false, type: null });
  const [deleting, setDeleting] = useState<DealType | null>(null);

  const columns: TableColumnConfig<DealType>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (type) => (
        <span className={styles.inline}>
          <span className={styles.stageColor} style={{ background: type.color ?? 'var(--g-color-base-brand)' }} aria-hidden />
          <span>{type.name}</span>
        </span>
      ),
    },
    { id: 'usage', name: 'Использований', template: (type) => type.usageCount },
    {
      id: 'active',
      name: 'Активность',
      template: (type) => (
        <Label size="xs" theme={type.isActive ? 'success' : 'normal'}>
          {type.isActive ? 'активный' : 'выключен'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      template: (type) => (
        <div className={styles.rowActions}>
          <Button view="flat" size="s" onClick={() => setModal({ open: true, type })} aria-label="Изменить тип">
            <Pencil width={16} height={16} />
          </Button>
          <Button
            view="flat-danger"
            size="s"
            onClick={() => setDeleting(type)}
            aria-label="Удалить тип"
            qa={`crm-deal-type-delete-${type.id}`}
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

  const types = query.data ?? [];

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Тип удалён', deleting.name);
      setDeleting(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось удалить тип', errorToMessage(error));
    }
  };

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Типы сделок</Text>
            <div className={styles.hint}>Используемый тип удалить нельзя — сервер вернёт 409.</div>
          </div>
          <Button view="action" onClick={() => setModal({ open: true, type: null })} qa="crm-deal-type-create">
            <Plus width={16} height={16} />
            Новый тип
          </Button>
        </div>
        {types.length === 0 ? (
          <EmptyState title="Типов пока нет" />
        ) : (
          <Table width="max" data={types} columns={columns} getRowId={(type) => String(type.id)} qa="crm-deal-types-table" />
        )}
      </ContentCard>

      <DealTypeFormModal open={modal.open} type={modal.type} onClose={() => setModal({ open: false, type: null })} />
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить тип?"
        message={<>Тип «{deleting?.name ?? ''}» будет удалён.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
