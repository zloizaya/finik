/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type TaxProfileStatus = 'active' | 'inactive' | 'archived';

export interface TaxProfile {
  id: number;
  name: string | null;
  regime: string;
  rate: number | null;
  region: string | null;
  legalEntityId: number | null;
  isActive: boolean;
  periodStart: string | null;
  periodEnd: string | null;
  archivedAt: string | null;
  note: string | null;
  createdAt: string;
}

export interface TaxProfilePayload {
  name: string;
  regime: string;
  rate: number;
  region?: string | null;
  legalEntityId?: number | null;
  isActive?: boolean;
  periodStart?: string | null;
  periodEnd?: string | null;
  note?: string | null;
}

export interface TaxProfileListFilters {
  search?: string;
  regime?: string;
  status?: 'all' | TaxProfileStatus;
  legalEntityId?: number | null;
  page?: number;
  perPage?: number;
  sort?: 'name' | 'regime' | 'createdAt';
  order?: 'asc' | 'desc';
}

export function taxProfileFromApi(raw: Record<string, unknown>): TaxProfile {
  return {
    id: Number(raw.id ?? 0),
    name: typeof raw.name === 'string' ? raw.name : null,
    regime: String(raw.regime ?? ''),
    rate: typeof raw.rate === 'number' ? raw.rate : raw.rate == null ? null : Number(raw.rate),
    region: typeof raw.region === 'string' ? raw.region : null,
    legalEntityId: raw.legalEntityId == null ? null : Number(raw.legalEntityId),
    isActive: raw.isActive === true,
    periodStart: typeof raw.periodStart === 'string' ? raw.periodStart : null,
    periodEnd: typeof raw.periodEnd === 'string' ? raw.periodEnd : null,
    archivedAt: typeof raw.archivedAt === 'string' ? raw.archivedAt : null,
    note: typeof raw.note === 'string' ? raw.note : null,
    createdAt: String(raw.createdAt ?? ''),
  };
}

export function taxProfileStatus(profile: TaxProfile): TaxProfileStatus {
  if (profile.archivedAt) return 'archived';
  return profile.isActive ? 'active' : 'inactive';
}
