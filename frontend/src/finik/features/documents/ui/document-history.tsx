'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo } from 'react';
import { Icon } from '@gravity-ui/uikit';
import { ArrowRight, CircleCheck, Pencil, TrashBin } from '@gravity-ui/icons';
import { AUDIT_ACTION_LABELS, type AuditAction, type AuditLog } from '../../../entities/audit';
import type { User } from '../../../entities/user';
import { useAuditHistoryQuery } from '../../audit/api/audit-api';
import { summarizeChanges } from '../../audit/ui/audit-changes';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { formatDateTimeRu } from '../../../shared/lib/date';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import styles from './document-detail.module.css';

function formatUserName(user: User | undefined, userId: string | null): string {
  if (!userId) return 'Система';
  if (!user) return `User #${userId}`;

  const name = [user.lastName, user.firstName, user.middleName]
    .filter((part): part is string => Boolean(part && part.trim() !== ''))
    .join(' ')
    .trim();

  if (name !== '') return name;
  return user.email.trim() !== '' ? user.email : `User #${userId}`;
}

function ActionIcon({ action }: { action: AuditAction }) {
  switch (action) {
    case 'create':
    case 'restore':
    case 'approve':
      return (
        <span className={`${styles.entryIcon} ${styles.iconSuccess}`} aria-hidden>
          <Icon data={CircleCheck} size={16} />
        </span>
      );
    case 'update':
      return (
        <span className={`${styles.entryIcon} ${styles.iconInfo}`} aria-hidden>
          <Icon data={Pencil} size={16} />
        </span>
      );
    case 'delete':
    case 'reject':
      return (
        <span className={`${styles.entryIcon} ${styles.iconDanger}`} aria-hidden>
          <Icon data={TrashBin} size={16} />
        </span>
      );
    default:
      return (
        <span className={`${styles.entryIcon} ${styles.iconWarning}`} aria-hidden>
          <Icon data={ArrowRight} size={16} />
        </span>
      );
  }
}

function entrySummary(log: AuditLog): string {
  const summary = summarizeChanges(log);
  return summary === '—' ? '' : summary;
}

export function DocumentHistory({ documentId }: { documentId: number }) {
  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const usersQuery = useUsersQuery(canReadUsers);
  const historyQuery = useAuditHistoryQuery('document', String(documentId));

  const userById = useMemo(() => {
    const map = new Map<string, User>();
    for (const user of usersQuery.data ?? []) {
      map.set(user.userId, user);
    }
    return map;
  }, [usersQuery.data]);

  if (historyQuery.isLoading) return <SectionLoader />;
  if (historyQuery.isError) {
    return (
      <ErrorState
        message={historyQuery.error.message}
        onRetry={() => void historyQuery.refetch()}
      />
    );
  }

  const logs = historyQuery.data ?? [];
  if (logs.length === 0) {
    return <EmptyState title="История пуста" description="Изменения документа появятся здесь." />;
  }

  return (
    <ul className={styles.timeline} data-qa="document-history">
      {logs.map((log) => {
        const userName = formatUserName(
          log.userId ? userById.get(log.userId) : undefined,
          log.userId,
        );
        const summary = entrySummary(log);

        return (
          <li key={log.id} className={styles.entry} data-qa="document-history-entry">
            <ActionIcon action={log.action} />
            <div className={styles.entryBody}>
              <div className={styles.entryHeader}>
                <span className={styles.entryTitle}>
                  {AUDIT_ACTION_LABELS[log.action] ?? log.action}
                </span>
                <span className={styles.entryMeta}>
                  <span>{userName}</span>
                  <span aria-hidden>·</span>
                  <span>{formatDateTimeRu(log.createdAt)}</span>
                </span>
              </div>
              {summary !== '' ? <span className={styles.entryChanges}>{summary}</span> : null}
            </div>
          </li>
        );
      })}
    </ul>
  );
}
