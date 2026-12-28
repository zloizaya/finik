'use client';

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useMemo, useState } from 'react';
import {
  Button,
  Icon,
  Label,
  SegmentedRadioGroup,
  Select,
  Skeleton,
  Table,
  Text,
} from '@gravity-ui/uikit';
import type { TableColumnConfig } from '@gravity-ui/uikit';
import { ArrowRotateRight, Xmark } from '@gravity-ui/icons';
import { AppDrawer as Drawer } from '@/finik/shared/ui/app-dialog';
import { ContentCard, EmptyState, ErrorState } from '@/finik/shared/ui';
import { errorToMessage } from '@/finik/shared/lib/form';
import {
  formatSupervisorUptime,
  type SupervisorLogSlice,
  type SupervisorProcess,
  type SupervisorStream,
} from '@/finik/entities/supervisor';
import {
  useSupervisorActivityLogQuery,
  useSupervisorProcessLogQuery,
  useSupervisorProcessesQuery,
} from '../api/supervisor-api';
import styles from './audit-supervisor.module.css';

const TAIL_OPTIONS = [200, 500, 1000] as const;
type TailOption = (typeof TAIL_OPTIONS)[number];

const tailSelectOptions = TAIL_OPTIONS.map((value) => ({
  value: String(value),
  content: `Последние ${value} строк`,
}));

function stateTheme(state: string): 'normal' | 'success' | 'info' | 'warning' | 'danger' {
  switch (state.toUpperCase()) {
    case 'RUNNING':
      return 'success';
    case 'STARTING':
      return 'info';
    case 'BACKOFF':
    case 'STOPPING':
      return 'warning';
    case 'FATAL':
      return 'danger';
    default:
      return 'normal';
  }
}

function logMeta(slice: SupervisorLogSlice | undefined): string {
  if (!slice) return '';
  const parts = [
    `Источник: ${slice.source === 'rpc' ? 'Supervisor XML-RPC' : 'файл'}`,
    `Смещение: ${slice.offset}`,
    `Размер: ${slice.totalSize} байт`,
  ];
  if (slice.truncated) parts.push('показан фрагмент');
  return parts.join(' · ');
}

function LogContent({
  data,
  loading,
  error,
  onRetry,
  qa,
}: {
  data: SupervisorLogSlice | undefined;
  loading: boolean;
  error: unknown;
  onRetry: () => void;
  qa: string;
}) {
  if (loading) {
    return (
      <div className={styles.logSkeleton} data-qa={`${qa}-loading`}>
        {Array.from({ length: 7 }).map((_, index) => (
          <Skeleton key={index} height={18} width={`${60 + ((index * 13) % 35)}%`} />
        ))}
      </div>
    );
  }
  if (error) {
    return <ErrorState message={errorToMessage(error)} onRetry={onRetry} />;
  }
  if (!data || data.content.trim() === '') {
    return <EmptyState title="Лог пуст" description="В выбранном источнике пока нет записей." />;
  }
  return (
    <div className={styles.logBox}>
      <pre className={styles.logViewer} data-qa={qa}>
        {data.content}
      </pre>
      <Text color="secondary" variant="caption-2" className={styles.logMeta} data-qa={`${qa}-meta`}>
        {logMeta(data)}
      </Text>
    </div>
  );
}

