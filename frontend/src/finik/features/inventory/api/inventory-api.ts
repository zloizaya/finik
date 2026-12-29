'use client';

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

import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { apiRequest } from '../../../shared/api/http-client';
import { withPagination, type PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import {
  inventoryValuationFromApi,
  productFromApi,
  stockBalanceFromApi,
  stockMovementFromApi,
  type CreateProductPayload,
  type CreateStockMovementPayload,
  type CreateWarehousePayload,
  type InventoryValuation,
  type Product,
  type ProductFilters,
  type StockBalance,
  type StockMovement,
  type StockMovementFilters,
  type StockTurnoverItem,
  type Warehouse,
  type WarehouseFilters,
} from '../../../entities/inventory';
import type { ProductFilterOptions, ProductNextSku } from '../model/product-filters';

/** GET /products?search=&isActive= */
export function useProductsQuery(
  filters: ProductFilters = {},
  page?: number,
  perPage?: number,
  enabled = true,
) {
  return useQuery({
    queryKey: qk.productList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof productFromApi>[0]>>(
        '/products',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(productFromApi),
      };
    },
    enabled,
  });
}

/** GET /products/{id} */
export function useProductQuery(id: number | null, enabled = true) {
  return useQuery({
    queryKey: qk.product(id ?? 0),
    queryFn: async () =>
      productFromApi(
        await apiRequest<Parameters<typeof productFromApi>[0]>(`/products/${id}`),
      ),
    enabled: enabled && id !== null && id > 0,
  });
}

/** Справочник товаров для выпадающих списков (без пагинации на стороне UI). */
export function useAllProductsQuery(params: { isActive?: boolean } = {}, enabled = true) {
  return useQuery({
    queryKey: qk.products,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof productFromApi>[0]>>(
        '/products',
        { params: withPagination({ isActive: params.isActive }, undefined, 200) },
      );
      return raw.items.map(productFromApi);
    },
    enabled,
  });
}

/** POST /products */
export function useCreateProductMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateProductPayload) =>
      apiRequest<Product>('/products', { method: 'POST', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** PATCH /products/{id} */
export function useUpdateProductMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<Product>(`/products/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** DELETE /products/{id} */
export function useDeleteProductMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/products/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** GET /warehouses?search= */
export function useWarehousesQuery(
  filters: WarehouseFilters = {},
  page?: number,
  perPage?: number,
) {
  return useQuery({
    queryKey: qk.warehouseList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Warehouse>>('/warehouses', {
        params: withPagination(cleanFilters(filters), page, perPage),
      });
      return raw;
    },
  });
}

/** Справочник складов для выпадающих списков. */
export function useAllWarehousesQuery(enabled = true) {
  return useQuery({
    queryKey: qk.warehouses,
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Warehouse>>('/warehouses', {
        params: { page: 1, perPage: 200 },
      });
      return raw.items;
    },
    enabled,
  });
}

/** POST /warehouses */
export function useCreateWarehouseMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateWarehousePayload) =>
      apiRequest<Warehouse>('/warehouses', { method: 'POST', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** PATCH /warehouses/{id} */
export function useUpdateWarehouseMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Record<string, unknown> }) =>
      apiRequest<Warehouse>(`/warehouses/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** DELETE /warehouses/{id} */
export function useDeleteWarehouseMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/warehouses/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}


/** GET /inventory/stock?warehouseId=&productId= */
export function useInventoryStockQuery(
  filters: { warehouseId?: number | null; productId?: number | null } = {},
  enabled = true,
) {
  return useQuery({
    queryKey: ['inventory-stock', filters],
    queryFn: () =>
      apiRequest<StockBalance[]>('/inventory/stock', {
        params: cleanFilters({
          warehouseId: filters.warehouseId ?? undefined,
          productId: filters.productId ?? undefined,
        }),
      }),
    enabled,
  });
}

/** GET /inventory/turnover?warehouseId=&productId=&from=&to= */
export function useInventoryTurnoverQuery(
  filters: { warehouseId?: number | null; productId?: number | null; from?: string; to?: string } = {},
  enabled = true,
) {
  return useQuery({
    queryKey: ['inventory-turnover', filters],
    queryFn: () =>
      apiRequest<StockTurnoverItem[]>('/inventory/turnover', {
        params: cleanFilters({
          warehouseId: filters.warehouseId ?? undefined,
          productId: filters.productId ?? undefined,
          from: filters.from,
          to: filters.to,
        }),
      }),
    enabled,
  });
}

/** GET /inventory/movements?productId=&warehouseId=&type=&from=&to= */
export function useInventoryMovementsQuery(
  filters: StockMovementFilters = {},
  page?: number,
  perPage?: number,
  enabled = true,
) {
  return useQuery({
    queryKey: ['inventory-movements', { ...filters, page, perPage }],
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof stockMovementFromApi>[0]>>(
        '/inventory/movements',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(stockMovementFromApi),
      };
    },
    enabled,
  });
}

/** POST /inventory/movements */
export function useCreateInventoryMovementMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateStockMovementPayload) =>
      apiRequest<StockMovement>('/inventory/movements', { method: 'POST', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** POST /inventory/reserve */
export function useReserveStockMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { productId: number; warehouseId: number; quantity: number }) =>
      apiRequest<StockBalance>('/inventory/reserve', { method: 'POST', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** POST /inventory/unreserve */
export function useUnreserveStockMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: { productId: number; warehouseId: number; quantity: number }) =>
      apiRequest<StockBalance>('/inventory/unreserve', { method: 'POST', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** GET /stock-movements?productId=&warehouseId=&type=&from=&to= */
export function useStockMovementsQuery(
  filters: StockMovementFilters = {},
  page?: number,
  perPage?: number,
) {
  return useQuery({
    queryKey: qk.stockMovementList({ ...filters, page, perPage }),
    queryFn: async () => {
      const raw = await apiRequest<PaginatedResponse<Parameters<typeof stockMovementFromApi>[0]>>(
        '/stock-movements',
        { params: withPagination(cleanFilters(filters), page, perPage) },
      );
      return {
        ...raw,
        items: raw.items.map(stockMovementFromApi),
      };
    },
  });
}

/** POST /stock-movements */
export function useCreateStockMovementMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (payload: CreateStockMovementPayload) =>
      apiRequest<StockMovement>('/stock-movements', { method: 'POST', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** PATCH /stock-movements/{id} */
export function useUpdateStockMovementMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, payload }: { id: number; payload: Partial<CreateStockMovementPayload> }) =>
      apiRequest<StockMovement>(`/stock-movements/${id}`, { method: 'PATCH', body: payload }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** DELETE /stock-movements/{id} */
export function useDeleteStockMovementMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => apiRequest<void>(`/stock-movements/${id}`, { method: 'DELETE' }),
    onSuccess: () => invalidateInventory(queryClient),
  });
}

/** GET /stock/balances?warehouseId=&asOf= */
export function useStockBalancesQuery(
  warehouseId: number | null,
  asOf: string | null,
  enabled = true,
) {
  return useQuery({
    queryKey: qk.stockBalances(warehouseId, asOf),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof stockBalanceFromApi>[0][]>('/stock/balances', {
        params: { warehouseId: warehouseId ?? undefined, asOf: asOf ?? undefined },
      });
      return raw.map(stockBalanceFromApi);
    },
    enabled,
  });
}

export interface RecalculateValuationParams {
  productId?: number | null;
  warehouseId?: number | null;
  dryRun?: boolean;
}

export interface RecalculateValuationResult {
  dryRun: boolean;
  affectedPositions: number;
  affectedMovements: number;
  updatedPositions: number;
  updatedMovements: number;
}

/** POST /stock/recalculate-valuation */
export function useRecalculateValuationMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (params: RecalculateValuationParams) =>
      apiRequest<RecalculateValuationResult>('/stock/recalculate-valuation', {
        method: 'POST',
        body: params,
      }),
    onSuccess: (result) => {
      if (!result.dryRun) invalidateInventory(queryClient);
    },
  });
}

