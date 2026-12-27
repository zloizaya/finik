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

export type UisCallDirection = 'in' | 'out';

export type UisCallStatus = 'ringing' | 'answered' | 'completed' | 'missed' | 'failed';

export interface UisCallLog {
  id: number;
  externalCallId: string;
  direction: UisCallDirection;
  directionLabel: string;
  status: UisCallStatus;
  statusLabel: string;
  fromNumber: string | null;
  toNumber: string | null;
  startedAt: string | null;
  endedAt: string | null;
  durationSeconds: number;
  recordingUrl: string | null;
  counterpartyId: number | null;
  contactId: number | null;
  dealId: number | null;
  employeeUserId: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface UisSettings {
  enabled: boolean;
  apiEndpoint: string;
  tokenConfigured: boolean;
  webhookPath: string | null;
  webhookUrl: string | null;
  webhookConfigured?: boolean;
  webhookError?: string | null;
  employeeMap: Record<string, string>;
}

export interface UpdateUisSettingsPayload {
  isEnabled?: boolean;
  apiEndpoint?: string;
  accessToken?: string;
  employeeMap?: Record<string, string>;
}

export interface UisConnectionTestResult {
  ok: boolean;
  employees: unknown;
}

export interface UisMe {
  userId: number | null;
  extension: string | null;
  employee: string | null;
  configured: boolean;
}

export interface UisCallbackPayload {
  toNumber: string;
  dealId?: number | null;
  counterpartyId?: number | null;
}
