'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useCallback, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import {
  Button,
  Icon,
  Select,
  Skeleton,
  TextInput,
} from '@gravity-ui/uikit';
import { Plus, Sparkles } from '@gravity-ui/icons';
import {
  type AutomationRule,
  type AutomationRuleFilters,
  automationAllEvents,
  automationEventLabel,
  automationEventsForEntity,
} from '@/finik/entities/crm-automation';
import { navigateToAutomationRule, navigateToNewAutomationRule } from '@/finik/app/router';
import { errorToMessage } from '@/finik/shared/lib/form';
import { hasPermission, PERMISSIONS } from '@/finik/shared/lib/permissions';
import { notifyError, notifySuccess } from '@/finik/shared/lib/toasts';
import { useMediaQuery } from '@/finik/shared/lib/use-media-query';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  EmptyState,
  ErrorState,
  FilterBar,
  PageHeader,
} from '@/finik/shared/ui';
import { useUsersQuery } from '@/finik/features/auth/api/auth-api';
import { useAuthStore } from '@/finik/features/auth/model/auth-store';
import {
  useAutomationMetaQuery,
  useAutomationRulesQuery,
  useDeleteAutomationRuleMutation,
  useDuplicateAutomationRuleMutation,
  useReorderAutomationRulesMutation,
  useSetAutomationRuleActiveMutation,
} from '../api/crm-automation-api';
import {
  AUTOMATION_RULES_COMPACT_MEDIA,
  automationSummaryItems,
  buildRulesSummary,
  summaryItemText,
  summaryItemTooltip,
  type AutomationTab,
} from '../lib/rules-list-view';
import { useAutomationListState } from '../lib/use-automation-list-state';
import { AutomationLogsTable } from '../ui/automation-logs';
import { AutomationRulesList, type RuleActionPermissions } from '../ui/rules-list';
import { RuleDryRunDrawer } from '../ui/rule-dry-run-drawer';
import { RunAutomationRuleDialog } from '../ui/run-rule-dialog';
import { AutomationTemplatesDialog } from '../ui/templates-dialog';
import styles from '../ui/crm-automation.module.css';

const TAB_ITEMS: Array<{ id: AutomationTab; label: string }> = [
  { id: 'rules', label: 'Правила' },
  { id: 'logs', label: 'Журнал срабатываний' },
];

function RulesLoading({ compact }: { compact: boolean }) {
  const rows = [0, 1, 2, 3, 4];
  if (compact) {
    return (
      <div
        className={styles.rulesSkeleton}
        role="status"
        aria-busy="true"
        aria-label="Загрузка правил"
        data-qa="automation-rules-loading"
      >
        {rows.map((row) => (
          <div key={row} className={styles.skeletonCard} aria-hidden>
            <Skeleton width={140} height={20} />
            <Skeleton width="70%" height={22} />
            <Skeleton width="50%" height={20} />
            <Skeleton width="85%" height={18} />
          </div>
        ))}
        <span className={styles.srOnly}>Загрузка правил</span>
      </div>
    );
  }

  return (
    <div
      className={styles.rulesSkeleton}
      role="status"
      aria-busy="true"
      aria-label="Загрузка правил"
      data-qa="automation-rules-loading"
    >
      {rows.map((row) => (
        <div key={row} className={styles.skeletonRow} aria-hidden>
          <Skeleton width={44} height={24} />
          <Skeleton width="80%" height={22} />
          <Skeleton width="70%" height={22} />
          <Skeleton width="80%" height={22} />
          <Skeleton width="90%" height={22} />
          <Skeleton width="65%" height={22} />
        </div>
      ))}
      <span className={styles.srOnly}>Загрузка правил</span>
    </div>
  );
}

