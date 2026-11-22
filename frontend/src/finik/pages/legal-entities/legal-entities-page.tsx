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
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Key, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  TAX_REGIME_LABELS,
  type LegalEntity,
  type TaxRegime,
} from '../../entities/legal-entity';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { useDebouncedValue } from '../../shared/lib/use-debounced-value';
import { useMeQuery } from '../../features/auth/api/auth-api';
import {
  useDeleteLegalEntityMutation,
  useLegalEntitiesQuery,
} from '../../features/legal-entity/api/legal-entity-api';
import { LegalEntityFormModal } from '../../features/legal-entity/ui/legal-entity-form-modal';
import { LegalEntityAccessModal } from '../../features/legal-entity/ui/legal-entity-access-modal';
import styles from './legal-entities-page.module.css';

function RowActions({
  entity,
  canManage,
  onEdit,
  onAccess,
  onDelete,
}: {
  entity: LegalEntity;
  canManage: boolean;
  onEdit: (entity: LegalEntity) => void;
  onAccess: (entity: LegalEntity) => void;
  onDelete: (entity: LegalEntity) => void;
}) {
  if (!canManage) return null;
  const items: DropdownMenuItem[] = [
    { action: () => onEdit(entity), text: 'Изменить', iconStart: <Pencil width={16} height={16} /> },
    {
      action: () => onAccess(entity),
      text: 'Доступ пользователей',
      iconStart: <Key width={16} height={16} />,
    },
    {
      action: () => onDelete(entity),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];
  return (
    <DropdownMenu
      defaultSwitcherProps={{ 'aria-label': `Действия с юрлицом ${entity.name}` }}
      items={items}
    />
  );
}

interface RowType {
  entity: LegalEntity;
  canManage: boolean;
}

/** Справочник юридических лиц (GET /legal-entities). */
export function LegalEntitiesPage() {
  const [status, setStatus] = useState<'active' | 'inactive' | null>(null);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<LegalEntity | null>(null);
  const [accessing, setAccessing] = useState<LegalEntity | null>(null);
  const [deleting, setDeleting] = useState<LegalEntity | null>(null);
  const paging = usePageState();
  const resetPaging = paging.reset;
  const meQuery = useMeQuery(true);
  const canManage = meQuery.data?.roles.includes('admin') === true;

  useEffect(() => {
    resetPaging();
  }, [status, debouncedSearch, resetPaging, canManage]);

  const entitiesQuery = useLegalEntitiesQuery({
    search: debouncedSearch,
    status,
    ...paging.params,
  });
  const deleteMutation = useDeleteLegalEntityMutation();

  const rows = useMemo<RowType[]>(() => {
    const all = entitiesQuery.data?.items ?? [];
    return all.map((entity) => ({ entity, canManage }));
  }, [entitiesQuery.data, canManage]);

  const columns: TableColumnConfig<RowType>[] = [
    {
      id: 'name',
      name: 'Название',
      template: ({ entity }) => (
        <span className={styles.name}>
          {entity.name}
          {!entity.isActive ? <Text color="secondary"> (неактивно)</Text> : null}
        </span>
      ),
    },
    {
      id: 'inn',
      name: 'ИНН',
      template: ({ entity }) => (entity.inn ? entity.inn : <Text color="secondary">—</Text>),
    },
    {
      id: 'kpp',
      name: 'КПП',
      template: ({ entity }) => (entity.kpp ? entity.kpp : <Text color="secondary">—</Text>),
    },
    {
      id: 'ogrn',
      name: 'ОГРН',
      template: ({ entity }) => (entity.ogrn ? entity.ogrn : <Text color="secondary">—</Text>),
    },
    {
      id: 'tax',
      name: 'Режим налогообложения',
      template: ({ entity }) => TAX_REGIME_LABELS[entity.taxRegime],
    },
    {
      id: 'taxRate',
      name: 'Ставка',
      align: 'end',
      template: ({ entity }) =>
        entity.taxRate === null ? (
          <Text color="secondary">—</Text>
        ) : (
          <span className={styles.numeric}>{entity.taxRate} %</span>
        ),
    },
    {
      id: 'currency',
      name: 'Валюта',
      template: ({ entity }) => entity.currency,
    },
    {
      id: 'region',
      name: 'Регион',
      template: ({ entity }) => (entity.region ? entity.region : <Text color="secondary">—</Text>),
    },
    {
      id: 'createdAt',
      name: 'Создано',
      template: ({ entity }) =>
        entity.createdAt ? formatDateRu(entity.createdAt) : <Text color="secondary">—</Text>,
    },
    {
      id: 'status',
      name: 'Статус',
      template: ({ entity }) => (
        <Label size="xs" theme={entity.isActive ? 'success' : 'unknown'} qa={`legal-entity-status-${entity.id}`}>
          {entity.isActive ? 'Активно' : 'Неактивно'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      width: 60,
      template: ({ entity, canManage: manage }) => (
        <RowActions
          entity={entity}
          canManage={manage}
          onEdit={setEditing}
          onAccess={setAccessing}
          onDelete={setDeleting}
        />
      ),
    },
  ];

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Юрлицо удалено', target.name);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить юрлицо', error.message);
        setDeleting(null);
      },
    });
  };

  const hasActiveFilters = status !== null || debouncedSearch.trim() !== '';

  let content: React.ReactNode;
  if (entitiesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (entitiesQuery.isError) {
    content = <ErrorState message={entitiesQuery.error.message} onRetry={() => void entitiesQuery.refetch()} />;
  } else if (rows.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState title="Ничего не найдено" description="Попробуйте изменить фильтры" />
    ) : (
      <EmptyState
        title="Юридических лиц пока нет"
        description="Добавьте юрлица группы компаний для консолидированного учёта"
        action={
          canManage ? (
            <Button view="action" onClick={() => setCreateOpen(true)}>
              <Plus width={16} height={16} aria-hidden />
              Новое юрлицо
            </Button>
          ) : undefined
        }
      />
    );
  } else {
    content = (
      <>
        <div className={styles.tableWrap}>
          <Table
            columns={columns}
            data={rows}
            getRowId={({ entity }) => String(entity.id)}
            width="max"
            qa="legal-entities-table"
            aria-label="Юридические лица"
          />
        </div>
        <DataPagination page={entitiesQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Юридические лица"
        subtitle="Справочник компаний группы для консолидированного учёта"
        actions={
          canManage ? (
            <Button view="action" onClick={() => setCreateOpen(true)} qa="legal-entity-create-button">
              <Plus width={16} height={16} aria-hidden />
              Новое юрлицо
            </Button>
          ) : undefined
        }
      />

      <FilterBar>
        <div className={styles.searchField}>
          <TextInput
            label="Поиск"
            placeholder="Название или ИНН"
            value={search}
            onUpdate={setSearch}
            hasClear
            qa="legal-entity-search"
          />
        </div>
        <div className={styles.statusField}>
          <Select
            label="Статус"
            width="max"
            value={[status ?? 'all']}
            options={[
              { value: 'all', content: 'Все статусы' },
              { value: 'active', content: 'Активные' },
              { value: 'inactive', content: 'Неактивные' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setStatus(next === 'all' ? null : (next as 'active' | 'inactive'));
            }}
            qa="legal-entity-status-filter"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список юридических лиц">
        {content}
      </ContentCard>

      <LegalEntityFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <LegalEntityFormModal open={editing !== null} entity={editing} onClose={() => setEditing(null)} />
      <LegalEntityAccessModal
        open={accessing !== null}
        entity={accessing}
        canManage={canManage}
        onClose={() => setAccessing(null)}
      />

      <ConfirmDialog
        title="Удалить юрлицо?"
        open={deleting !== null}
        onClose={() => setDeleting(null)}
        onConfirm={handleDelete}
        cancelLabel="Отмена"
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        message={
          <>
            Удалить юрлицо «{deleting?.name}»? Записи кошельков, контрагентов, договоров и счетов
            сохранятся, но привязка к юрлицу будет потеряна.
          </>
        }
      />
    </div>
  );
}

// Экспорт типа для удобства переиспользования режимов в формах.
export type { TaxRegime };