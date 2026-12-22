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

import { useEffect, useState } from 'react';
import { Button, Card, DropdownMenu, Icon, Label, Select, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { AppTabs as Tabs } from '@/finik/shared/ui/app-tabs';
import type { AppTabItem as TabsItemProps } from '@/finik/shared/ui/app-tabs';
import { DatePicker } from '@gravity-ui/date-components';
import {
  ArrowLeft,
  Calendar,
  ChartBar,
  Pencil,
  Person,
  Persons,
  Plus,
  TrashBin,
  Wallet,
} from '@gravity-ui/icons';
import {
  PROJECT_MEMBER_ROLES,
  PROJECT_MEMBER_ROLE_LABELS,
  PROJECT_STATUS_LABELS,
  PROJECT_STATUS_THEMES,
  type ProjectMember,
  type ProjectMemberRole,
  type ProjectPlanCategoryRow,
  type ProjectOutOfPlanRow,
} from '../../entities/project';
import { type Transaction } from '../../entities/transaction';
import { EMPTY_TRANSACTION_FILTERS } from '../../entities/transaction-filters';
import { type Budget } from '../../entities/budget';
import {
  PAYMENT_REQUEST_STATUS_LABELS,
  PAYMENT_REQUEST_STATUS_THEMES,
  type PaymentRequest,
} from '../../entities/payment-request';
import { ApiError } from '../../shared/api/http-client';
import { fromApiDate, formatDateRu, toApiDate, UI_DATE_FORMAT, currentMonthRange } from '../../shared/lib/date';
import { formatKopecks } from '../../shared/lib/money';
import { triggerBlobDownload } from '../../shared/lib/download';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  SectionLoader,
} from '../../shared/ui';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useUsersQuery } from '../../features/auth/api/auth-api';
import { useTransactionsQuery } from '../../features/transactions/api/transaction-api';
import {
  useAddProjectMemberMutation,
  useDeleteProjectMutation,
  useProjectBudgetsQuery,
  useProjectMembersQuery,
  useProjectPlanVsFactQuery,
  useProjectQuery,
  useRemoveProjectMemberMutation,
} from '../../features/projects/api/projects-api';
import { ProjectFormModal } from '../../features/projects/ui/project-form-modal';
import { ProjectTasksTab } from '../../features/projects/ui/project-tasks-tab';
import { TransactionFormModal } from '../../features/transactions/ui/transaction-form-modal';
import { BudgetFormModal } from '../../features/budgets/ui/budget-form-modal';
import { PaymentRequestFormModal } from '../../features/payment-requests/ui/payment-request-form-modal';
import { usePaymentRequestsQuery } from '../../features/payment-requests/api/payment-request-api';
import { TrafficLightBadge } from '../../features/payment-requests/ui/traffic-light-badge';
import {
  currentProjectId,
  hashSearchParams,
  navigate,
  navigateToCounterparty,
} from '../../app/router';
import { useModuleEnabled } from '../../features/modules/ui/module-gate';
import styles from './project-detail-page.module.css';

const TRANSACTION_TYPE_LABELS: Record<string, string> = {
  income: 'Доход',
  expense: 'Расход',
  transfer: 'Перевод',
};

function KpiCard({ label, value, danger }: { label: string; value: string; danger?: boolean }) {
  return (
    <Card view="outlined" className={styles.kpiCard}>
      <span className={styles.kpiLabel}>{label}</span>
      <span className={danger ? styles.kpiValueDanger : styles.kpiValue}>{value}</span>
    </Card>
  );
}

function MetaItem({
  icon,
  label,
  children,
}: {
  icon: typeof Person;
  label: string;
  children: React.ReactNode;
}) {
  return (
    <div className={styles.metaItem}>
      <Icon data={icon} size={16} />
      <span className={styles.metaLabel}>{label}</span>
      <span className={styles.metaValue}>{children}</span>
    </div>
  );
}

