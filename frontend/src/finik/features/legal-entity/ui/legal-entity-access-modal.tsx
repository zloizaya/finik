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
import { Button, Select, Table, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { TrashBin } from '@gravity-ui/icons';
import {
  legalEntityUserName,
  type LegalEntity,
  type LegalEntityAccess,
} from '../../../entities/legal-entity';
import { notifyError, notifySuccess } from '../../../shared/lib/toasts';
import {
  EmptyState,
  ErrorState,
  SectionLoader,
} from '../../../shared/ui';
import { useUsersQuery } from '../../auth/api/auth-api';
import {
  useGrantLegalEntityAccessMutation,
  useLegalEntityAccessQuery,
  useRevokeLegalEntityAccessMutation,
} from '../api/legal-entity-api';
import styles from './legal-entity-access-modal.module.css';

function userLabel(user: {
  userId: string;
  email: string | null;
  firstName: string | null;
  lastName: string | null;
  middleName: string | null;
}): string {
  return legalEntityUserName(user);
}

/** Управление доступом пользователей к юрлицу (только admin). */
export function LegalEntityAccessModal({
  open,
  entity,
  canManage,
  onClose,
}: {
  open: boolean;
  entity: LegalEntity | null;
  canManage: boolean;
  onClose: () => void;
}) {
  const [newUserId, setNewUserId] = useState('');
  const legalEntityId = entity?.id ?? null;

  const accessQuery = useLegalEntityAccessQuery(legalEntityId);
  const usersQuery = useUsersQuery(open && canManage);
  const grantMutation = useGrantLegalEntityAccessMutation();
  const revokeMutation = useRevokeLegalEntityAccessMutation();

  const grant = () => {
    if (legalEntityId === null || newUserId === '') return;
    grantMutation.mutate(
      { legalEntityId, userId: Number(newUserId) },
      {
        onSuccess: () => {
          notifySuccess('Доступ предоставлен');
          setNewUserId('');
        },
        onError: (error) => notifyError('Не удалось предоставить доступ', error.message),
      },
    );
  };

  const revoke = (userId: string) => {
    if (legalEntityId === null) return;
    revokeMutation.mutate(
      { legalEntityId, userId },
      {
        onSuccess: () => notifySuccess('Доступ отозван'),
        onError: (error) => notifyError('Не удалось отозвать доступ', error.message),
      },
    );
  };

  const columns: TableColumnConfig<LegalEntityAccess>[] = [
    {
      id: 'name',
      name: 'Пользователь',
      template: (row) => legalEntityUserName(row),
    },
    {
      id: 'email',
      name: 'Email',
      template: (row) => row.email ?? <Text color="secondary">—</Text>,
    },
    {
      id: 'actions',
      name: '',
      align: 'end',
      template: (row) =>
        canManage ? (
          <Button view="flat-danger" size="s" onClick={() => revoke(row.userId)} qa={`legal-entity-access-revoke-${row.userId}`}>
            <TrashBin width={16} height={16} aria-hidden />
          </Button>
        ) : null,
    },
  ];

  const users = usersQuery.data ?? [];
  const accessRows = accessQuery.data ?? [];
  const grantedIds = new Set(accessRows.map((row) => row.userId));
  const availableUsers = users.filter((user) => !grantedIds.has(user.userId));

  let body: React.ReactNode;
  if (accessQuery.isLoading) {
    body = <SectionLoader />;
  } else if (accessQuery.isError) {
    body = <ErrorState message={accessQuery.error.message} onRetry={() => void accessQuery.refetch()} />;
  } else if (accessRows.length === 0) {
    body = <EmptyState title="Нет пользователей" description="Предоставьте доступ сотрудникам к юрлицу" />;
  } else {
    body = (
      <Table
        columns={columns}
        data={accessRows}
        getRowId={(row) => row.userId}
        width="max"
        qa="legal-entity-access-table"
      />
    );
  }

  return (
    <Dialog open={open} onClose={onClose} qa="legal-entity-access-dialog" size="l">
      <Dialog.Header caption={`Доступ к юрлицу «${entity?.name ?? ''}»`} />
      <Dialog.Body>
        {canManage ? (
          <div className={styles.addRow}>
            <div className={styles.userField}>
              <Select
                label="Пользователь"
                width="max"
                value={newUserId ? [newUserId] : []}
                filterable
                filterPlaceholder="Поиск по ФИО или email"
                loading={usersQuery.isLoading}
                hasClear
                onUpdate={(value) => setNewUserId(value[0] ?? '')}
                qa="legal-entity-access-user-select"
              >
                {availableUsers.map((user) => (
                  <Select.Option key={user.userId} value={user.userId}>
                    {userLabel(user)}
                  </Select.Option>
                ))}
              </Select>
            </div>
            <div className={styles.addButtonWrap}>
              <Button
                view="action"
                disabled={newUserId === ''}
                loading={grantMutation.isPending}
                onClick={grant}
                qa="legal-entity-access-grant"
              >
                Предоставить доступ
              </Button>
            </div>
          </div>
        ) : (
          <Text color="secondary">Только пользователи с ролью admin могут предоставлять доступ.</Text>
        )}
        <div className={styles.list}>{body}</div>
      </Dialog.Body>
      <Dialog.Footer
        onClickButtonCancel={onClose}
        textButtonCancel="Закрыть"
        onClickButtonApply={() => void onClose()}
        textButtonApply="Готово"
      />
    </Dialog>
  );
}