/** GET /reports/inventory-valuation?asOf=&warehouseId= */
export function useInventoryValuationQuery(
  asOf: string,
  warehouseId: number | null = null,
  enabled = true,
) {
  return useQuery({
    queryKey: qk.inventoryValuation(warehouseId, asOf),
    queryFn: async () => {
      const raw = await apiRequest<Parameters<typeof inventoryValuationFromApi>[0]>(
        '/reports/inventory-valuation',
        { params: { asOf, warehouseId: warehouseId ?? undefined } },
      );
      return inventoryValuationFromApi(raw) as InventoryValuation;
    },
    enabled,
  });
}

function cleanFilters(filters: object): Record<string, string | number | boolean | undefined> {
  return Object.fromEntries(
    Object.entries(filters).filter(([, value]) => value !== undefined && value !== null && value !== ''),
  );
}

function invalidateInventory(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: qk.products });
  void queryClient.invalidateQueries({ queryKey: ['product'] });
  void queryClient.invalidateQueries({ queryKey: ['inventory-movements'] });
  void queryClient.invalidateQueries({ queryKey: qk.warehouses });
  void queryClient.invalidateQueries({ queryKey: qk.stockMovements });
  void queryClient.invalidateQueries({ queryKey: ['stock-balances'] });
  void queryClient.invalidateQueries({ queryKey: ['inventory-valuation'] });
  void queryClient.invalidateQueries({ queryKey: ['inventory-stock'] });
  void queryClient.invalidateQueries({ queryKey: ['inventory-turnover'] });
  void queryClient.invalidateQueries({ queryKey: ['reports'] });
}

/** GET /products/filter-options — справочники для расширенных фильтров товаров. */
export function useProductFilterOptionsQuery(enabled = true) {
  return useQuery({
    queryKey: ['products', 'filter-options'],
    queryFn: () => apiRequest<ProductFilterOptions>('/products/filter-options'),
    enabled,
  });
}

/** GET /products/next-sku — предпросмотр следующего SKU (не резервирует значение). */
export function useNextSkuQuery(enabled = true) {
  return useQuery({
    queryKey: ['products', 'next-sku'],
    queryFn: () => apiRequest<ProductNextSku>('/products/next-sku'),
    enabled,
  });
}
