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
  type LegalEntityRequisite,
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
import { AppTabs } from '../../shared/ui/app-tabs';
import { usePageState } from '../../shared/lib/use-pagination';
import { useDebouncedValue } from '../../shared/lib/use-debounced-value';
import { useMeQuery } from '../../features/auth/api/auth-api';
import {
  useDeleteLegalEntityMutation,
  useDeleteLegalEntityRequisiteMutation,
  useLegalEntitiesQuery,
  useLegalEntityNameMap,
  useLegalEntityRequisitesQuery,
} from '../../features/legal-entity/api/legal-entity-api';
import { LegalEntityFormModal } from '../../features/legal-entity/ui/legal-entity-form-modal';
import { LegalEntityAccessModal } from '../../features/legal-entity/ui/legal-entity-access-modal';
import { LegalEntityRequisiteFormModal } from '../../features/legal-entity/ui/legal-entity-requisite-form-modal';
import styles from './legal-entities-page.module.css';

type LegalEntitiesTab = 'entities' | 'requisites';

function initialTab(): LegalEntitiesTab {
  if (typeof window === 'undefined') return 'entities';
  const queryIndex = window.location.hash.indexOf('?');
  if (queryIndex === -1) return 'entities';
  const tab = new URLSearchParams(window.location.hash.slice(queryIndex + 1)).get('tab');
  return tab === 'requisites' ? 'requisites' : 'entities';
}

function replaceTabInUrl(tab: LegalEntitiesTab): void {
  if (typeof window === 'undefined') return;
  const hash = window.location.hash || '#/legal-entities';
  const queryIndex = hash.indexOf('?');
  const base = queryIndex === -1 ? hash : hash.slice(0, queryIndex);
  const params = new URLSearchParams(queryIndex === -1 ? '' : hash.slice(queryIndex + 1));
  if (tab === 'entities') params.delete('tab');
  else params.set('tab', tab);
  const query = params.toString();
  window.history.replaceState(null, '', `${base}${query ? `?${query}` : ''}`);
}

