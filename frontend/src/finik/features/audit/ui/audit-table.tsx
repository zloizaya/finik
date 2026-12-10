/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Button, Card, Icon, Label, Table, Text, Tooltip } from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ChevronRight } from '@gravity-ui/icons';
import {
  AUDIT_ACTION_LABELS,
  AUDIT_ACTION_THEMES,
  type AuditLog,
  type AuditOrder,
  type AuditSort,
} from '../../../entities/audit';
import { MEDIA_DESKTOP, useMediaQuery } from '../../../shared/lib/use-media-query';
import { SortableHeader } from '../../../shared/ui/data-table';
import { summarizeChanges, auditEntityDescriptor } from '../model/audit-descriptions';
import { formatAuditDateTime, groupAuditLogs } from '../model/audit-dates';
import { AUDIT_DETAILS_ID } from './audit-row-details';
import styles from './audit.module.css';

interface AuditTableProps {
  logs: AuditLog[];
  sort: AuditSort;
  order: AuditOrder;
  onSort: (field: AuditSort) => void;
  onSelect: (log: AuditLog) => void;
  selectedId: number | null;
  busy?: boolean;
}

/** Журнал аудита: desktop-таблица с группировкой по дням, mobile — карточки. */
export function AuditTable({
  logs,
  sort,
  order,
  onSort,
  onSelect,
  selectedId,
  busy = false,
}: AuditTableProps) {
  const isDesktop = useMediaQuery(MEDIA_DESKTOP);
  const groups = groupAuditLogs(logs, new Date(), sort === 'createdAt' ? order : 'desc');

  if (!isDesktop) {
    return (
      <AuditCardList
        logs={logs}
        groups={groups}
        onSelect={onSelect}
        selectedId={selectedId}
        busy={busy}
      />
    );
  }

  const columns: TableColumnConfig<AuditLog>[] = [
    {
      id: 'createdAt',
      name: () => (
        <SortableHeader
          label="Дата и время"
          field="createdAt"
          sort={sort}
          order={order}
          onSort={(field) => onSort(field as AuditSort)}
        />
      ),
      width: '15%',
      template: (log) => (
        <time
          className={styles.dateTime}
          dateTime={log.createdAt.replace(' ', 'T')}
          title={formatAuditDateTime(log.createdAt)}
        >
          {formatAuditDateTime(log.createdAt)}
        </time>
      ),
    },
    {
      id: 'entityType',
      name: 'Сущность',
      width: '17%',
      template: (log) => (
        <span className={styles.entityLabel}>
          {auditEntityDescriptor(log.entityType).label}
        </span>
      ),
    },
    {
      id: 'entityId',
      name: 'ID',
      width: 84,
      align: 'end',
      template: (log) => (
        <Text variant="code-2" className={styles.entityId}>
          {log.entityId}
        </Text>
      ),
    },
    {
      id: 'action',
      name: 'Действие',
      width: 132,
      template: (log) => (
        <Label size="xs" theme={AUDIT_ACTION_THEMES[log.action]}>
          {AUDIT_ACTION_LABELS[log.action] ?? log.action}
        </Label>
      ),
    },
    {
      id: 'user',
      name: () => (
        <SortableHeader
          label="Пользователь"
          field="user"
          sort={sort}
          order={order}
          onSort={(field) => onSort(field as AuditSort)}
        />
      ),
      width: '22%',
      template: (log) => <AuditUserCell log={log} />,
    },
    {
      id: 'changes',
      name: 'Изменения',
      template: (log) => <AuditChangeSummary log={log} />,
    },
    {
      id: 'details',
      name: '',
      width: 56,
      align: 'end',
      template: (log) => (
        <AuditDetailsButton
          log={log}
          selected={selectedId === log.id}
          onSelect={onSelect}
        />
      ),
    },
  ];

  return (
    <div className={styles.tableGroups} aria-busy={busy}>
      {groups.map((group) => (
        <section
          key={group.key}
          className={styles.dayGroup}
          aria-labelledby={`audit-day-${group.key}`}
        >
          <h3 id={`audit-day-${group.key}`} className={styles.daySeparator}>
            {group.label}
          </h3>
          <Table
            columns={columns}
            data={group.logs}
            getRowId={(log) => String(log.id)}
            getRowDescriptor={(log) => ({
              id: String(log.id),
              interactive: true,
              classNames: selectedId === log.id ? [styles.selectedRow] : [],
            })}
            onRowClick={(log) => onSelect(log)}
            width="max"
            className={styles.table}
            qa="audit-table"
            aria-label={`Журнал аудита: ${group.label}`}
          />
        </section>
      ))}
    </div>
  );
}