export function AuditSupervisorTab() {
  const [tail, setTail] = useState<TailOption>(200);
  const [selectedProcess, setSelectedProcess] = useState<SupervisorProcess | null>(null);
  const [stream, setStream] = useState<SupervisorStream>('stdout');

  const processesQuery = useSupervisorProcessesQuery();
  const activityQuery = useSupervisorActivityLogQuery(tail);
  const processLogQuery = useSupervisorProcessLogQuery(
    selectedProcess?.name ?? null,
    stream,
    tail,
  );

  const processes = processesQuery.data ?? [];

  const processColumns = useMemo<TableColumnConfig<SupervisorProcess>[]>(
    () => [
      {
        id: 'name',
        name: 'Процесс',
        template: (process) => (
          <span className={styles.processName} data-qa={`supervisor-process-${process.name}`}>
            {process.name}
          </span>
        ),
      },
      {
        id: 'state',
        name: 'Состояние',
        template: (process) => (
          <Label theme={stateTheme(process.state)} size="s">
            {process.state || 'UNKNOWN'}
          </Label>
        ),
      },
      {
        id: 'pid',
        name: 'PID',
        width: 90,
        template: (process) => process.pid || '—',
      },
      {
        id: 'uptime',
        name: 'Uptime',
        width: 150,
        template: (process) => formatSupervisorUptime(process.uptime),
      },
      {
        id: 'actions',
        name: 'Логи',
        width: 190,
        align: 'end',
        template: (process) => (
          <div className={styles.processActions}>
            <Button
              view="outlined"
              size="s"
              onClick={() => {
                setStream('stdout');
                setSelectedProcess(process);
              }}
              qa={`supervisor-stdout-${process.name}`}
            >
              stdout
            </Button>
            <Button
              view="outlined"
              size="s"
              onClick={() => {
                setStream('stderr');
                setSelectedProcess(process);
              }}
              qa={`supervisor-stderr-${process.name}`}
            >
              stderr
            </Button>
          </div>
        ),
      },
    ],
    [],
  );

  const openProcessStream = (process: SupervisorProcess, nextStream: SupervisorStream) => {
    setStream(nextStream);
    setSelectedProcess(process);
  };

  return (
    <div className={styles.supervisor} data-qa="audit-supervisor-tab">
      <ContentCard className={styles.card}>
        <div className={styles.cardHeader}>
          <div className={styles.cardHeading}>
            <Text as="h2" variant="subheader-2">
              Процессы Supervisor
            </Text>
            <Text color="secondary" variant="body-2">
              Запущенные программы, состояние и PID
            </Text>
          </div>
          <Button
            view="outlined"
            size="m"
            loading={processesQuery.isFetching}
            onClick={() => void processesQuery.refetch()}
            qa="supervisor-processes-refresh"
          >
            <Icon data={ArrowRotateRight} size={16} />
            Обновить
          </Button>
        </div>

        {processesQuery.isLoading ? (
          <div className={styles.processSkeleton} data-qa="supervisor-processes-loading">
            {Array.from({ length: 4 }).map((_, index) => (
              <Skeleton key={index} height={40} width="100%" />
            ))}
          </div>
        ) : processesQuery.isError ? (
          <ErrorState
            message={errorToMessage(processesQuery.error)}
            onRetry={() => void processesQuery.refetch()}
          />
        ) : processes.length === 0 ? (
          <EmptyState
            title="Процессы не найдены"
            description="Supervisor не вернул ни одного запущенного процесса."
          />
        ) : (
          <>
            <div className={styles.tableWrap}>
              <Table
                width="max"
                data={processes}
                columns={processColumns}
                qa="supervisor-processes-table"
              />
            </div>
            <div className={styles.processCards} data-qa="supervisor-processes-cards">
              {processes.map((process) => (
                <div className={styles.processCard} key={process.name}>
                  <div className={styles.processCardHead}>
                    <Text variant="subheader-1" className={styles.processName}>
                      {process.name}
                    </Text>
                    <Label theme={stateTheme(process.state)} size="s">
                      {process.state || 'UNKNOWN'}
                    </Label>
                  </div>
                  <div className={styles.processCardMeta}>
                    <Text color="secondary" variant="caption-2">
                      PID: {process.pid || '—'}
                    </Text>
                    <Text color="secondary" variant="caption-2">
                      Uptime: {formatSupervisorUptime(process.uptime)}
                    </Text>
                  </div>
                  <div className={styles.processActions}>
                    <Button
                      view="outlined"
                      size="m"
                      onClick={() => openProcessStream(process, 'stdout')}
                    >
                      stdout
                    </Button>
                    <Button
                      view="outlined"
                      size="m"
                      onClick={() => openProcessStream(process, 'stderr')}
                    >
                      stderr
                    </Button>
                  </div>
                </div>
              ))}
            </div>
          </>
        )}
      </ContentCard>

      <ContentCard className={styles.card}>
        <div className={styles.cardHeader}>
          <div className={styles.cardHeading}>
            <Text as="h2" variant="subheader-2">
              Лог Supervisor
            </Text>
            <Text color="secondary" variant="body-2">
              Журнал активности supervisord
            </Text>
          </div>
          <div className={styles.logControls}>
            <Select
              value={[String(tail)]}
              options={tailSelectOptions}
              onUpdate={(values) => {
                const next = Number(values[0]) as TailOption;
                if (TAIL_OPTIONS.includes(next)) setTail(next);
              }}
              width={210}
              qa="supervisor-tail-select"
              aria-label="Количество строк лога"
            />
            <Button
              view="outlined"
              size="m"
              loading={activityQuery.isFetching}
              onClick={() => void activityQuery.refetch()}
              qa="supervisor-activity-refresh"
            >
              <Icon data={ArrowRotateRight} size={16} />
              Обновить
            </Button>
          </div>
        </div>
        <LogContent
          data={activityQuery.data}
          loading={activityQuery.isLoading}
          error={activityQuery.isError ? activityQuery.error : null}
          onRetry={() => void activityQuery.refetch()}
          qa="supervisor-activity-log"
        />
      </ContentCard>

      <Drawer
        open={selectedProcess !== null}
        onOpenChange={(nextOpen) => {
          if (!nextOpen) setSelectedProcess(null);
        }}
        placement="right"
        size={720}
        contentOverflow="visible"
        contentClassName={styles.drawerPanel}
        className={styles.drawerRoot}
        aria-labelledby="supervisor-process-drawer-title"
        qa="supervisor-process-drawer"
      >
        {selectedProcess ? (
          <div className={styles.drawerInner}>
            <header className={styles.drawerHeader}>
              <div className={styles.cardHeading}>
                <Text as="h2" id="supervisor-process-drawer-title" variant="subheader-2">
                  {selectedProcess.name}
                </Text>
                <Text color="secondary" variant="caption-2">
                  PID: {selectedProcess.pid || '—'} · Uptime:{' '}
                  {formatSupervisorUptime(selectedProcess.uptime)}
                </Text>
              </div>
              <Button
                view="flat"
                size="m"
                onClick={() => setSelectedProcess(null)}
                aria-label="Закрыть лог процесса"
                qa="supervisor-process-drawer-close"
              >
                <Icon data={Xmark} size={16} />
              </Button>
            </header>
            <div className={styles.drawerToolbar}>
              <SegmentedRadioGroup
                value={stream}
                onUpdate={(value) => {
                  if (value === 'stdout' || value === 'stderr') setStream(value);
                }}
                qa="supervisor-stream-switch"
              >
                <SegmentedRadioGroup.Option value="stdout">stdout</SegmentedRadioGroup.Option>
                <SegmentedRadioGroup.Option value="stderr">stderr</SegmentedRadioGroup.Option>
              </SegmentedRadioGroup>
              <Button
                view="outlined"
                size="m"
                loading={processLogQuery.isFetching}
                onClick={() => void processLogQuery.refetch()}
                qa="supervisor-process-refresh"
              >
                <Icon data={ArrowRotateRight} size={16} />
                Обновить
              </Button>
            </div>
            <div className={styles.drawerBody}>
              <LogContent
                data={processLogQuery.data}
                loading={processLogQuery.isLoading}
                error={processLogQuery.isError ? processLogQuery.error : null}
                onRetry={() => void processLogQuery.refetch()}
                qa="supervisor-process-log"
              />
            </div>
          </div>
        ) : null}
      </Drawer>
    </div>
  );
}
