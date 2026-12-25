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

import { useCallback, useEffect, useMemo, useState } from 'react';
import { Alert, Button, DropdownMenu, Label, Pagination, Popover, Select, Switch, Table, Text, TextInput, Tooltip } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import {
  ArrowDown,
  ArrowRotateLeft,
  ArrowUp,
  CircleInfo,
  EllipsisVertical,
  Funnel,
  Gear,
  Magnifier,
  Puzzle,
  Xmark,
} from '@gravity-ui/icons';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import { useHashFilters } from '../../../shared/lib/use-hash-filters';
import { ConfirmDialog, EmptyState, ErrorState } from '../../../shared/ui';
import { useModulesQuery, useUpdateModuleMutation } from '../api/modules-api';
import type { ModuleDefinition } from '../../../entities/module';
import styles from './modules-settings-tab.module.css';

const PAGE_SIZE = 25;

type StatusFilter = 'all' | 'enabled' | 'disabled';
type SortField = 'title' | 'group' | 'enabled';
type SortOrder = 'asc' | 'desc';

interface ModuleFilters {
  tab: string;
  q: string;
  group: string;
  status: StatusFilter;
  sort: SortField;
  order: SortOrder;
  page: number;
}

const DEFAULT_FILTERS: ModuleFilters = {
  tab: '',
  q: '',
  group: 'all',
  status: 'all',
  sort: 'group',
  order: 'asc',
  page: 1,
};

const MODULE_SETTINGS_TAB: Record<string, string> = {
  bank: 'bank',
  bot: 'bots',
  crm: 'crm',
  onec: 'onec',
  dadata: 'dadata',
  'document-template': 'templates',
  currency: 'currency',
};

function parseModuleFilters(params: URLSearchParams): ModuleFilters {
  const status = params.get('status');
  const sort = params.get('sort');
  const order = params.get('order');
  const page = Number(params.get('page'));

  return {
    tab: 'modules',
    q: params.get('q') ?? '',
    group: params.get('group') || 'all',
    status: status === 'enabled' || status === 'disabled' ? status : 'all',
    sort: sort === 'title' || sort === 'enabled' ? sort : 'group',
    order: order === 'desc' ? 'desc' : 'asc',
    page: Number.isInteger(page) && page > 0 ? page : 1,
  };
}

type ModuleTableRow =
  | { kind: 'module'; module: ModuleDefinition }
  | { kind: 'group'; id: string; group: string };

function sortModules(modules: ModuleDefinition[], field: SortField, order: SortOrder): ModuleDefinition[] {
  const direction = order === 'asc' ? 1 : -1;

  return [...modules].sort((left, right) => {
    if (field === 'group') {
      const byGroup = left.group.localeCompare(right.group, 'ru');
      if (byGroup !== 0) return byGroup * direction;
    }
    if (field === 'enabled') {
      const byState = Number(left.enabled) - Number(right.enabled);
      if (byState !== 0) return byState * direction;
    }
    return left.title.localeCompare(right.title, 'ru') * direction;
  });
}

function buildRows(items: ModuleDefinition[], groupHeaders: boolean): ModuleTableRow[] {
  const rows: ModuleTableRow[] = [];
  let currentGroup: string | null = null;

  for (const moduleItem of items) {
    if (groupHeaders && moduleItem.group !== currentGroup) {
      currentGroup = moduleItem.group;
      rows.push({ kind: 'group', id: `group-${moduleItem.group}`, group: moduleItem.group });
    }
    rows.push({ kind: 'module', module: moduleItem });
  }

  return rows;
}

function settingsHash(tab: string): string {
  return `#/settings?tab=${encodeURIComponent(tab)}`;
}

function openSettingsTab(tab: string): void {
  if (typeof window === 'undefined') return;
  const next = settingsHash(tab);
  if (window.location.hash !== next) window.location.hash = next;
}

function SortableHeader({
  label,
  field,
  sort,
  order,
  onSort,
}: {
  label: string;
  field: SortField;
  sort: SortField;
  order: SortOrder;
  onSort: (field: SortField) => void;
}) {
  const active = sort === field;
  const direction = active ? (order === 'asc' ? 'по возрастанию' : 'по убыванию') : 'не выбрана';

  return (
    <button
      type="button"
      className={styles.sortButton}
      onClick={() => onSort(field)}
      aria-label={`${label}: сортировка ${direction}`}
    >
      <span>{label}</span>
      {active &&
        (order === 'asc' ? (
          <ArrowUp width={14} height={14} aria-hidden />
        ) : (
          <ArrowDown width={14} height={14} aria-hidden />
        ))}
    </button>
  );
}

