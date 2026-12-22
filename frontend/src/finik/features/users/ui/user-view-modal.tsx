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

import { Button, Text } from '@gravity-ui/uikit';
import { AppDialog, type AppDialogVariant } from '@/finik/shared/ui/app-dialog';
import type { User } from '../../../entities/user';
import styles from './user-view-modal.module.css';

function Row({ label, value, qa }: { label: string; value: string; qa?: string }) {
  return (
    <div className={styles.row}>
      <Text className={styles.label} as="span">{label}</Text>
      <Text qa={qa ?? undefined} className={styles.value}>{value}</Text>
    </div>
  );
}

/** Read-only user details dialog. */
export function UserViewModal({
  open,
  user,
  onClose,
  variant = 'modal',
}: {
  open: boolean;
  user: User | null;
  onClose: () => void;
  variant?: AppDialogVariant;
}) {
  const fullName = user
    ? [user.lastName, user.firstName, user.middleName].filter(Boolean).join(' ').trim() || '—'
    : '—';

  return (
    <AppDialog
      open={open}
      onClose={onClose}
      qa="user-view-dialog"
      title={user ? `Пользователь «${user.email}»` : 'Пользователь'}
      variant={variant}
      placement="right"
      size={variant === 'offcanvas' ? 480 : 'm'}
      footer={
        <Button type="button" view="normal" size="l" width="max" onClick={onClose}>
          Закрыть
        </Button>
      }
    >
      <div className={styles.stack}>
        <Row label="ID" value={user?.userId ?? '—'} qa="user-view-id" />
        <Row label="Email" value={user?.email ?? '—'} qa="user-view-email" />
        <Row label="ФИО" value={fullName} qa="user-view-name" />
        <Row label="Телефон" value={user?.phone ?? '—'} qa="user-view-phone" />
        <Row
          label="Роли"
          value={user && user.roles.length > 0 ? user.roles.join(', ') : '—'}
          qa="user-view-roles"
        />
      </div>
    </AppDialog>
  );
}