function AuditCardList({
  logs,
  groups,
  onSelect,
  selectedId,
  busy,
}: {
  logs: AuditLog[];
  groups: ReturnType<typeof groupAuditLogs>;
  onSelect: (log: AuditLog) => void;
  selectedId: number | null;
  busy: boolean;
}) {
  if (logs.length === 0) return null;

  return (
    <div className={styles.cardGroups} aria-busy={busy}>
      {groups.map((group) => (
        <section
          key={group.key}
          className={styles.dayGroup}
          aria-labelledby={`audit-mobile-day-${group.key}`}
        >
          <h3 id={`audit-mobile-day-${group.key}`} className={styles.daySeparator}>
            {group.label}
          </h3>
          <div className={styles.cards} role="list" aria-label={`События: ${group.label}`}>
            {group.logs.map((log) => (
              <AuditCard
                key={log.id}
                log={log}
                selected={selectedId === log.id}
                onSelect={onSelect}
              />
            ))}
          </div>
        </section>
      ))}
    </div>
  );
}

function AuditCard({
  log,
  selected,
  onSelect,
}: {
  log: AuditLog;
  selected: boolean;
  onSelect: (log: AuditLog) => void;
}) {
  const entity = auditEntityDescriptor(log.entityType);
  const summary = summarizeChanges(log);

  return (
    <Card view="outlined" className={styles.auditCard} role="listitem">
      <div className={styles.cardTop}>
        <time
          className={styles.dateTime}
          dateTime={log.createdAt.replace(' ', 'T')}
          title={formatAuditDateTime(log.createdAt)}
        >
          {formatAuditDateTime(log.createdAt)}
        </time>
        <Label size="xs" theme={AUDIT_ACTION_THEMES[log.action]}>
          {AUDIT_ACTION_LABELS[log.action] ?? log.action}
        </Label>
      </div>

      <div className={styles.cardEntity}>
        <span className={styles.entityLabel}>{entity.label}</span>
        <Text variant="code-2" className={styles.entityId}>
          #{log.entityId}
        </Text>
      </div>

      <div className={styles.cardUser}>
        <AuditUserCell log={log} />
      </div>

      <p className={styles.cardSummary} title={summary}>
        {summary}
      </p>

      <div className={styles.cardFooter}>
        <Button
          view="flat"
          size="s"
          onClick={() => onSelect(log)}
          aria-expanded={selected}
          aria-controls={AUDIT_DETAILS_ID}
          aria-label={`Подробнее о событии: ${entity.label} #${log.entityId}`}
          qa={`audit-details-${log.id}`}
        >
          Подробнее
          <Button.Icon>
            <Icon data={ChevronRight} size={16} aria-hidden />
          </Button.Icon>
        </Button>
      </div>
    </Card>
  );
}

function AuditUserCell({ log }: { log: AuditLog }) {
  if (log.userId === null) {
    return <span className={styles.muted}>Система</span>;
  }

  const name = log.userName?.trim();
  const primary = name && name !== '' ? name : `Пользователь #${log.userId}`;

  return (
    <span className={styles.userCell} title={log.userEmail ?? primary}>
      <span className={styles.userName}>{primary}</span>
      {log.userEmail ? <span className={styles.userEmail}>{log.userEmail}</span> : null}
    </span>
  );
}

function AuditChangeSummary({ log }: { log: AuditLog }) {
  const summary = summarizeChanges(log);

  return (
    <Tooltip content={summary} placement="top" openDelay={300}>
      <span className={styles.changeSummary} title={summary}>
        {summary}
      </span>
    </Tooltip>
  );
}

function AuditDetailsButton({
  log,
  selected,
  onSelect,
}: {
  log: AuditLog;
  selected: boolean;
  onSelect: (log: AuditLog) => void;
}) {
  const entity = auditEntityDescriptor(log.entityType);

  return (
    <Button
      view="flat"
      size="s"
      onClick={(event) => {
        event.stopPropagation();
        onSelect(log);
      }}
      aria-expanded={selected}
      aria-controls={AUDIT_DETAILS_ID}
      aria-label={`Подробнее о событии: ${entity.label} #${log.entityId}`}
      qa={`audit-details-${log.id}`}
    >
      <Icon data={ChevronRight} size={16} aria-hidden />
    </Button>
  );
}
