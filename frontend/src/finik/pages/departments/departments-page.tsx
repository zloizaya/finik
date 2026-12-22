'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, DropdownMenu, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { DropdownMenuItem, TableColumnConfig } from '@gravity-ui/uikit';
import { EllipsisVertical, Plus, Power, TrashBin } from '@gravity-ui/icons';
import {
  ConfirmDialog,
  ContentCard,
  EmptyState,
  ErrorState,
  PageHeader,
  SectionLoader,
} from '../../shared/ui';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { buildDepartmentRows, type DepartmentRow } from '../../entities/department';
import {
  useCreateDepartmentMutation,
  useDeleteDepartmentMutation,
  useDepartmentTreeQuery,
  useDepartmentsQuery,
  useUpdateDepartmentMutation,
  type DepartmentPayload,
} from '../../features/departments/api/departments-api';
import styles from './departments-page.module.css';

function DepartmentRowActions({
  department,
  onToggle,
  onDelete,
}: {
  department: DepartmentRow;
  onToggle: (department: DepartmentRow) => void;
  onDelete: (department: DepartmentRow) => void;
}) {
  const items: DropdownMenuItem[] = [
    {
      action: () => onToggle(department),
      text: department.isActive ? 'Деактивировать' : 'Активировать',
      iconStart: <Power width={16} height={16} />,
      qa: `department-toggle-${department.id}`,
    },
    {
      action: () => onDelete(department),
      text: 'Удалить',
      theme: 'danger',
      iconStart: <TrashBin width={16} height={16} />,
      qa: `department-delete-${department.id}`,
    },
  ];

  return (
    <DropdownMenu
      defaultSwitcherProps={{ 'aria-label': `Действия с подразделением «${department.name}»` }}
      icon={<EllipsisVertical width={16} height={16} />}
      items={items}
    />
  );
}

