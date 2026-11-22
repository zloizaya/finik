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

export type DepreciationMethod = 'linear' | 'reducing_balance';
export type FixedAssetStatus = 'active' | 'disposed';

export const DEPRECIATION_METHOD_LABEL: Record<DepreciationMethod, string> = {
  linear: 'Линейный',
  reducing_balance: 'Уменьшаемого остатка',
};

export const FIXED_ASSET_STATUS_LABEL: Record<FixedAssetStatus, string> = {
  active: 'На балансе',
  disposed: 'Списано',
};

/** FixedAsset entity (GET /fixed-assets). */
export interface FixedAsset {
  id: number;
  name: string;
  inventoryNumber: string;
  /** Y-m-d */
  acquiredAt: string;
  initialCost: Kopecks;
  residualValue: Kopecks;
  usefulLifeMonths: number;
  depreciationMethod: DepreciationMethod;
  status: FixedAssetStatus;
  accumulatedDepreciation: Kopecks;
  bookValue: Kopecks;
  /** Y-m-d, null — не списано */
  disposedAt: string | null;
  walletId: number | null;
  walletName: string | null;
  categoryId: number | null;
  categoryName: string | null;
  createdAt: string;
  updatedAt: string | null;
  departmentId?: number | null;
  model?: string | null;
  serialNumber?: string | null;
  color?: string | null;
  assignedEmployeeId?: number | null;
}

interface RawFixedAsset {
  id: number;
  name: string;
  inventoryNumber: string;
  acquiredAt: string;
  initialCost: number;
  residualValue: number;
  usefulLifeMonths: number;
  depreciationMethod: string;
  status: string;
  accumulatedDepreciation: number;
  bookValue: number;
  disposedAt: string | null;
  walletId: number | null;
  walletName: string | null;
  categoryId: number | null;
  categoryName: string | null;
  createdAt: string;
  updatedAt: string | null;
  departmentId?: number | null;
  model?: string | null;
  serialNumber?: string | null;
  color?: string | null;
  assignedEmployeeId?: number | null;
}

export function fixedAssetFromApi(raw: RawFixedAsset): FixedAsset {
  return {
    ...raw,
    initialCost: asKopecks(raw.initialCost),
    residualValue: asKopecks(raw.residualValue),
    depreciationMethod: raw.depreciationMethod as DepreciationMethod,
    status: raw.status as FixedAssetStatus,
    accumulatedDepreciation: asKopecks(raw.accumulatedDepreciation),
    bookValue: asKopecks(raw.bookValue),
  };
}

export interface FixedAssetFilters {
  status?: FixedAssetStatus | null;
  method?: DepreciationMethod | null;
  walletId?: number | null;
}

/** Тело POST /fixed-assets. Суммы — в копейках. */
export interface CreateFixedAssetPayload {
  name: string;
  inventoryNumber: string;
  /** Y-m-d */
  acquiredAt: string;
  initialCost: number;
  residualValue?: number;
  usefulLifeMonths: number;
  depreciationMethod?: DepreciationMethod;
  walletId?: number | null;
  categoryId?: number | null;
  departmentId?: number | null;
  model?: string | null;
  serialNumber?: string | null;
  color?: string | null;
  assignedEmployeeId?: number | null;
}

/** Проводка амортизации (GET /fixed-assets/{id}/depreciation). */
export interface DepreciationEntry {
  id: number;
  assetId: number;
  /** Y-m-d */
  periodStart: string;
  /** Y-m-d */
  periodEnd: string;
  amount: Kopecks;
  createdAt: string;
}

interface RawDepreciationEntry {
  id: number;
  assetId: number;
  periodStart: string;
  periodEnd: string;
  amount: number;
  createdAt: string;
}

export function depreciationEntryFromApi(raw: RawDepreciationEntry): DepreciationEntry {
  return { ...raw, amount: asKopecks(raw.amount) };
}

/** Строка планового графика амортизации. */
export interface DepreciationScheduleRow {
  assetId?: number;
  /** Y-m-d */
  periodStart: string;
  /** Y-m-d */
  periodEnd: string;
  amount: Kopecks;
}

export interface AssetDepreciation {
  asset: FixedAsset;
  entries: DepreciationEntry[];
  totalAccrued: Kopecks;
  schedule: DepreciationScheduleRow[];
}

/** Результат начисления амортизации (POST .../depreciate). */
export interface DepreciationRunResult {
  assetsProcessed: number;
  entriesCreated: number;
  amount: Kopecks;
  assets: { assetId: number; entriesCreated: number; amount: number }[];
}
