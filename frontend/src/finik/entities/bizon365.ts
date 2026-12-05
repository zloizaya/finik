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

import { asKopecks, type Kopecks } from '../shared/lib/money';

export interface Bizon365Settings {
  enabled: boolean;
  projectId: string;
  tokenConfigured: boolean;
  lastSyncAt: string | null;
}

export interface Bizon365Webinar {
  id: number;
  externalId: string;
  type: 'live' | 'auto' | string;
  typeLabel: string;
  title: string;
  startedAt: string | null;
  syncedAt: string;
  createdAt: string;
  updatedAt: string | null;
}

export interface Bizon365Viewer {
  id: number;
  webinarId: number;
  externalViewerId: string;
  email: string | null;
  username: string | null;
  phone: string | null;
  viewDurationSeconds: number;
  finished: boolean;
  utmSource: string | null;
  utmMedium: string | null;
  utmCampaign: string | null;
  counterpartyId: number | null;
  contactId: number | null;
  matched: boolean;
  syncedAt: string;
  createdAt: string;
  updatedAt: string | null;
}

export interface Bizon365Order {
  id: number;
  externalOrderId: string;
  amountKopecks: Kopecks;
  status: string;
  createdAt: string;
  counterpartyId: number | null;
  matched: boolean;
  syncedAt: string;
  updatedAt: string | null;
}

export interface Bizon365CounterpartyActivity {
  activity: {
    lastWebinarAt: string | null;
    webinarsAttendedCount: number;
  };
  viewers: Bizon365Viewer[];
  orders: Bizon365Order[];
}

export interface Bizon365SyncStatus {
  enabled: boolean;
  tokenConfigured: boolean;
  projectId: string;
  lastSyncAt: string | null;
  counts: {
    webinars: number;
    viewers: number;
    orders: number;
    unmatchedViewers: number;
    unmatchedOrders: number;
  };
}

export function bizon365SettingsFromApi(raw: Record<string, unknown>): Bizon365Settings {
  return {
    enabled: raw.enabled === true,
    projectId: String(raw.projectId ?? ''),
    tokenConfigured: raw.tokenConfigured === true,
    lastSyncAt: raw.lastSyncAt == null ? null : String(raw.lastSyncAt),
  };
}

export function bizon365WebinarFromApi(raw: Record<string, unknown>): Bizon365Webinar {
  return {
    id: Number(raw.id ?? 0),
    externalId: String(raw.externalId ?? ''),
    type: String(raw.type ?? ''),
    typeLabel: String(raw.typeLabel ?? raw.type ?? ''),
    title: String(raw.title ?? ''),
    startedAt: raw.startedAt == null ? null : String(raw.startedAt),
    syncedAt: String(raw.syncedAt ?? ''),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: raw.updatedAt == null ? null : String(raw.updatedAt),
  };
}

export function bizon365ViewerFromApi(raw: Record<string, unknown>): Bizon365Viewer {
  return {
    id: Number(raw.id ?? 0),
    webinarId: Number(raw.webinarId ?? 0),
    externalViewerId: String(raw.externalViewerId ?? ''),
    email: raw.email == null ? null : String(raw.email),
    username: raw.username == null ? null : String(raw.username),
    phone: raw.phone == null ? null : String(raw.phone),
    viewDurationSeconds: Number(raw.viewDurationSeconds ?? 0),
    finished: raw.finished === true,
    utmSource: raw.utmSource == null ? null : String(raw.utmSource),
    utmMedium: raw.utmMedium == null ? null : String(raw.utmMedium),
    utmCampaign: raw.utmCampaign == null ? null : String(raw.utmCampaign),
    counterpartyId: raw.counterpartyId == null ? null : Number(raw.counterpartyId),
    contactId: raw.contactId == null ? null : Number(raw.contactId),
    matched: raw.matched === true,
    syncedAt: String(raw.syncedAt ?? ''),
    createdAt: String(raw.createdAt ?? ''),
    updatedAt: raw.updatedAt == null ? null : String(raw.updatedAt),
  };
}

export function bizon365OrderFromApi(raw: Record<string, unknown>): Bizon365Order {
  return {
    id: Number(raw.id ?? 0),
    externalOrderId: String(raw.externalOrderId ?? ''),
    amountKopecks: asKopecks(Number(raw.amountKopecks ?? 0)),
    status: String(raw.status ?? ''),
    createdAt: String(raw.createdAt ?? ''),
    counterpartyId: raw.counterpartyId == null ? null : Number(raw.counterpartyId),
    matched: raw.matched === true,
    syncedAt: String(raw.syncedAt ?? ''),
    updatedAt: raw.updatedAt == null ? null : String(raw.updatedAt),
  };
}