function ModuleIdentity({ module, onDetails }: { module: ModuleDefinition; onDetails: () => void }) {
  return (
    <div className={styles.moduleCell}>
      <Puzzle width={18} height={18} aria-hidden className={styles.moduleIcon} />
      <div className={styles.moduleText}>
        <button type="button" className={styles.titleButton} onClick={onDetails}>
          <Text variant="body-2" as="span">
            {module.title}
          </Text>
          {module.core && (
            <Label theme="utility" size="xs">
              ядро
            </Label>
          )}
          {module.package && (
            <Label theme="info" size="xs">
              пакет
            </Label>
          )}
        </button>
        <Text variant="caption-2" color="secondary">
          {module.key}
        </Text>
      </div>
    </div>
  );
}

function StatusControl({
  module,
  busy,
  locked,
  onToggle,
  qa,
}: {
  module: ModuleDefinition;
  busy: boolean;
  locked: boolean;
  onToggle: (enabled: boolean) => void;
  qa: string;
}) {
  const control = (
    <Switch
      checked={module.enabled}
      loading={busy}
      disabled={module.core || locked}
      onUpdate={onToggle}
      content={module.enabled ? 'Включён' : 'Выключен'}
      qa={qa}
    />
  );

  if (!module.core) return control;

  return (
    <Tooltip content="Ядро отключить нельзя" placement="top">
      <span className={styles.tooltipTarget} tabIndex={0}>
        {control}
      </span>
    </Tooltip>
  );
}

function ActionsMenu({
  module,
  onDetails,
}: {
  module: ModuleDefinition;
  onDetails: () => void;
}) {
  const tab = MODULE_SETTINGS_TAB[module.key];
  const items = [
    ...(tab
      ? [
          {
            text: 'Настройки модуля',
            action: () => openSettingsTab(tab),
            iconStart: <Gear width={16} height={16} aria-hidden />,
            qa: `module-settings-${module.key}`,
          },
        ]
      : []),
    {
      text: 'Подробнее',
      action: onDetails,
      iconStart: <CircleInfo width={16} height={16} aria-hidden />,
      qa: `module-details-${module.key}`,
    },
  ];

  return (
    <DropdownMenu
      items={items}
      icon={<EllipsisVertical width={16} height={16} aria-hidden />}
      aria-label={`Действия с модулем «${module.title}»`}
      defaultSwitcherProps={{ qa: `module-actions-${module.key}` }}
    />
  );
}

