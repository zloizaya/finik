/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import {
  Button,
  Checkbox,
  DropdownMenu,
  Flex,
  Icon,
  Label,
  Link,
  Pagination,
  Popover,
  Select,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowRight,
  ArrowRotateRight,
  Briefcase,
  Copy,
  EllipsisVertical,
  Magnifier,
  Pencil,
  Person,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import {
  useBulkAssignCounterpartiesMutation,
  useBulkEnrichCounterpartiesMutation,
  useCounterpartiesDirectoryQuery,
  useEnrichCounterpartyByIdMutation,
} from '../../features/counterparties/api/counterparties-api';
import {
  CounterpartiesEmpty,
  CounterpartyBulkAssignDialog,
  CounterpartyDuplicatesDialog,
  CounterpartyEditDialog,
  CounterpartyFormModal,
  CounterpartyMergeDialog,
} from '../../features/counterparties/ui';
import {
  buildCounterpartiesCsv,
  buildCounterpartyDuplicateMeta,
  classifyCounterparty,
  countActiveCounterpartyFilters,
  counterpartyKindMeta,
  counterpartyRoleLabel,
  DEFAULT_COUNTERPARTY_FILTERS,
  filterCounterparties,
  hasCounterpartyFilters,
  parseCounterpartyFilters,
  sortCounterparties,
  syncDateOf,
} from '../../features/counterparties/model/counterparty-directory';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useUsersQuery } from '../../features/auth/api/auth-api';
import { useCounterpartyQuery } from '../../features/counterparties/api/counterparties-api';
import { useDeleteCounterpartyMutation } from '../../features/counterparties/ui/counterparty-mutations';
import { useLegalEntityNameMap } from '../../features/legal-entity/api/legal-entity-api';
import { useLegalEntityScopeStore } from '../../features/legal-entity/model/legal-entity-scope-store';
import { hashSearchParams, navigateToCounterparty } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { errorToMessage } from '../../shared/lib/form';
import { useHashFilters, nextSortOrder, type SortOrder } from '../../shared/lib/use-hash-filters';
import { MEDIA_MOBILE, useMediaQuery } from '../../shared/lib/use-media-query';
import { usePermission, PERMISSIONS } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ColumnsSettingsPopover,
  ConfirmDialog,
  ContentCard,
  ErrorState,
  LegalEntityName,
  PageHeader,
  useVisibleColumns,
  type ColumnOption,
} from '../../shared/ui';
import { SortableHeader, TableSkeleton } from '../../shared/ui/data-table';
import type { Counterparty } from '../../entities/counterparty';
import type { User } from '../../entities/user';
import styles from './counterparties-page.module.css';

const COUNTERPARTY_COLUMN_OPTIONS: ColumnOption[] = [
  { key: 'name', label: 'Наименование', required: true },
  { key: 'kind', label: 'Тип / роль', required: true },
  { key: 'inn', label: 'ИНН' },
  { key: 'account', label: 'Счёт' },
  { key: 'syncedAt', label: 'Синхронизировано' },
  { key: 'legalEntityId', label: 'Юрлицо' },
  { key: 'responsible', label: 'Ответственный' },
  { key: 'actions', label: 'Действия', required: true },
];

const COUNTERPARTY_COLUMN_KEYS = COUNTERPARTY_COLUMN_OPTIONS.map((option) => option.key);
const COUNTERPARTY_REQUIRED_KEYS = COUNTERPARTY_COLUMN_OPTIONS
  .filter((option) => option.required === true)
  .map((option) => option.key);
const COUNTERPARTY_COLUMNS_STORAGE_KEY = 'finik.counterparties.visibleColumns';
const PAGE_SIZE_OPTIONS = ['20', '50', '100', '200'];
const SYNC_OPTIONS = [
  { value: 'all', content: 'Все статусы' },
  { value: 'synced', content: 'Синхронизировано' },
  { value: 'not_synced', content: 'Не синхронизировано' },
  { value: 'error', content: 'Ошибка' },
];
const AVAILABILITY_OPTIONS = [
  { value: 'all', content: 'Все' },
  { value: 'all_users', content: 'Доступен для всех' },
  { value: 'specific', content: 'Конкретный ответственный' },
];
const ROLE_OPTIONS = [
  { value: 'all', content: 'Все роли' },
  { value: 'customer', content: 'Покупатель' },
  { value: 'supplier', content: 'Поставщик' },
];
const KIND_OPTIONS = [
  { value: 'all', content: 'Все типы' },
  { value: 'legal', content: 'Юрлицо' },
  { value: 'entrepreneur', content: 'ИП' },
  { value: 'individual', content: 'Физлицо' },
  { value: 'government', content: 'Госорган' },
];

function userDisplayName(user: User): string {
  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();
  return name !== '' ? name : user.email;
}

function DisabledTooltip({
  disabled,
  content,
  children,
}: {
  disabled: boolean;
  content: string;
  children: React.ReactNode;
}) {
  if (!disabled) return <>{children}</>;
  return (
    <Tooltip content={content}>
      <span className={styles.tooltipAnchor}>{children}</span>
    </Tooltip>
  );
}