/** Список правил автоматизации CRM + журнал срабатываний. */
export function CrmAutomationPage() {
  const metaQuery = useAutomationMetaQuery();
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);
  const currentUserId = useAuthStore((state) => state.userId);
  const canViewUsers = useAuthStore((state) => state.grants.users === true);
  const subject = useMemo(() => ({ roles, permissions }), [roles, permissions]);

  const canCreate = hasPermission(subject, PERMISSIONS.crmAutomationRuleCreate);
  const canUpdate = hasPermission(subject, PERMISSIONS.crmAutomationRuleUpdate);
  const canDelete = hasPermission(subject, PERMISSIONS.crmAutomationRuleDelete);
  const canActivate = hasPermission(subject, PERMISSIONS.crmAutomationRuleActivate);
  const canReorder = hasPermission(subject, PERMISSIONS.crmAutomationRuleReorder);
  const canDuplicate = hasPermission(subject, PERMISSIONS.crmAutomationRuleDuplicate);
  const canTest =
    hasPermission(subject, PERMISSIONS.crmAutomationRuleTest) || canUpdate || canCreate;
  const canRun =
    hasPermission(subject, PERMISSIONS.crmAutomationRuleRun) || canUpdate || canCreate;
  const canManage = canCreate || canUpdate;
  const actionPermissions = useMemo<RuleActionPermissions>(
    () => ({
      canTest,
      canRun,
      canUpdate,
      canDuplicate,
      canDelete,
      canActivate,
      canReorder,
    }),
    [canActivate, canDelete, canDuplicate, canReorder, canRun, canTest, canUpdate],
  );

  const listState = useAutomationListState();
  const { state } = listState;
  const isCompact = useMediaQuery(AUTOMATION_RULES_COMPACT_MEDIA);

  const filters: AutomationRuleFilters = useMemo(
    () => ({
      entity: state.entity === '' ? null : state.entity,
      event: state.event === '' ? null : state.event,
      isActive: state.status === '' ? null : state.status === 'active',
      search: state.search,
      page: state.page,
      perPage: state.perPage,
    }),
    [state.entity, state.event, state.status, state.search, state.page, state.perPage],
  );

  const rulesQuery = useAutomationRulesQuery(filters);
  const allRulesQuery = useAutomationRulesQuery({ perPage: 200 });
  const totalSummaryQuery = useAutomationRulesQuery({ perPage: 1, page: 1 });
  const activeSummaryQuery = useAutomationRulesQuery({ isActive: true, perPage: 1, page: 1 });
  const inactiveSummaryQuery = useAutomationRulesQuery({ isActive: false, perPage: 1, page: 1 });
  const usersQuery = useUsersQuery(canViewUsers);

  const deleteMutation = useDeleteAutomationRuleMutation();
  const duplicateMutation = useDuplicateAutomationRuleMutation();
  const activeMutation = useSetAutomationRuleActiveMutation();
  const reorderMutation = useReorderAutomationRulesMutation();

  const [templatesOpen, setTemplatesOpen] = useState(false);
  const [deleting, setDeleting] = useState<AutomationRule | null>(null);
  const [testing, setTesting] = useState<AutomationRule | null>(null);
  const [running, setRunning] = useState<AutomationRule | null>(null);
  const [confirmDisable, setConfirmDisable] = useState<AutomationRule | null>(null);
  const [expandedIds, setExpandedIds] = useState<Set<number>>(() => new Set());
  const [focusRuleId, setFocusRuleId] = useState<number | null>(null);
  const [reorderAnnouncement, setReorderAnnouncement] = useState('');
  const tabRefs = useRef<Array<HTMLButtonElement | null>>([]);

  const userDirectory = useMemo(() => {
    const map = new Map<string, string>();
    for (const user of usersQuery.data ?? []) {
      const name = [user.lastName, user.firstName].filter(Boolean).join(' ') || user.email;
      map.set(String(user.userId), name);
      const numeric = Number(user.userId);
      if (Number.isInteger(numeric)) map.set(String(numeric), name);
    }
    return map;
  }, [usersQuery.data]);

  const userName = useCallback(
    (id: number | null): string => {
      if (id === null) return '—';
      return userDirectory.get(String(id)) ?? `#${id}`;
    },
    [userDirectory],
  );

  // Ссылка на профиль только для реального пользователя из API и только
  // когда профиль существует (собственный профиль текущего пользователя).
  const authorProfileHref = useCallback(
    (id: number | null): string | null => {
      if (id === null || currentUserId === null) return null;
      if (!userDirectory.has(String(id))) return null;
      return String(id) === String(currentUserId) ? '#/profile' : null;
    },
    [currentUserId, userDirectory],
  );

  const visibleRules = rulesQuery.data?.items ?? [];
  const allRules = allRulesQuery.data?.items ?? [];

  const summary = buildRulesSummary({
    total: totalSummaryQuery.data?.total ?? null,
    active: activeSummaryQuery.data?.total ?? null,
    inactive: inactiveSummaryQuery.data?.total ?? null,
  });
  const summaryLoading =
    totalSummaryQuery.isLoading || activeSummaryQuery.isLoading || inactiveSummaryQuery.isLoading;
  const summaryError =
    totalSummaryQuery.isError || activeSummaryQuery.isError || inactiveSummaryQuery.isError;
  const summaryItems = automationSummaryItems(summary);

  const eventOptions = useMemo(() => {
    const events =
      state.entity === ''
        ? automationAllEvents(metaQuery.data)
        : [
            ...automationEventsForEntity(metaQuery.data, state.entity),
            ...(metaQuery.data?.scheduleEvents ?? []),
          ];
    const seen = new Set<string>();
    const options = [{ value: '', content: 'Все события' }];
    for (const event of events) {
      if (seen.has(event.code)) continue;
      seen.add(event.code);
      options.push({ value: event.code, content: event.label });
    }
    return options;
  }, [metaQuery.data, state.entity]);

  const switchTab = (next: AutomationTab, focus = false) => {
    listState.setTab(next);
    if (focus) {
      const index = TAB_ITEMS.findIndex((item) => item.id === next);
      tabRefs.current[index]?.focus();
    }
  };

  const onTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>, index: number) => {
    const count = TAB_ITEMS.length;
    let nextIndex: number | null = null;
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % count;
    else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + count) % count;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = count - 1;
    if (nextIndex === null) return;
    event.preventDefault();
    switchTab(TAB_ITEMS[nextIndex].id, true);
  };

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Правило удалено', target.name);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить правило', errorToMessage(error));
        setDeleting(null);
      },
    });
  };

  const handleDuplicate = (rule: AutomationRule) => {
    if (!canDuplicate) return;
    duplicateMutation.mutate(rule.id, {
      onSuccess: (copy) => {
        notifySuccess('Правило скопировано', copy.name);
        navigateToAutomationRule(copy.id);
      },
      onError: (error) => notifyError('Не удалось скопировать правило', errorToMessage(error)),
    });
  };

  const setRuleActive = (rule: AutomationRule, active: boolean, onDone?: () => void) => {
    activeMutation.mutate(
      { id: rule.id, active },
      {
        onSuccess: () => {
          notifySuccess(active ? 'Правило включено' : 'Правило выключено', rule.name);
          onDone?.();
        },
        onError: (error) => {
          notifyError('Не удалось изменить статус', errorToMessage(error));
          onDone?.();
        },
      },
    );
  };

  const handleToggleActive = (rule: AutomationRule) => {
    if (!canActivate) return;
    if (rule.isActive) {
      setConfirmDisable(rule);
      return;
    }
    setRuleActive(rule, true);
  };

  const handleConfirmDisable = () => {
    if (!confirmDisable) return;
    setRuleActive(confirmDisable, false, () => setConfirmDisable(null));
  };

  const reorder = (fromId: number, toId: number) => {
    if (!canReorder || reorderMutation.isPending) return;
    const fromIndex = visibleRules.findIndex((rule) => rule.id === fromId);
    const toIndex = visibleRules.findIndex((rule) => rule.id === toId);
    if (fromIndex < 0 || toIndex < 0 || fromIndex === toIndex) return;

    const moved = visibleRules[fromIndex];
    const next = [...visibleRules];
    const [item] = next.splice(fromIndex, 1);
    next.splice(toIndex, 0, item);
    const base = (state.page - 1) * state.perPage;
    const payload = next.map((rule, index) => ({
      id: rule.id,
      priority: (base + index) * 10 + 10,
    }));

    setFocusRuleId(moved.id);
    setReorderAnnouncement(
      `Правило «${moved.name}» перемещено на позицию ${toIndex + 1} из ${next.length}`,
    );
    reorderMutation.mutate(payload, {
      onSuccess: () => {
        notifySuccess('Приоритет обновлён', `«${moved.name}» — позиция ${toIndex + 1}`);
      },
      onError: (error) => {
        notifyError('Не удалось изменить приоритет', errorToMessage(error));
        setReorderAnnouncement(
          `Не удалось изменить порядок правила «${moved.name}», порядок восстановлен`,
        );
      },
    });
  };

  const handleMove = (rule: AutomationRule, delta: number) => {
    if (!canReorder) return;
    const index = visibleRules.findIndex((item) => item.id === rule.id);
    const target = visibleRules[index + delta];
    if (index >= 0 && target) reorder(rule.id, target.id);
  };

  const handleDragMove = (fromId: number, toId: number) => {
    reorder(fromId, toId);
  };

  const handleToggleExpand = (id: number) => {
    setExpandedIds((current) => {
      const next = new Set(current);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const onFocusHandled = useCallback(() => setFocusRuleId(null), []);

  const hasFilters = listState.activeFilterCount > 0;
  const activeTabIndex = TAB_ITEMS.findIndex((item) => item.id === state.tab);

  const rulesContent = rulesQuery.isLoading ? (
    <RulesLoading compact={isCompact} />
  ) : rulesQuery.isError ? (
    <ErrorState message={rulesQuery.error.message} onRetry={() => void rulesQuery.refetch()} />
  ) : visibleRules.length === 0 ? (
    <div data-qa={hasFilters ? 'automation-empty-filtered' : 'automation-empty-first-run'}>
      <EmptyState
        icon={<Sparkles width={40} height={40} aria-hidden />}
        title={hasFilters ? 'Ничего не найдено' : 'Правил пока нет'}
        description={
          hasFilters
            ? 'Измените фильтры или сбросьте поиск.'
            : canManage
              ? 'Создайте первое правило или начните с готового шаблона. Условия можно не задавать — тогда правило сработает для всех подходящих сущностей.'
              : 'Правила появятся здесь, когда администратор их настроит.'
        }
        action={
          hasFilters ? (
            <Button
              view="outlined"
              onClick={listState.resetFilters}
              qa="automation-reset-empty"
            >
              Сбросить фильтры
            </Button>
          ) : (
            <div className={styles.emptyActions}>
              <Button
                view="outlined"
                onClick={() => setTemplatesOpen(true)}
                qa="automation-open-templates"
              >
                Шаблоны
              </Button>
              {canCreate ? (
                <Button
                  view="outlined-action"
                  onClick={() => navigateToNewAutomationRule()}
                  qa="automation-create-empty"
                >
                  <Icon data={Plus} size={16} aria-hidden />
                  Создать правило
                </Button>
              ) : null}
            </div>
          )
        }
      />
    </div>
  ) : (
    <>
      <AutomationRulesList
        rules={visibleRules}
        meta={metaQuery.data}
        userName={userName}
        authorProfileHref={authorProfileHref}
        expandedIds={expandedIds}
        onToggleExpand={handleToggleExpand}
        permissions={actionPermissions}
        reorderPending={reorderMutation.isPending}
        activePendingRuleId={
          activeMutation.isPending ? activeMutation.variables?.id ?? null : null
        }
        onTest={setTesting}
        onRun={setRunning}
        onEdit={(rule) => navigateToAutomationRule(rule.id)}
        onDuplicate={handleDuplicate}
        onDelete={setDeleting}
        onToggleActive={handleToggleActive}
        onMove={handleMove}
        onDragMove={handleDragMove}
        focusRuleId={focusRuleId}
        onFocusHandled={onFocusHandled}
        compact={isCompact}
      />
      <div className={styles.paginationWrap} data-qa="automation-pagination">
        <DataPagination page={rulesQuery.data} onPageChange={listState.onPageChange} />
      </div>
    </>
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title="Автоматизация CRM"
        subtitle="Правила «когда → если → тогда» для сделок, счетов, договоров и контрагентов"
        actions={
          <div className={styles.headerActions}>
            <Button view="outlined" onClick={() => setTemplatesOpen(true)} qa="automation-templates">
              Шаблоны
            </Button>
            {canCreate ? (
              <Button view="action" onClick={() => navigateToNewAutomationRule()} qa="automation-create">
                <Icon data={Plus} size={16} aria-hidden />
                Создать правило
              </Button>
            ) : null}
          </div>
        }
      />

      <div className={styles.tabsWrap}>
        <div className={styles.tabs} role="tablist" aria-label="Разделы автоматизации CRM" data-qa="automation-tabs">
          {TAB_ITEMS.map((item, index) => {
            const active = state.tab === item.id;
            return (
              <button
                key={item.id}
                ref={(node) => {
                  tabRefs.current[index] = node;
                }}
                type="button"
                role="tab"
                id={`automation-tab-${item.id}`}
                aria-selected={active}
                aria-controls={`automation-panel-${item.id}`}
                tabIndex={activeTabIndex === index ? 0 : -1}
                className={`${styles.tab} ${active ? styles.tabActive : ''}`}
                onClick={() => switchTab(item.id)}
                onKeyDown={(event) => onTabKeyDown(event, index)}
                data-qa={`automation-tab-${item.id}`}
              >
                {item.label}
              </button>
            );
          })}
        </div>
      </div>

      <div
        id={`automation-panel-${state.tab}`}
        role="tabpanel"
        aria-labelledby={`automation-tab-${state.tab}`}
        tabIndex={0}
        className={styles.tabPanel}
      >
        {state.tab === 'logs' ? (
          <AutomationLogsTable meta={metaQuery.data} rules={allRules} />
        ) : (
          <>
            <FilterBar>
              <div className={styles.filterField}>
                <Select
                  label="Сущность"
                  aria-label="Сущность"
                  value={state.entity === '' ? [''] : [state.entity]}
                  options={[
                    { value: '', content: 'Все сущности' },
                    ...(metaQuery.data?.entities ?? []).map((item) => ({
                      value: item.code,
                      content: item.label,
                    })),
                  ]}
                  onUpdate={(next) => {
                    listState.setFilter({ entity: next[0] ?? '', event: '' });
                  }}
                  qa="automation-entity-filter"
                />
              </div>
              <div className={styles.filterField}>
                <Select
                  label="Событие"
                  aria-label="Событие"
                  value={state.event === '' ? [''] : [state.event]}
                  options={eventOptions}
                  onUpdate={(next) => listState.setFilter({ event: next[0] ?? '' })}
                  qa="automation-event-filter"
                />
              </div>
              <div className={styles.filterField}>
                <Select
                  label="Статус"
                  aria-label="Статус"
                  value={state.status === '' ? [''] : [state.status]}
                  options={[
                    { value: '', content: 'Все статусы' },
                    { value: 'active', content: 'Активные' },
                    { value: 'inactive', content: 'Выключенные' },
                  ]}
                  onUpdate={(next) => listState.setStatus(next[0] === 'active' || next[0] === 'inactive' ? next[0] : '')}
                  qa="automation-status-filter"
                />
              </div>
              <div className={styles.searchField}>
                <TextInput
                  label="Поиск"
                  value={listState.searchInput}
                  placeholder="Название или описание"
                  onUpdate={listState.setSearchInput}
                  hasClear
                  controlProps={{ 'aria-label': 'Поиск по правилам' }}
                  qa="automation-search"
                />
              </div>
              <div className={styles.filtersResetGroup}>
                <span
                  className={styles.activeFiltersCount}
                  aria-live="polite"
                  data-qa="automation-active-filters"
                >
                  Активных фильтров: {listState.activeFilterCount}
                </span>
                <Button
                  view="flat"
                  onClick={listState.resetFilters}
                  disabled={listState.activeFilterCount === 0}
                  qa="automation-reset-filters"
                >
                  Сбросить фильтры
                </Button>
              </div>
            </FilterBar>

            {summaryLoading ? (
              <div
                className={styles.summaryBar}
                role="status"
                aria-label="Загрузка сводки по правилам"
                data-qa="automation-summary-loading"
              >
                <Skeleton width={132} height={44} />
                <Skeleton width={148} height={44} />
                <Skeleton width={168} height={44} />
              </div>
            ) : (
              <div
                className={styles.summaryBar}
                role="group"
                aria-label="Сводка по правилам"
                data-qa="automation-summary"
                title={summaryError ? 'Не удалось загрузить сводку' : undefined}
              >
                {summaryItems.map((item) => {
                  const selected = item.status !== null && state.status === item.status;
                  return (
                    <button
                      key={item.key}
                      type="button"
                      className={`${styles.summaryChip} ${selected ? styles.summaryChipSelected : ''}`}
                      aria-pressed={selected}
                      disabled={item.disabled}
                      title={summaryItemTooltip(item, selected)}
                      onClick={() => {
                        if (item.disabled || item.status === null) return;
                        listState.setStatus(selected ? '' : item.status);
                      }}
                      data-qa={`automation-summary-${item.key}`}
                    >
                      {summaryItemText(item)}
                    </button>
                  );
                })}
              </div>
            )}

            <ContentCard className={styles.tableCard} ariaLabel="Список правил автоматизации">
              {rulesContent}
            </ContentCard>
          </>
        )}
      </div>

      <div
        className={styles.srOnly}
        role="status"
        aria-live="polite"
        aria-atomic="true"
        data-qa="automation-reorder-announcement"
      >
        {reorderAnnouncement}
      </div>

      <AutomationTemplatesDialog
        open={templatesOpen}
        meta={metaQuery.data}
        canApply={canManage}
        onClose={() => setTemplatesOpen(false)}
        onApply={(template) => {
          setTemplatesOpen(false);
          navigateToNewAutomationRule(template.code);
        }}
      />

      <RuleDryRunDrawer rule={testing} meta={metaQuery.data} onClose={() => setTesting(null)} />

      <RunAutomationRuleDialog open={running !== null} rule={running} onClose={() => setRunning(null)} />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить правило?"
        message={
          <>
            Правило «{deleting?.name ?? ''}» будет удалено. История срабатываний сохранится в журнале.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />

      <ConfirmDialog
        open={confirmDisable !== null}
        title="Выключить правило?"
        message={
          <>
            Правило «{confirmDisable?.name ?? ''}» перестанет срабатывать на событие «
            {automationEventLabel(metaQuery.data, confirmDisable?.event)}». История срабатываний
            сохранится в журнале. Включить правило можно в любой момент.
          </>
        }
        confirmLabel="Выключить"
        danger
        loading={activeMutation.isPending}
        onConfirm={handleConfirmDisable}
        onClose={() => {
          if (!activeMutation.isPending) setConfirmDisable(null);
        }}
      />
    </div>
  );
}