export function ModulesSettingsTab() {
  const modulesQuery = useModulesQuery();
  const updateMutation = useUpdateModuleMutation();
  const [filters, updateFilters] = useHashFilters(DEFAULT_FILTERS, parseModuleFilters);
  const [pendingKey, setPendingKey] = useState<string | null>(null);
  const [confirmModule, setConfirmModule] = useState<ModuleDefinition | null>(null);
  const [detailsModule, setDetailsModule] = useState<ModuleDefinition | null>(null);
  const [mobileFiltersOpen, setMobileFiltersOpen] = useState(false);

  const modules = useMemo(() => modulesQuery.data ?? [], [modulesQuery.data]);

  const groups = useMemo(
    () =>
      [...new Set(modules.map((moduleItem) => moduleItem.group))].sort((left, right) =>
        left.localeCompare(right, 'ru'),
      ),
    [modules],
  );

  const filteredModules = useMemo(() => {
    const term = filters.q.trim().toLocaleLowerCase('ru');

    const result = modules.filter((moduleItem) => {
      if (filters.group !== 'all' && moduleItem.group !== filters.group) return false;
      if (filters.status === 'enabled' && !moduleItem.enabled) return false;
      if (filters.status === 'disabled' && moduleItem.enabled) return false;
      if (term === '') return true;

      return (
        moduleItem.title.toLocaleLowerCase('ru').includes(term) ||
        moduleItem.description.toLocaleLowerCase('ru').includes(term) ||
        moduleItem.key.toLocaleLowerCase('ru').includes(term)
      );
    });

    return sortModules(result, filters.sort, filters.order);
  }, [filters.group, filters.order, filters.q, filters.sort, filters.status, modules]);

  const totalPages = Math.max(1, Math.ceil(filteredModules.length / PAGE_SIZE));
  const currentPage = Math.min(filters.page, totalPages);
  const visibleModules = filteredModules.slice((currentPage - 1) * PAGE_SIZE, currentPage * PAGE_SIZE);
  const groupHeaders = filters.sort === 'group';
  const rows = buildRows(visibleModules, groupHeaders);

  useEffect(() => {
    if (filters.page !== currentPage) updateFilters({ page: currentPage });
  }, [currentPage, filters.page, updateFilters]);

  const hasFilters = filters.q.trim() !== '' || filters.group !== 'all' || filters.status !== 'all';

  const resetFilters = useCallback(() => {
    updateFilters({ q: '', group: 'all', status: 'all', page: 1 });
  }, [updateFilters]);

  const changeSort = (field: SortField) => {
    const order: SortOrder =
      filters.sort === field && filters.order === 'asc' ? 'desc' : 'asc';
    updateFilters({ sort: field, order, page: 1 });
  };

  const applyToggle = (module: ModuleDefinition, enabled: boolean) => {
    setPendingKey(module.key);
    updateMutation.mutate(
      { key: module.key, enabled },
      {
        onSuccess: () => {
          notifySuccess(enabled ? 'Модуль включён' : 'Модуль отключён', module.title);
        },
        onError: (error) => {
          const message = error instanceof Error ? error.message : 'Не удалось изменить модуль';
          notifyError('Ошибка', message);
        },
        onSettled: () => {
          setPendingKey(null);
          setConfirmModule(null);
        },
      },
    );
  };

  const requestToggle = (module: ModuleDefinition, enabled: boolean) => {
    if (enabled) {
      applyToggle(module, true);
      return;
    }
    setConfirmModule(module);
  };

  if (modulesQuery.isLoading) {
    return <ModuleTableSkeleton />;
  }

  if (modulesQuery.isError) {
    return (
      <ErrorState
        message="Не удалось загрузить список модулей."
        onRetry={() => void modulesQuery.refetch()}
      />
    );
  }

  const columns: TableColumnConfig<ModuleTableRow>[] = [
    {
      id: 'module',
      primary: true,
      width: 300,
      name: () => (
        <SortableHeader
          label="Модуль"
          field="title"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      template: (row) => {
        if (row.kind === 'group') {
          return <Text variant="subheader-2">{row.group}</Text>;
        }
        return <ModuleIdentity module={row.module} onDetails={() => setDetailsModule(row.module)} />;
      },
    },
    {
      id: 'description',
      name: 'Описание',
      template: (row) => {
        if (row.kind === 'group') return null;
        return (
          <Tooltip content={row.module.description} placement="top">
            <span className={styles.descriptionText} tabIndex={0}>
              {row.module.description}
            </span>
          </Tooltip>
        );
      },
    },
    {
      id: 'group',
      width: 160,
      name: () => (
        <SortableHeader
          label="Группа"
          field="group"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      template: (row) =>
        row.kind === 'group' ? null : (
          <Label theme="normal" size="xs">
            {row.module.group}
          </Label>
        ),
    },
    {
      id: 'status',
      width: 190,
      align: 'center',
      name: () => (
        <SortableHeader
          label="Статус"
          field="enabled"
          sort={filters.sort}
          order={filters.order}
          onSort={changeSort}
        />
      ),
      template: (row) =>
        row.kind === 'group' ? null : (
          <StatusControl
            module={row.module}
            busy={pendingKey === row.module.key}
            locked={pendingKey !== null}
            onToggle={(enabled) => requestToggle(row.module, enabled)}
            qa={`module-toggle-${row.module.key}`}
          />
        ),
    },
    {
      id: 'actions',
      name: 'Действия',
      width: 76,
      align: 'end',
      template: (row) =>
        row.kind === 'group' ? null : (
          <ActionsMenu module={row.module} onDetails={() => setDetailsModule(row.module)} />
        ),
    },
  ];

  const filtersContent = (
    <div className={styles.filterFields}>
      <Select
        label="Группа"
        width={220}
        value={[filters.group]}
        options={[
          { value: 'all', content: 'Все группы' },
          ...groups.map((group) => ({ value: group, content: group })),
        ]}
        onUpdate={(values) => updateFilters({ group: values[0] ?? 'all', page: 1 })}
        qa="module-group-filter"
      />
      <Select
        label="Статус"
        width={190}
        value={[filters.status]}
        options={[
          { value: 'all', content: 'Все статусы' },
          { value: 'enabled', content: 'Включённые' },
          { value: 'disabled', content: 'Выключенные' },
        ]}
        onUpdate={(values) => {
          const value = values[0];
          if (value === 'all' || value === 'enabled' || value === 'disabled') {
            updateFilters({ status: value, page: 1 });
          }
        }}
        qa="module-status-filter"
      />
      <Button
        view="flat"
        onClick={resetFilters}
        disabled={!hasFilters}
        qa="module-reset-filters"
      >
        <ArrowRotateLeft width={16} height={16} aria-hidden />
        Сбросить фильтры
      </Button>
    </div>
  );

  return (
    <div className={styles.tab}>
      <Text variant="body-1" color="secondary">
        Отключённые модули скрывают свои разделы в меню и возвращают 404 на API-запросах.
        Данные сохраняются — модуль можно включить обратно.
      </Text>

      <div className={styles.toolbar}>
        <div className={styles.searchField}>
          <TextInput
            aria-label="Поиск модулей"
            value={filters.q}
            onUpdate={(value) => updateFilters({ q: value, page: 1 })}
            placeholder="Поиск по названию, коду или описанию"
            startContent={<Magnifier width={16} height={16} aria-hidden />}
            hasClear
            qa="module-search"
          />
        </div>
        <div className={styles.filtersDesktop}>{filtersContent}</div>
        <div className={styles.filtersMobile}>
          <Popover
            open={mobileFiltersOpen}
            onOpenChange={setMobileFiltersOpen}
            trigger="click"
            content={<div className={styles.popoverContent}>{filtersContent}</div>}
          >
            <Button view="outlined" qa="module-filters-open">
              <Funnel width={16} height={16} aria-hidden />
              Фильтры
            </Button>
          </Popover>
          <Button
            view="flat"
            onClick={resetFilters}
            disabled={!hasFilters}
            qa="module-reset-filters-mobile"
          >
            <ArrowRotateLeft width={16} height={16} aria-hidden />
            Сбросить
          </Button>
        </div>
        <div className={styles.summary}>
          <span aria-live="polite">
            <Text variant="body-2" as="span">
              Найдено: {filteredModules.length}
            </Text>
          </span>
          {filteredModules.length > PAGE_SIZE && (
            <Text variant="body-1" color="secondary">
              Страница {currentPage} из {totalPages}
            </Text>
          )}
        </div>
      </div>

      {hasFilters && (
        <div className={styles.chips} aria-label="Активные фильтры">
          {filters.q.trim() !== '' && (
            <span className={styles.chip}>
              <Text variant="caption-2">Поиск: {filters.q}</Text>
              <Button
                view="flat"
                size="s"
                aria-label="Убрать фильтр поиска"
                onClick={() => updateFilters({ q: '', page: 1 })}
              >
                <Xmark width={14} height={14} aria-hidden />
              </Button>
            </span>
          )}
          {filters.group !== 'all' && (
            <span className={styles.chip}>
              <Text variant="caption-2">Группа: {filters.group}</Text>
              <Button
                view="flat"
                size="s"
                aria-label="Убрать фильтр группы"
                onClick={() => updateFilters({ group: 'all', page: 1 })}
              >
                <Xmark width={14} height={14} aria-hidden />
              </Button>
            </span>
          )}
          {filters.status !== 'all' && (
            <span className={styles.chip}>
              <Text variant="caption-2">
                Статус: {filters.status === 'enabled' ? 'включённые' : 'выключенные'}
              </Text>
              <Button
                view="flat"
                size="s"
                aria-label="Убрать фильтр статуса"
                onClick={() => updateFilters({ status: 'all', page: 1 })}
              >
                <Xmark width={14} height={14} aria-hidden />
              </Button>
            </span>
          )}
        </div>
      )}

      {filteredModules.length === 0 ? (
        <EmptyState
          title="Модули не найдены"
          description="Измените поиск или сбросьте фильтры."
          icon={<Puzzle width={40} height={40} aria-hidden />}
          action={
            <Button view="outlined" onClick={resetFilters}>
              Сбросить фильтры
            </Button>
          }
        />
      ) : (
        <>
          <div className={styles.tableWrapper}>
            <Table
              data={rows}
              columns={columns}
              verticalAlign="middle"
              className={styles.table}
              getRowDescriptor={(row) =>
                row.kind === 'group'
                  ? { id: row.id, interactive: false, classNames: [styles.groupRow] }
                  : {
                      id: `module-${row.module.key}`,
                      interactive: true,
                      classNames: [styles.moduleRow],
                    }
              }
              qa="modules-table"
            />
          </div>

          <div className={styles.cards} aria-label="Модули">
            {rows.map((row) =>
              row.kind === 'group' ? (
                <Text key={row.id} variant="subheader-2" className={styles.cardGroup}>
                  {row.group}
                </Text>
              ) : (
                <article key={row.module.key} className={styles.card}>
                  <div className={styles.cardHeader}>
                    <ModuleIdentity
                      module={row.module}
                      onDetails={() => setDetailsModule(row.module)}
                    />
                    <ActionsMenu
                      module={row.module}
                      onDetails={() => setDetailsModule(row.module)}
                    />
                  </div>
                  <Text variant="body-1" color="secondary" className={styles.cardDescription}>
                    {row.module.description}
                  </Text>
                  <div className={styles.cardFooter}>
                    <Label theme="normal" size="xs">
                      {row.module.group}
                    </Label>
                    <StatusControl
                      module={row.module}
                      busy={pendingKey === row.module.key}
                      locked={pendingKey !== null}
                      onToggle={(enabled) => requestToggle(row.module, enabled)}
                      qa={`module-toggle-card-${row.module.key}`}
                    />
                  </div>
                </article>
              ),
            )}
          </div>

          {filteredModules.length > PAGE_SIZE && (
            <div className={styles.pagination}>
              <Pagination
                page={currentPage}
                pageSize={PAGE_SIZE}
                total={filteredModules.length}
                onUpdate={(page) => updateFilters({ page })}
                qa="modules-pagination"
              />
            </div>
          )}
        </>
      )}

      <ConfirmDialog
        open={confirmModule !== null}
        title={confirmModule ? `Отключить модуль «${confirmModule.title}»?` : 'Отключить модуль?'}
        message={
          <div className={styles.confirmBody}>
            <Text variant="body-1">
              Разделы модуля исчезнут из меню, а API-запросы начнут возвращать 404.
            </Text>
            <Text variant="body-1" color="secondary">
              Данные не удаляются. Модуль можно включить обратно в любой момент.
            </Text>
          </div>
        }
        confirmLabel="Отключить модуль"
        danger
        loading={confirmModule !== null && pendingKey === confirmModule.key}
        onConfirm={() => {
          if (confirmModule) applyToggle(confirmModule, false);
        }}
        onClose={() => {
          if (pendingKey === null) setConfirmModule(null);
        }}
      />

      <Dialog
        open={detailsModule !== null}
        onClose={() => setDetailsModule(null)}
        qa="module-details-dialog"
        aria-labelledby="module-details-title"
      >
        <Dialog.Header
          id="module-details-title"
          caption={detailsModule ? detailsModule.title : 'Модуль'}
        />
        <Dialog.Body>
          {detailsModule && (
            <div className={styles.detailsBody}>
              <div className={styles.detailsMeta}>
                <Label theme="normal" size="xs">
                  {detailsModule.group}
                </Label>
                <Label theme={detailsModule.enabled ? 'success' : 'unknown'} size="xs">
                  {detailsModule.enabled ? 'Включён' : 'Выключен'}
                </Label>
                {detailsModule.core && (
                  <Label theme="utility" size="xs">
                    ядро
                  </Label>
                )}
              </div>
              <Text variant="body-1">{detailsModule.description}</Text>
              <div className={styles.detailsRow}>
                <Text variant="body-2">Код модуля</Text>
                <Text variant="code-inline-2">{detailsModule.key}</Text>
              </div>
              {detailsModule.package && (
                <>
                  <div className={styles.detailsRow}>
                    <Text variant="body-2">Пакет</Text>
                    <Text variant="body-1">
                      {detailsModule.package.name}
                      {detailsModule.package.version
                        ? ` · ${detailsModule.package.version}`
                        : ''}
                    </Text>
                  </div>
                  {detailsModule.package.ref && (
                    <div className={styles.detailsRow}>
                      <Text variant="body-2">Ревизия</Text>
                      <Text variant="code-inline-2">{detailsModule.package.ref}</Text>
                    </div>
                  )}
                  {detailsModule.package.frontendPackage && (
                    <div className={styles.detailsRow}>
                      <Text variant="body-2">Frontend-пакет</Text>
                      <Text variant="code-inline-2">
                        {detailsModule.package.frontendPackage}
                      </Text>
                    </div>
                  )}
                  {detailsModule.package.frontendPath && (
                    <div className={styles.detailsRow}>
                      <Text variant="body-2">Каталог frontend</Text>
                      <Text variant="code-inline-2">{detailsModule.package.frontendPath}</Text>
                    </div>
                  )}
                  {detailsModule.package.migrations && (
                    <div className={styles.detailsRow}>
                      <Text variant="body-2">Миграции</Text>
                      <Text variant="code-inline-2">{detailsModule.package.migrations}</Text>
                    </div>
                  )}
                  {detailsModule.package.slots.length > 0 && (
                    <div className={styles.detailsRow}>
                      <Text variant="body-2">Слоты</Text>
                      <div className={styles.dependencyList}>
                        {detailsModule.package.slots.map((slot) => (
                          <Label key={slot} theme="normal" size="xs">
                            {slot}
                          </Label>
                        ))}
                      </div>
                    </div>
                  )}
                </>
              )}
              <Alert
                theme="info"
                view="filled"
                title="Включение и пакеты"
                qa="module-runtime-note"
                message={
                  <Text variant="body-1">
                    Переключатель скрывает маршруты и разделы модуля, но не удаляет код.
                    Установка или удаление build-time пакета выполняются сборкой нового образа
                    и повторным деплоем. Данные в базе сохраняются.
                  </Text>
                }
              />
              <div className={styles.detailsRow}>
                <Text variant="body-2">Обязательные зависимости</Text>
                <div className={styles.dependencyList}>
                  {detailsModule.hardDeps.length === 0 ? (
                    <Text variant="body-1" color="secondary">
                      Нет
                    </Text>
                  ) : (
                    detailsModule.hardDeps.map((key) => (
                      <Label key={key} theme="warning" size="xs">
                        {modules.find((moduleItem) => moduleItem.key === key)?.title ?? key}
                      </Label>
                    ))
                  )}
                </div>
              </div>
              <div className={styles.detailsRow}>
                <Text variant="body-2">Мягкие зависимости</Text>
                <div className={styles.dependencyList}>
                  {detailsModule.softDeps.length === 0 ? (
                    <Text variant="body-1" color="secondary">
                      Нет
                    </Text>
                  ) : (
                    detailsModule.softDeps.map((key) => (
                      <Label key={key} theme="normal" size="xs">
                        {modules.find((moduleItem) => moduleItem.key === key)?.title ?? key}
                      </Label>
                    ))
                  )}
                </div>
              </div>
            </div>
          )}
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setDetailsModule(null)}
          textButtonCancel="Закрыть"
          renderButtons={(apply, cancel) => cancel}
        />
      </Dialog>
    </div>
  );
}

function ModuleTableSkeleton() {
  const rows = Array.from({ length: 6 }, (_, index) => ({ id: index }));
  const columns: TableColumnConfig<{ id: number }>[] = [
    {
      id: 'module',
      name: 'Модуль',
      template: () => <div className={styles.skeletonModule} />,
    },
    {
      id: 'description',
      name: 'Описание',
      template: () => <div className={styles.skeletonLine} />,
    },
    {
      id: 'group',
      name: 'Группа',
      template: () => <div className={styles.skeletonShort} />,
    },
    {
      id: 'status',
      name: 'Статус',
      template: () => <div className={styles.skeletonShort} />,
    },
    {
      id: 'actions',
      name: '',
      template: () => <div className={styles.skeletonIcon} />,
    },
  ];

  return (
    <div className={styles.tab} role="status" aria-label="Загрузка модулей">
      <div className={styles.skeletonToolbar}>
        <div className={styles.skeletonSearch} />
        <div className={styles.skeletonShort} />
        <div className={styles.skeletonShort} />
      </div>
      <Table
        data={rows}
        columns={columns}
        verticalAlign="middle"
        className={styles.table}
        getRowDescriptor={(row) => ({ id: `skeleton-${row.id}` })}
      />
    </div>
  );
}
