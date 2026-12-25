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

export type StockMovementType =
  | 'in'
  | 'out'
  | 'adjustment'
  | 'supply'
  | 'demand'
  | 'move'
  | 'loss'
  | 'enter'
  | 'inventory'
  | 'purchase_return'
  | 'sales_return';

export type ProductTrackingType =
  | 'NOT_TRACKED'
  | 'FOOD_SUPPLEMENT'
  | 'MEDICAL_DEVICES'
  | 'PET_FOOD'
  | 'AUTO_FLUIDS'
  | 'GROCERY'
  | 'CHEMISTRY';

export interface ProductSalePrice {
  priceTypeId: number | null;
  value: number;
}

/** Product entity (GET /products). */
export interface Product {
  id: number;
  sku: string;
  name: string;
  unit: string;
  uom?: string;
  article?: string | null;
  code?: string | null;
  barcodes?: string[];
  isWeighted?: boolean;
  isSerialTrackable?: boolean;
  trackingType?: ProductTrackingType | null;
  vatRate: number | null;
  vatEnabled?: boolean;
  folderId?: number | null;
  salePrices?: ProductSalePrice[];
  description?: string | null;
  minStock?: number | null;
  quantity?: number;
  reserveQuantity?: number;
  availableQuantity?: number;
  writeOffStock?: boolean;
  costPrice: Kopecks;
  salePrice: Kopecks;
  isActive: boolean;
  createdAt: string;
  updatedAt: string | null;
}

interface RawProduct {
  id: number;
  sku: string;
  name: string;
  unit: string;
  uom?: string;
  article?: string | null;
  code?: string | null;
  barcodes?: string[];
  isWeighted?: boolean;
  isSerialTrackable?: boolean;
  trackingType?: ProductTrackingType | null;
  costPrice: number;
  salePrice: number;
  vatRate: number | null;
  vatEnabled?: boolean;
  folderId?: number | null;
  salePrices?: ProductSalePrice[];
  description?: string | null;
  minStock?: number | null;
  quantity?: number;
  reserveQuantity?: number;
  availableQuantity?: number;
  writeOffStock?: boolean;
  isActive: boolean;
  createdAt: string;
  updatedAt: string | null;
}

export function productFromApi(raw: RawProduct): Product {
  return {
    ...raw,
    costPrice: asKopecks(raw.costPrice),
    salePrice: asKopecks(raw.salePrice),
  };
}

export interface ProductFilters {
  search?: string;
  isActive?: boolean | null;
}

/** Тело POST /products. Суммы — в копейках. */
export interface CreateProductPayload {
  sku: string;
  name: string;
  unit?: string;
  costPrice?: number;
  salePrice?: number;
  vatRate?: number | null;
  isActive?: boolean;
  article?: string | null;
  code?: string | null;
  barcodes?: string[];
  isWeighted?: boolean;
  isSerialTrackable?: boolean;
  trackingType?: ProductTrackingType | null;
  vatEnabled?: boolean;
  folderId?: number | null;
  salePrices?: ProductSalePrice[];
  description?: string | null;
  minStock?: number | null;
  warehouseId?: number | null;
  quantity?: number;
  writeOffStock?: boolean;
}

/** Warehouse entity (GET /warehouses). */
export interface Warehouse {
  id: number;
  name: string;
  address: string | null;
  code?: string | null;
  isActive?: boolean;
  legalEntityId?: number | null;
  createdAt: string;
  updatedAt: string | null;
}

export interface WarehouseFilters {
  search?: string;
}

/** Тело POST /warehouses. */
export interface CreateWarehousePayload {
  name: string;
  address?: string | null;
  code?: string | null;
  isActive?: boolean;
  legalEntityId?: number | null;
}

