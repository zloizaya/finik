'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Checkbox, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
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
  CUSTOM_FIELD_ENTITY_LABELS,
  CUSTOM_FIELD_TYPE_LABELS,
  type CustomField,
  type CustomFieldEntityType,
} from '../../../entities/custom-field';
import { ApiError } from '../../../shared/api/http-client';
import { errorToMessage } from '../../../shared/lib/form';
import { hasPermission, PERMISSIONS } from '../../../shared/lib/permissions';
import { notifyConflict, notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { useAuthStore } from '../../auth/model/auth-store';
import { useModuleEnabled } from '../../modules/ui/module-gate';
import {
  useCustomFieldsQuery,
  useDeleteCustomFieldMutation,
  useReorderCustomFieldsMutation,
  useUpdateCustomFieldMutation,
} from '../api/custom-fields-api';
import { CustomFieldFormModal } from './custom-field-form-modal';
import styles from '../../../shared/ui/crm-dictionaries.module.css';

const ENTITY_ORDER: CustomFieldEntityType[] = ['deal', 'contact', 'counterparty'];

const USAGE_LABEL: Record<CustomFieldEntityType, string> = {
  deal: 'Сделок',
  contact: 'Контактов',
  counterparty: 'Контрагентов',
};

const RECORDS_LABEL: Record<CustomFieldEntityType, string> = {
  deal: 'сделках',
  contact: 'контактах',
  counterparty: 'контрагентах',
};

const EMPTY_DESCRIPTION: Record<CustomFieldEntityType, string> = {
  deal: 'Дополнительные поля появятся в форме и карточке сделки.',
  contact: 'Дополнительные поля появятся в форме и карточке контакта.',
  counterparty: 'Дополнительные поля появятся в форме и карточке контрагента.',
};

const PERMISSIONS_BY_ENTITY = {
  deal: {
    create: PERMISSIONS.dealCustomFieldCreate,
    update: PERMISSIONS.dealCustomFieldUpdate,
    delete: PERMISSIONS.dealCustomFieldDelete,
    reorder: PERMISSIONS.dealCustomFieldReorder,
  },
  contact: {
    create: PERMISSIONS.contactCustomFieldCreate,
    update: PERMISSIONS.contactCustomFieldUpdate,
    delete: PERMISSIONS.contactCustomFieldDelete,
    reorder: PERMISSIONS.contactCustomFieldReorder,
  },
  counterparty: {
    create: PERMISSIONS.counterpartyCustomFieldCreate,
    update: PERMISSIONS.counterpartyCustomFieldUpdate,
    delete: PERMISSIONS.counterpartyCustomFieldDelete,
    reorder: PERMISSIONS.counterpartyCustomFieldReorder,
  },
} as const;

function visibilityLabel(field: CustomField): string {
  const parts = [
    field.showInCard ? 'карточка' : null,
    field.showInForm ? 'форма' : null,
  ].filter((part): part is string => part !== null);
  return parts.length > 0 ? parts.join(' + ') : 'скрыто';
}

export interface CrmCustomFieldsTabProps {
  /** Ограничить вкладку одной/несколькими сущностями (для обратной совместимости). */
  entityTypes?: CustomFieldEntityType[];
  initialEntityType?: CustomFieldEntityType;
}

/**
 * Настройки → CRM → «Дополнительные поля»: общая таблица и редактор для
 * сделки, контакта и контрагента. Показываются только включённые модули.
 */
export function CrmCustomFieldsTab({
  entityTypes = ENTITY_ORDER,
  initialEntityType = 'deal',
}: CrmCustomFieldsTabProps) {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  const dealEnabled = useModuleEnabled('deal');
  const contactEnabled = useModuleEnabled('contact');
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const moduleEnabled: Record<CustomFieldEntityType, boolean> = {
    deal: dealEnabled,
    contact: contactEnabled,
    counterparty: counterpartyEnabled,
  };

  const enabledTypes = useMemo(
    () => entityTypes.filter((entityType) => moduleEnabled[entityType]),
    // eslint-disable-next-line react-hooks/exhaustive-deps -- moduleEnabled is rebuilt from booleans on every render
    [entityTypes, dealEnabled, contactEnabled, counterpartyEnabled],
  );
  const [selectedType, setSelectedType] = useState<CustomFieldEntityType>(initialEntityType);
  const currentType = enabledTypes.includes(selectedType)
    ? selectedType
    : (enabledTypes[0] ?? initialEntityType);

  const [includeArchived, setIncludeArchived] = useState(false);
  const query = useCustomFieldsQuery(currentType, {
    includeArchived,
    enabled: enabledTypes.length > 0,
  });
  const updateMutation = useUpdateCustomFieldMutation(currentType);
  const deleteMutation = useDeleteCustomFieldMutation(currentType);
  const reorderMutation = useReorderCustomFieldsMutation(currentType);

  const entityPermissions = PERMISSIONS_BY_ENTITY[currentType];
  const canCreate = hasPermission({ roles, permissions }, entityPermissions.create);
  const canUpdate = hasPermission({ roles, permissions }, entityPermissions.update);
  const canDelete = hasPermission({ roles, permissions }, entityPermissions.delete);
  const canReorder = hasPermission({ roles, permissions }, entityPermissions.reorder);
  const canMutate = canUpdate || canDelete;

  const [modal, setModal] = useState<{ open: boolean; field: CustomField | null }>({
    open: false,
    field: null,
  });
  const [deleting, setDeleting] = useState<CustomField | null>(null);

  const fields = query.data ?? [];

  if (enabledTypes.length === 0) return null;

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

  const toggleActive = (field: CustomField) => {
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
          `${deleting.name}: значения сохранены в ${result.usageCount} ${RECORDS_LABEL[currentType]}.`,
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

  const baseColumns: TableColumnConfig<CustomField>[] = [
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
      template: (field) => CUSTOM_FIELD_TYPE_LABELS[field.type],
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
                qa={`crm-${currentType}-field-up-${field.id}`}
              >
                <ArrowUp width={14} height={14} />
              </Button>
              <Button
                view="flat"
                size="s"
                disabled={index === fields.length - 1 || reorderMutation.isPending}
                onClick={() => void move(field.id, 1)}
                aria-label="Ниже"
                qa={`crm-${currentType}-field-down-${field.id}`}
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
      name: USAGE_LABEL[currentType],
      width: 110,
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
          template: (field: CustomField) => (
            <div className={styles.rowActions}>
              {canUpdate ? (
                <>
                  <Button
                    view="flat"
                    size="s"
                    onClick={() => setModal({ open: true, field })}
                    aria-label={`Изменить поле «${field.name}»`}
                    title="Изменить"
                    qa={`crm-${currentType}-field-edit-${field.id}`}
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
                      qa={`crm-${currentType}-field-toggle-${field.id}`}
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
                  qa={`crm-${currentType}-field-delete-${field.id}`}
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

  const tabItems: TabsItemProps[] = enabledTypes.map((entityType) => ({
    id: entityType,
    title: CUSTOM_FIELD_ENTITY_LABELS[entityType],
  }));

  return (
    <div className={styles.page}>
      {enabledTypes.length > 1 ? (
        <Tabs
          size="m"
          activeTab={currentType}
          items={tabItems}
          onSelectTab={(tabId) => {
            setSelectedType(tabId as CustomFieldEntityType);
            setModal({ open: false, field: null });
            setDeleting(null);
          }}
          qa="crm-custom-fields-entity-tabs"
        />
      ) : null}

      <ContentCard className={styles.section}>
        <div className={styles.sectionHeader}>
          <div>
            <Text className={styles.sectionTitle}>
              Дополнительные поля: {CUSTOM_FIELD_ENTITY_LABELS[currentType]}
            </Text>
            <div className={styles.hint}>
              {canMutate
                ? `Код поля неизменяем. Используемое поле архивируется: значения остаются в ${RECORDS_LABEL[currentType]}, но поле больше не предлагается.${
                    currentType === 'deal'
                      ? ' В CRM Automation оно доступно как custom.<code>.'
                      : ''
                  }`
                : 'Поля доступны только для чтения: изменять справочник может администратор.'}
            </div>
          </div>
          <div className={styles.rowActions}>
            <Checkbox
              checked={includeArchived}
              onUpdate={setIncludeArchived}
              content="Показать архивные"
              qa={`crm-${currentType}-field-include-archived`}
            />
            {canCreate ? (
              <Button
                view="action"
                onClick={() => setModal({ open: true, field: null })}
                qa={`crm-${currentType}-field-create`}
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
            description={EMPTY_DESCRIPTION[currentType]}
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
            qa={`crm-${currentType}-fields-table`}
          />
        )}
      </ContentCard>

      <CustomFieldFormModal
        entityType={currentType}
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
              Поле «{deleting.name}» используется в {deleting.usageCount}{' '}
              {RECORDS_LABEL[currentType]}. Оно будет архивировано, значения сохранятся, но поле
              исчезнет из формы и карточки.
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
