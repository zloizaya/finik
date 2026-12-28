/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type SupervisorStream = 'stdout' | 'stderr';

export interface SupervisorProcess {
  name: string;
  state: string;
  pid: number;
  uptime: number | null;
  stdoutLogfile: string | null;
  stderrLogfile: string | null;
}

export interface SupervisorLogSlice {
  content: string;
  offset: number;
  length: number;
  totalSize: number;
  truncated: boolean;
  source: 'file' | 'rpc';
}

export function formatSupervisorUptime(seconds: number | null): string {
  if (seconds === null || seconds <= 0) return '—';
  const days = Math.floor(seconds / 86400);
  const hours = Math.floor((seconds % 86400) / 3600);
  const minutes = Math.floor((seconds % 3600) / 60);
  const parts: string[] = [];
  if (days > 0) parts.push(`${days} д`);
  if (hours > 0) parts.push(`${hours} ч`);
  if (minutes > 0 || parts.length === 0) parts.push(`${minutes} мин`);
  return parts.join(' ');
}
