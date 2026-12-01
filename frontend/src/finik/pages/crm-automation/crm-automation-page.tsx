'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useEffect, useMemo, useState } from 'react';
import {
  Button,
  Dialog,
  DropdownMenu,
  Icon,
  Label,
  Select,
  Table,
  TextInput,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig as TableColumn } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import {
  Copy,
  Grip,
  Pencil,
  Play,
  Plus,
  Power,
  TrashBin,
} from '@gravity-ui/icons';
import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  PointerSensor,
  closestCenter,
  useDraggable,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
  type DragStartEvent,
} from '@dnd-kit/core';
import {
  type AutomationRule,
  type AutomationRuleFilters,
  automationEntityLabel,
  automationEventLabel,
  automationEventsForEntity,
  countAutomationActions,
  countAutomationConditions,
} from '../../entities/crm-automation';
import { navigateToAutomationRule, navigateToNewAutomationRule } from '../../app/router';
import { formatDateRu } from '../../shared/lib/date';
import { errorToMessage } from '../../shared/lib/form';
import { usePermission, PERMISSIONS } from '../../shared/lib/permissions';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { usePageState } from '../../shared/lib/use-pagination';
import { useDebouncedValue } from '../../shared/lib/use-debounced-value';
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
import { useUsersQuery } from '../../features/auth/api/auth-api';
import { useAuthStore } from '../../features/auth/model/auth-store';
import {
  useAutomationMetaQuery,
  useAutomationRulesQuery,
  useDeleteAutomationRuleMutation,
  useDuplicateAutomationRuleMutation,
  useReorderAutomationRulesMutation,
  useSetAutomationRuleActiveMutation,
} from '../../features/crm-automation/api/crm-automation-api';
import { AutomationLogsTable } from '../../features/crm-automation/ui/automation-logs';
import { DryRunPanel } from '../../features/crm-automation/ui/dry-run-panel';
import { RunAutomationRuleDialog } from '../../features/crm-automation/ui/run-rule-dialog';
import { AutomationTemplatesDialog } from '../../features/crm-automation/ui/templates-dialog';
import styles from '../../features/crm-automation/ui/crm-automation.module.css';

type AutomationTab = 'rules' | 'logs';

interface TabFilters {
  tab: AutomationTab;
}

function parseTabFilters(params: URLSearchParams): TabFilters {
  return { tab: params.get('tab') === 'logs' ? 'logs' : 'rules' };
}

function PriorityCell({
  rule,
  disabled,
  canMoveUp,
  canMoveDown,
  onKeyboardMove,
}: {
  rule: AutomationRule;
  disabled: boolean;
  canMoveUp: boolean;
  canMoveDown: boolean;
  onKeyboardMove: (delta: number) => void;
}) {
  const { setNodeRef: setDropRef, isOver } = useDroppable({ id: `priority-drop-${rule.id}` });
  const { attributes, listeners, setNodeRef, transform, isDragging } = useDraggable({
    id: `priority-drag-${rule.id}`,
    disabled,
  });

  return (
    <div
      ref={setDropRef}
      className={isOver ? `${styles.priorityCell} ${styles.priorityCellOver}` : styles.priorityCell}
      data-qa={`automation-priority-${rule.id}`}
    >
      <button
        ref={setNodeRef}
        type="button"
        className={styles.dragButton}
        aria-label={`Перетащить правило «${rule.name}» для изменения приоритета`}
        disabled={disabled}
        {...attributes}
        {...listeners}
        onKeyDown={(event) => {
          if (event.key === 'ArrowUp') {
            event.preventDefault();
            onKeyboardMove(-1);
          } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            onKeyboardMove(1);
          }
        }}
        style={transform ? { transform: `translate3d(${transform.x}px, ${transform.y}px, 0)` } : undefined}
      >
        <Icon data={Grip} size={16} />
      </button>
      <Label size="xs" theme="utility">
        {rule.priority}
      </Label>
      <span className={styles.visuallyHidden}>
        {isDragging ? 'Перетаскивание' : ''}
      </span>
      <span className={styles.srOnly}>
        {canMoveUp ? 'Можно переместить выше' : ''}
        {canMoveDown ? ' Можно переместить ниже' : ''}
      </span>
      <span className={styles.visuallyHidden} aria-live="polite">
        {isOver ? `Отпустите, чтобы поставить перед правилом ${rule.name}` : ''}
      </span>
    </div>
  );
}