function RowActions({
  entity,
  canManage,
  onEdit,
  onAccess,
  onRequisites,
  onDelete,
}: {
  entity: LegalEntity;
  canManage: boolean;
  onEdit: (entity: LegalEntity) => void;
  onAccess: (entity: LegalEntity) => void;
  onRequisites: (entity: LegalEntity) => void;
  onDelete: (entity: LegalEntity) => void;
}) {
  if (!canManage) return null;
  const items: DropdownMenuItem[] = [
    { action: () => onEdit(entity), text: 'Изменить', iconStart: <Pencil width={16} height={16} /> },
    {
      action: () => onRequisites(entity),
      text: 'Реквизиты',
      iconStart: <Key width={16} height={16} />,
    },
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

function RequisiteRowActions({
  requisite,
  canManage,
  onEdit,
  onDelete,
}: {
  requisite: LegalEntityRequisite;
  canManage: boolean;
  onEdit: (requisite: LegalEntityRequisite) => void;
  onDelete: (requisite: LegalEntityRequisite) => void;
}) {
  if (!canManage) return null;
  const items: DropdownMenuItem[] = [
    { action: () => onEdit(requisite), text: 'Изменить', iconStart: <Pencil width={16} height={16} /> },
    {
      action: () => onDelete(requisite),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];
  return (
    <DropdownMenu
      defaultSwitcherProps={{ 'aria-label': `Действия с реквизитами ${requisite.name}` }}
      items={items}
    />
  );
}

interface RowType {
  entity: LegalEntity;
  canManage: boolean;
}

/** Справочник юридических лиц и их банковских реквизитов. */
export function LegalEntitiesPage() {
  const [activeTab, setActiveTab] = useState<LegalEntitiesTab>(() => initialTab());
  const [status, setStatus] = useState<'active' | 'inactive' | null>(null);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<LegalEntity | null>(null);
  const [accessing, setAccessing] = useState<LegalEntity | null>(null);
  const [deleting, setDeleting] = useState<LegalEntity | null>(null);

  const [requisiteEntityId, setRequisiteEntityId] = useState<number | null>(null);
  const [requisiteSearch, setRequisiteSearch] = useState('');
  const debouncedRequisiteSearch = useDebouncedValue(requisiteSearch);
  const [requisiteCreateOpen, setRequisiteCreateOpen] = useState(false);
  const [requisiteEditing, setRequisiteEditing] = useState<LegalEntityRequisite | null>(null);
  const [requisiteDeleting, setRequisiteDeleting] = useState<LegalEntityRequisite | null>(null);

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

  const requisitesQuery = useLegalEntityRequisitesQuery(requisiteEntityId);
  const deleteRequisiteMutation = useDeleteLegalEntityRequisiteMutation();

  const rows = useMemo<RowType[]>(() => {
    const all = entitiesQuery.data?.items ?? [];
    return all.map((entity) => ({ entity, canManage }));
  }, [entitiesQuery.data, canManage]);

  const allRequisites = useMemo(() => requisitesQuery.data ?? [], [requisitesQuery.data]);
  const entityIds = useMemo(
    () => [...new Set(allRequisites.map((item) => item.legalEntityId))],
    [allRequisites],
  );
  const entityNameMap = useLegalEntityNameMap(entityIds);
  const filteredRequisites = useMemo(() => {
    const term = debouncedRequisiteSearch.trim().toLowerCase();
    if (!term) return allRequisites;
    return allRequisites.filter((item) => {
      const entityName = entityNameMap.get(item.legalEntityId) ?? '';
      return [entityName, item.name, item.bankName, item.bankBik, item.bankAccount, item.bankCorrespondentAccount]
        .filter(Boolean)
        .some((value) => String(value).toLowerCase().includes(term));
    });
  }, [allRequisites, debouncedRequisiteSearch, entityNameMap]);

  const selectTab = (tab: string) => {
    const next: LegalEntitiesTab = tab === 'requisites' ? 'requisites' : 'entities';
    setActiveTab(next);
    replaceTabInUrl(next);
  };

  const openRequisites = (entity: LegalEntity) => {
    setRequisiteEntityId(entity.id);
    setRequisiteSearch('');
    selectTab('requisites');
  };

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
          onRequisites={openRequisites}
          onDelete={setDeleting}
        />
      ),
    },
  ];

  const requisiteColumns: TableColumnConfig<LegalEntityRequisite>[] = [
    {
      id: 'legalEntity',
      name: 'Юрлицо',
      template: (requisite) => (
        <span className={styles.name}>
          {entityNameMap.get(requisite.legalEntityId) ?? `Юрлицо #${requisite.legalEntityId}`}
        </span>
      ),
    },
    {
      id: 'name',
      name: 'Название',
      template: (requisite) => requisite.name,
    },
    {
      id: 'bankName',
      name: 'Банк',
      template: (requisite) => requisite.bankName || <Text color="secondary">—</Text>,
    },
    {
      id: 'bankBik',
      name: 'БИК',
      template: (requisite) =>
        requisite.bankBik ? <span className={styles.numeric}>{requisite.bankBik}</span> : <Text color="secondary">—</Text>,
    },
    {
      id: 'bankAccount',
      name: 'Расчётный счёт',
      template: (requisite) =>
        requisite.bankAccount ? (
          <span className={styles.numeric}>{requisite.bankAccount}</span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'bankCorrespondentAccount',
      name: 'Корр. счёт',
      template: (requisite) =>
        requisite.bankCorrespondentAccount ? (
          <span className={styles.numeric}>{requisite.bankCorrespondentAccount}</span>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'isDefault',
      name: 'По умолчанию',
      template: (requisite) =>
        requisite.isDefault ? (
          <Label size="xs" theme="success" qa={`legal-entity-requisite-default-${requisite.id}`}>
            По умолчанию
          </Label>
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      width: 60,
      template: (requisite) => (
        <RequisiteRowActions
          requisite={requisite}
          canManage={canManage}
          onEdit={setRequisiteEditing}
          onDelete={setRequisiteDeleting}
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

  const handleDeleteRequisite = () => {
    if (!requisiteDeleting) return;
    const target = requisiteDeleting;
    deleteRequisiteMutation.mutate(
      { legalEntityId: target.legalEntityId, requisiteId: target.id },
      {
        onSuccess: () => {
          notifySuccess('Реквизиты удалены', target.name);
          setRequisiteDeleting(null);
        },
        onError: (error) => {
          notifyError('Не удалось удалить реквизиты', error.message);
          setRequisiteDeleting(null);
        },
      },
    );
  };

  const hasActiveFilters = status !== null || debouncedSearch.trim() !== '';

  let entitiesContent: React.ReactNode;
  if (entitiesQuery.isLoading) {
    entitiesContent = <SectionLoader />;
  } else if (entitiesQuery.isError) {
    entitiesContent = <ErrorState message={entitiesQuery.error.message} onRetry={() => void entitiesQuery.refetch()} />;
  } else if (rows.length === 0) {
    entitiesContent = hasActiveFilters ? (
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
    entitiesContent = (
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

  let requisitesContent: React.ReactNode;
  if (requisitesQuery.isLoading) {
    requisitesContent = <SectionLoader />;
  } else if (requisitesQuery.isError) {
    requisitesContent = (
      <ErrorState
        message={requisitesQuery.error.message}
        onRetry={() => void requisitesQuery.refetch()}
      />
    );
  } else if (filteredRequisites.length === 0) {
    requisitesContent = (
      <EmptyState
        title="Реквизитов пока нет"
        description="Добавьте банковские реквизиты юрлица — реквизиты по умолчанию будут подставляться в документы"
        action={
          canManage ? (
            <Button view="action" onClick={() => setRequisiteCreateOpen(true)}>
              <Plus width={16} height={16} aria-hidden />
              Добавить реквизиты
            </Button>
          ) : undefined
        }
      />
    );
  } else {
    requisitesContent = (
      <div className={styles.tableWrap}>
        <Table
          columns={requisiteColumns}
          data={filteredRequisites}
          getRowId={(requisite) => String(requisite.id)}
          width="max"
          qa="legal-entity-requisites-table"
          aria-label="Банковские реквизиты юридических лиц"
        />
      </div>
    );
  }

  const requisitesFilterEntityName =
    requisiteEntityId !== null
      ? entityNameMap.get(requisiteEntityId) ?? `Юрлицо #${requisiteEntityId}`
      : null;

  return (
    <div className={styles.page}>
      <PageHeader
        title="Юридические лица"
        subtitle="Справочник компаний группы, банковские реквизиты и консолидированный учёт"
        actions={
          canManage ? (
            activeTab === 'entities' ? (
              <Button view="action" onClick={() => setCreateOpen(true)} qa="legal-entity-create-button">
                <Plus width={16} height={16} aria-hidden />
                Новое юрлицо
              </Button>
            ) : (
              <Button
                view="action"
                onClick={() => setRequisiteCreateOpen(true)}
                qa="legal-entity-requisite-create-button"
              >
                <Plus width={16} height={16} aria-hidden />
                Добавить реквизиты
              </Button>
            )
          ) : undefined
        }
      />

      <AppTabs
        activeTab={activeTab}
        items={[
          { id: 'entities', title: 'Юридические лица' },
          { id: 'requisites', title: 'Реквизиты' },
        ]}
        onSelectTab={selectTab}
        qa="legal-entities-tabs"
        aria-label="Разделы юридических лиц"
      />

      {activeTab === 'entities' ? (
        <>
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
            {entitiesContent}
          </ContentCard>
        </>
      ) : (
        <>
          {requisitesFilterEntityName ? (
            <div className={styles.requisitesFilterNote}>
              <Text variant="body-2">
                Реквизиты юрлица: <strong>{requisitesFilterEntityName}</strong>
              </Text>
              <Button
                view="flat"
                size="s"
                onClick={() => setRequisiteEntityId(null)}
                qa="legal-entity-requisites-filter-reset"
              >
                Показать все юрлица
              </Button>
            </div>
          ) : null}
          <FilterBar>
            <div className={styles.searchField}>
              <TextInput
                label="Поиск"
                placeholder="Юрлицо, название, банк, БИК или счёт"
                value={requisiteSearch}
                onUpdate={setRequisiteSearch}
                hasClear
                qa="legal-entity-requisite-search"
              />
            </div>
          </FilterBar>
          <ContentCard className={styles.tableCard} ariaLabel="Список банковских реквизитов">
            {requisitesContent}
          </ContentCard>
        </>
      )}

      <LegalEntityFormModal open={createOpen} onClose={() => setCreateOpen(false)} />
      <LegalEntityFormModal open={editing !== null} entity={editing} onClose={() => setEditing(null)} />
      <LegalEntityAccessModal
        open={accessing !== null}
        entity={accessing}
        canManage={canManage}
        onClose={() => setAccessing(null)}
      />
      <LegalEntityRequisiteFormModal
        open={requisiteCreateOpen}
        defaultLegalEntityId={requisiteEntityId}
        onClose={() => setRequisiteCreateOpen(false)}
      />
      <LegalEntityRequisiteFormModal
        open={requisiteEditing !== null}
        requisite={requisiteEditing}
        onClose={() => setRequisiteEditing(null)}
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

      <ConfirmDialog
        title="Удалить реквизиты?"
        open={requisiteDeleting !== null}
        onClose={() => setRequisiteDeleting(null)}
        onConfirm={handleDeleteRequisite}
        cancelLabel="Отмена"
        confirmLabel="Удалить"
        danger
        loading={deleteRequisiteMutation.isPending}
        message={
          <>
            Удалить реквизиты «{requisiteDeleting?.name}»? Документы, где они выбраны, будут
            использовать реквизиты по умолчанию.
          </>
        }
      />
    </div>
  );
}

// Экспорт типа для удобства переиспользования режимов в формах.
export type { TaxRegime };