export function DepartmentsPage() {
  const [createOpen, setCreateOpen] = useState(false);
  const [deleting, setDeleting] = useState<DepartmentRow | null>(null);
  const query = useDepartmentTreeQuery();
  const departmentsQuery = useDepartmentsQuery({ isActive: true });
  const create = useCreateDepartmentMutation();
  const update = useUpdateDepartmentMutation();
  const remove = useDeleteDepartmentMutation();

  const rows = useMemo(() => buildDepartmentRows(query.data ?? []), [query.data]);

  const handleToggle = (department: DepartmentRow) => {
    update.mutate(
      { id: department.id, payload: { isActive: !department.isActive } },
      {
        onSuccess: () => notifySuccess('Статус подразделения изменён'),
        onError: (error) => notifyError('Не удалось изменить подразделение', error.message),
      },
    );
  };

  const handleDelete = () => {
    if (!deleting) return;
    remove.mutate(deleting.id, {
      onSuccess: () => {
        notifySuccess('Подразделение удалено', deleting.name);
        setDeleting(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить подразделение', error.message);
        setDeleting(null);
      },
    });
  };

  const columns: TableColumnConfig<DepartmentRow>[] = [
    {
      id: 'name',
      name: 'Подразделение',
      template: (department) => (
        <span
          className={styles.name}
          style={{ paddingInlineStart: department.depth * 20 }}
        >
          {department.name}
        </span>
      ),
    },
    {
      id: 'code',
      name: 'Код',
      template: (department) =>
        department.code ? department.code : <Text color="secondary">—</Text>,
    },
    {
      id: 'parent',
      name: 'Родитель',
      template: (department) =>
        department.parentName ? department.parentName : <Text color="secondary">—</Text>,
    },
    {
      id: 'responsible',
      name: 'Ответственный',
      template: (department) =>
        department.responsibleUserName ? (
          department.responsibleUserName
        ) : (
          <Text color="secondary">—</Text>
        ),
    },
    {
      id: 'active',
      name: 'Статус',
      template: (department) => (
        <Label size="xs" theme={department.isActive ? 'success' : 'unknown'}>
          {department.isActive ? 'Активно' : 'Неактивно'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      sticky: 'end',
      width: 60,
      template: (department) => (
        <DepartmentRowActions
          department={department}
          onToggle={handleToggle}
          onDelete={setDeleting}
        />
      ),
    },
  ];

  let content: React.ReactNode;
  if (query.isLoading) {
    content = <SectionLoader />;
  } else if (query.isError) {
    content = (
      <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
    );
  } else if (rows.length === 0) {
    content = (
      <EmptyState
        title="Подразделений нет"
        description="Создайте подразделение и укажите его в операциях"
        action={
          <Button view="action" onClick={() => setCreateOpen(true)}>
            <Plus width={16} height={16} aria-hidden />
            Новое подразделение
          </Button>
        }
      />
    );
  } else {
    content = (
      <div className={styles.tableWrap}>
        <Table
          columns={columns}
          data={rows}
          getRowId={(department) => String(department.id)}
          qa="departments-table"
          width="max"
          aria-label="Подразделения"
        />
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Подразделения"
        subtitle="Организационная структура для управленческой аналитики"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="department-create">
            <Plus width={16} height={16} aria-hidden /> Новое подразделение
          </Button>
        }
      />

      <ContentCard className={styles.tableCard} ariaLabel="Структура подразделений">
        {content}
      </ContentCard>

      <CreateDepartmentDialog
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        parentOptions={(departmentsQuery.data ?? []).map((department) => ({
          value: String(department.id),
          content: department.name,
        }))}
        onCreate={(payload) => create.mutate(payload, {
          onSuccess: () => { notifySuccess('Подразделение создано'); setCreateOpen(false); },
          onError: (error) => notifyError('Не удалось создать подразделение', error.message),
        })}
      />

      <ConfirmDialog
        open={deleting !== null}
        title="Удалить подразделение?"
        message={
          <>
            Подразделение «{deleting?.name}» будет удалено. Сотрудники и операции
            сохранятся, но привязка к подразделению будет потеряна.
          </>
        }
        confirmLabel="Удалить"
        danger
        loading={remove.isPending}
        onConfirm={handleDelete}
        onClose={() => setDeleting(null)}
      />
    </div>
  );
}

function CreateDepartmentDialog({
  open,
  onClose,
  parentOptions,
  onCreate,
}: {
  open: boolean;
  onClose: () => void;
  parentOptions: { value: string; content: string }[];
  onCreate: (payload: DepartmentPayload) => void;
}) {
  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [parentId, setParentId] = useState('');
  const [description, setDescription] = useState('');

  return (
    <Dialog open={open} onClose={onClose} size="s" aria-label="Новое подразделение">
      <Dialog.Header caption="Новое подразделение" />
      <Dialog.Body>
        <div style={{ display: 'grid', gap: 12 }}>
          <TextInput label="Название" value={name} onUpdate={setName} qa="department-name" />
          <TextInput label="Код" value={code} onUpdate={setCode} qa="department-code" />
          <Select
            label="Родительское подразделение"
            placeholder="Без родителя"
            value={parentId === '' ? [] : [parentId]}
            options={[{ value: '', content: 'Без родителя' }, ...parentOptions]}
            filterable
            onUpdate={(value) => setParentId(value[0] ?? '')}
            width="max"
            qa="department-parent"
          />
          <TextInput label="Описание" value={description} onUpdate={setDescription} />
          <Text color="secondary">Дочерние подразделения не удаляются вместе с родителем.</Text>
        </div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        onClickButtonApply={() => onCreate({
          name: name.trim(),
          code: code.trim() === '' ? null : code.trim(),
          parentId: parentId === '' ? null : Number(parentId),
          description: description.trim() === '' ? null : description.trim(),
        })}
        textButtonApply="Создать"
        textButtonCancel="Отмена"
      />
    </Dialog>
  );
}
