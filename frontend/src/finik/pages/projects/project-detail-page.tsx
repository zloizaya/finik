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
import { Button, Label, Select, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Tabs } from '@gravity-ui/uikit/legacy';
import type { TabsItemProps } from '@gravity-ui/uikit/legacy';
import { DatePicker } from '@gravity-ui/date-components';
import { ArrowLeft, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  PROJECT_MEMBER_ROLES,
  PROJECT_MEMBER_ROLE_LABELS,
  PROJECT_STATUS_LABELS,
  PROJECT_STATUS_THEMES,
  type Project,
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
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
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
import { usePaymentRequestsQuery } from '../../features/payment-requests/api/payment-request-api';
import { TrafficLightBadge } from '../../features/payment-requests/ui/traffic-light-badge';
import { currentProjectId, navigate, navigateToCounterparty } from '../../app/router';
import styles from './project-detail-page.module.css';

const TRANSACTION_TYPE_LABELS: Record<string, string> = {
  income: 'Доход',
  expense: 'Расход',
  transfer: 'Перевод',
};

function Field({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className={styles.field}>
      <span className={styles.fieldLabel}>{label}</span>
      <span className={styles.fieldValue}>{value}</span>
    </div>
  );
}

function Metric({ label, value, danger }: { label: string; value: string; danger?: boolean }) {
  return (
    <div className={styles.metric}>
      <span className={styles.metricLabel}>{label}</span>
      <span className={danger ? styles.metricValueDanger : styles.metricValue}>{value}</span>
    </div>
  );
}

function userLabel(user: { firstName: string | null; lastName: string | null; middleName: string | null; email: string }): string {
  const name = [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim();
  return name === '' ? user.email : name;
}

/** Карточка проекта: реквизиты и вкладки план-факт / операции / бюджеты / команда. */
export function ProjectDetailPage() {
  const [, setTick] = useState(0);
  useEffect(() => {
    const onChange = () => setTick((value) => value + 1);
    window.addEventListener('hashchange', onChange);
    return () => window.removeEventListener('hashchange', onChange);
  }, []);

  const id = currentProjectId();
  const grantUsers = useAuthStore((s) => s.grants.users === true);

  const projectQuery = useProjectQuery(id);
  const membersQuery = useProjectMembersQuery(id);
  const budgetsQuery = useProjectBudgetsQuery(id);
  const transactionsQuery = useTransactionsQuery(
    { ...EMPTY_TRANSACTION_FILTERS, projectId: id },
    id !== null,
  );
  const usersQuery = useUsersQuery(grantUsers);
  const requestsQuery = usePaymentRequestsQuery({ projectId: id, page: 1, perPage: 50 });

  const deleteMutation = useDeleteProjectMutation();
  const addMemberMutation = useAddProjectMemberMutation();
  const removeMemberMutation = useRemoveProjectMemberMutation();

  const range = currentMonthRange();
  const [from, setFrom] = useState(range.from);
  const [to, setTo] = useState(range.to);
  const planQuery = useProjectPlanVsFactQuery(id, from, to);

  const [activeTab, setActiveTab] = useState('plan');
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [newMemberId, setNewMemberId] = useState('');
  const [newMemberRole, setNewMemberRole] = useState<ProjectMemberRole>('member');

  const project = projectQuery.data;

  const tabItems: TabsItemProps[] = [
    { id: 'plan', title: 'План-факт' },
    { id: 'transactions', title: 'Операции' },
    { id: 'budgets', title: 'Бюджеты' },
    { id: 'requests', title: 'Заявки' },
    { id: 'team', title: 'Команда' },
  ];

  const planCategoryColumns: TableColumnConfig<ProjectPlanCategoryRow>[] = [
    { id: 'category', name: 'Категория', template: (row) => row.categoryName },
    { id: 'type', name: 'Тип', template: (row) => (row.type === 'income' ? 'Доход' : 'Расход') },
    { id: 'plan', name: 'План', align: 'end', template: (row) => <span className={styles.amount}>{formatKopecks(row.plan)}</span> },
    { id: 'actual', name: 'Факт', align: 'end', template: (row) => <span className={styles.amount}>{formatKopecks(row.actual)}</span> },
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
        <ContentCard className={styles.fieldsCard} ariaLabel="Реквизиты проекта">
          <div className={styles.fieldsGrid}>
            <Field label="Название" value={project.name} />
            <Field label="Код" value={project.code ?? <Text color="secondary">—</Text>} />
            <Field
              label="Статус"
              value={
                <Label size="m" theme={PROJECT_STATUS_THEMES[project.status]}>
                  {PROJECT_STATUS_LABELS[project.status]}
                </Label>
              }
            />
            <Field
              label="Заказчик"
              value={
                project.customerId === null ? (
                  <Text color="secondary">—</Text>
                ) : (
                  <button type="button" className={styles.link} onClick={() => navigateToCounterparty(project.customerId as number)}>
                    {project.customerName ?? `#${project.customerId}`}
                  </button>
                )
              }
            />
            <Field label="Ответственный" value={project.responsibleUserName ?? <Text color="secondary">—</Text>} />
            <Field label="Начало" value={project.startsAt ? formatDateRu(project.startsAt) : <Text color="secondary">—</Text>} />
            <Field label="Окончание" value={project.endsAt ? formatDateRu(project.endsAt) : <Text color="secondary">—</Text>} />
            <Field
              label="Бюджет"
              value={project.budgetAmount === null ? <Text color="secondary">—</Text> : formatKopecks(project.budgetAmount)}
            />
            <Field label="Валюта" value={project.currency} />
            <Field label="Описание" value={project.description ?? <Text color="secondary">—</Text>} />
          </div>
        </ContentCard>

        <Tabs
          size="m"
          activeTab={activeTab}
          items={tabItems}
          onSelectTab={(tabId) => setActiveTab(tabId)}
          className={styles.tabs}
          qa="project-tabs"
        />

        <ContentCard className={styles.tableCard} ariaLabel="Данные проекта">
          {activeTab === 'plan' ? (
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
              </div>
              {planQuery.isLoading ? (
                <SectionLoader />
              ) : planQuery.isError ? (
                <ErrorState message={planQuery.error.message} onRetry={() => void planQuery.refetch()} />
              ) : !planQuery.data ? (
                <SectionLoader />
              ) : (
                <>
                  <div className={styles.metrics}>
                    <Metric label="План" value={formatKopecks(planQuery.data.plan)} />
                    <Metric label="Доход" value={formatKopecks(planQuery.data.income)} />
                    <Metric label="Расход" value={formatKopecks(planQuery.data.expense)} />
                    <Metric
                      label="Маржа"
                      value={formatKopecks(planQuery.data.margin)}
                      danger={planQuery.data.margin < 0}
                    />
                    <Metric
                      label="Отклонение"
                      value={formatKopecks(planQuery.data.variance)}
                      danger={planQuery.data.variance < 0}
                    />
                    <Metric
                      label="Вне плана"
                      value={formatKopecks(planQuery.data.outOfPlanAmount)}
                      danger={planQuery.data.outOfPlanAmount > 0}
                    />
                  </div>
                  {planQuery.data.byCategory.length === 0 ? (
                    <EmptyState title="Нет данных" description="За выбранный период операций по категориям нет" />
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
            </div>
          ) : null}

          {activeTab === 'transactions' ? (
            transactionsQuery.isLoading ? (
              <SectionLoader />
            ) : transactionsQuery.isError ? (
              <ErrorState message={transactionsQuery.error.message} onRetry={() => void transactionsQuery.refetch()} />
            ) : !transactionsQuery.data || transactionsQuery.data.items.length === 0 ? (
              <EmptyState title="Операций пока нет" description="К проекту не привязано ни одной операции" />
            ) : (
              <Table
                columns={transactionColumns}
                data={transactionsQuery.data.items}
                getRowId={(row) => String(row.id)}
                width="max"
                qa="project-transactions-table"
              />
            )
          ) : null}

          {activeTab === 'budgets' ? (
            budgetsQuery.isLoading ? (
              <SectionLoader />
            ) : budgetsQuery.isError ? (
              <ErrorState message={budgetsQuery.error.message} onRetry={() => void budgetsQuery.refetch()} />
            ) : !budgetsQuery.data || budgetsQuery.data.length === 0 ? (
              <EmptyState title="Бюджетов пока нет" description="К проекту не привязано ни одного бюджета" />
            ) : (
              <Table
                columns={budgetColumns}
                data={budgetsQuery.data}
                getRowId={(row) => String(row.id)}
                width="max"
                qa="project-budgets-table"
              />
            )
          ) : null}

          {activeTab === 'requests' ? (
            requestsQuery.isLoading ? (
              <SectionLoader />
            ) : requestsQuery.isError ? (
              <ErrorState message={requestsQuery.error.message} onRetry={() => void requestsQuery.refetch()} />
            ) : !requestsQuery.data || requestsQuery.data.items.length === 0 ? (
              <EmptyState title="Заявок пока нет" description="По проекту не подано ни одной заявки на оплату" />
            ) : (
              <div className={styles.tabBody}>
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
              </div>
            )
          ) : null}

          {activeTab === 'team' ? (
            <div className={styles.tabBody}>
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
                <EmptyState title="Команда пуста" description="Добавьте участников проекта" />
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

  const headerActions = (
    <>
      {project ? (
        <>
          <Button view="outlined" onClick={() => setEditing(true)} qa="project-edit-button">
            <Pencil width={16} height={16} aria-hidden />
            Изменить
          </Button>
          <Button view="outlined-danger" onClick={() => setDeleting(true)} qa="project-delete-button">
            <TrashBin width={16} height={16} aria-hidden />
            Удалить
          </Button>
        </>
      ) : null}
      <button type="button" className={styles.back} onClick={() => navigate('projects')}>
        <ArrowLeft width={16} height={16} aria-hidden />
        К списку
      </button>
    </>
  );

  return (
    <div className={styles.page}>
      <PageHeader
        title={project ? project.name : 'Проект'}
        subtitle={project ? `Код: ${project.code ?? '—'}` : 'Детали проекта'}
        actions={headerActions}
      />
      {body}

      <ProjectFormModal open={editing} project={project ?? null} onClose={() => setEditing(false)} />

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
