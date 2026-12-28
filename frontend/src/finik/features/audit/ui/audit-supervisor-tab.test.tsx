/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { SupervisorLogSlice, SupervisorProcess } from '../../../entities/supervisor';
import { AuditSupervisorTab } from './audit-supervisor-tab';

const { processesHook, activityHook, processLogHook } = vi.hoisted(() => ({
  processesHook: vi.fn(),
  activityHook: vi.fn(),
  processLogHook: vi.fn(),
}));

vi.mock('../api/supervisor-api', () => ({
  useSupervisorProcessesQuery: processesHook,
  useSupervisorActivityLogQuery: activityHook,
  useSupervisorProcessLogQuery: processLogHook,
}));

const PROCESS: SupervisorProcess = {
  name: 'finik-crm-queue',
  state: 'RUNNING',
  pid: 1234,
  uptime: 3661,
  stdoutLogfile: '/var/log/supervisor/finik-crm-queue.log',
  stderrLogfile: '/var/log/supervisor/finik-crm-queue.err.log',
};

function slice(content: string): SupervisorLogSlice {
  return {
    content,
    offset: 0,
    length: content.length,
    totalSize: content.length,
    truncated: false,
    source: 'rpc',
  };
}

function query(data: unknown, overrides: Record<string, unknown> = {}) {
  return {
    data,
    isLoading: false,
    isFetching: false,
    isError: false,
    error: null,
    refetch: vi.fn(),
    ...overrides,
  };
}

function setup(overrides: { activity?: Record<string, unknown>; processLog?: Record<string, unknown> } = {}) {
  processesHook.mockReturnValue(query([PROCESS]));
  activityHook.mockReturnValue(
    query(slice('supervisord started'), overrides.activity),
  );
  processLogHook.mockReturnValue(
    query(
      slice('warning: retry later'),
      { enabled: true, ...overrides.processLog },
    ),
  );
  return renderWithProviders(<AuditSupervisorTab />);
}

describe('AuditSupervisorTab', () => {
  beforeEach(() => {
    processesHook.mockReset();
    activityHook.mockReset();
    processLogHook.mockReset();
  });

  it('shows processes and supervisor activity log', () => {
    setup();

    expect(screen.getAllByText('finik-crm-queue').length).toBeGreaterThan(0);
    expect(screen.getAllByText('RUNNING').length).toBeGreaterThan(0);
    expect(screen.getAllByText('1234').length).toBeGreaterThan(0);
    expect(screen.getAllByText('1 ч 1 мин').length).toBeGreaterThan(0);
    expect(screen.getByText('supervisord started')).toBeInTheDocument();
    expect(screen.getByText(/Supervisor XML-RPC/)).toBeInTheDocument();
  });

  it('opens process log drawer and switches stream to stderr', () => {
    setup();

    fireEvent.click(screen.getAllByRole('button', { name: 'stderr' })[0]);

    expect(processLogHook).toHaveBeenLastCalledWith('finik-crm-queue', 'stderr', 200);
    expect(screen.getByText('warning: retry later')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Закрыть лог процесса' })).toBeInTheDocument();
    expect(screen.getAllByText(/PID: 1234/).length).toBeGreaterThan(0);
  });

  it('shows an error state with retry for the activity log', () => {
    const refetch = vi.fn();
    setup({ activity: { isError: true, error: new Error('Supervisor недоступен'), data: undefined, refetch } });

    expect(screen.getByText('Supervisor недоступен')).toBeInTheDocument();
    const retryButtons = screen.getAllByRole('button', { name: 'Повторить' });
    fireEvent.click(retryButtons[retryButtons.length - 1]);

    expect(refetch).toHaveBeenCalled();
  });
});
