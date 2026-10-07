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
import { Button, DropdownMenu, Label, Select, Table } from '@gravity-ui/uikit';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, Power, TrashBin } from '@gravity-ui/icons';
import type { ApprovalRoute } from '../../entities/payment-request';
import { formatKopecks } from '../../shared/lib/money';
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
import { useAllProjectsQuery } from '../../features/projects/api/projects-api';
import { useCategoriesQuery } from '../../features/categories/api/category-api';
import {
  useApprovalRoutesQuery,
  useDeleteApprovalRouteMutation,
  useUpdateApprovalRouteMutation,
} from '../../features/payment-requests/api/payment-request-api';
import { ApprovalRouteFormModal } from '../../features/approval-routes/ui/approval-route-form-modal';
import styles from './approval-routes-page.module.css';

function formatSteps(route: ApprovalRoute): string {
  const modes = [...new Set(route.steps.map((step) => step.mode))];
  const length = route.steps.length;
  const noun = length === 1 ? 'шаг' : length >= 2 && length <= 4 ? 'шага' : 'шагов';
  const modesText = modes.length === 1 ? (modes[0] === 'all' ? 'все' : 'любой') : 'смешанный режим';
  return `${length} ${noun} · ${modesText}`;
}

function RowActions({
  route,
  onEdit,
  onDelete,
  onToggle,
}: {
  route: ApprovalRoute;
  onEdit: (route: ApprovalRoute) => void;
  onDelete: (route: ApprovalRoute) => void;
  onToggle: (route: ApprovalRoute) => void;
}) {
  const items: DropdownMenuItem[] = [
    {
      action: () => onToggle(route),
      text: route.isActive ? 'Деактивировать' : 'Активировать',
      iconStart: <Power width={16} height={16} />,
    },
    {
      action: () => onEdit(route),
      text: 'Изменить',
      iconStart: <Pencil width={16} height={16} />,
    },
    {
      action: () => onDelete(route),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];

  return <DropdownMenu aria-label={`Действия с маршрутом ${route.name}`} items={items} />;
}

type ActiveFilter = null | true | false;

/** Маршруты согласования заявок (администрирование условий и шагов). */
export function ApprovalRoutesPage() {
  const [isActive, setIsActive] = useState<ActiveFilter>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<ApprovalRoute | null>(null);
  const [deleting, setDeleting] = useState<ApprovalRoute | null>(null);
  const [toggling, setToggling] = useState<ApprovalRoute | null>(null);
  const paging = usePageState();

  useEffect(() => {
    paging.reset();
  }, [isActive, paging.reset]);

  const routesQuery = useApprovalRoutesQuery({ isActive, ...paging.params });
  const deleteMutation = useDeleteApprovalRouteMutation();
  const updateMutation = useUpdateApprovalRouteMutation();
  const projectsQuery = useAllProjectsQuery();
  const categoriesQuery = useCategoriesQuery('expense');

  const projectNames = useMemo(
    () => new Map((projectsQuery.data ?? []).map((project) => [project.id, project.name])),
    [projectsQuery.data],
  );
  const categoryNames = useMemo(
    () => new Map((categoriesQuery.data?.items ?? []).map((category) => [category.id, category.name])),
    [categoriesQuery.data],
  );

  const visible = routesQuery.data?.items ?? [];

  const columns: TableColumnConfig<ApprovalRoute>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (route) => <span className={styles.name}>{route.name}</span>,
    },
    {
      id: 'condition',
      name: 'Условие',
      template: (route) => {
        const parts: string[] = [];
        const amount = route.condition.amount;
        if (amount !== undefined && (amount.from !== undefined || amount.to !== undefined)) {
          let text = '';
          if (amount.from !== undefined && amount.from !== null) text += `от ${formatKopecks(amount.from)}`;
          if (amount.to !== undefined && amount.to !== null) text += `${text === '' ? '' : ' · '}до ${formatKopecks(amount.to)}`;
          if (text !== '') parts.push(text);
        }
        if (route.condition.projectId !== undefined && route.condition.projectId !== null) {
          parts.push(projectNames.get(route.condition.projectId) ?? `Проект #${route.condition.projectId}`);
        }
        if (route.condition.categoryId !== undefined && route.condition.categoryId !== null) {
          parts.push(categoryNames.get(route.condition.categoryId) ?? `Категория #${route.condition.categoryId}`);
        }
        return parts.length === 0 ? <span className={styles.muted}>Любой платёж</span> : parts.join(' · ');
      },
    },
    {
      id: 'steps',
      name: 'Шаги',
      template: (route) => <span className={styles.muted}>{formatSteps(route)}</span>,
    },
    {
      id: 'isActive',
      name: 'Статус',
      template: (route) => (
        <Label size="xs" theme={route.isActive ? 'success' : 'info'} qa={`approval-route-active-${route.id}`}>
          {route.isActive ? 'Активен' : 'Неактивен'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (route) => (
        <RowActions route={route} onEdit={setEditing} onDelete={setDeleting} onToggle={setToggling} />
      ),
    },
  ];

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Маршрут удалён', target.name);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить маршрут', error.message);
        setDeleting(null);
      },
    });
  };

  const handleToggle = () => {
    if (!toggling) return;
    const target = toggling;
    updateMutation.mutate(
      { id: target.id, payload: { isActive: !target.isActive } },
      {
        onSuccess: () => {
          notifySuccess(target.isActive ? 'Маршрут деактивирован' : 'Маршрут активирован', target.name);
          setToggling(null);
        },
        onError: (error) => {
          notifyError('Не удалось изменить статус', error.message);
          setToggling(null);
        },
      },
    );
  };

  const hasActiveFilters = isActive !== null;

  let content: React.ReactNode;
  if (routesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (routesQuery.isError) {
    content = (
      <ErrorState message={routesQuery.error.message} onRetry={() => void routesQuery.refetch()} />
    );
  } else if (visible.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState title="Ничего не найдено" description="Попробуйте изменить фильтры" />
    ) : (
      <EmptyState
        title="Маршрутов пока нет"
        description="Создайте условие и шаги согласования заявок"
        action={
          <Button view="action" onClick={() => setCreateOpen(true)}>
            <Plus width={16} height={16} aria-hidden />
            Новый маршрут
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={visible}
          getRowId={(route) => String(route.id)}
          width="max"
          qa="approval-routes-table"
        />
        <DataPagination page={routesQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Маршруты согласования"
        subtitle="Условия и шаги согласования заявок на оплату"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="approval-route-create-button">
            <Plus width={16} height={16} aria-hidden />
            Новый маршрут
          </Button>
        }
      />

      <FilterBar>
        <div className={styles.statusField}>
          <Select
            label="Статус"
            width="max"
            value={isActive === null ? ['all'] : isActive ? ['1'] : ['0']}
            options={[
              { value: 'all', content: 'Все' },
              { value: '1', content: 'Активные' },
              { value: '0', content: 'Неактивные' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setIsActive(next === 'all' ? null : next === '1');
            }}
            qa="approval-route-status-filter"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список маршрутов согласования">
        {content}
      </ContentCard>

      {createOpen ? (
        <ApprovalRouteFormModal route={null} onClose={() => setCreateOpen(false)} />
      ) : null}
      {editing !== null ? (
        <ApprovalRouteFormModal key={editing.id} route={editing} onClose={() => setEditing(null)} />
      ) : null}

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить маршрут?"
        message={<>Маршрут «{deleting?.name}» будет удалён безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />

      <ConfirmDialog
        open={toggling !== null}
        title={toggling?.isActive ? 'Деактивировать маршрут?' : 'Активировать маршрут?'}
        message={
          <>
            Маршрут «{toggling?.name}» будет {toggling?.isActive ? 'выключен' : 'включён'} для новых заявок.
          </>
        }
        confirmLabel={toggling?.isActive ? 'Деактивировать' : 'Активировать'}
        loading={updateMutation.isPending}
        onConfirm={handleToggle}
        onClose={() => setToggling(null)}
      />
    </div>
  );
}