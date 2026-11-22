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

import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { Button, Select } from '@gravity-ui/uikit';
import { Plus } from '@gravity-ui/icons';
import type { ApprovalRoute } from '../../entities/payment-request';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  DataPagination,
  ErrorState,
  FilterBar,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { useProjectNameMap } from '../../features/projects/api/projects-api';
import { useCategoriesQuery } from '../../features/categories/api/category-api';
import {
  useApprovalRoutesQuery,
  useDeleteApprovalRouteMutation,
  useUpdateApprovalRouteMutation,
} from '../../features/payment-requests/api/payment-request-api';
import { ApprovalRouteFormModal } from '../../features/approval-routes/ui/approval-route-form-modal';
import {
  ApprovalRouteCard,
  ApprovalRoutesEmpty,
  ApprovalRoutesGrid,
} from '../../features/approval-routes/ui';
import styles from './approval-routes-page.module.css';

type ActiveFilter = null | true | false;

/** Маршруты согласования заявок (администрирование условий и шагов). */
export function ApprovalRoutesPage() {
  const [isActive, setIsActive] = useState<ActiveFilter>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<ApprovalRoute | null>(null);
  const [deleting, setDeleting] = useState<ApprovalRoute | null>(null);
  const [toggling, setToggling] = useState<ApprovalRoute | null>(null);
  const paging = usePageState();
  const resetPaging = paging.reset;

  useEffect(() => {
    resetPaging();
  }, [isActive, resetPaging]);

  const routesQuery = useApprovalRoutesQuery({ isActive, ...paging.params });
  const deleteMutation = useDeleteApprovalRouteMutation();
  const updateMutation = useUpdateApprovalRouteMutation();
  const categoriesQuery = useCategoriesQuery('expense');

  const visible = useMemo(() => routesQuery.data?.items ?? [], [routesQuery.data]);
  const projectIds = useMemo(
    () =>
      visible
        .map((route) => route.condition.projectId)
        .filter((id): id is number => id !== null && id !== undefined),
    [visible],
  );
  const projectNames = useProjectNameMap(projectIds);
  const categoryNames = useMemo(
    () =>
      new Map(
        (categoriesQuery.data?.items ?? []).map((category) => [category.id, category.name]),
      ),
    [categoriesQuery.data],
  );

  const hasActiveFilters = isActive !== null;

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
          notifySuccess(
            target.isActive ? 'Маршрут архивирован' : 'Маршрут возвращён из архива',
            target.name,
          );
          setToggling(null);
        },
        onError: (error) => {
          notifyError('Не удалось изменить статус', error.message);
          setToggling(null);
        },
      },
    );
  };

  let content: ReactNode;
  if (routesQuery.isLoading) {
    content = <SectionLoader />;
  } else if (routesQuery.isError) {
    content = (
      <ErrorState
        message={routesQuery.error.message}
        onRetry={() => void routesQuery.refetch()}
      />
    );
  } else if (visible.length === 0) {
    content = (
      <ApprovalRoutesEmpty filtered={hasActiveFilters} onCreate={() => setCreateOpen(true)} />
    );
  } else {
    content = (
      <ApprovalRoutesGrid>
        {visible.map((route) => (
          <ApprovalRouteCard
            key={route.id}
            route={route}
            projectName={
              route.condition.projectId === null || route.condition.projectId === undefined
                ? undefined
                : projectNames.get(route.condition.projectId)
            }
            categoryName={
              route.condition.categoryId === null || route.condition.categoryId === undefined
                ? undefined
                : categoryNames.get(route.condition.categoryId)
            }
            onEdit={setEditing}
            onDelete={setDeleting}
            onToggle={setToggling}
          />
        ))}
      </ApprovalRoutesGrid>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Маршруты согласования"
        subtitle="Условия и шаги согласования заявок на оплату"
        actions={
          <Button
            view="action"
            onClick={() => setCreateOpen(true)}
            qa="approval-route-create-button"
          >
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
              { value: '0', content: 'Архивные' },
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setIsActive(next === 'all' ? null : next === '1');
            }}
            qa="approval-route-status-filter"
          />
        </div>
      </FilterBar>

      {content}

      <DataPagination page={routesQuery.data} onPageChange={paging.onPageChange} />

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
        title={toggling?.isActive ? 'Архивировать маршрут?' : 'Вернуть маршрут из архива?'}
        message={
          <>
            Маршрут «{toggling?.name}» будет{' '}
            {toggling?.isActive
              ? 'перемещён в архив и перестанет применяться к новым заявкам.'
              : 'снова применяться к новым заявкам.'}
          </>
        }
        confirmLabel={toggling?.isActive ? 'Архивировать' : 'Вернуть из архива'}
        loading={updateMutation.isPending}
        onConfirm={handleToggle}
        onClose={() => setToggling(null)}
      />
    </div>
  );
}
