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
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import {
  PROJECT_STATUSES,
  PROJECT_STATUS_LABELS,
  PROJECT_STATUS_THEMES,
  type Project,
  type ProjectStatus,
} from '../../entities/project';
import { isInteractiveRowClick } from '../../shared/lib/table';
import { formatKopecks } from '../../shared/lib/money';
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
import { useDeleteProjectMutation, useProjectsQuery } from '../../features/projects/api/projects-api';
import { ProjectFormModal } from '../../features/projects/ui/project-form-modal';
import { navigateToProject } from '../../app/router';
import styles from './projects-page.module.css';

function RowActions({
  project,
  onEdit,
  onDelete,
}: {
  project: Project;
  onEdit: (project: Project) => void;
  onDelete: (project: Project) => void;
}) {
  const items: DropdownMenuItem[] = [
    { action: () => onEdit(project), text: 'Изменить', iconStart: <Pencil width={16} height={16} /> },
    {
      action: () => onDelete(project),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
    },
  ];
  return <DropdownMenu aria-label={`Действия с проектом ${project.name}`} items={items} />;
}

function period(project: Project): string {
  if (!project.startsAt && !project.endsAt) return '—';
  const from = project.startsAt ? formatDateRu(project.startsAt) : '…';
  const to = project.endsAt ? formatDateRu(project.endsAt) : '…';
  return `${from} — ${to}`;
}

/** Список проектов (GET /projects). */
export function ProjectsPage() {
  const [status, setStatus] = useState<ProjectStatus | null>(null);
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Project | null>(null);
  const [deleting, setDeleting] = useState<Project | null>(null);
  const paging = usePageState();

  useEffect(() => {
    paging.reset();
  }, [status, paging.reset]);

  const projectsQuery = useProjectsQuery({
    status,
    ...paging.params,
  });
  const deleteMutation = useDeleteProjectMutation();

  const visibleProjects = useMemo(() => {
    const all = projectsQuery.data?.items ?? [];
    const query = search.trim().toLowerCase();
    if (query === '') return all;
    return all.filter(
      (project) =>
        project.name.toLowerCase().includes(query) ||
        (project.code ?? '').toLowerCase().includes(query) ||
        (project.customerName ?? '').toLowerCase().includes(query),
    );
  }, [projectsQuery.data, search]);

  const columns: TableColumnConfig<Project>[] = [
    {
      id: 'name',
      name: 'Название',
      template: (project) => <span className={styles.name}>{project.name}</span>,
    },
    {
      id: 'code',
      name: 'Код',
      template: (project) => (project.code ? project.code : <Text color="secondary">—</Text>),
    },
    {
      id: 'customer',
      name: 'Заказчик',
      template: (project) => project.customerName ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'responsible',
      name: 'Ответственный',
      template: (project) => project.responsibleUserName ?? <Text color="secondary">—</Text>,
    },
    { id: 'period', name: 'Период', template: (project) => period(project) },
    {
      id: 'budget',
      name: 'Бюджет',
      align: 'end',
      template: (project) =>
        project.budgetAmount === null ? (
          <Text color="secondary">—</Text>
        ) : (
          <span className={styles.amount}>{formatKopecks(project.budgetAmount)}</span>
        ),
    },
    {
      id: 'status',
      name: 'Статус',
      template: (project) => (
        <Label size="xs" theme={PROJECT_STATUS_THEMES[project.status]} qa={`project-status-${project.id}`}>
          {PROJECT_STATUS_LABELS[project.status]}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      template: (project) => <RowActions project={project} onEdit={setEditing} onDelete={setDeleting} />,
    },
  ];

  const handleDelete = () => {
    if (!deleting) return;
    const target = deleting;
    deleteMutation.mutate(target.id, {
      onSuccess: () => {
        notifySuccess('Проект удалён', target.name);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить проект', error.message);
        setDeleting(null);
      },
    });
  };

  const hasActiveFilters = status !== null || search.trim() !== '';

  let content: React.ReactNode;
  if (projectsQuery.isLoading) {
    content = <SectionLoader />;
  } else if (projectsQuery.isError) {
    content = <ErrorState message={projectsQuery.error.message} onRetry={() => void projectsQuery.refetch()} />;
  } else if (visibleProjects.length === 0) {
    content = hasActiveFilters ? (
      <EmptyState title="Ничего не найдено" description="Попробуйте изменить фильтры" />
    ) : (
      <EmptyState
        title="Проектов пока нет"
        description="Создайте первый проект для учёта по направлениям"
        action={
          <Button view="action" onClick={() => setCreateOpen(true)}>
            <Plus width={16} height={16} aria-hidden />
            Новый проект
          </Button>
        }
      />
    );
  } else {
    content = (
      <>
        <Table
          columns={columns}
          data={visibleProjects}
          onRowClick={(project, _index, event) => {
            if (!isInteractiveRowClick(event)) navigateToProject(project.id);
          }}
          getRowId={(project) => String(project.id)}
          width="max"
          qa="projects-table"
        />
        <DataPagination page={projectsQuery.data} onPageChange={paging.onPageChange} />
      </>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Проекты"
        subtitle="Учёт доходов и расходов в разрезе проектов"
        actions={
          <>
            <Button view="action" onClick={() => setCreateOpen(true)} qa="project-create-button">
              <Plus width={16} height={16} aria-hidden />
              Новый проект
            </Button>
            <TextInput label="Поиск" placeholder="Название, код или заказчик" value={search} onUpdate={setSearch} hasClear qa="project-search" />
          </>
        }
      />

      <FilterBar>
        <div className={styles.statusField}>
          <Select
            label="Статус"
            width="max"
            value={[status ?? 'all']}
            options={[
              { value: 'all', content: 'Все статусы' },
              ...PROJECT_STATUSES.map((value) => ({ value, content: PROJECT_STATUS_LABELS[value] })),
            ]}
            onUpdate={(value) => {
              const next = value[0] ?? 'all';
              setStatus(next === 'all' ? null : (next as ProjectStatus));
            }}
            qa="project-status-filter"
          />
        </div>
      </FilterBar>

      <ContentCard className={styles.tableCard} ariaLabel="Список проектов">
        {content}
      </ContentCard>

      <ProjectFormModal open={createOpen} project={null} onClose={() => setCreateOpen(false)} />
      <ProjectFormModal open={editing !== null} project={editing} onClose={() => setEditing(null)} />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить проект?"
        message={<>Проект {deleting?.name} будет удалён безвозвратно.</>}
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}
