/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import { Avatar, Flex, Icon, Label, Text } from '@gravity-ui/uikit';
import { Dialog } from '@/finik/shared/ui/app-dialog';
import { ArrowRight, CircleCheck, Clock, Pencil, TrashBin } from '@gravity-ui/icons';
import type { AuditLog } from '../../../entities/audit';
import type { User } from '../../../entities/user';
import { useAuditHistoryQuery } from '../../audit/api/audit-api';
import { useUsersQuery } from '../../auth/api/auth-api';
import { useAuthStore } from '../../auth/model/auth-store';
import { EmptyState, ErrorState, SectionLoader } from '../../../shared/ui';
import { formatDateTimeRu } from '../../../shared/lib/date';
import {
  formatTaskChangeList,
  formatTaskChanges,
  formatUserName,
  normalizeTaskActionCode,
  resolveTaskAction,
} from './task-history-format';
import styles from './task-history.module.css';

interface HistoryEntry {
  key: string;
  log: AuditLog;
  logs: AuditLog[];
  updateLike: boolean;
  merged: boolean;
}

function initials(name: string): string {
  const letters = name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
  return letters || '?';
}

function actionCode(log: AuditLog): string | null {
  return normalizeTaskActionCode(log.changes.action);
}

function isUpdateLog(log: AuditLog): boolean {
  const code = actionCode(log);
  return code === 'task.update' || (code === null && log.action === 'update');
}

function entryTitle(entry: HistoryEntry): string {
  if (entry.merged) return 'Обновление задачи';
  const code = actionCode(entry.log);
  if (code === 'task.create') return 'Задача создана';
  if (code === 'task.move') {
    const changes = formatTaskChanges(entry.log);
    return changes.includes('→')
      ? `Изменение статуса: ${changes.replace(/^Статус:\s*/, '')}`
      : 'Изменение статуса';
  }
  if (code === 'task.update') return formatTaskChanges(entry.log) || 'Обновление задачи';
  return resolveTaskAction(entry.log).label;
}

function entryIcon(entry: HistoryEntry): { icon: typeof CircleCheck; className: string } {
  const code = actionCode(entry.log);
  if (code === 'task.create' || code === 'task.complete') {
    return { icon: CircleCheck, className: styles.iconSuccess };
  }
  if (code === 'task.move' || code === 'task.reopen' || code === 'task.assign') {
    return { icon: ArrowRight, className: styles.iconWarning };
  }
  if (code === 'task.update') {
    return { icon: Pencil, className: styles.iconInfo };
  }
  if (code === 'task.delete') {
    return { icon: TrashBin, className: styles.iconDanger };
  }
  return { icon: Clock, className: styles.iconMuted };
}

function HistoryDetails({ log, user }: { log: AuditLog; user: User | undefined }) {
  const action = resolveTaskAction(log);
  const changes = formatTaskChangeList(log);

  return (
    <Flex direction="column" gap="4">
      <Flex direction="column" gap="1">
        <Text variant="caption-2" color="secondary">
          Действие
        </Text>
        <div>
          <Label size="s" theme={action.theme}>
            {action.label}
          </Label>
        </div>
      </Flex>
      <Flex direction="column" gap="1">
        <Text variant="caption-2" color="secondary">
          Пользователь
        </Text>
        <Text variant="body-1">{formatUserName(user, log.userId)}</Text>
      </Flex>
      <Flex direction="column" gap="1">
        <Text variant="caption-2" color="secondary">
          Дата
        </Text>
        <Text variant="body-1">{formatDateTimeRu(log.createdAt)}</Text>
      </Flex>
      <Flex direction="column" gap="1">
        <Text variant="caption-2" color="secondary">
          Изменения
        </Text>
        {changes.length > 0 ? (
          <ul className={styles.changeList}>
            {changes.map((change) => (
              <li key={change}>
                <Text variant="body-1">{change}</Text>
              </li>
            ))}
          </ul>
        ) : (
          <Text variant="body-1" color="secondary">
            Без дополнительных деталей
          </Text>
        )}
      </Flex>
    </Flex>
  );
}

export function TaskHistory({ taskId }: { taskId: number }) {
  const canReadUsers = useAuthStore((state) => state.grants.users === true);
  const usersQuery = useUsersQuery(canReadUsers);
  const historyQuery = useAuditHistoryQuery('task', String(taskId));
  const [detail, setDetail] = useState<AuditLog | null>(null);

  const userById = useMemo(() => {
    const map = new Map<string, User>();
    for (const user of usersQuery.data ?? []) {
      map.set(user.userId, user);
    }
    return map;
  }, [usersQuery.data]);

  const entries = useMemo<HistoryEntry[]>(() => {
    const result: HistoryEntry[] = [];
    for (const log of historyQuery.data ?? []) {
      const updateLike = isUpdateLog(log);
      const last = result[result.length - 1];
      if (
        updateLike &&
        last &&
        last.updateLike &&
        last.log.createdAt.slice(0, 16) === log.createdAt.slice(0, 16) &&
        last.log.userId === log.userId
      ) {
        last.logs.push(log);
        last.merged = true;
        continue;
      }
      result.push({
        key: String(log.id),
        log,
        logs: [log],
        updateLike,
        merged: false,
      });
    }
    return result;
  }, [historyQuery.data]);

  if (historyQuery.isLoading) {
    return <SectionLoader label="Загрузка истории задачи" />;
  }

  if (historyQuery.isError) {
    return (
      <ErrorState
        message="Не удалось загрузить историю задачи."
        onRetry={() => void historyQuery.refetch()}
      />
    );
  }

  if (entries.length === 0) {
    return (
      <EmptyState title="История пуста" description="Изменений этой задачи пока не было" />
    );
  }

  return (
    <div className={styles.wrapper} data-qa="task-history">
      <div className={styles.timeline} data-qa="audit-history-table">
        {entries.map((entry) => {
          const action = resolveTaskAction(entry.log);
          const icon = entryIcon(entry);
          const name = formatUserName(userById.get(entry.log.userId ?? ''), entry.log.userId);
          const IconComponent = icon.icon;
          return (
            <button
              key={entry.key}
              type="button"
              className={styles.entry}
              onClick={() => setDetail(entry.log)}
            >
              <span className={`${styles.entryIcon} ${icon.className}`}>
                <Icon data={IconComponent} size={16} />
              </span>
              <span className={styles.entryBody}>
                <span className={styles.entryHeader}>
                  <Text variant="body-2" className={styles.entryTitle}>
                    {entryTitle(entry)}
                  </Text>
                  <Label size="s" theme={action.theme}>
                    {action.label}
                  </Label>
                </span>
                <span className={styles.entryUser}>
                  <Avatar size="xs" text={initials(name)} title={name} />
                  <Text variant="body-2">{name}</Text>
                  <Text variant="caption-2" color="secondary">
                    {formatDateTimeRu(entry.log.createdAt)}
                  </Text>
                </span>
              </span>
            </button>
          );
        })}
      </div>

      <Dialog
        open={detail !== null}
        onClose={() => setDetail(null)}
        size="m"
        aria-label="Детали истории задачи"
      >
        <Dialog.Header caption="Детали изменения" />
        <Dialog.Body>
          {detail ? (
            <HistoryDetails log={detail} user={userById.get(detail.userId ?? '')} />
          ) : null}
        </Dialog.Body>
        <Dialog.Footer onClickButtonCancel={() => setDetail(null)} textButtonCancel="Закрыть" />
      </Dialog>
    </div>
  );
}
