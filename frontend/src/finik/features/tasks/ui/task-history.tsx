/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import {
  Dialog,
  Flex,
  Label,
  Table,
  Text,
  type TableColumnConfig,
} from '@gravity-ui/uikit';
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
  resolveTaskAction,
} from './task-history-format';
import styles from './task-history.module.css';

function HistoryDetails({
  log,
  user,
}: {
  log: AuditLog;
  user: User | undefined;
}) {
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

  const columns = useMemo<Array<TableColumnConfig<AuditLog>>>(() => {
    return [
      {
        id: 'createdAt',
        name: 'Дата',
        template: (log) => <Text variant="body-1">{formatDateTimeRu(log.createdAt)}</Text>,
      },
      {
        id: 'action',
        name: 'Действие',
        template: (log) => {
          const action = resolveTaskAction(log);
          return (
            <Label size="xs" theme={action.theme}>
              {action.label}
            </Label>
          );
        },
      },
      {
        id: 'user',
        name: 'Пользователь',
        template: (log) => (
          <Text variant="body-1">{formatUserName(userById.get(log.userId ?? ''), log.userId)}</Text>
        ),
      },
      {
        id: 'changes',
        name: 'Изменения',
        template: (log) => (
          <Text variant="body-1" color="secondary">
            {formatTaskChanges(log)}
          </Text>
        ),
      },
    ];
  }, [userById]);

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

  const logs = historyQuery.data ?? [];

  if (logs.length === 0) {
    return (
      <EmptyState
        title="История пуста"
        description="Изменений этой задачи пока не было"
      />
    );
  }

  return (
    <div className={styles.wrapper} data-qa="task-history">
      <div className={styles.tableScroll}>
        <Table
          className={styles.table}
          columns={columns}
          data={logs}
          getRowId={(log) => String(log.id)}
          onRowClick={(log) => setDetail(log)}
          width="max"
          wordWrap
          qa="audit-history-table"
        />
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
            <HistoryDetails
              log={detail}
              user={userById.get(detail.userId ?? '')}
            />
          ) : null}
        </Dialog.Body>
        <Dialog.Footer
          onClickButtonCancel={() => setDetail(null)}
          textButtonCancel="Закрыть"
        />
      </Dialog>
    </div>
  );
}