function CopyIconButton({
  value,
  label,
  qa,
}: {
  value: string | null;
  label: string;
  qa: string;
}) {
  if (!value) return <Text color="secondary">—</Text>;
  return (
    <span className={styles.copyCell} onClick={(event) => event.stopPropagation()} onPointerDown={(event) => event.stopPropagation()}>
      <Text variant="code-2" className={styles.codeText}>{value}</Text>
      <Tooltip content={`Скопировать ${label}`}>
        <Button
          view="flat"
          size="s"
          aria-label={`Скопировать ${label}`}
          qa={qa}
          onClick={() => {
            void navigator.clipboard.writeText(value).then(
              () => notifySuccess('Скопировано', label),
              () => notifyError('Не удалось скопировать', label),
            );
          }}
        >
          <Icon data={Copy} size={14} aria-hidden />
        </Button>
      </Tooltip>
    </span>
  );
}

/** Справочник контрагентов: фильтры, сортировка, массовые действия и адаптивная таблица. */
export function CounterpartiesPage() {
  const [filters, updateFilters] = useHashFilters(
    DEFAULT_COUNTERPARTY_FILTERS,
    parseCounterpartyFilters,
  );
  const [searchInput, setSearchInput] = useState(filters.search);
  const isMobile = useMediaQuery(MEDIA_MOBILE);
  const legalEntityId = useLegalEntityScopeStore((state) => state.legalEntityId);
  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const canCreate = usePermission(PERMISSIONS.counterpartyCreate);
  const canUpdate = usePermission(PERMISSIONS.counterpartyUpdate);
  const canDelete = usePermission(PERMISSIONS.counterpartyDelete);
  const canEnrich = usePermission(PERMISSIONS.counterpartyEnrich);
  const canEnrichBulk = usePermission(PERMISSIONS.counterpartyEnrichBulk);
  const canMerge = usePermission(PERMISSIONS.counterpartyMerge);
  const canDeduplicate = usePermission(PERMISSIONS.counterpartyDeduplicate);
  const usersQuery = useUsersQuery(canReadUsers);
  const users = useMemo(() => usersQuery.data ?? [], [usersQuery.data]);

  const directoryQuery = useCounterpartiesDirectoryQuery(legalEntityId);
  const items = useMemo(() => directoryQuery.data?.items ?? [], [directoryQuery.data]);
  const legalEntityNames = useLegalEntityNameMap(
    items.map((item) => item.legalEntityId).filter((id): id is number => id !== null),
  );

  const [createOpen, setCreateOpen] = useState(false);
  const [duplicatesOpen, setDuplicatesOpen] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const editingQuery = useCounterpartyQuery(editingId);
  const [deleting, setDeleting] = useState<Counterparty | null>(null);
  const [mergeItems, setMergeItems] = useState<Counterparty[]>([]);
  const [mergeSuggestedId, setMergeSuggestedId] = useState<number | undefined>();
  const [assignOpen, setAssignOpen] = useState(false);
  const [syncConfirmOpen, setSyncConfirmOpen] = useState(false);
  const [exportConfirmOpen, setExportConfirmOpen] = useState(false);
  const [selectedIds, setSelectedIds] = useState<Set<number>>(new Set());
  const [errorIds, setErrorIds] = useState<Set<number>>(new Set());
  const [syncingId, setSyncingId] = useState<number | null>(null);
  const [syncSummary, setSyncSummary] = useState<{
    updated: number;
    skipped: number;
    errors: number;
  } | null>(null);
  const [mobileFiltersOpen, setMobileFiltersOpen] = useState(false);
  const [extraFiltersOpen, setExtraFiltersOpen] = useState(false);

  const deleteMutation = useDeleteCounterpartyMutation();
  const enrichOneMutation = useEnrichCounterpartyByIdMutation();
  const enrichBulkMutation = useBulkEnrichCounterpartiesMutation();
  const assignMutation = useBulkAssignCounterpartiesMutation();

  const {
    visibleColumns,
    setVisibleColumns,
    reset: resetColumns,
    isVisible,
  } = useVisibleColumns(
    COUNTERPARTY_COLUMN_KEYS,
    COUNTERPARTY_REQUIRED_KEYS,
    COUNTERPARTY_COLUMNS_STORAGE_KEY,
  );

  useEffect(() => {
    const onHashChange = () => {
      const nextSearch = parseCounterpartyFilters(hashSearchParams(window.location.hash)).search;
      setSearchInput((previous) => (previous.trim() === nextSearch ? previous : nextSearch));
    };
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const applyFilters = (patch: Partial<typeof filters>) => {
    setSelectedIds(new Set());
    updateFilters({ ...patch, page: 1 });
  };

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const nextSearch = searchInput.trim();
      if (nextSearch !== filters.search) {
        setSelectedIds(new Set());
        updateFilters({ search: nextSearch, page: 1 });
      }
    }, 300);
    return () => window.clearTimeout(timer);
  }, [searchInput, filters.search, updateFilters]);

  const duplicateMeta = useMemo(() => buildCounterpartyDuplicateMeta(items), [items]);

  const filteredSorted = useMemo(
    () => sortCounterparties(filterCounterparties(items, filters, errorIds), filters.sort, filters.order),
    [items, filters, errorIds],
  );

  const total = filteredSorted.length;
  const pages = Math.max(1, Math.ceil(total / filters.perPage));
  const page = Math.min(Math.max(1, filters.page), pages);
  const start = total === 0 ? 0 : (page - 1) * filters.perPage + 1;
  const end = Math.min(total, page * filters.perPage);
  const pageItems = filteredSorted.slice((page - 1) * filters.perPage, page * filters.perPage);
  const activeFiltersCount = countActiveCounterpartyFilters(filters);
  const extraFiltersCount =
    (filters.responsible !== 'all' ? 1 : 0) + (filters.availability !== 'all' ? 1 : 0);

  const selectedItems = useMemo(
    () => items.filter((item) => selectedIds.has(item.id)),
    [items, selectedIds],
  );

  const selectedMergeGroup = useMemo(() => {
    if (selectedItems.length < 2) return null;
    return (
      duplicateMeta.groups.find((group) => {
        const ids = new Set(group.counterparties.map((entry) => entry.id));
        return selectedItems.every((item) => ids.has(item.id));
      }) ?? null
    );
  }, [duplicateMeta.groups, selectedItems]);

  const allPageSelected =
    pageItems.length > 0 && pageItems.every((item) => selectedIds.has(item.id));
  const somePageSelected =
    pageItems.some((item) => selectedIds.has(item.id)) && !allPageSelected;

  const togglePageSelection = (checked: boolean) => {
    setSelectedIds((previous) => {
      const next = new Set(previous);
      for (const item of pageItems) {
        if (checked) next.add(item.id);
        else next.delete(item.id);
      }
      return next;
    });
  };

  const toggleRowSelection = (id: number, checked: boolean) => {
    setSelectedIds((previous) => {
      const next = new Set(previous);
      if (checked) next.add(id);
      else next.delete(id);
      return next;
    });
  };

  const resetFilters = () => {
    setSearchInput('');
    setSelectedIds(new Set());
    updateFilters({
      ...DEFAULT_COUNTERPARTY_FILTERS,
      perPage: filters.perPage,
      sort: filters.sort,
      order: filters.order,
      page: 1,
    });
  };

  const handleSort = (field: string) => {
    const next = nextSortOrder(filters.sort, filters.order as SortOrder, field, 'asc');
    updateFilters({ sort: next.sort, order: next.order, page: 1 });
  };

  const openMergeForCounterparty = (counterparty: Counterparty) => {
    const group = duplicateMeta.groupByCounterpartyId.get(counterparty.id);
    if (!group) return;
    const groupIds = new Set(group.counterparties.map((entry) => entry.id));
    const groupItems = items.filter((item) => groupIds.has(item.id));
    setMergeItems(groupItems);
    setMergeSuggestedId(group.suggestedCanonicalId);
  };

  const openMergeForSelection = () => {
    if (!selectedMergeGroup) return;
    const ids = new Set(selectedMergeGroup.counterparties.map((entry) => entry.id));
    setMergeItems(items.filter((item) => ids.has(item.id) && selectedIds.has(item.id)));
    setMergeSuggestedId(selectedMergeGroup.suggestedCanonicalId);
  };

  const handleDelete = async () => {
    if (!deleting) return;
    try {
      await deleteMutation.mutateAsync(deleting.id);
      notifySuccess('Контрагент удалён', deleting.name);
      setSelectedIds((previous) => {
        const next = new Set(previous);
        next.delete(deleting.id);
        return next;
      });
      setDeleting(null);
    } catch (error) {
      notifyError('Не удалось удалить контрагента', errorToMessage(error));
    }
  };

  const handleRowSync = async (counterparty: Counterparty) => {
    setSyncingId(counterparty.id);
    try {
      const result = await enrichOneMutation.mutateAsync({ id: counterparty.id });
      setErrorIds((previous) => {
        const next = new Set(previous);
        next.delete(counterparty.id);
        return next;
      });
      if (result.enriched) {
        notifySuccess('Контрагент синхронизирован', `Изменено полей: ${result.changes.length}`);
      } else {
        notifySuccess(
          'Синхронизация не требуется',
          result.reason === 'fresh' ? 'Данные обновлялись менее 24 часов назад' : 'Нет данных в DaData',
        );
      }
    } catch (error) {
      setErrorIds((previous) => new Set(previous).add(counterparty.id));
      notifyError('Не удалось синхронизировать контрагента', errorToMessage(error));
    } finally {
      setSyncingId(null);
    }
  };

  const handleBulkSync = async () => {
    const ids = [...selectedIds];
    try {
      const result = await enrichBulkMutation.mutateAsync({
        apply: true,
        ids,
        limit: Math.min(1000, Math.max(1, ids.length)),
      });
      setErrorIds((previous) => {
        const next = new Set(previous);
        for (const id of ids) next.delete(id);
        for (const error of result.errors) next.add(error.id);
        return next;
      });
      setSyncSummary({
        updated: result.applied,
        skipped: result.skipped,
        errors: result.errors.length,
      });
      notifySuccess(
        'Синхронизация завершена',
        `Обновлено: ${result.applied}, пропущено: ${result.skipped}, ошибок: ${result.errors.length}`,
      );
      if (result.errors.length > 0) {
        notifyError('Часть контрагентов не синхронизирована', `Ошибок: ${result.errors.length}`);
      }
      setSelectedIds(new Set());
    } catch (error) {
      notifyError('Не удалось синхронизировать выбранных', errorToMessage(error));
    } finally {
      setSyncConfirmOpen(false);
    }
  };

  const handleBulkAssign = async (responsibleUserId: number | null, isAvailableForAll: boolean) => {
    const result = await assignMutation.mutateAsync({
      ids: [...selectedIds],
      responsibleUserId,
      isAvailableForAll,
    });
    notifySuccess(
      'Ответственный назначен',
      `Обновлено: ${result.updated}${result.failed.length > 0 ? `, ошибок: ${result.failed.length}` : ''}`,
    );
    if (result.failed.length > 0) {
      notifyError('Часть карточек не обновлена', `Ошибок: ${result.failed.length}`);
    }
    setAssignOpen(false);
    setSelectedIds(new Set());
  };

  const handleExport = () => {
    const rows = selectedItems.length > 0 ? selectedItems : filteredSorted;
    const csv = buildCounterpartiesCsv(rows);
    const blob = new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = 'counterparties.csv';
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    URL.revokeObjectURL(url);
    notifySuccess('Экспорт подготовлен', `Строк: ${rows.length}`);
    setExportConfirmOpen(false);
  };

  const responsibleFilterOptions = useMemo(
    () => [
      { value: 'all', content: 'Все ответственные' },
      { value: 'unassigned', content: 'Без ответственного' },
      ...users.map((user) => ({ value: user.userId, content: userDisplayName(user) })),
    ],
    [users],
  );

  const renderRowActions = (counterparty: Counterparty) => {
    const isDuplicate = duplicateMeta.duplicateIds.has(counterparty.id);
    const menuItems: DropdownMenuItem[] = [];
    if (isDuplicate) {
      menuItems.push({
        text: 'Объединить',
        iconStart: <Copy width={16} height={16} aria-hidden />,
        action: () => openMergeForCounterparty(counterparty),
        disabled: !canMerge,
      });
    }
    menuItems.push({
      text: 'Удалить',
      iconStart: <TrashBin width={16} height={16} aria-hidden />,
      action: () => setDeleting(counterparty),
      disabled: !canDelete,
    });

    return (
      <span
        className={styles.actions}
        onClick={(event) => event.stopPropagation()}
        onPointerDown={(event) => event.stopPropagation()}
      >
        <Tooltip content="Открыть">
          <Button
            view="flat"
            size="s"
            aria-label={`Открыть контрагента ${counterparty.name}`}
            qa={`counterparty-open-${counterparty.id}`}
            onClick={() => navigateToCounterparty(counterparty.id)}
          >
            <Icon data={ArrowRight} size={16} aria-hidden />
          </Button>
        </Tooltip>
        <DisabledTooltip disabled={!canUpdate} content="Нет прав на редактирование">
          <Button
            view="flat"
            size="s"
            disabled={!canUpdate}
            aria-label={`Редактировать ${counterparty.name}`}
            qa={`counterparty-edit-${counterparty.id}`}
            onClick={() => setEditingId(counterparty.id)}
          >
            <Icon data={Pencil} size={16} aria-hidden />
          </Button>
        </DisabledTooltip>
        <DisabledTooltip disabled={!canEnrich} content="Нет прав на синхронизацию">
          <Button
            view="flat"
            size="s"
            disabled={!canEnrich || syncingId === counterparty.id}
            loading={syncingId === counterparty.id}
            aria-label={`Синхронизировать ${counterparty.name}`}
            qa={`counterparty-sync-${counterparty.id}`}
            onClick={() => void handleRowSync(counterparty)}
          >
            <Icon data={ArrowRotateRight} size={16} aria-hidden />
          </Button>
        </DisabledTooltip>
        <DropdownMenu
          aria-label={`Действия с контрагентом ${counterparty.name}`}
          icon={<EllipsisVertical width={16} height={16} />}
          size="m"
          items={menuItems}
        />
      </span>
    );
  };

  const columns: Array<TableColumnConfig<Counterparty>> = [
    {
      id: 'select',
      name: () => (
        <Checkbox
          checked={allPageSelected}
          indeterminate={somePageSelected}
          disabled={pageItems.length === 0}
          onUpdate={togglePageSelection}
          aria-label="Выбрать все строки на странице"
          qa="counterparty-select-all"
        />
      ),
      width: 48,
      sticky: 'start',
      template: (counterparty) => (
        <span
          className={styles.selectCell}
          onClick={(event) => event.stopPropagation()}
          onPointerDown={(event) => event.stopPropagation()}
        >
          <Checkbox
            checked={selectedIds.has(counterparty.id)}
            onUpdate={(checked) => toggleRowSelection(counterparty.id, checked)}
            aria-label={`Выбрать ${counterparty.name}`}
            qa={`counterparty-select-${counterparty.id}`}
          />
        </span>
      ),
    },
    {
      id: 'name',
      name: () => <SortableHeader label="Наименование" field="name" sort={filters.sort} order={filters.order as SortOrder} onSort={handleSort} />,
      sticky: 'start',
      template: (counterparty) => {
        const kind = classifyCounterparty(counterparty);
        const statusVisible = counterparty.status !== 'active';
        const statusTheme = counterparty.status === 'liquidating' ? 'warning' : 'danger';
        const isDuplicate = duplicateMeta.duplicateIds.has(counterparty.id);
        return (
          <Flex alignItems="center" gap="2" className={styles.nameCell}>
            <span className={styles.typeIcon} aria-hidden>
              <Icon data={kind === 'individual' ? Person : Briefcase} size={16} />
            </span>
            <Tooltip content={counterparty.name}>
              <span className={styles.name}>{counterparty.name}</span>
            </Tooltip>
            <span onClick={(event) => event.stopPropagation()} onPointerDown={(event) => event.stopPropagation()}>
              <Tooltip content="Скопировать наименование">
                <Button
                  view="flat"
                  size="s"
                  aria-label={`Скопировать наименование ${counterparty.name}`}
                  qa={`counterparty-copy-name-${counterparty.id}`}
                  onClick={() => {
                    void navigator.clipboard.writeText(counterparty.name).then(
                      () => notifySuccess('Скопировано', 'Наименование'),
                      () => notifyError('Не удалось скопировать', 'Наименование'),
                    );
                  }}
                >
                  <Icon data={Copy} size={14} aria-hidden />
                </Button>
              </Tooltip>
            </span>
            {isDuplicate ? (
              <Tooltip content="Найдена похожая карточка — откройте «Дубли и обогащение» или объедините">
                <Label size="s" theme="warning" qa={`counterparty-duplicate-${counterparty.id}`}>
                  Возможный дубль
                </Label>
              </Tooltip>
            ) : null}
            {statusVisible ? (
              <Label size="s" theme={statusTheme}>{counterparty.status === 'liquidating' ? 'Ликвидируется' : counterparty.status === 'liquidated' ? 'Ликвидирован' : 'Банкрот'}</Label>
            ) : null}
          </Flex>
        );
      },
    },
    {
      id: 'kind',
      name: 'Тип / роль',
      width: 170,
      template: (counterparty) => {
        const kind = counterpartyKindMeta(classifyCounterparty(counterparty));
        return (
          <div className={styles.kindCell}>
            <Label size="s" theme={kind.theme}>{kind.label}</Label>
            <Text variant="caption-2" color="secondary">{counterpartyRoleLabel(counterparty)}</Text>
          </div>
        );
      },
    },
  ];

  if (isVisible('inn')) {
    columns.push({
      id: 'inn',
      name: () => <SortableHeader label="ИНН" field="inn" sort={filters.sort} order={filters.order as SortOrder} onSort={handleSort} />,
      width: 160,
      template: (counterparty) => (
        <CopyIconButton
          value={counterparty.inn}
          label="ИНН"
          qa={`counterparty-copy-inn-${counterparty.id}`}
        />
      ),
    });
  }

  if (isVisible('account')) {
    columns.push({
      id: 'account',
      name: 'Счёт',
      width: 210,
      template: (counterparty) =>
        counterparty.accountNumber ? (
          <CopyIconButton
            value={counterparty.accountNumber}
            label="счёт"
            qa={`counterparty-copy-account-${counterparty.id}`}
          />
        ) : (
          <Tooltip content="Нет счёта">
            <Text color="secondary">—</Text>
          </Tooltip>
        ),
    });
  }

  if (isVisible('syncedAt')) {
    columns.push({
      id: 'syncedAt',
      name: () => <SortableHeader label="Синхронизировано" field="syncedAt" sort={filters.sort} order={filters.order as SortOrder} onSort={handleSort} />,
      width: 190,
      template: (counterparty) => {
        if (errorIds.has(counterparty.id)) {
          return (
            <Tooltip content="Ошибка синхронизации. Повторите попытку из действий строки.">
              <Label size="s" theme="danger">Ошибка</Label>
            </Tooltip>
          );
        }
        const syncedAt = syncDateOf(counterparty);
        if (!syncedAt) {
          return <Label size="s" theme="normal">Нет</Label>;
        }
        return (
          <Flex alignItems="center" gap="1" wrap="wrap">
            <Label size="s" theme="success">Да</Label>
            <Tooltip content="Дата синхронизации с DaData">
              <Text variant="caption-2" color="secondary">
                {formatDateRu(syncedAt.slice(0, 10))}
              </Text>
            </Tooltip>
          </Flex>
        );
      },
    });
  }

  if (isVisible('legalEntityId')) {
    columns.push({
      id: 'legalEntityId',
      name: 'Юрлицо',
      template: (counterparty) => (
        <LegalEntityName
          legalEntityId={counterparty.legalEntityId}
          name={
            counterparty.legalEntityId === null
              ? null
              : legalEntityNames.get(counterparty.legalEntityId)
          }
        />
      ),
    });
  }

  if (isVisible('responsible')) {
    columns.push({
      id: 'responsible',
      name: () => <SortableHeader label="Ответственный" field="responsible" sort={filters.sort} order={filters.order as SortOrder} onSort={handleSort} />,
      width: 210,
      template: (counterparty) => {
        if (counterparty.responsibleUserName) {
          return canReadUsers ? (
            <Link href="#/users" onClick={(event) => event.stopPropagation()}>
              {counterparty.responsibleUserName}
            </Link>
          ) : (
            <Text>{counterparty.responsibleUserName}</Text>
          );
        }
        return counterparty.isAvailableForAll ? (
          <Label size="s" theme="info">Доступен для всех</Label>
        ) : (
          <Text color="secondary">Не назначен</Text>
        );
      },
    });
  }

  columns.push({
    id: 'actions',
    name: () => <span className={styles.srOnly}>Действия</span>,
    align: 'end',
    sticky: 'end',
    width: 148,
    template: (counterparty) => renderRowActions(counterparty),
  });

  let content: React.ReactNode;
  if (directoryQuery.isLoading) {
    content = <TableSkeleton rows={6} columns={6} label="Загрузка контрагентов" />;
  } else if (directoryQuery.isError) {
    content = (
      <ErrorState
        message={errorToMessage(directoryQuery.error)}
        onRetry={() => void directoryQuery.refetch()}
      />
    );
  } else if (total === 0) {
    content = (
      <CounterpartiesEmpty
        filtered={hasCounterpartyFilters(filters)}
        onCreate={() => setCreateOpen(true)}
        onReset={resetFilters}
        onDuplicates={() => setDuplicatesOpen(true)}
        canCreate={canCreate}
        canDeduplicate={canDeduplicate}
      />
    );
  } else {
    content = (
      <>
        {isMobile ? (
          <div className={styles.mobileCards} data-qa="counterparties-cards">
            {pageItems.map((counterparty) => {
              const kind = counterpartyKindMeta(classifyCounterparty(counterparty));
              const syncedAt = syncDateOf(counterparty);
              const isDuplicate = duplicateMeta.duplicateIds.has(counterparty.id);
              return (
                <article key={counterparty.id} className={styles.mobileCard} data-qa={`counterparty-card-${counterparty.id}`}>
                  <div className={styles.mobileCardHead}>
                    <Checkbox
                      checked={selectedIds.has(counterparty.id)}
                      onUpdate={(checked) => toggleRowSelection(counterparty.id, checked)}
                      aria-label={`Выбрать ${counterparty.name}`}
                      qa={`counterparty-mobile-select-${counterparty.id}`}
                    />
                    <div className={styles.mobileTitle}>
                      <Text variant="subheader-2">{counterparty.name}</Text>
                      <Flex gap="1" wrap="wrap">
                        <Label size="s" theme={kind.theme}>{kind.label}</Label>
                        <Label size="s" theme="normal">{counterpartyRoleLabel(counterparty)}</Label>
                        {isDuplicate ? <Label size="s" theme="warning">Возможный дубль</Label> : null}
                      </Flex>
                    </div>
                  </div>
                  <div className={styles.mobileMeta}>
                    <div><Text color="secondary" variant="caption-2">ИНН</Text><CopyIconButton value={counterparty.inn} label="ИНН" qa={`counterparty-mobile-copy-inn-${counterparty.id}`} /></div>
                    <div><Text color="secondary" variant="caption-2">Счёт</Text>{counterparty.accountNumber ? <CopyIconButton value={counterparty.accountNumber} label="счёт" qa={`counterparty-mobile-copy-account-${counterparty.id}`} /> : <Text color="secondary">—</Text>}</div>
                    <div><Text color="secondary" variant="caption-2">Синхронизировано</Text>{errorIds.has(counterparty.id) ? <Label size="s" theme="danger">Ошибка</Label> : syncedAt ? <Text>{formatDateRu(syncedAt.slice(0, 10))}</Text> : <Text color="secondary">Нет</Text>}</div>
                    <div><Text color="secondary" variant="caption-2">Ответственный</Text><Text>{counterparty.responsibleUserName ?? (counterparty.isAvailableForAll ? 'Доступен для всех' : 'Не назначен')}</Text></div>
                  </div>
                  <div className={styles.mobileActions}>{renderRowActions(counterparty)}</div>
                </article>
              );
            })}
          </div>
        ) : (
          <div className={styles.tableWrap}>
            <Table
              columns={columns}
              data={pageItems}
              onRowClick={(counterparty) => navigateToCounterparty(counterparty.id)}
              getRowId={(counterparty) => String(counterparty.id)}
              getRowClassNames={(counterparty) => [
                duplicateMeta.duplicateIds.has(counterparty.id) ? styles.duplicateRow : '',
                selectedIds.has(counterparty.id) ? styles.selectedRow : '',
              ].filter(Boolean)}
              width="max"
              qa="counterparties-table"
            />
          </div>
        )}
        <div className={styles.tableFooter}>
          <div className={styles.footerSummary} role="status" aria-live="polite">
            <Text variant="body-2">Найдено: {total}</Text>
            <Text color="secondary" variant="caption-1">
              Показано {start}–{end} из {total}
            </Text>
          </div>
          {total > 0 ? (
            <div className={styles.footerControls}>
              {pages > 1 ? (
                <>
                  <Select
                    label="Строк на странице"
                    width={150}
                    value={[String(filters.perPage)]}
                    options={PAGE_SIZE_OPTIONS.map((value) => ({ value, content: value }))}
                    onUpdate={(values) => {
                      const next = Number(values[0]);
                      if (PAGE_SIZE_OPTIONS.includes(String(next))) {
                        applyFilters({ perPage: next });
                      }
                    }}
                    qa="counterparties-per-page"
                  />
                  <Pagination
                    page={page}
                    pageSize={filters.perPage}
                    total={total}
                    showInput
                    onUpdate={(nextPage) => updateFilters({ page: nextPage })}
                    qa="counterparties-pagination"
                  />
                </>
              ) : null}
            </div>
          ) : null}
        </div>
      </>
    );
  }

  const pageHeader = (
    <PageHeader
      title="Контрагенты"
      subtitle="Справочник контрагентов"
      actions={
        <>
          <DisabledTooltip disabled={!canCreate} content="Нет прав на создание контрагента">
            <Button
              view="action"
              disabled={!canCreate}
              onClick={() => setCreateOpen(true)}
              qa="counterparty-create-button"
            >
              <Icon data={Plus} size={16} aria-hidden />
              Новый контрагент
            </Button>
          </DisabledTooltip>
          <DisabledTooltip disabled={!canDeduplicate} content="Нет прав на поиск дублей и обогащение">
            <Button
              view="outlined"
              disabled={!canDeduplicate}
              onClick={() => setDuplicatesOpen(true)}
              qa="counterparty-duplicates-button"
            >
              <Icon data={Copy} size={16} aria-hidden />
              Дубли и обогащение
              {duplicateMeta.groups.length > 0 ? (
                <Label size="s" theme="warning" qa="counterparty-duplicates-count">
                  {duplicateMeta.groups.length}
                </Label>
              ) : null}
            </Button>
          </DisabledTooltip>
        </>
      }
    />
  );

  return (
    <div className={styles.page}>
      {pageHeader}

      <ContentCard className={styles.filtersCard} ariaLabel="Фильтры контрагентов">
        <div className={styles.filtersHeader}>
          <div className={styles.search}>
            <TextInput
              size="m"
              placeholder="Название, ИНН или счёт"
              value={searchInput}
              onUpdate={setSearchInput}
              hasClear
              startContent={<Icon data={Magnifier} size={16} />}
              aria-label="Поиск по контрагентам"
              qa="counterparty-search"
            />
          </div>
          {!isMobile ? (
            <>
              <Select
                width={170}
                value={[filters.kind]}
                onUpdate={(values) => applyFilters({ kind: values[0] ?? 'all' })}
                options={KIND_OPTIONS}
                aria-label="Тип контрагента"
                qa="counterparty-kind-filter"
              />
              <Select
                width={170}
                value={[filters.role]}
                onUpdate={(values) => applyFilters({ role: values[0] ?? 'all' })}
                options={ROLE_OPTIONS}
                aria-label="Роль контрагента"
                qa="counterparty-role-filter"
              />
              <Select
                width={190}
                value={[filters.sync]}
                onUpdate={(values) => applyFilters({ sync: values[0] ?? 'all' })}
                options={SYNC_OPTIONS}
                aria-label="Статус синхронизации"
                qa="counterparty-sync-filter"
              />
              <Popover
                open={extraFiltersOpen}
                onOpenChange={setExtraFiltersOpen}
                trigger="click"
                placement="bottom-end"
                hasArrow={false}
                content={
                  <div className={styles.filtersPopover} role="dialog" aria-label="Дополнительные фильтры" data-qa="counterparty-extra-filters-popover">
                    <Text variant="subheader-2">Дополнительные фильтры</Text>
                    <Select
                      label="Ответственный"
                      width="max"
                      filterable
                      value={[filters.responsible]}
                      onUpdate={(values) => applyFilters({ responsible: values[0] ?? 'all' })}
                      options={responsibleFilterOptions}
                      qa="counterparty-responsible-filter"
                    />
                    <Select
                      label="Доступность"
                      width="max"
                      value={[filters.availability]}
                      onUpdate={(values) => applyFilters({ availability: values[0] ?? 'all' })}
                      options={AVAILABILITY_OPTIONS}
                      qa="counterparty-availability-filter"
                    />
                  </div>
                }
              >
                <Button view="outlined" size="m" qa="counterparty-extra-filters">
                  <Icon data={Copy} size={16} aria-hidden />
                  Фильтры
                  {extraFiltersCount > 0 ? (
                    <Label size="s" theme="info" qa="counterparty-extra-filters-count">{extraFiltersCount}</Label>
                  ) : null}
                </Button>
              </Popover>
            </>
          ) : (
            <Popover
              open={mobileFiltersOpen}
              onOpenChange={setMobileFiltersOpen}
              trigger="click"
              placement="bottom-start"
              hasArrow={false}
              content={
                <div className={styles.filtersPopover} role="dialog" aria-label="Фильтры контрагентов" data-qa="counterparty-mobile-filters-popover">
                  <Text variant="subheader-2">Фильтры</Text>
                  <Select width="max" value={[filters.kind]} onUpdate={(values) => applyFilters({ kind: values[0] ?? 'all' })} options={KIND_OPTIONS} aria-label="Тип контрагента" qa="counterparty-mobile-kind-filter" />
                  <Select width="max" value={[filters.role]} onUpdate={(values) => applyFilters({ role: values[0] ?? 'all' })} options={ROLE_OPTIONS} aria-label="Роль контрагента" qa="counterparty-mobile-role-filter" />
                  <Select width="max" value={[filters.sync]} onUpdate={(values) => applyFilters({ sync: values[0] ?? 'all' })} options={SYNC_OPTIONS} aria-label="Статус синхронизации" qa="counterparty-mobile-sync-filter" />
                  <Select label="Ответственный" width="max" filterable value={[filters.responsible]} onUpdate={(values) => applyFilters({ responsible: values[0] ?? 'all' })} options={responsibleFilterOptions} qa="counterparty-mobile-responsible-filter" />
                  <Select label="Доступность" width="max" value={[filters.availability]} onUpdate={(values) => applyFilters({ availability: values[0] ?? 'all' })} options={AVAILABILITY_OPTIONS} qa="counterparty-mobile-availability-filter" />
                  <Button view="outlined" size="m" disabled={activeFiltersCount === 0} onClick={() => { resetFilters(); setMobileFiltersOpen(false); }} qa="counterparty-mobile-reset-filters">
                    Сбросить фильтры
                  </Button>
                </div>
              }
            >
              <Button view="outlined" size="m" qa="counterparty-mobile-filters">
                Фильтры
                {activeFiltersCount > 0 ? <Label size="s" theme="info">{activeFiltersCount}</Label> : null}
              </Button>
            </Popover>
          )}
        </div>
        {!isMobile ? (
          <div className={styles.filtersFooter}>
            <Text color="secondary" variant="caption-1" qa="counterparty-active-filters-count">
              Активно фильтров: {activeFiltersCount}
            </Text>
            <Button
              view="flat"
              size="s"
              disabled={activeFiltersCount === 0}
              onClick={resetFilters}
              qa="counterparty-reset-filters"
            >
              Сбросить фильтры
            </Button>
            <ColumnsSettingsPopover
              columns={COUNTERPARTY_COLUMN_OPTIONS}
              visibleColumns={visibleColumns}
              onChange={setVisibleColumns}
              onReset={resetColumns}
              qa="counterparties-columns-settings"
            />
          </div>
        ) : null}
      </ContentCard>

      {selectedIds.size > 0 ? (
        <div className={styles.bulkBar} role="region" aria-label="Массовые действия" data-qa="counterparties-bulk-bar">
          <Text variant="subheader-2">Выбрано: {selectedIds.size}</Text>
          <div className={styles.bulkActions}>
            <DisabledTooltip disabled={!canUpdate} content="Нет прав на изменение контрагентов">
              <Button view="outlined" size="m" disabled={!canUpdate} onClick={() => setAssignOpen(true)} qa="counterparties-bulk-assign">
                Назначить ответственного
              </Button>
            </DisabledTooltip>
            <DisabledTooltip disabled={!canEnrichBulk} content="Нет прав на массовую синхронизацию">
              <Button view="outlined" size="m" disabled={!canEnrichBulk} onClick={() => setSyncConfirmOpen(true)} qa="counterparties-bulk-sync">
                Синхронизировать
              </Button>
            </DisabledTooltip>
            <Button view="outlined" size="m" onClick={() => setExportConfirmOpen(true)} qa="counterparties-bulk-export">
              Экспорт
            </Button>
            <DisabledTooltip
              disabled={!canMerge || selectedMergeGroup === null}
              content={selectedMergeGroup === null ? 'Выберите карточки из одной группы дублей' : 'Нет прав на объединение'}
            >
              <Button
                view="outlined"
                size="m"
                disabled={!canMerge || selectedMergeGroup === null}
                onClick={openMergeForSelection}
                qa="counterparties-bulk-merge"
              >
                Объединить
              </Button>
            </DisabledTooltip>
            <Button view="flat" size="m" onClick={() => setSelectedIds(new Set())} qa="counterparties-bulk-clear">
              Снять выбор
            </Button>
          </div>
        </div>
      ) : null}

      {syncSummary ? (
        <div className={styles.syncSummary} role="status" aria-live="polite" data-qa="counterparties-sync-summary">
          <Text variant="body-2">
            Синхронизация завершена: обновлено {syncSummary.updated}, пропущено {syncSummary.skipped}, ошибок {syncSummary.errors}
          </Text>
          <Button view="flat" size="s" onClick={() => setSyncSummary(null)} qa="counterparties-sync-summary-close">Скрыть</Button>
        </div>
      ) : null}

      <ContentCard className={styles.tableCard} ariaLabel="Список контрагентов">
        {content}
      </ContentCard>

      <CounterpartyFormModal key={legalEntityId ?? 'all'} open={createOpen} onClose={() => setCreateOpen(false)} />
      {duplicatesOpen ? <CounterpartyDuplicatesDialog open onClose={() => setDuplicatesOpen(false)} /> : null}
      {editingQuery.data ? (
        <CounterpartyEditDialog
          open={editingId !== null}
          counterparty={editingQuery.data}
          onClose={() => setEditingId(null)}
        />
      ) : null}
      {mergeItems.length > 0 ? (
        <CounterpartyMergeDialog
          open
          items={mergeItems}
          suggestedCanonicalId={mergeSuggestedId}
          onClose={() => { setMergeItems([]); setMergeSuggestedId(undefined); }}
        />
      ) : null}
      {assignOpen ? (
        <CounterpartyBulkAssignDialog
          open
          selectedCount={selectedIds.size}
          users={users}
          loading={assignMutation.isPending}
          onClose={() => setAssignOpen(false)}
          onConfirm={handleBulkAssign}
        />
      ) : null}
      <ConfirmDialog
        open={deleting !== null}
        title="Удалить контрагента?"
        message={<>Карточка «{deleting?.name ?? ''}» будет убрана из справочника.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => void handleDelete()}
        onClose={() => setDeleting(null)}
      />
      <ConfirmDialog
        open={syncConfirmOpen}
        title="Синхронизировать выбранных?"
        message={<>Будет запущена синхронизация контрагентов: {selectedIds.size}. Это может занять некоторое время.</>}
        confirmLabel="Синхронизировать"
        loading={enrichBulkMutation.isPending}
        onConfirm={() => void handleBulkSync()}
        onClose={() => setSyncConfirmOpen(false)}
      />
      <ConfirmDialog
        open={exportConfirmOpen}
        title="Экспортировать контрагентов?"
        message={<>Будет сформирован CSV для {selectedItems.length > 0 ? selectedItems.length : filteredSorted.length} записей.</>}
        confirmLabel="Экспортировать"
        onConfirm={handleExport}
        onClose={() => setExportConfirmOpen(false)}
      />
    </div>
  );
}
