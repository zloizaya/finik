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

export interface WazzupSettings {
  apiKeyConfigured: boolean;
  webhookRegistered: boolean;
  webhookRegisteredAt: string | null;
  webhookUri: string | null;
  webhookPath: string | null;
  webhookUrl: string | null;
  webhookError: string | null;
  lastSyncAt: string | null;
}

export interface UpdateWazzupSettingsPayload {
  apiKey?: string | null;
}

export interface WazzupChannel {
  id: number;
  channelId: string;
  transport: string;
  name: string | null;
  status: string;
  statusLabel: string;
  reason: string | null;
  needsAttention: boolean;
  hasQr: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export interface WazzupChannelsResult {
  items: WazzupChannel[];
  total: number;
  lastSyncAt: string | null;
}