/** StockMovement entity (GET /stock-movements). */
export interface StockMovement {
  id: number;
  productId: number;
  productSku: string;
  productName: string;
  unit: string;
  warehouseId: number;
  warehouseName: string;
  type: StockMovementType;
  /** Количество как задано: положительное для in/out, знаковое для adjustment. */
  quantity: number;
  signedQuantity: number;
  unitCost: Kopecks | null;
  totalCost: Kopecks;
  /** Y-m-d */
  date: string;
  transactionId: number | null;
  toWarehouseId?: number | null;
  documentId?: number | null;
  documentNumber?: string | null;
  comment?: string | null;
  dealId?: number | null;
  createdAt: string;
}

interface RawStockMovement {
  id: number;
  productId: number;
  productSku: string;
  productName: string;
  unit: string;
  warehouseId: number;
  warehouseName: string;
  type: string;
  quantity: number;
  signedQuantity: number;
  unitCost: number | null;
  totalCost: number;
  date: string;
  transactionId: number | null;
  toWarehouseId?: number | null;
  documentId?: number | null;
  documentNumber?: string | null;
  comment?: string | null;
  dealId?: number | null;
  createdAt: string;
}

export function stockMovementFromApi(raw: RawStockMovement): StockMovement {
  return {
    ...raw,
    type: raw.type as StockMovementType,
    unitCost: raw.unitCost === null ? null : asKopecks(raw.unitCost),
    totalCost: asKopecks(raw.totalCost),
  };
}

export interface StockMovementFilters {
  productId?: number | null;
  warehouseId?: number | null;
  type?: StockMovementType | null;
  /** Y-m-d */
  from?: string | null;
  to?: string | null;
}

/** Тело POST /stock-movements. `quantity` для adjustment — знаковая разница. */
export interface CreateStockMovementPayload {
  productId: number;
  warehouseId: number;
  type: StockMovementType;
  quantity: number;
  unitCost?: number | null;
  /** Y-m-d */
  date?: string;
  transactionId?: number | null;
  toWarehouseId?: number | null;
  documentId?: number | null;
  documentNumber?: string | null;
  comment?: string | null;
  cost?: number | null;
}

/** Остаток по паре «товар + склад» (GET /stock/balances). */
export interface StockBalance {
  productId: number;
  productSku: string;
  productName: string;
  unit: string;
  warehouseId: number;
  warehouseName: string;
  quantity: number;
  reserve?: number;
  available?: number;
  minStock?: number | null;
}

export interface StockTurnoverItem {
  productId: number;
  productSku: string;
  productName: string;
  unit: string;
  warehouseId: number;
  warehouseName: string;
  openingQuantity: number;
  incomingQuantity: number;
  outgoingQuantity: number;
  closingQuantity: number;
  turnoverQuantity?: number;
}

export interface InventoryValuationItem {
  productId: number;
  sku: string;
  name: string;
  unit: string;
  warehouseId: number | null;
  warehouseName: string | null;
  quantity: number;
  averageUnitCost: Kopecks;
  totalValue: Kopecks;
  movements: number;
  costPrice: Kopecks;
  salePrice: Kopecks;
  vatRate: number | null;
}

export interface InventoryValuation {
  /** Y-m-d */
  asOf: string;
  method: string;
  totalValue: Kopecks;
  totalQuantity: number;
  productCount: number;
  items: InventoryValuationItem[];
}

interface RawValuationItem {
  productId: number;
  sku: string;
  name: string;
  unit: string;
  warehouseId: number | null;
  warehouseName: string | null;
  quantity: number;
  averageUnitCost: number;
  totalValue: number;
  movements: number;
  costPrice: number;
  salePrice: number;
  vatRate: number | null;
}

interface RawValuation {
  asOf: string;
  method: string;
  totalValue: number;
  totalQuantity: number;
  productCount: number;
  items: RawValuationItem[];
}

export function inventoryValuationFromApi(raw: RawValuation): InventoryValuation {
  return {
    ...raw,
    totalValue: asKopecks(raw.totalValue),
    items: raw.items.map((item) => ({
      ...item,
      averageUnitCost: asKopecks(item.averageUnitCost),
      totalValue: asKopecks(item.totalValue),
      costPrice: asKopecks(item.costPrice),
      salePrice: asKopecks(item.salePrice),
    })),
  };
}
