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

import { useState } from 'react';
import { Button, DropdownMenu, Label, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Eye, Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import type { CreateUserPayload, UpdateUserPayload, User } from '../../entities/user';
import { useAuthStore } from '../../features/auth/model/auth-store';
import { useUsersQuery } from '../../features/auth/api/auth-api';
import { useCreateUserMutation, useDeleteUserMutation, useUpdateUserMutation } from '../../features/users/api/users-api';
import { useRolesQuery } from '../../features/rbac/api/rbac-api';
import { UserFormModal } from '../../features/users/ui/user-form-modal';
import { UserViewModal } from '../../features/users/ui/user-view-modal';
import styles from './users-page.module.css';

/** ФИО пользователя. */
function fullName(user: User): string {
  return [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim();
}

function UserNameCell({ user }: { user: User }) {
  const name = fullName(user);
  return (
    <span className={styles.nameCell}>
      {name !== '' ? <Text qa={`users-name-${user.userId}`}>{name}</Text> : <Text color="secondary">—</Text>}
    </span>
  );
}

function UserRoleCell({ roles }: { roles: string[] }) {
  if (roles.length === 0) {
    return <Text color="secondary">—</Text>;
  }
  return (
    <span className={styles.roleCell}>
      {roles.map((role) => (
        <Label key={role} size="xs" theme="info" qa={`users-role-${role}`}>{role}</Label>
      ))}
    </span>
  );
}

function UserRowActions({
  user,
  isSelf,
  onView,
  onEdit,
  onDelete,
}: {
  user: User;
  isSelf: boolean;
  onView: (user: User) => void;
  onEdit: (user: User) => void;
  onDelete: (user: User) => void;
}) {
  return (
    <DropdownMenu
      aria-label={`Действия с пользователем «${user.email}»`}
      items={[
        {
          action: () => onView(user),
          text: 'Просмотреть',
          iconStart: <Eye width={16} height={16} />,
          qa: `users-view-${user.userId}`,
        },
        {
          action: () => onEdit(user),
          text: 'Редактировать',
          iconStart: <Pencil width={16} height={16} />,
          qa: `users-edit-${user.userId}`,
        },
        {
          action: () => onDelete(user),
          text: isSelf ? 'Удалить (нельзя удалить себя)' : 'Удалить',
          iconStart: <TrashBin width={16} height={16} />,
          disabled: isSelf,
          qa: `users-delete-${user.userId}`,
        },
      ]}
    />
  );
}

/** Users admin page (admin only): GET/POST /users, PATCH/DELETE /users/{id}. */
export function UsersPage() {
  const usersQuery = useUsersQuery();
  const rolesQuery = useRolesQuery();
  const currentUserId = useAuthStore((s) => s.userId);

  const createMutation = useCreateUserMutation();
  const updateMutation = useUpdateUserMutation();
  const deleteMutation = useDeleteUserMutation();

  const [formModalOpen, setFormModalOpen] = useState(false);
  const [formModalMode, setFormModalMode] = useState<'create' | 'edit'>('create');
  const [editingUser, setEditingUser] = useState<User | null>(null);
  const [viewingUser, setViewingUser] = useState<User | null>(null);
  const [deletingUser, setDeletingUser] = useState<User | null>(null);

  const handleCreateUser = () => {
    setFormModalMode('create');
    setEditingUser(null);
    setFormModalOpen(true);
  };

  const handleEditUser = (user: User) => {
    setFormModalMode('edit');
    setEditingUser(user);
    setFormModalOpen(true);
  };

  const handleFormSubmit = async (payload: CreateUserPayload | UpdateUserPayload) => {
    if (formModalMode === 'create') {
      const created = await createMutation.mutateAsync(payload as CreateUserPayload);
      notifySuccess('Пользователь создан', `${created.email} (ID ${created.userId})`);
    } else if (editingUser) {
      const updated = await updateMutation.mutateAsync({ userId: editingUser.userId, payload });
      notifySuccess('Пользователь обновлён', updated.email);
    }
    setFormModalOpen(false);
  };

  const handleDeleteConfirm = () => {
    if (!deletingUser) return;
    deleteMutation.mutate(deletingUser.userId, {
      onSuccess: () => {
        notifySuccess('Пользователь удалён', deletingUser.email);
        setDeletingUser(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить пользователя', error.message);
        setDeletingUser(null);
      },
    });
  };

  const roleNames = (rolesQuery.data ?? []).map((role) => role.name);

  const columns: TableColumnConfig<User>[] = [
    {
      id: 'userId',
      name: 'ID',
      template: (user) => <Text variant="code-2" qa={`users-id-${user.userId}`}>{user.userId}</Text>,
    },
    {
      id: 'name',
      name: 'ФИО',
      template: (user) => <UserNameCell user={user} />,
    },
    {
      id: 'email',
      name: 'Email',
      template: (user) => <Text qa={`users-email-${user.userId}`}>{user.email}</Text>,
    },
    {
      id: 'phone',
      name: 'Телефон',
      template: (user) => (user.phone ? <Text>{user.phone}</Text> : <Text color="secondary">—</Text>),
    },
    {
      id: 'roles',
      name: 'Роль',
      template: (user) => <UserRoleCell roles={user.roles} />,
    },
    {
      id: 'actions',
      name: '',
      template: (user) => (
        <UserRowActions
          user={user}
          isSelf={currentUserId === user.userId}
          onView={setViewingUser}
          onEdit={handleEditUser}
          onDelete={setDeletingUser}
        />
      ),
    },
  ];

  const users = usersQuery.data ?? [];

  let content: React.ReactNode;
  if (usersQuery.isLoading) {
    content = <SectionLoader />;
  } else if (usersQuery.isError) {
    content = (
      <ErrorState message={usersQuery.error.message} onRetry={() => void usersQuery.refetch()} />
    );
  } else if (users.length === 0) {
    content = (
      <EmptyState
        title="Пользователи не найдены"
        description="Нажмите «Добавить пользователя», чтобы создать учётную запись"
      />
    );
  } else {
    content = <Table columns={columns} data={users} qa="users-table" width="max" />;
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Пользователи"
        subtitle="Учётные записи системы: профиль, роли и доступ к разделам"
        actions={
          <Button view="action" onClick={handleCreateUser} qa="users-create">
            <Plus width={16} height={16} />
            Добавить пользователя
          </Button>
        }
      />

      <ContentCard className={styles.tableCard} ariaLabel="Таблица пользователей">
        {content}
      </ContentCard>

      <UserFormModal
        open={formModalOpen}
        mode={formModalMode}
        user={formModalMode === 'edit' ? editingUser : null}
        roles={roleNames}
        onClose={() => setFormModalOpen(false)}
        onSubmit={handleFormSubmit}
      />

      <UserViewModal
        open={viewingUser !== null}
        user={viewingUser}
        onClose={() => setViewingUser(null)}
      />

      <ConfirmDialog
        open={deletingUser !== null}
        title={`Удалить пользователя «${deletingUser?.email ?? ''}»?`}
        message="Будут сняты все роли и удалена учётная запись (сессии пользователя завершатся). Действие необратимо."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDeleteConfirm}
        onClose={() => setDeletingUser(null)}
      />
    </div>
  );
}