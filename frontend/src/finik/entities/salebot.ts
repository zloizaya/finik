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

export type SalebotMessageDirection = 'in' | 'out';

export interface SalebotClient {
  id: number;
  externalClientId: string;
  platformId: string | null;
  clientType: number | null;
  groupId: string | null;
  name: string | null;
  phone: string | null;
  email: string | null;
  counterpartyId: number | null;
  contactId: number | null;
  dealId: number | null;
  matched: boolean;
  currentFunnelStage: string | null;
  lastMessageAt: string | null;
  syncedAt: string | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface SalebotMessage {
  id: number;
  clientId: number;
  direction: SalebotMessageDirection;
  text: string | null;
  attachments: Record<string, unknown> | null;
  sentAt: string;
  externalMessageId: string | null;
  delivered: boolean | null;
  errorMessage: string | null;
  createdAt: string;
}

export interface SalebotSettings {
  enabled: boolean;
  apiKeyConfigured: boolean;
  defaultGroupId: string | null;
  webhookPath: string;
  webhookUrl: string | null;
  lastSyncAt: string | null;
  notifyDealCreated: boolean;
  notifyDealStage: boolean;
  notifyTaskCreated: boolean;
  dealCreatedTemplate: string;
  dealStageTemplate: string;
  taskCreatedTemplate: string;
}

export interface UpdateSalebotSettingsPayload {
  enabled?: boolean;
  apiKey?: string | null;
  defaultGroupId?: string | null;
  notifyDealCreated?: boolean;
  notifyDealStage?: boolean;
  notifyTaskCreated?: boolean;
  dealCreatedTemplate?: string;
  dealStageTemplate?: string;
  taskCreatedTemplate?: string;
}

export interface SalebotStageMapping {
  id: number;
  salebotFunnelId: string;
  salebotStageId: string;
  salebotStageName: string | null;
  finikPipelineId: number | null;
  finikStageId: number | null;
  matched: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export interface SalebotCounterpartyClient {
  client: SalebotClient;
  messages: SalebotMessage[];
}

export interface SalebotCounterpartyState {
  metrics: {
    lastMessageAt: string | null;
    messagesCount: number;
    currentFunnelStage: string | null;
  };
  clients: SalebotCounterpartyClient[];
}

export interface SalebotSyncResult {
  pages: number;
  syncedAt: string;
}
