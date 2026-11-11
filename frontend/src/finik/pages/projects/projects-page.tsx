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
import {
  Button,
  Card,
  DropdownMenu,
  Flex,
  Icon,
  Label,
  Select,
  Text,
  TextInput,
} from '@gravity-ui/uikit';
import type { DropdownMenuItem } from '@gravity-ui/uikit';
import {
  Calendar,
  EllipsisVertical,
  FolderOpen,
  Hashtag,
  Magnifier,
  Pencil,
  Person,
  Persons,
  Plus,
  TrashBin,
} from '@gravity-ui/icons';
import {
  PROJECT_STATUSES,
  PROJECT_STATUS_LABELS,
  PROJECT_STATUS_THEMES,
  type Project,
  type ProjectStatus,
} from '../../entities/project';
import { formatKopecks } from '../../shared/lib/money';
import { formatDateRu } from '../../shared/lib/date';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import {
  ConfirmDialog,
  ContentCard,
  DataPagination,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { usePageState } from '../../shared/lib/use-pagination';
import { useDeleteProjectMutation, useProjectsQuery } from '../../features/projects/api/projects-api';
import { ProjectFormModal } from '../../features/projects/ui/project-form-modal';
import { navigateToProject } from '../../app/router';
import styles from './projects-page.module.css';

function ProjectActions({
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

  return (
    <span
      className={styles.actions}
      onClick={(event) => event.stopPropagation()}
      onPointerDown={(event) => event.stopPropagation()}
    >
      <DropdownMenu
        aria-label={`Действия с проектом ${project.name}`}
        icon={<EllipsisVertical width={16} height={16} />}
        size="m"
        items={items}
      />
    </span>
  );
}

function period(project: Project): string {
  if (!project.startsAt && !project.endsAt) return '—';
  const from = project.startsAt ? formatDateRu(project.startsAt) : '…';
  const to = project.endsAt ? formatDateRu(project.endsAt) : '…';
  return `${from} — ${to}`;
}

function projectsCountLabel(count: number): string {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return `Найдено: ${count} проект`;
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
    return `Найдено: ${count} проекта`;
  }
  return `Найдено: ${count} проектов`;
}

/** Список проектов (GET /projects): карточки, поиск, статус и пагинация. */
export function ProjectsPage() {
  const [status, setStatus] = useState<ProjectStatus | null>(null);
  const [search, setSearch] = useState('');
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState<Project | null>(null);
  const [deleting, setDeleting] = useState<Project | null>(null);
  const paging = usePageState();

  useEffect(() => {
    paging.reset();
  }, [status, search, paging.reset]);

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
  const total = projectsQuery.data?.total ?? 0;
  const foundCount = search.trim() === '' ? total : visibleProjects.length;

  let content: React.ReactNode;
  if (projectsQuery.isLoading) {
    content = (
      <ContentCard className={styles.stateCard} ariaLabel="Загрузка проектов">
        <SectionLoader />
      </ContentCard>
    );
  } else if (projectsQuery.isError) {
    content = (
      <ContentCard className={styles.stateCard} ariaLabel="Ошибка загрузки проектов">
        <ErrorState
          message={projectsQuery.error.message}
          onRetry={() => void projectsQuery.refetch()}
        />
      </ContentCard>
    );
  } else if (visibleProjects.length === 0) {
    content = (
      <ContentCard className={styles.emptyCard} ariaLabel="Проекты не найдены">
        <span className={styles.emptyIcon}>
          <Icon data={FolderOpen} size={40} />
        </span>
        <Text variant="subheader-2">Проектов не найдено</Text>
        <Text variant="body-1" color="secondary" className={styles.emptyText}>
          {hasActiveFilters
            ? 'Измените запрос или фильтр статуса'
            : 'Создайте первый проект или измените фильтры'}
        </Text>
        {!hasActiveFilters ? (
          <Button view="action" onClick={() => setCreateOpen(true)}>
            <Plus width={16} height={16} />
            Новый проект
          </Button>
        ) : null}
      </ContentCard>
    );
  } else {
    content = (
      <div className={styles.grid} data-qa="projects-table">
        {visibleProjects.map((project) => (
          <Card
            key={project.id}
            type="action"
            view="outlined"
            className={styles.card}
            onClick={() => navigateToProject(project.id)}
            qa="project-card"
            data-qa={`project-card-${project.id}`}
          >
            <div className={styles.cardTop}>
              <Text variant="body-2" className={styles.cardTitle}>
                {project.name}
              </Text>
              <Flex alignItems="center" gap="2" className={styles.cardTopRight}>
                <Label
                  size="s"
                  theme={PROJECT_STATUS_THEMES[project.status]}
                  qa={`project-status-${project.id}`}
                >
                  {PROJECT_STATUS_LABELS[project.status]}
                </Label>
                <ProjectActions project={project} onEdit={setEditing} onDelete={setDeleting} />
              </Flex>
            </div>

            <div className={styles.metaList}>
              {project.code ? (
                <span className={styles.metaRow}>
                  <Icon data={Hashtag} size={14} />
                  {project.code}
                </span>
              ) : null}
              {project.customerName ? (
                <span className={styles.metaRow}>
                  <Icon data={Person} size={14} />
                  {project.customerName}
                </span>
              ) : null}
              {project.responsibleUserName ? (
                <span className={styles.metaRow}>
                  <Icon data={Persons} size={14} />
                  {project.responsibleUserName}
                </span>
              ) : null}
              {project.startsAt || project.endsAt ? (
                <span className={styles.metaRow}>
                  <Icon data={Calendar} size={14} />
                  {period(project)}
                </span>
              ) : null}
            </div>

            <div className={styles.budget}>
              <Text variant="caption-2" color="secondary">
                Бюджет
              </Text>
              {project.budgetAmount === null ? (
                <Text variant="caption-1" color="secondary">
                  Бюджет не задан
                </Text>
              ) : (
                <Text variant="body-2" className={styles.budgetValue}>
                  {formatKopecks(project.budgetAmount, project.currency)}
                </Text>
              )}
            </div>
          </Card>
        ))}
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Проекты"
        subtitle="Учёт доходов и расходов в разрезе проектов"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="project-create-button">
            <Plus width={16} height={16} aria-hidden />
            Новый проект
          </Button>
        }
      />

      <div className={styles.toolbar}>
        <div className={styles.search}>
          <TextInput
            size="m"
            value={search}
            onUpdate={setSearch}
            hasClear
            placeholder="Поиск по названию, коду, заказчику"
            aria-label="Поиск по проектам"
            startContent={<Icon data={Magnifier} size={16} />}
            qa="project-search"
          />
        </div>
        <Select
          width={220}
          value={[status ?? 'all']}
          options={[
            { value: 'all', content: 'Все статусы' },
            ...PROJECT_STATUSES.map((value) => ({
              value,
              content: PROJECT_STATUS_LABELS[value],
            })),
          ]}
          onUpdate={(value) => {
            const next = value[0] ?? 'all';
            setStatus(next === 'all' ? null : (next as ProjectStatus));
          }}
          aria-label="Статус"
          qa="project-status-filter"
        />
      </div>

      {content}

      {visibleProjects.length > 0 && projectsQuery.data && projectsQuery.data.total > 0 ? (
        <div className={styles.footer}>
          <Text variant="body-1" color="secondary">
            {projectsCountLabel(foundCount)}
          </Text>
          <DataPagination
            page={projectsQuery.data}
            onPageChange={paging.onPageChange}
            showTotal={false}
          />
        </div>
      ) : null}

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
