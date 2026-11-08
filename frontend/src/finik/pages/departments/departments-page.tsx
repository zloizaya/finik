'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Button, Dialog, Label, Select, Table, Text, TextInput } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Plus, TrashBin } from '@gravity-ui/icons';
import { ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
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

export function DepartmentsPage() {
  const [createOpen, setCreateOpen] = useState(false);
  const query = useDepartmentTreeQuery();
  const departmentsQuery = useDepartmentsQuery({ isActive: true });
  const create = useCreateDepartmentMutation();
  const update = useUpdateDepartmentMutation();
  const remove = useDeleteDepartmentMutation();

  const rows = useMemo(() => buildDepartmentRows(query.data ?? []), [query.data]);

  const columns: TableColumnConfig<DepartmentRow>[] = [
    {
      id: 'name',
      name: 'Подразделение',
      template: (department) => (
        <span style={{ paddingLeft: department.depth * 20 }}>{department.name}</span>
      ),
    },
    { id: 'code', name: 'Код', template: (department) => department.code ?? '—' },
    {
      id: 'parent',
      name: 'Родитель',
      template: (department) => department.parentName ?? '—',
    },
    {
      id: 'responsible',
      name: 'Ответственный',
      template: (department) => department.responsibleUserName ?? '—',
    },
    {
      id: 'active',
      name: 'Статус',
      template: (department) => (
        <Label size="xs" theme={department.isActive ? 'success' : 'utility'}>
          {department.isActive ? 'Активно' : 'Неактивно'}
        </Label>
      ),
    },
    {
      id: 'actions',
      name: '',
      template: (department) => (
        <div style={{ display: 'flex', gap: 4 }}>
          <Button
            view="flat"
            size="s"
            onClick={() => update.mutate(
              { id: department.id, payload: { isActive: !department.isActive } },
              {
                onSuccess: () => notifySuccess('Статус подразделения изменён'),
                onError: (error) => notifyError('Не удалось изменить подразделение', error.message),
              },
            )}
            qa={`department-toggle-${department.id}`}
          >
            {department.isActive ? 'Деактивировать' : 'Активировать'}
          </Button>
          <Button
            view="flat-danger"
            size="s"
            onClick={() => remove.mutate(department.id, {
              onSuccess: () => notifySuccess('Подразделение удалено'),
              onError: (error) => notifyError('Не удалось удалить подразделение', error.message),
            })}
            qa={`department-delete-${department.id}`}
          >
            <TrashBin width={16} height={16} aria-hidden />
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div>
      <PageHeader
        title="Подразделения"
        subtitle="Организационная структура для управленческой аналитики"
        actions={
          <Button view="action" onClick={() => setCreateOpen(true)} qa="department-create">
            <Plus width={16} height={16} aria-hidden /> Новое подразделение
          </Button>
        }
      />

      {query.isLoading ? (
        <SectionLoader />
      ) : query.isError ? (
        <ErrorState message={query.error.message} onRetry={() => void query.refetch()} />
      ) : rows.length === 0 ? (
        <EmptyState title="Подразделений нет" description="Создайте подразделение и укажите его в операциях" />
      ) : (
        <ContentCard ariaLabel="Структура подразделений">
          <Table columns={columns} data={rows} qa="departments-table" width="max" />
        </ContentCard>
      )}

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
