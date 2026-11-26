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
import { Button, Disclosure, DropdownMenu, Label, Select, Table, Text } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { Pencil, Plus, TrashBin } from '@gravity-ui/icons';
import { notifyError, notifySuccess } from '../../shared/lib/toasts';
import { ConfirmDialog, ContentCard, EmptyState, ErrorState, PageHeader, SectionLoader } from '../../shared/ui';
import type { CreateRolePayload, Role, UpdateRolePayload } from '../../entities/rbac';
import { useUsersQuery } from '../../features/auth/api/auth-api';
import type { UserSummary } from '../../features/auth/api/auth-api';
import {
  useAssignRoleMutation,
  useCreateRoleMutation,
  useDeleteRoleMutation,
  usePermissionsQuery,
  useRevokeRoleMutation,
  useRbacSyncMutation,
  useRolesQuery,
  useUpdateRoleMutation,
} from '../../features/rbac/api/rbac-api';
import { RoleFormModal } from '../../features/rbac/ui/role-form-modal';
import styles from './rbac-page.module.css';

/** ФИО пользователя или email, если ФИО не заполнено. */
function userLabel(user: UserSummary): string {
  const fullName = [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim();
  return fullName !== '' ? `${fullName} (${user.email})` : user.email;
}

function PermissionList({ permissions }: { permissions: string[] }) {
  return (
    <ul className={styles.permissionItems}>
      {permissions.map((permission) => (
        <li key={permission} className={styles.permissionName}>
          {permission}
        </li>
      ))}
    </ul>
  );
}

function RolePermissionsCell({ permissions }: { permissions: string[] }) {
  if (permissions.length === 0) {
    return <Text color="secondary">Нет прав</Text>;
  }
  return (
    <Disclosure summary={`Права (${permissions.length})`}>
      <div className={styles.rolePermissionsList}>
        <PermissionList permissions={permissions} />
      </div>
    </Disclosure>
  );
}

function RoleRowActions({
  role,
  onEdit,
  onDelete,
}: {
  role: Role;
  onEdit: (role: Role) => void;
  onDelete: (role: Role) => void;
}) {
  const deleteLabel = role.system
    ? 'Удалить (системная роль)'
    : role.userCount > 0
      ? `Удалить (назначена: ${role.userCount})`
      : 'Удалить';
  return (
    <DropdownMenu
      aria-label={`Действия с ролью «${role.name}»`}
      items={[
        {
          action: () => onEdit(role),
          text: 'Изменить',
          iconStart: <Pencil width={16} height={16} />,
          qa: `rbac-role-edit-${role.name}`,
        },
        {
          action: () => onDelete(role),
          text: deleteLabel,
          iconStart: <TrashBin width={16} height={16} />,
          disabled: role.system || role.userCount > 0,
          qa: `rbac-role-delete-${role.name}`,
        },
      ]}
    />
  );
}

/** Roles & permissions page (admin only): GET /rbac/roles, /rbac/permissions, assign/revoke, sync. */
export function RbacPage() {
  const rolesQuery = useRolesQuery();
  const permissionsQuery = usePermissionsQuery();
  const usersQuery = useUsersQuery();
  const syncMutation = useRbacSyncMutation();
  const assignMutation = useAssignRoleMutation();
  const revokeMutation = useRevokeRoleMutation();
  const createMutation = useCreateRoleMutation();
  const updateMutation = useUpdateRoleMutation();
  const deleteMutation = useDeleteRoleMutation();

  // User picks a role and a target user explicitly (no defaults), so the state is
  // only set through the selects below.
  const [roleName, setRoleName] = useState('');
  const [userIdDraft, setUserIdDraft] = useState<string | null>(null);
  const userId = userIdDraft ?? '';

  const [roleModalOpen, setRoleModalOpen] = useState(false);
  const [roleModalMode, setRoleModalMode] = useState<'create' | 'edit'>('create');
  const [editingRole, setEditingRole] = useState<Role | null>(null);
  const [deletingRole, setDeletingRole] = useState<Role | null>(null);

  const canSubmit = roleName !== '' && userId.trim() !== '';

  const handleSync = () => {
    syncMutation.mutate(undefined, {
      onSuccess: (result) => notifySuccess(`Синхронизация выполнена, создано: ${result?.created ?? 0}`),
      onError: (error) => notifyError('Не удалось синхронизировать права', error.message),
    });
  };

  const handleCreateRole = () => {
    setRoleModalMode('create');
    setEditingRole(null);
    setRoleModalOpen(true);
  };

  const handleEditRole = (role: Role) => {
    setRoleModalMode('edit');
    setEditingRole(role);
    setRoleModalOpen(true);
  };

  const handleRoleSubmit = async (payload: CreateRolePayload | UpdateRolePayload) => {
    if (roleModalMode === 'create') {
      await createMutation.mutateAsync(payload as CreateRolePayload);
      notifySuccess('Роль создана', (payload as CreateRolePayload).name);
    } else if (editingRole) {
      await updateMutation.mutateAsync({ roleName: editingRole.name, payload });
      notifySuccess('Роль обновлена', editingRole.name);
    }
    setRoleModalOpen(false);
  };

  const handleDeleteConfirm = () => {
    if (!deletingRole) return;
    deleteMutation.mutate(deletingRole.name, {
      onSuccess: () => {
        notifySuccess('Роль удалена', deletingRole.name);
        if (roleName === deletingRole.name) setRoleName('');
        setDeletingRole(null);
      },
      onError: (error) => {
        notifyError('Не удалось удалить роль', error.message);
        setDeletingRole(null);
      },
    });
  };

  const handleAssign = () => {
    if (!canSubmit) return;
    assignMutation.mutate(
      { roleName, userId: userId.trim() },
      {
        onSuccess: (assignment) =>
          notifySuccess('Роль назначена', `${roleName} → пользователь ${assignment.userId}`),
        onError: (error) => notifyError('Не удалось назначить роль', error.message),
      },
    );
  };

  const handleRevoke = () => {
    if (!canSubmit) return;
    revokeMutation.mutate(
      { roleName, userId: userId.trim() },
      {
        onSuccess: (assignment) =>
          notifySuccess('Роль отозвана', `${roleName} → пользователь ${assignment.userId}`),
        onError: (error) => {
          // includes 422 «роль не была назначена» — показываем сообщение сервера
          notifyError('Не удалось отозвать роль', error.message);
        },
      },
    );
  };

  const columns: TableColumnConfig<Role>[] = [
    {
      id: 'name',
      name: 'Роль',
      template: (role) => (
        <span className={styles.roleNameCell}>
          <Label theme="utility" size="xs" qa={`rbac-role-${role.name}`}>{role.name}</Label>
          {role.system ? <Label size="xs" qa={`rbac-role-system-${role.name}`}>системная</Label> : null}
        </span>
      ),
    },
    {
      id: 'description',
      name: 'Описание',
      template: (role) => <Text>{role.description}</Text>,
    },
    {
      id: 'users',
      name: 'Пользователей',
      template: (role) => <Text>{role.userCount}</Text>,
    },
    {
      id: 'permissions',
      name: 'Права',
      template: (role) => <RolePermissionsCell permissions={role.permissions} />,
    },
    {
      id: 'objects',
      name: 'Ограничения',
      template: (role) => {
        const parts: string[] = [];
        if (role.walletIds.length > 0) parts.push(`кошельки: ${role.walletIds.length}`);
        if (role.budgetIds.length > 0) parts.push(`бюджеты: ${role.budgetIds.length}`);
        return parts.length > 0 ? <Text>{parts.join(', ')}</Text> : <Text color="secondary">нет</Text>;
      },
    },
    {
      id: 'actions',
      name: '',
      template: (role) => (
        <RoleRowActions role={role} onEdit={handleEditRole} onDelete={setDeletingRole} />
      ),
    },
  ];

  const roles = rolesQuery.data ?? [];
  const permissions = permissionsQuery.data?.permissions ?? [];
  const users = usersQuery.data ?? [];

  interface AssignRow {
    id: string;
    label: string;
    control: React.ReactNode;
  }

  const assignColumns: TableColumnConfig<AssignRow>[] = [
    {
      id: 'label',
      name: 'Поле',
      template: (row) => <Text>{row.label}</Text>,
    },
    {
      id: 'control',
      name: 'Значение',
      template: (row) => row.control,
    },
  ];

  const assignRows: AssignRow[] = [
    {
      id: 'role',
      label: 'Роль',
      control: (
        <Select
          placeholder="Выберите роль"
          width="max"
          value={roleName ? [roleName] : []}
          onUpdate={(values) => setRoleName(values[0] ?? '')}
          disabled={rolesQuery.isLoading || roles.length === 0}
          qa="rbac-role-select"
        >
          {roles.map((role) => (
            <Select.Option key={role.name} value={role.name}>
              {role.name}
            </Select.Option>
          ))}
        </Select>
      ),
    },
    {
      id: 'user',
      label: 'Пользователь',
      control: (
        <Select
          placeholder="Выберите пользователя"
          width="max"
          filterable
          filterPlaceholder="Поиск по ФИО или логину"
          value={userId ? [userId] : []}
          onUpdate={(values) => setUserIdDraft(values[0] ?? null)}
          disabled={usersQuery.isLoading || users.length === 0}
          qa="rbac-user-select"
        >
          {users.map((user) => (
            <Select.Option key={user.userId} value={user.userId}>
              {userLabel(user)}
            </Select.Option>
          ))}
        </Select>
      ),
    },
    {
      id: 'actions',
      label: 'Действия',
      control: (
        <div className={styles.assignButtons}>
          <Button
            view="action"
            onClick={handleAssign}
            disabled={!canSubmit}
            loading={assignMutation.isPending}
            qa="rbac-assign"
          >
            Назначить
          </Button>
          <Button
            view="outlined-danger"
            onClick={handleRevoke}
            disabled={!canSubmit}
            loading={revokeMutation.isPending}
            qa="rbac-revoke"
          >
            Отозвать
          </Button>
        </div>
      ),
    },
  ];

  let rolesContent: React.ReactNode;
  if (rolesQuery.isLoading) {
    rolesContent = <SectionLoader />;
  } else if (rolesQuery.isError) {
    rolesContent = (
      <ErrorState message={rolesQuery.error.message} onRetry={() => void rolesQuery.refetch()} />
    );
  } else if (roles.length === 0) {
    rolesContent = (
      <EmptyState
        title="Роли не найдены"
        description="Нажмите «Синхронизировать права», чтобы создать роли и права по умолчанию"
      />
    );
  } else {
    rolesContent = <Table columns={columns} data={roles} qa="rbac-roles-table" width="max" />;
  }

  return (
    <div className={styles.page}>
      <PageHeader
        title="Роли и права"
        subtitle="Управление доступом: роли, права и их назначение пользователям"
        actions={
          <div className={styles.headerButtons}>
            <Button
              view="normal"
              onClick={handleCreateRole}
              qa="rbac-create-role"
            >
              <Plus width={16} height={16} />
              Создать роль
            </Button>
            <Button
              view="action"
              onClick={handleSync}
              loading={syncMutation.isPending}
              qa="rbac-sync"
            >
              Синхронизировать права
            </Button>
          </div>
        }
      />

      <ContentCard className={styles.tableCard} ariaLabel="Таблица ролей">
        {rolesContent}
      </ContentCard>

      <div className={styles.columns}>
        <ContentCard ariaLabel="Назначение роли">
          <Text variant="subheader-3" className={styles.cardHeader}>Назначение роли</Text>
          <Table
            columns={assignColumns}
            data={assignRows}
            qa="rbac-assign-table"
            width="max"
          />
        </ContentCard>
      </div>

      <RoleFormModal
        open={roleModalOpen}
        mode={roleModalMode}
        role={roleModalMode === 'edit' ? editingRole : null}
        permissions={permissions}
        modules={permissionsQuery.data?.modules}
        permissionModules={permissionsQuery.data?.permissionModules}
        onClose={() => setRoleModalOpen(false)}
        onSubmit={handleRoleSubmit}
      />

      <ConfirmDialog
        open={deletingRole !== null}
        title={`Удалить роль «${deletingRole?.name ?? ''}»?`}
        message="Пользователи, которым назначена эта роль, потеряют соответствующие права. Действие необратимо."
        confirmLabel="Удалить"
        danger
        loading={deleteMutation.isPending}
        onConfirm={handleDeleteConfirm}
        onClose={() => setDeletingRole(null)}
      />
    </div>
  );
}