function userLabel(user: { firstName: string | null; lastName: string | null; middleName: string | null; email: string }): string {
  const name = [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim();
  return name === '' ? user.email : name;
}

const PROJECT_TAB_IDS = ['plan', 'tasks', 'transactions', 'budgets', 'requests', 'team'] as const;
type ProjectTabId = (typeof PROJECT_TAB_IDS)[number];

function isProjectTabId(value: string): value is ProjectTabId {
  return (PROJECT_TAB_IDS as readonly string[]).includes(value);
}

/** Активная вкладка из `#/projects/1?tab=tasks`; по умолчанию — план-факт. */
function projectTabFromHash(): ProjectTabId {
  if (typeof window === 'undefined') return 'plan';
  const raw = hashSearchParams(window.location.hash).get('tab');

  return raw !== null && isProjectTabId(raw) ? raw : 'plan';
}

/** Пишет `tab` в hash-query, сохраняя фильтры задач и другие параметры. */
function writeProjectTabToHash(tab: ProjectTabId): void {
  if (typeof window === 'undefined') return;
  const hash = window.location.hash;
  const [path, query = ''] = hash.replace(/^#/, '').split('?');
  const params = new URLSearchParams(query);
  params.set('tab', tab);
  const nextHash = `#${path}?${params.toString()}`;

  if (nextHash !== hash) {
    window.history.replaceState(null, '', nextHash);
  }
}

/** Карточка проекта: реквизиты и вкладки план-факт / задачи / операции / бюджеты / команда. */
export function ProjectDetailPage() {
  const counterpartyEnabled = useModuleEnabled('counterparty');
  const taskEnabled = useModuleEnabled('task');
  const budgetEnabled = useModuleEnabled('budget');
  const paymentRequestEnabled = useModuleEnabled('payment-request');
  const [activeTab, setActiveTab] = useState<ProjectTabId>(projectTabFromHash);
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => {
      setTick((value) => value + 1);
      setActiveTab(projectTabFromHash());
    };
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentProjectId();
  const grantUsers = useAuthStore((s) => s.grants.users === true);

  const projectQuery = useProjectQuery(id);
  const membersQuery = useProjectMembersQuery(id);
  const budgetsQuery = useProjectBudgetsQuery(id, budgetEnabled);
  const transactionsQuery = useTransactionsQuery(
    { ...EMPTY_TRANSACTION_FILTERS, projectId: id },
    id !== null,
  );
  const usersQuery = useUsersQuery(grantUsers);
  const requestsQuery = usePaymentRequestsQuery(
    { projectId: id, page: 1, perPage: 50 },
    paymentRequestEnabled,
  );

  const deleteMutation = useDeleteProjectMutation();
  const addMemberMutation = useAddProjectMemberMutation();
  const removeMemberMutation = useRemoveProjectMemberMutation();

  const range = currentMonthRange();
  const [from, setFrom] = useState(range.from);
  const [to, setTo] = useState(range.to);
  const planQuery = useProjectPlanVsFactQuery(id, from, to);

  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [newMemberId, setNewMemberId] = useState('');
  const [newMemberRole, setNewMemberRole] = useState<ProjectMemberRole>('member');
  const [transactionOpen, setTransactionOpen] = useState(false);
  const [budgetOpen, setBudgetOpen] = useState(false);
  const [requestOpen, setRequestOpen] = useState(false);

  const project = projectQuery.data;
  const planData = planQuery.data;
  const planHasData =
    planData !== undefined &&
    (planData.plan !== 0 ||
      planData.income !== 0 ||
      planData.expense !== 0 ||
      planData.variance !== 0 ||
      planData.outOfPlanAmount !== 0 ||
      planData.byCategory.length > 0 ||
      planData.outOfPlan.length > 0);

  const tabItems: TabsItemProps[] = [
    { id: 'plan', title: 'План-факт' },
    ...(taskEnabled ? [{ id: 'tasks', title: 'Задачи' }] : []),
    { id: 'transactions', title: 'Операции' },
    ...(budgetEnabled ? [{ id: 'budgets', title: 'Бюджеты' }] : []),
    ...(paymentRequestEnabled ? [{ id: 'requests', title: 'Заявки' }] : []),
    { id: 'team', title: 'Команда' },
  ];
  const currentTab: ProjectTabId = tabItems.some((item) => item.id === activeTab)
    ? activeTab
    : 'plan';

  const selectTab = (tabId: string) => {
    if (!isProjectTabId(tabId)) return;
    setActiveTab(tabId);
    writeProjectTabToHash(tabId);
  };

  const planCategoryColumns: TableColumnConfig<ProjectPlanCategoryRow>[] = [
    { id: 'category', name: 'Категория', template: (row) => row.categoryName },
    { id: 'type', name: 'Тип', template: (row) => (row.type === 'income' ? 'Доход' : 'Расход') },
    { id: 'plan', name: 'План', align: 'end', template: (row) => <span className={styles.amount}>{formatKopecks(row.plan)}</span> },
    { id: 'actual', name: 'Факт', align: 'end', template: (row) => <span className={styles.amount}>{formatKopecks(row.actual)}</span> },
    {
      id: 'share',
      name: 'Доля',
      align: 'end',
      template: (row) => {
        const base = row.type === 'income' ? planData?.income ?? 0 : planData?.expense ?? 0;
        return base > 0 ? `${((row.actual / base) * 100).toFixed(1)}%` : '—';
      },
    },
    {
      id: 'variance',
      name: 'Отклонение',
      align: 'end',
      template: (row) => (
        <span className={row.variance < 0 ? styles.negative : styles.amount}>{formatKopecks(row.variance)}</span>
      ),
    },
  ];

  const outOfPlanColumns: TableColumnConfig<ProjectOutOfPlanRow>[] = [
    { id: 'date', name: 'Дата', template: (row) => formatDateRu(row.date) },
    { id: 'category', name: 'Категория', template: (row) => row.categoryName ?? <Text color="secondary">Без категории</Text> },
    { id: 'description', name: 'Описание', template: (row) => row.description ?? <Text color="secondary">—</Text> },
    { id: 'amount', name: 'Сумма', align: 'end', template: (row) => <span className={styles.amount}>{formatKopecks(row.amount)}</span> },
  ];

  const transactionColumns: TableColumnConfig<Transaction>[] = [
    { id: 'date', name: 'Дата', template: (row) => formatDateRu(row.date) },
    { id: 'type', name: 'Тип', template: (row) => TRANSACTION_TYPE_LABELS[row.type] ?? row.type },
    { id: 'category', name: 'Категория', template: (row) => row.categoryName ?? <Text color="secondary">—</Text> },
    { id: 'wallet', name: 'Кошелёк', template: (row) => row.walletName },
    { id: 'description', name: 'Описание', template: (row) => row.description ?? <Text color="secondary">—</Text> },
    { id: 'amount', name: 'Сумма', align: 'end', template: (row) => <span className={styles.amount}>{formatKopecks(row.amount)}</span> },
  ];

  const budgetColumns: TableColumnConfig<Budget>[] = [
    { id: 'period', name: 'Период', template: (row) => `${formatDateRu(row.periodStart)} — ${formatDateRu(row.periodEnd)}` },
    { id: 'category', name: 'Категория', template: (row) => row.categoryName ?? 'Все расходы' },
    { id: 'limit', name: 'Лимит', align: 'end', template: (row) => <span className={styles.amount}>{formatKopecks(row.limit)}</span> },
    { id: 'threshold', name: 'Порог', align: 'end', template: (row) => `${row.thresholdPercent}%` },
  ];

  const requestColumns: TableColumnConfig<PaymentRequest>[] = [
    { id: 'number', name: 'Номер', template: (row) => row.number },
    {
      id: 'status',
      name: 'Статус',
      template: (row) => (
        <Label size="xs" theme={PAYMENT_REQUEST_STATUS_THEMES[row.status]}>
          {PAYMENT_REQUEST_STATUS_LABELS[row.status]}
        </Label>
      ),
    },
    {
      id: 'traffic',
      name: 'Светофор',
      template: (row) => <TrafficLightBadge trafficLight={row.trafficLight} />,
    },
    { id: 'dueDate', name: 'Срок', template: (row) => formatDateRu(row.dueDate) },
    {
      id: 'amount',
      name: 'Сумма',
      align: 'end',
      template: (row) => <span className={styles.amount}>{formatKopecks(row.amount)}</span>,
    },
  ];

  const memberColumns: TableColumnConfig<ProjectMember>[] = [
    { id: 'email', name: 'Сотрудник', template: (row) => row.email ?? <Text color="secondary">—</Text> },
    {
      id: 'role',
      name: 'Роль',
      template: (row) => <Label size="xs">{row.roleLabel}</Label>,
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      template: (row) => (
        <Button
          view="flat-danger"
          size="s"
          onClick={() =>
            id !== null &&
            removeMemberMutation.mutate(
              { projectId: id, userId: row.userId },
              {
                onSuccess: () => notifySuccess('Участник удалён', row.email ?? ''),
                onError: (error) => notifyError('Не удалось удалить участника', error.message),
              },
            )
          }
        >
          <TrashBin width={16} height={16} aria-hidden />
        </Button>
      ),
    },
  ];

  const handleDelete = () => {
    if (!project) return;
    const target = project;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Проект удалён', target.name);
        setDeleting(false);
        navigate('projects');
      },
      onError: (error) => {
        notifyError('Не удалось удалить проект', error.message);
        setDeleting(false);
      },
    });
  };

  const handleAddMember = () => {
    if (id === null || newMemberId === '') return;
    addMemberMutation.mutate(
      { projectId: id, userId: Number(newMemberId), role: newMemberRole },
      {
        onSuccess: () => {
          notifySuccess('Участник добавлен');
          setNewMemberId('');
          setNewMemberRole('member');
        },
        onError: (error) => notifyError('Не удалось добавить участника', error.message),
      },
    );
  };

  const exportPlanCsv = () => {
    if (!planData) return;
    const cell = (value: string | number) => `"${String(value).replace(/"/g, '""')}"`;
    const rows: string[][] = [
      ['Категория', 'Тип', 'План', 'Факт', 'Отклонение'],
      ...planData.byCategory.map((row) => [
        row.categoryName,
        row.type === 'income' ? 'Доход' : 'Расход',
        String(row.plan / 100),
        String(row.actual / 100),
        String(row.variance / 100),
      ]),
    ];
    const csv = rows.map((row) => row.map(cell).join(';')).join('\r\n');
    triggerBlobDownload(
      new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8' }),
      `project-${id ?? 0}-plan-fact.csv`,
    );
  };

  let body: React.ReactNode;
  if (id === null) {
    body = <ErrorState message="Некорректный идентификатор проекта" onRetry={() => navigate('projects')} />;
  } else if (projectQuery.isLoading) {
    body = <SectionLoader />;
  } else if (projectQuery.isError) {
    body = (
      <ErrorState
        message={
          projectQuery.error instanceof ApiError && projectQuery.error.status === 404
            ? 'Проект не найден'
            : projectQuery.error.message
        }
        onRetry={() => void projectQuery.refetch()}
      />
    );
  } else if (!project) {
    body = <SectionLoader />;
  } else {
    body = (
      <div className={styles.details}>
        <Tabs
          size="m"
          activeTab={currentTab}
          items={tabItems}
          onSelectTab={(tabId) => selectTab(tabId)}
          className={styles.tabs}
          qa="project-tabs"
        />

        <ContentCard className={styles.tableCard} ariaLabel="Данные проекта">
          {currentTab === 'plan' ? (
            <div className={styles.tabBody}>
              <div className={styles.range}>
                <div className={styles.rangeField}>
                  <span className={styles.label}>С</span>
                  <DatePicker
                    value={from ? fromApiDate(from) : null}
                    onUpdate={(value) => setFrom(value ? toApiDate(value) : from)}
                    format={UI_DATE_FORMAT}
                  />
                </div>
                <div className={styles.rangeField}>
                  <span className={styles.label}>По</span>
                  <DatePicker
                    value={to ? fromApiDate(to) : null}
                    onUpdate={(value) => setTo(value ? toApiDate(value) : to)}
                    format={UI_DATE_FORMAT}
                  />
                </div>
                <Button view="outlined" onClick={exportPlanCsv} disabled={!planData} qa="project-plan-export">
                  Экспорт CSV
                </Button>
              </div>
              {planQuery.isLoading ? (
                <SectionLoader />
              ) : planQuery.isError ? (
                <ErrorState message={planQuery.error.message} onRetry={() => void planQuery.refetch()} />
              ) : !planQuery.data ? (
                <SectionLoader />
              ) : (
                <>
                  {!planHasData ? (
                    <div className={styles.planEmpty}>
                      <Icon data={ChartBar} size={32} />
                      <Text variant="subheader-2">Данных пока нет</Text>
                      <Text variant="body-1" color="secondary">
                        За выбранный период не найдено операций или бюджетов
                      </Text>
                    </div>
                  ) : (
                    <>
                      <div className={styles.kpiGrid}>
                        <KpiCard
                          label="План"
                          value={formatKopecks(planQuery.data.plan, project?.currency)}
                        />
                        <KpiCard
                          label="Доход"
                          value={formatKopecks(planQuery.data.income, project?.currency)}
                        />
                        <KpiCard
                          label="Расход"
                          value={formatKopecks(planQuery.data.expense, project?.currency)}
                        />
                        <KpiCard
                          label="Маржа"
                          value={formatKopecks(planQuery.data.margin, project?.currency)}
                          danger={planQuery.data.margin < 0}
                        />
                        <KpiCard
                          label="Отклонение"
                          value={formatKopecks(planQuery.data.variance, project?.currency)}
                          danger={planQuery.data.variance < 0}
                        />
                        <KpiCard
                          label="Вне плана"
                          value={formatKopecks(planQuery.data.outOfPlanAmount, project?.currency)}
                          danger={planQuery.data.outOfPlanAmount > 0}
                        />
                      </div>
                      {planQuery.data.byCategory.length === 0 ? (
                        <div className={styles.planEmptySmall}>
                          <Text variant="body-1" color="secondary">
                            Разбивки по категориям за период нет
                          </Text>
                        </div>
                      ) : (
                        <Table
                          columns={planCategoryColumns}
                          data={planQuery.data.byCategory}
                          getRowId={(row) => `${row.type}-${row.categoryId ?? 'none'}`}
                          width="max"
                          qa="project-plan-table"
                        />
                      )}
                      {planQuery.data.outOfPlan.length > 0 ? (
                        <>
                          <Text variant="subheader-2">Расходы вне плана</Text>
                          <Table
                            columns={outOfPlanColumns}
                            data={planQuery.data.outOfPlan}
                            getRowId={(row) => String(row.id)}
                            width="max"
                            qa="project-out-of-plan-table"
                          />
                        </>
                      ) : null}
                    </>
                  )}
                </>
              )}
            </div>
          ) : null}

          {currentTab === 'tasks' ? (
            <div className={styles.tabBody}>
              <ProjectTasksTab projectId={id} projectName={project?.name} />
            </div>
          ) : null}

          {currentTab === 'transactions' ? (
            <div className={styles.tabBody}>
              <div className={styles.tabHeader}>
                <Text variant="subheader-2">Операции</Text>
                <Button view="action" onClick={() => setTransactionOpen(true)} qa="project-transaction-add">
                  <Plus width={16} height={16} />
                  Добавить операцию
                </Button>
              </div>
              {transactionsQuery.isLoading ? (
                <SectionLoader />
              ) : transactionsQuery.isError ? (
                <ErrorState message={transactionsQuery.error.message} onRetry={() => void transactionsQuery.refetch()} />
              ) : !transactionsQuery.data || transactionsQuery.data.items.length === 0 ? (
                <EmptyState
                  title="Операций пока нет"
                  description="К проекту не привязано ни одной операции"
                  action={
                    <Button view="action" onClick={() => setTransactionOpen(true)}>
                      <Plus width={16} height={16} />
                      Создать операцию
                    </Button>
                  }
                />
              ) : (
                <Table
                  columns={transactionColumns}
                  data={transactionsQuery.data.items}
                  getRowId={(row) => String(row.id)}
                  width="max"
                  qa="project-transactions-table"
                />
              )}
            </div>
          ) : null}

          {currentTab === 'budgets' ? (
            <div className={styles.tabBody}>
              <div className={styles.tabHeader}>
                <Text variant="subheader-2">Бюджеты</Text>
                <Button view="action" onClick={() => setBudgetOpen(true)} qa="project-budget-add">
                  <Plus width={16} height={16} />
                  Добавить бюджет
                </Button>
              </div>
              {budgetsQuery.isLoading ? (
                <SectionLoader />
              ) : budgetsQuery.isError ? (
                <ErrorState message={budgetsQuery.error.message} onRetry={() => void budgetsQuery.refetch()} />
              ) : !budgetsQuery.data || budgetsQuery.data.length === 0 ? (
                <EmptyState
                  title="Бюджетов пока нет"
                  description="К проекту не привязано ни одного бюджета"
                  action={
                    <Button view="action" onClick={() => setBudgetOpen(true)}>
                      <Plus width={16} height={16} />
                      Создать бюджет
                    </Button>
                  }
                />
              ) : (
                <Table
                  columns={budgetColumns}
                  data={budgetsQuery.data}
                  getRowId={(row) => String(row.id)}
                  width="max"
                  qa="project-budgets-table"
                />
              )}
            </div>
          ) : null}

          {currentTab === 'requests' ? (
            <div className={styles.tabBody}>
              <div className={styles.tabHeader}>
                <Text variant="subheader-2">Заявки на оплату</Text>
                <Button view="action" onClick={() => setRequestOpen(true)} qa="project-request-add">
                  <Plus width={16} height={16} />
                  Добавить заявку
                </Button>
              </div>
              {requestsQuery.isLoading ? (
                <SectionLoader />
              ) : requestsQuery.isError ? (
                <ErrorState message={requestsQuery.error.message} onRetry={() => void requestsQuery.refetch()} />
              ) : !requestsQuery.data || requestsQuery.data.items.length === 0 ? (
                <EmptyState
                  title="Заявок пока нет"
                  description="По проекту не подано ни одной заявки на оплату"
                  action={
                    <Button view="action" onClick={() => setRequestOpen(true)}>
                      <Plus width={16} height={16} />
                      Создать заявку
                    </Button>
                  }
                />
              ) : (
                <>
                  <Table
                    columns={requestColumns}
                    data={requestsQuery.data.items}
                    getRowId={(row) => String(row.id)}
                    width="max"
                    qa="project-requests-table"
                  />
                  <Text color="secondary" variant="body-1">
                    Найдено заявок: {requestsQuery.data.total}
                  </Text>
                </>
              )}
            </div>
          ) : null}

          {currentTab === 'team' ? (
            <div className={styles.tabBody}>
              <div className={styles.tabHeader}>
                <Text variant="subheader-2">Команда проекта</Text>
                <Button
                  view="action"
                  onClick={() =>
                    document
                      .querySelector<HTMLElement>('[data-qa="project-member-select"]')
                      ?.scrollIntoView({ behavior: 'smooth', block: 'center' })
                  }
                  qa="project-member-add-top"
                >
                  <Plus width={16} height={16} />
                  Добавить участника
                </Button>
              </div>
              {grantUsers ? (
                <div className={styles.memberForm}>
                  <Select
                    label="Сотрудник"
                    width="max"
                    value={newMemberId === '' ? [] : [newMemberId]}
                    filterable
                    loading={usersQuery.isLoading}
                    onUpdate={(value) => setNewMemberId(value[0] ?? '')}
                    qa="project-member-select"
                  >
                    {(usersQuery.data ?? []).map((user) => (
                      <Select.Option key={user.userId} value={user.userId}>
                        {userLabel(user)}
                      </Select.Option>
                    ))}
                  </Select>
                  <Select
                    label="Роль"
                    width="max"
                    value={[newMemberRole]}
                    onUpdate={(value) => setNewMemberRole((value[0] ?? 'member') as ProjectMemberRole)}
                    qa="project-member-role"
                  >
                    {PROJECT_MEMBER_ROLES.map((role) => (
                      <Select.Option key={role} value={role}>
                        {PROJECT_MEMBER_ROLE_LABELS[role]}
                      </Select.Option>
                    ))}
                  </Select>
                  <Button view="action" loading={addMemberMutation.isPending} onClick={handleAddMember} qa="project-member-add">
                    <Plus width={16} height={16} aria-hidden />
                    Добавить
                  </Button>
                </div>
              ) : null}
              {membersQuery.isLoading ? (
                <SectionLoader />
              ) : membersQuery.isError ? (
                <ErrorState message={membersQuery.error.message} onRetry={() => void membersQuery.refetch()} />
              ) : !membersQuery.data || membersQuery.data.length === 0 ? (
                <EmptyState
                  title="Команда пуста"
                  description="Добавьте участников проекта"
                  action={
                    grantUsers ? (
                      <Button view="action" onClick={handleAddMember}>
                        <Plus width={16} height={16} />
                        Добавить участника
                      </Button>
                    ) : undefined
                  }
                />
              ) : (
                <Table
                  columns={memberColumns}
                  data={membersQuery.data}
                  getRowId={(row) => row.userId}
                  width="max"
                  qa="project-members-table"
                />
              )}
            </div>
          ) : null}
        </ContentCard>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <nav className={styles.breadcrumbs} aria-label="Хлебные крошки">
        <button type="button" className={styles.crumbLink} onClick={() => navigate('projects')}>
          Проекты
        </button>
        <span className={styles.crumbSeparator}>/</span>
        <span className={styles.crumbCurrent}>{project?.name ?? 'Проект'}</span>
      </nav>

      <header className={styles.header}>
        <div className={styles.titleBlock}>
          <h1 className={styles.title}>{project?.name ?? 'Проект'}</h1>
          {project ? (
            <div>
              <Label size="m" theme={PROJECT_STATUS_THEMES[project.status]}>
                {PROJECT_STATUS_LABELS[project.status]}
              </Label>
            </div>
          ) : null}
        </div>

        <div className={styles.actions}>
          {project ? (
            <>
              <DropdownMenu
                items={[
                  { text: 'Добавить операцию', action: () => setTransactionOpen(true) },
                  { text: 'Добавить бюджет', action: () => setBudgetOpen(true) },
                  { text: 'Добавить заявку', action: () => setRequestOpen(true) },
                  { text: 'Добавить участника', action: () => selectTab('team') },
                ]}
                renderSwitcher={(props) => (
                  <Button {...props} view="action" qa="project-add-button">
                    <Plus width={16} height={16} />
                    Добавить
                  </Button>
                )}
              />
              <Button view="outlined" onClick={() => setEditing(true)} qa="project-edit-button">
                <Pencil width={16} height={16} aria-hidden />
                Изменить
              </Button>
              <Button
                view="outlined-danger"
                onClick={() => setDeleting(true)}
                qa="project-delete-button"
              >
                <TrashBin width={16} height={16} aria-hidden />
                Удалить
              </Button>
            </>
          ) : null}
          <Button view="flat" onClick={() => navigate('projects')}>
            <ArrowLeft width={16} height={16} aria-hidden />
            К списку
          </Button>
        </div>
      </header>

      {project ? (
        <div className={styles.metaStrip}>
          {counterpartyEnabled && project.customerId !== null ? (
            <MetaItem icon={Person} label="Заказчик">
              <button
                type="button"
                className={styles.link}
                onClick={() => navigateToCounterparty(project.customerId as number)}
              >
                {project.customerName ?? `#${project.customerId}`}
              </button>
            </MetaItem>
          ) : null}
          {project.responsibleUserName ? (
            <MetaItem icon={Persons} label="Ответственный">
              {project.responsibleUserName}
            </MetaItem>
          ) : null}
          {project.startsAt || project.endsAt ? (
            <MetaItem icon={Calendar} label="Период">
              {project.startsAt ? formatDateRu(project.startsAt) : '…'} —{' '}
              {project.endsAt ? formatDateRu(project.endsAt) : '…'}
            </MetaItem>
          ) : null}
          {project.budgetAmount !== null ? (
            <MetaItem icon={Wallet} label="Бюджет">
              <span className={styles.budgetValue}>
                {formatKopecks(project.budgetAmount, project.currency)}
              </span>
            </MetaItem>
          ) : null}
        </div>
      ) : null}

      {body}

      <ProjectFormModal open={editing} project={project ?? null} onClose={() => setEditing(false)} />
      {id !== null ? (
        <>
          <TransactionFormModal
            open={transactionOpen}
            mode="create"
            type="expense"
            initialProjectId={id}
            onClose={() => {
              setTransactionOpen(false);
              void transactionsQuery.refetch();
              void planQuery.refetch();
            }}
          />
          <BudgetFormModal
            open={budgetOpen}
            mode="create"
            initialProjectId={id}
            onClose={() => {
              setBudgetOpen(false);
              void budgetsQuery.refetch();
              void planQuery.refetch();
            }}
          />
          <PaymentRequestFormModal
            open={requestOpen}
            request={null}
            initialProjectId={id}
            onClose={() => {
              setRequestOpen(false);
              void requestsQuery.refetch();
            }}
          />
        </>
      ) : null}

      <ConfirmDialog
        open={deleting}
        title="Удалить проект?"
        message={<>Проект {project?.name} будет удалён безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(false)}
      />
    </div>
  );
}
