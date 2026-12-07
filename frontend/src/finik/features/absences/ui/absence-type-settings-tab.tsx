/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

'use client';

import { useState } from 'react';
import { Button, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowDown, ArrowUp, CirclePause, CirclePlay, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import type { AbsenceType } from '../../../entities/absence';
import {
  useAbsenceTypesQuery,
  useDeleteAbsenceTypeMutation,
  useReorderAbsenceTypesMutation,
  useUpdateAbsenceTypeMutation,
} from '../api/absences-api';
import { AbsenceTypeFormModal } from './absence-type-form-modal';
import styles from './absences.module.css';

interface ConfirmState {
  type: AbsenceType;
  mode: 'delete' | 'archive';
}

/** Настройки → Отсутствия: справочник типов, архив и порядок. */
export function AbsenceTypeSettingsTab() {
  const query = useAbsenceTypesQuery();
  const deleteMutation = useDeleteAbsenceTypeMutation();
  const updateMutation = useUpdateAbsenceTypeMutation();
  const reorderMutation = useReorderAbsenceTypesMutation();

  const canCreate = usePermission(PERMISSIONS.absenceTypeCreate);
  const canUpdate = usePermission(PERMISSIONS.absenceTypeUpdate);
  const canDelete = usePermission(PERMISSIONS.absenceTypeDelete);

  const [modal, setModal] = useState<{ open: boolean; type: AbsenceType | null }>({
    open: false,
    type: null,
  });
  const [confirm, setConfirm] = useState<ConfirmState | null>(null);

  const types = query.data ?? [];

  const toggleActive = (type: AbsenceType) => {
    updateMutation.mutate(
      { id: type.id, payload: { isActive: !type.isActive } },
      {
        onSuccess: () => notifySuccess(type.isActive ? 'Тип выключен' : 'Тип активирован', type.name),
        onError: (error) => notifyError('Не удалось изменить тип', errorToMessage(error)),
      },
    );
  };

  const move = (type: AbsenceType, direction: -1 | 1) => {
    const index = types.findIndex((item) => item.id === type.id);
    const target = index + direction;
    if (index === -1 || target < 0 || target >= types.length) return;

    const next = [...types];
    const [moved] = next.splice(index, 1);
    if (moved === undefined) return;
    next.splice(target, 0, moved);

    reorderMutation.mutate(
      next.map((item, itemIndex) => ({ id: item.id, sortOrder: (itemIndex + 1) * 10 })),
      {
        onSuccess: () => notifySuccess('Порядок типов обновлён', type.name),
        onError: (error) => notifyError('Не удалось изменить порядок', errorToMessage(error)),
      },
    );
  };

  const confirmAction = async () => {
    if (confirm === null) return;

    try {
      if (confirm.mode === 'delete') {
        await deleteMutation.mutateAsync(confirm.type.id);
        notifySuccess('Тип удалён', confirm.type.name);
      } else {
        await updateMutation.mutateAsync({ id: confirm.type.id, payload: { isActive: false } });
        notifySuccess('Тип архивирован', confirm.type.name);
      }
      setConfirm(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        notifyConflict(error.message);
        setConfirm({ type: confirm.type, mode: 'archive' });
        return;
      }
      notifyError('Не удалось выполнить действие', errorToMessage(error));
      setConfirm(null);
    }
  };

  const columns: TableColumnConfig<AbsenceType>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (type) => (
        <span className={styles.inline}>
          <span className={styles.stageColor} style={{ background: type.color }} aria-hidden />
          <span>{type.name}</span>
        </span>
      ),
    },
    {
      id: 'code',
      name: 'Код',
      template: (type) => <Text variant="code-2">{type.code}</Text>,
    },
    {
      id: 'color',
      name: 'Цвет',
      width: 120,
      template: (type) => (
        <span className={styles.inline}>
          <span className={styles.colorSwatch} style={{ background: type.color }} aria-hidden />
          <span className={styles.mono}>{type.color}</span>
        </span>
      ),
    },
    {
      id: 'usage',
      name: 'Использований',
      width: 140,
      template: (type) => type.usageCount,
    },
    {
      id: 'active',
      name: 'Активность',
      width: 120,
      template: (type) => (
        <Label size="xs" theme={type.isActive ? 'success' : 'normal'}>
          {type.isActive ? 'активный' : 'архив'}
        </Label>
      ),
    },
    ...(canUpdate || canDelete
      ? [
          {
            id: 'actions',
            name: '',
            align: 'end' as const,
            sticky: 'end' as const,
            template: (type: AbsenceType) => (
              <div className={styles.rowActions}>
                {canUpdate ? (
                  <>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => move(type, -1)}
                      disabled={types[0]?.id === type.id}
                      aria-label={`Поднять тип «${type.name}»`}
                      title="Выше"
                      qa={`absence-type-up-${type.id}`}
                    >
                      <ArrowUp width={16} height={16} />
                    </Button>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => move(type, 1)}
                      disabled={types[types.length - 1]?.id === type.id}
                      aria-label={`Опустить тип «${type.name}»`}
                      title="Ниже"
                      qa={`absence-type-down-${type.id}`}
                    >
                      <ArrowDown width={16} height={16} />
                    </Button>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => setModal({ open: true, type })}
                      aria-label={`Изменить тип «${type.name}»`}
                      title="Изменить"
                      qa={`absence-type-edit-${type.id}`}
                    >
                      <Pencil width={16} height={16} />
                    </Button>
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => toggleActive(type)}
                      loading={updateMutation.isPending && updateMutation.variables?.id === type.id}
                      aria-label={type.isActive ? `Выключить тип «${type.name}»` : `Активировать тип «${type.name}»`}
                      title={type.isActive ? 'Выключить' : 'Активировать'}
                      qa={`absence-type-toggle-${type.id}`}
                    >
                      {type.isActive ? <CirclePause width={16} height={16} /> : <CirclePlay width={16} height={16} />}
                    </Button>
                  </>
                ) : null}
                {canDelete ? (
                  <Button
                    view="flat-danger"
                    size="s"
                    onClick={() => setConfirm({ type, mode: type.usageCount > 0 ? 'archive' : 'delete' })}
                    aria-label={`Удалить тип «${type.name}»`}
                    title={type.usageCount > 0 ? 'Архивировать' : 'Удалить'}
                    qa={`absence-type-delete-${type.id}`}
                  >
                    <TrashBin width={16} height={16} />
                  </Button>
                ) : null}
              </div>
            ),
          },
        ]
      : []),
  ];

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  }

  const confirmIsArchive = confirm?.mode === 'archive';

  return (
    <div className={styles.settingsPage}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Типы отсутствий</Text>
            <div className={styles.hint}>
              Цвет типа используется в календаре. Используемый тип удалить нельзя — архивируйте его
              (`isActive = false`): он останется у старых записей, но пропадёт из выбора в новой.
            </div>
          </div>
          {canCreate ? (
            <Button view="action" onClick={() => setModal({ open: true, type: null })} qa="absence-type-create">
              <Plus width={16} height={16} />
              Новый тип
            </Button>
          ) : null}
        </div>

        {types.length === 0 ? (
          <EmptyState
            title="Типов пока нет"
            action={
              canCreate ? (
                <Button view="action" onClick={() => setModal({ open: true, type: null })}>
                  Создать тип
                </Button>
              ) : undefined
            }
          />
        ) : (
          <Table
            width="max"
            data={types}
            columns={columns}
            getRowId={(type) => String(type.id)}
            qa="absence-types-table"
          />
        )}
      </ContentCard>

      <AbsenceTypeFormModal
        open={modal.open}
        type={modal.type}
        onClose={() => setModal({ open: false, type: null })}
      />

      <ConfirmDialog
        open={confirm !== null}
        title={confirmIsArchive ? 'Архивировать тип?' : 'Удалить тип отсутствия?'}
        message={
          confirmIsArchive
            ? `Тип «${confirm?.type.name ?? ''}» используется в ${confirm?.type.usageCount ?? 0} записях. Удалить его нельзя — тип будет архивирован и останется в старых записях.`
            : `Тип «${confirm?.type.name ?? ''}» будет удалён.`
        }
        confirmLabel={confirmIsArchive ? 'Архивировать' : 'Удалить'}
        danger={!confirmIsArchive}
        loading={deleteMutation.isPending || updateMutation.isPending}
        onConfirm={() => void confirmAction()}
        onClose={() => setConfirm(null)}
      />
    </div>
  );
}
