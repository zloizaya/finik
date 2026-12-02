'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useState } from 'react';
import { Button, Checkbox, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowDown,
  ArrowUp,
  CirclePause,
  CirclePlay,
  Pencil,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import {
  DEAL_CUSTOM_FIELD_TYPE_LABELS,
  type DealCustomField,
} from '../../../entities/deal-custom-field';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { PERMISSIONS, usePermission } from '../../../shared/lib/permissions';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import {
  useDealCustomFieldsQuery,
  useDeleteDealCustomFieldMutation,
  useReorderDealCustomFieldsMutation,
  useUpdateDealCustomFieldMutation,
} from '../../deals/api/deal-custom-fields-api';
import { DealCustomFieldFormModal } from './deal-custom-field-form-modal';
import styles from './crm-dictionaries.module.css';

function visibilityLabel(field: DealCustomField): string {
  const parts = [
    field.showInCard ? 'карточка' : null,
    field.showInForm ? 'форма' : null,
  ].filter((part): part is string => part !== null);
  return parts.length > 0 ? parts.join(' + ') : 'скрыто';
}

/** Настройки → CRM → «Поля сделки»: CRUD, порядок, активность, usageCount. */
export function CrmDealFieldsTab() {
  const [includeArchived, setIncludeArchived] = useState(false);
  const query = useDealCustomFieldsQuery({ includeArchived });
  const updateMutation = useUpdateDealCustomFieldMutation();
  const deleteMutation = useDeleteDealCustomFieldMutation();
  const reorderMutation = useReorderDealCustomFieldsMutation();
  const canCreate = usePermission(PERMISSIONS.dealCustomFieldCreate);
  const canUpdate = usePermission(PERMISSIONS.dealCustomFieldUpdate);
  const canDelete = usePermission(PERMISSIONS.dealCustomFieldDelete);
  const canReorder = usePermission(PERMISSIONS.dealCustomFieldReorder);
  const canMutate = canUpdate || canDelete;

  const [modal, setModal] = useState<{ open: boolean; field: DealCustomField | null }>({
    open: false,
    field: null,
  });
  const [deleting, setDeleting] = useState<DealCustomField | null>(null);

  const fields = query.data ?? [];

  const move = async (fieldId: number, direction: -1 | 1) => {
    const ids = fields.map((field) => field.id);
    const index = ids.indexOf(fieldId);
    const target = index + direction;
    if (index < 0 || target < 0 || target >= ids.length) return;
    const next = [...ids];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved);
    try {
      await reorderMutation.mutateAsync(next);
      notifySuccess('Порядок полей сохранён');
    } catch (error) {
      notifyError('Не удалось изменить порядок', errorToMessage(error));
    }
  };

  const toggleActive = (field: DealCustomField) => {
    updateMutation.mutate(
      { id: field.id, payload: { isActive: !field.isActive } },
      {
        onSuccess: () =>
          notifySuccess(field.isActive ? 'Поле выключено' : 'Поле активировано', field.name),
        onError: (error) =>
          notifyError('Не удалось изменить поле', errorToMessage(error)),
      },
    );
  };

  const confirmDelete = async () => {
    if (!deleting) return;
    try {
      const result = await deleteMutation.mutateAsync(deleting.id);
      if (result.archived) {
        notifySuccess(
          'Поле архивировано',
          `${deleting.name}: значения сохранены в ${result.usageCount} сделках.`,
        );
      } else {
        notifySuccess('Поле удалено', deleting.name);
      }
      setDeleting(null);
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) notifyConflict(error.message);
      else notifyError('Не удалось удалить поле', errorToMessage(error));
    }
  };

  const baseColumns: TableColumnConfig<DealCustomField>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (field) => (
        <span className={styles.inline}>
          <span>{field.name}</span>
          {field.description ? (
            <Text variant="caption-2" color="complementary">
              {field.description}
            </Text>
          ) : null}
        </span>
      ),
    },
    {
      id: 'code',
      name: 'Код',
      template: (field) => <span className={styles.mono}>{field.code}</span>,
    },
    {
      id: 'type',
      name: 'Тип',
      template: (field) => DEAL_CUSTOM_FIELD_TYPE_LABELS[field.type],
    },
    {
      id: 'required',
      name: 'Обяз.',
      template: (field) =>
        field.isRequired ? (
          <Label theme="warning" size="xs">
            да
          </Label>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'visibility',
      name: 'Видимость',
      template: (field) => (
        <Label theme={field.showInCard || field.showInForm ? 'info' : 'normal'} size="xs">
          {visibilityLabel(field)}
        </Label>
      ),
    },
    {
      id: 'order',
      name: 'Порядок',
      width: 110,
      template: (field) => {
        if (!canReorder) return field.sortOrder;
        const index = fields.findIndex((item) => item.id === field.id);
        return (
          <div className={styles.inline}>
            <Text color="secondary">{field.sortOrder}</Text>
            <div className={styles.rowActions}>
              <Button
                view="flat"
                size="s"
                disabled={index === 0 || reorderMutation.isPending}
                onClick={() => void move(field.id, -1)}
                aria-label="Выше"
                qa={`crm-deal-field-up-${field.id}`}
              >
                <ArrowUp width={14} height={14} />
              </Button>
              <Button
                view="flat"
                size="s"
                disabled={index === fields.length - 1 || reorderMutation.isPending}
                onClick={() => void move(field.id, 1)}
                aria-label="Ниже"
                qa={`crm-deal-field-down-${field.id}`}
              >
                <ArrowDown width={14} height={14} />
              </Button>
            </div>
          </div>
        );
      },
    },
    {
      id: 'usage',
      name: 'Сделок',
      width: 90,
      template: (field) => field.usageCount,
    },
    {
      id: 'active',
      name: 'Активность',
      width: 120,
      template: (field) =>
        field.archivedAt ? (
          <Label size="xs" theme="utility">
            архив
          </Label>
        ) : (
          <Label size="xs" theme={field.isActive ? 'success' : 'normal'}>
            {field.isActive ? 'активно' : 'выключено'}
          </Label>
        ),
    },
  ];

  const columns = canMutate
    ? [
        ...baseColumns,
        {
          id: 'actions',
          name: '',
          align: 'end' as const,
          template: (field: DealCustomField) => (
            <div className={styles.rowActions}>
              {canUpdate ? (
                <>
                  <Button
                    view="flat"
                    size="s"
                    onClick={() => setModal({ open: true, field })}
                    aria-label={`Изменить поле «${field.name}»`}
                    title="Изменить"
                    qa={`crm-deal-field-edit-${field.id}`}
                  >
                    <Pencil width={16} height={16} />
                  </Button>
                  {field.archivedAt ? null : (
                    <Button
                      view="flat"
                      size="s"
                      onClick={() => toggleActive(field)}
                      loading={
                        updateMutation.isPending &&
                        updateMutation.variables?.id === field.id
                      }
                      aria-label={
                        field.isActive
                          ? `Выключить поле «${field.name}»`
                          : `Активировать поле «${field.name}»`
                      }
                      title={field.isActive ? 'Выключить' : 'Активировать'}
                      qa={`crm-deal-field-toggle-${field.id}`}
                    >
                      {field.isActive ? (
                        <CirclePause width={16} height={16} />
                      ) : (
                        <CirclePlay width={16} height={16} />
                      )}
                    </Button>
                  )}
                </>
              ) : null}
              {canDelete ? (
                <Button
                  view="flat-danger"
                  size="s"
                  onClick={() => setDeleting(field)}
                  aria-label={`Удалить поле «${field.name}»`}
                  title="Удалить"
                  qa={`crm-deal-field-delete-${field.id}`}
                >
                  <TrashBin width={16} height={16} />
                </Button>
              ) : null}
            </div>
          ),
        },
      ]
    : baseColumns;

  if (query.isLoading) return <SectionLoader />;
  if (query.isError) {
    return <ErrorState message={errorToMessage(query.error)} onRetry={() => void query.refetch()} />;
  }

  return (
    <div className={styles.page}>
      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>Поля сделки</Text>
            <div className={styles.hint}>
              {canMutate
                ? 'Код поля неизменяем и используется в CRM Automation как custom.<code>. Используемое поле архивируется: значения остаются в сделках, но поле больше не предлагается.'
                : 'Поля сделки доступны только для чтения: изменять справочник может администратор.'}
            </div>
          </div>
          <div className={styles.rowActions}>
            <Checkbox
              checked={includeArchived}
              onUpdate={setIncludeArchived}
              content="Показать архивные"
              qa="crm-deal-field-include-archived"
            />
            {canCreate ? (
              <Button
                view="action"
                onClick={() => setModal({ open: true, field: null })}
                qa="crm-deal-field-create"
              >
                <Plus width={16} height={16} />
                Новое поле
              </Button>
            ) : null}
          </div>
        </div>

        {fields.length === 0 ? (
          <EmptyState
            title="Полей пока нет"
            description="Дополнительные поля появятся в форме и карточке сделки."
            action={
              canCreate ? (
                <Button
                  view="action"
                  onClick={() => setModal({ open: true, field: null })}
                >
                  Создать поле
                </Button>
              ) : undefined
            }
          />
        ) : (
          <Table
            width="max"
            data={fields}
            columns={columns}
            getRowId={(field) => String(field.id)}
            qa="crm-deal-fields-table"
          />
        )}
      </ContentCard>

      <DealCustomFieldFormModal
        open={modal.open}
        field={modal.field}
        onClose={() => setModal({ open: false, field: null })}
      />

      <ConfirmDialog
        open={deleting !== null}
        title={deleting?.usageCount ? 'Архивировать поле?' : 'Удалить поле?'}
        message={
          deleting?.usageCount ? (
            <>
              Поле «{deleting.name}» используется в {deleting.usageCount} сделках. Оно будет
              архивировано, значения сохранятся, но поле исчезнет из формы и карточки.
            </>
          ) : (
            <>Поле «{deleting?.name ?? ''}» будет удалено безвозвратно.</>
          )
        }
        confirmLabel={deleting?.usageCount ? 'Архивировать' : 'Удалить'}
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void confirmDelete()}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