/** Список правил автоматизации CRM + журнал срабатываний. */
export function CrmAutomationPage() {
  const metaQuery = useAutomationMetaQuery();
  const isAdmin = useAuthStore((state) => state.roles.includes('admin'));
  const canCreateByPermission = usePermission(PERMISSIONS.crmAutomationRuleCreate);
  const canManage = isAdmin || canCreateByPermission;
  const canViewUsers = useAuthStore((state) => state.grants.users === true);

  const [tab, setTab] = useState<AutomationTab>(() => {
    if (typeof window === 'undefined') return 'rules';
    return parseTabFilters(new URLSearchParams(window.location.hash.split('?')[1] ?? '')).tab;
  });
  const [entity, setEntity] = useState('');
  const [event, setEvent] = useState('');
  const [activity, setActivity] = useState('');
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search, 300);
  const [templatesOpen, setTemplatesOpen] = useState(false);
  const [deleting, setDeleting] = useState<AutomationRule | null>(null);
  const [testing, setTesting] = useState<AutomationRule | null>(null);
  const [running, setRunning] = useState<AutomationRule | null>(null);
  const [dragging, setDragging] = useState<AutomationRule | null>(null);
  const page = usePageState();
  const resetPage = page.reset;

  const filters: AutomationRuleFilters = useMemo(
    () => ({
      entity: entity === '' ? null : entity,
      event: event === '' ? null : event,
      isActive: activity === '' ? null : activity === 'active',
      search: debouncedSearch,
      page: page.params.page,
      perPage: page.params.perPage,
    }),
    [entity, event, activity, debouncedSearch, page.params],
  );

  const rulesQuery = useAutomationRulesQuery(filters);
  const allRulesQuery = useAutomationRulesQuery({ perPage: 200 });
  const usersQuery = useUsersQuery(canViewUsers);
  const deleteMutation = useDeleteAutomationRuleMutation();
  const duplicateMutation = useDuplicateAutomationRuleMutation();
  const activeMutation = useSetAutomationRuleActiveMutation();
  const reorderMutation = useReorderAutomationRulesMutation();

  useEffect(() => {
    resetPage();
  }, [entity, event, activity, debouncedSearch, resetPage]);

  useEffect(() => {
    const onHashChange = () => {
      const params = new URLSearchParams(window.location.hash.split('?')[1] ?? '');
      setTab(parseTabFilters(params).tab);
    };
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  const switchTab = (next: AutomationTab) => {
    setTab(next);
    const base = window.location.hash.split('?')[0] || '#/crm/automation';
    const hash = next === 'logs' ? `${base}?tab=logs` : base;
    window.history.replaceState(null, '', hash);
  };

  const userName = useMemo(() => {
    const map = new Map<number, string>();
    for (const user of usersQuery.data ?? []) {
      const id = Number(user.userId);
      if (Number.isInteger(id)) {
        map.set(id, [user.lastName, user.firstName].filter(Boolean).join(' ') || user.email);
      }
    }
    return (id: number | null): string => (id === null ? '—' : map.get(id) ?? `#${id}`);
  }, [usersQuery.data]);

  const visibleRules = rulesQuery.data?.items ?? [];
  const allRules = allRulesQuery.data?.items ?? [];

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
    duplicateMutation.mutate(rule.id, {
      onSuccess: (copy) => {
        notifySuccess('Правило скопировано', copy.name);
        navigateToAutomationRule(copy.id);
      },
      onError: (error) => notifyError('Не удалось скопировать правило', errorToMessage(error)),
    });
  };

  const handleToggle = (rule: AutomationRule) => {
    activeMutation.mutate(
      { id: rule.id, active: !rule.isActive },
      {
        onSuccess: () => notifySuccess(rule.isActive ? 'Правило выключено' : 'Правило включено', rule.name),
        onError: (error) => notifyError('Не удалось изменить статус', errorToMessage(error)),
      },
    );
  };

  const reorder = (fromId: number, toId: number) => {
    const from = visibleRules.findIndex((rule) => rule.id === fromId);
    const to = visibleRules.findIndex((rule) => rule.id === toId);
    if (from < 0 || to < 0 || from === to) return;
    const next = [...visibleRules];
    const [moved] = next.splice(from, 1);
    next.splice(to, 0, moved);
    const base = (page.params.page - 1) * page.params.perPage;
    reorderMutation.mutate(
      next.map((rule, index) => ({ id: rule.id, priority: (base + index) * 10 + 10 })),
      {
        onSuccess: () => notifySuccess('Приоритет обновлён'),
        onError: (error) => notifyError('Не удалось изменить приоритет', errorToMessage(error)),
      },
    );
  };

  const rowActions = (rule: AutomationRule): DropdownMenuItem[] => {
    const items: DropdownMenuItem[] = [
      {
        action: () => setTesting(rule),
        text: 'Тест',
        iconStart: <Play width={16} height={16} />,
      },
      {
        action: () => setRunning(rule),
        text: 'Запустить',
        iconStart: <Play width={16} height={16} />,
      },
      {
        action: () => navigateToAutomationRule(rule.id),
        text: canManage ? 'Изменить' : 'Открыть',
        iconStart: <Pencil width={16} height={16} />,
      },
    ];
    if (canManage) {
      items.push(
        {
          action: () => handleDuplicate(rule),
          text: 'Дублировать',
          iconStart: <Copy width={16} height={16} />,
        },
        {
          action: () => handleToggle(rule),
          text: rule.isActive ? 'Выключить' : 'Включить',
          iconStart: <Power width={16} height={16} />,
        },
        {
          action: () => setDeleting(rule),
          text: 'Удалить',
          theme: 'danger',
          iconStart: <TrashBin width={16} height={16} />,
        },
      );
    }
    return items;
  };

  const columns: TableColumn<AutomationRule>[] = [
    {
      id: 'priority',
      name: 'Приоритет',
      width: 140,
      template: (rule) => (
        <PriorityCell
          rule={rule}
          disabled={!canManage || reorderMutation.isPending}
          canMoveUp={visibleRules[0]?.id !== rule.id}
          canMoveDown={visibleRules[visibleRules.length - 1]?.id !== rule.id}
          onKeyboardMove={(delta) => {
            const index = visibleRules.findIndex((item) => item.id === rule.id);
            const target = visibleRules[index + delta];
            if (target) reorder(rule.id, target.id);
          }}
        />
      ),
    },
    {
      id: 'name',
      name: 'Название',
      template: (rule) => (
        <button
          type="button"
          className={styles.linkButton}
          onClick={() => navigateToAutomationRule(rule.id)}
          data-qa={`automation-rule-open-${rule.id}`}
        >
          {rule.name}
          {rule.description ? (
            <span className={styles.secondaryLine}>{rule.description}</span>
          ) : null}
        </button>
      ),
    },
    {
      id: 'trigger',
      name: 'Когда',
      template: (rule) => (
        <span className={styles.nowrap}>
          {automationEntityLabel(metaQuery.data, rule.entity)} ·{' '}
          {automationEventLabel(metaQuery.data, rule.event)}
        </span>
      ),
    },
    {
      id: 'content',
      name: 'Условия / действия',
      template: (rule) => (
        <span className={styles.nowrap}>
          {countAutomationConditions(rule.conditions)} / {countAutomationActions(rule.actions)}
        </span>
      ),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (rule) => (
        <Label size="xs" theme={rule.isActive ? 'success' : 'normal'} qa={`automation-rule-status-${rule.id}`}>
          {rule.isActive ? 'Активно' : 'Выключено'}
        </Label>
      ),
    },
    {
      id: 'author',
      name: 'Автор / дата',
      template: (rule) => (
        <span className={styles.nowrap}>
          {userName(rule.createdByUserId)}
          <span className={styles.secondaryLine}>{formatDateRu(rule.createdAt)}</span>
        </span>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (rule) => (
        <div data-qa={`automation-rule-actions-${rule.id}`}>
          <DropdownMenu
            aria-label={`Действия с правилом «${rule.name}»`}
            items={rowActions(rule)}
          />
        </div>
      ),
    },
  ];

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
    useSensor(KeyboardSensor),
  );

  const onDragStart = (event: DragStartEvent) => {
    const id = String(event.active.id).replace('priority-drag-', '');
    setDragging(visibleRules.find((rule) => rule.id === Number(id)) ?? null);
  };

  const onDragEnd = (event: DragEndEvent) => {
    setDragging(null);
    if (event.over === null) return;
    const fromId = Number(String(event.active.id).replace('priority-drag-', ''));
    const toId = Number(String(event.over.id).replace('priority-drop-', ''));
    if (Number.isInteger(fromId) && Number.isInteger(toId)) reorder(fromId, toId);
  };

  const hasFilters = entity !== '' || event !== '' || activity !== '' || search !== '';

  const rulesContent = rulesQuery.isLoading ? (
    <SectionLoader label="Загрузка правил" />
  ) : rulesQuery.isError ? (
    <ErrorState message={rulesQuery.error.message} onRetry={() => void rulesQuery.refetch()} />
  ) : visibleRules.length === 0 ? (
    <EmptyState
      title={hasFilters ? 'Ничего не найдено' : 'Правил автоматизации пока нет'}
      description={
        hasFilters
          ? 'Измените фильтры или сбросьте поиск.'
          : canManage
            ? 'Создайте первое правило или начните с готового шаблона.'
            : 'Правила появятся здесь, когда администратор их настроит.'
      }
      action={
        !hasFilters ? (
          <div className={styles.emptyActions}>
            <Button view="outlined" onClick={() => setTemplatesOpen(true)} qa="automation-open-templates">
              Шаблоны
            </Button>
            {canManage ? (
              <Button view="action" onClick={() => navigateToNewAutomationRule()} qa="automation-create-empty">
                <Icon data={Plus} size={16} aria-hidden />
                Создать правило
              </Button>
            ) : null}
          </div>
        ) : (
          <Button
            view="outlined"
            onClick={() => {
              setEntity('');
              setEvent('');
              setActivity('');
              setSearch('');
            }}
          >
            Сбросить фильтры
          </Button>
        )
      }
    />
  ) : (
    <>
      <DndContext
        sensors={sensors}
        collisionDetection={closestCenter}
        onDragStart={onDragStart}
        onDragEnd={onDragEnd}
      >
        <Table columns={columns} data={visibleRules} width="max" qa="automation-rules-table" />
        <DragOverlay>
          {dragging ? <div className={styles.dragOverlay}>{dragging.name}</div> : null}
        </DragOverlay>
      </DndContext>
      <DataPagination page={rulesQuery.data} onPageChange={page.onPageChange} />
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
            {canManage ? (
              <Button view="action" onClick={() => navigateToNewAutomationRule()} qa="automation-create">
                <Icon data={Plus} size={16} aria-hidden />
                Создать правило
              </Button>
            ) : null}
          </div>
        }
      />

      <Tabs
        activeTab={tab}
        items={[
          { id: 'rules', title: 'Правила' },
          { id: 'logs', title: 'Журнал срабатываний' },
        ]}
        onSelectTab={(next) => switchTab(next === 'logs' ? 'logs' : 'rules')}
        qa="automation-tabs"
      />

      {tab === 'logs' ? (
        <AutomationLogsTable meta={metaQuery.data} rules={allRules} />
      ) : (
        <>
          <FilterBar>
            <div className={styles.filterField}>
              <Select
                label="Сущность" aria-label="Сущность"
                value={entity === '' ? [''] : [entity]}
                options={[
                  { value: '', content: 'Все сущности' },
                  ...(metaQuery.data?.entities ?? []).map((item) => ({
                    value: item.code,
                    content: item.label,
                  })),
                ]}
                onUpdate={(next) => {
                  setEntity(next[0] ?? '');
                  setEvent('');
                }}
                qa="automation-entity-filter"
              />
            </div>
            <div className={styles.filterField}>
              <Select
                label="Событие" aria-label="Событие"
                value={event === '' ? [''] : [event]}
                options={[
                  { value: '', content: 'Все события' },
                  ...automationEventsForEntity(metaQuery.data, entity).map((item) => ({
                    value: item.code,
                    content: item.label,
                  })),
                  ...(metaQuery.data?.scheduleEvents ?? []).map((item) => ({
                    value: item.code,
                    content: item.label,
                  })),
                ]}
                onUpdate={(next) => setEvent(next[0] ?? '')}
                qa="automation-event-filter"
              />
            </div>
            <div className={styles.filterField}>
              <Select
                label="Статус" aria-label="Статус"
                value={activity === '' ? [''] : [activity]}
                options={[
                  { value: '', content: 'Все' },
                  { value: 'active', content: 'Активные' },
                  { value: 'inactive', content: 'Выключенные' },
                ]}
                onUpdate={(next) => setActivity(next[0] ?? '')}
                qa="automation-status-filter"
              />
            </div>
            <div className={styles.searchField}>
              <TextInput
                label="Поиск"
                value={search}
                placeholder="Название или описание"
                onUpdate={setSearch}
                hasClear
                qa="automation-search"
              />
            </div>
          </FilterBar>

          <ContentCard className={styles.tableCard} ariaLabel="Список правил автоматизации">
            {rulesContent}
          </ContentCard>
        </>
      )}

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

      <Dialog
        open={testing !== null}
        onClose={() => setTesting(null)}
        size="l"
        qa="automation-test-dialog"
      >
        <Dialog.Header caption={`Тест правила «${testing?.name ?? ''}»`} />
        <Dialog.Body>
          {testing ? (
            <DryRunPanel
              ruleId={testing.id}
              meta={metaQuery.data}
              canRun
            />
          ) : null}
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setTesting(null)}
          textButtonCancel="Закрыть"
          renderButtons={(_apply, cancel) => cancel}
        />
      </Dialog>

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
    </div>
  );
}
