/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { renderWithProviders } from '../../../test/render';
import type { Product, StockBalance, StockMovement } from '../../entities/inventory';
import { ProductDetailPage } from './product-detail-page';

const mocks = vi.hoisted(() => ({
  roles: ['admin'] as string[],
  permissions: [] as string[],
  product: null as Product | null,
  stocks: [] as StockBalance[],
  movements: { items: [] as StockMovement[], total: 0, page: 1, perPage: 20, pages: 1 },
}));

vi.mock('../../app/router', () => ({
  currentProductId: () => 7,
  navigate: vi.fn(),
}));

vi.mock('../../features/auth/model/auth-store', () => ({
  useAuthStore: (selector: (state: { roles: string[]; permissions: string[] }) => unknown) =>
    selector({ roles: mocks.roles, permissions: mocks.permissions }),
}));

vi.mock('../../features/inventory/api/inventory-api', () => ({
  useProductQuery: () => ({
    data: mocks.product,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useInventoryStockQuery: () => ({
    data: mocks.stocks,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useAllWarehousesQuery: () => ({
    data: [{ id: 1, name: 'Основной склад', address: null, isActive: true }],
    isLoading: false,
  }),
  useInventoryMovementsQuery: () => ({
    data: mocks.movements,
    isLoading: false,
    isError: false,
    refetch: vi.fn(),
  }),
  useDeleteProductMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
}));

vi.mock('../../features/inventory/ui/product-form-modal', () => ({
  ProductFormModal: () => <div data-qa="product-form-mock" />,
}));

vi.mock('../../features/inventory/ui/stock-movement-form-modal', () => ({
  StockMovementFormModal: () => <div data-qa="stock-movement-mock" />,
}));

vi.mock('../../shared/lib/toasts', () => ({
  notifySuccess: vi.fn(),
  notifyError: vi.fn(),
}));

function makeProduct(overrides: Partial<Product> = {}): Product {
  return {
    id: 7,
    sku: 'SKU-7',
    name: 'Высшая Свечная Магия 2/2',
    unit: 'шт',
    article: null,
    code: null,
    trackingType: null,
    vatRate: null,
    minStock: null,
    description: null,
    costPrice: 12000,
    costPriceSet: true,
    salePrice: 25000,
    isActive: true,
    quantity: 5,
    createdAt: '2026-12-22T00:00:00+00:00',
    updatedAt: null,
    ...overrides,
  } as Product;
}

function makeStock(overrides: Partial<StockBalance> = {}): StockBalance {
  return {
    productId: 7,
    productSku: 'SKU-7',
    productName: 'Высшая Свечная Магия 2/2',
    unit: 'шт',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    quantity: 5,
    reserve: 1,
    available: 4,
    minStock: null,
    costPrice: 12000 as StockBalance['costPrice'],
    costPriceSet: true,
    averageUnitCost: 12000 as StockBalance['averageUnitCost'],
    totalValue: 60000 as StockBalance['totalValue'],
    valuationAvailable: true,
    valuationMethod: 'product_cost',
    ...overrides,
  };
}

function makeMovement(overrides: Partial<StockMovement> = {}): StockMovement {
  return {
    id: 101,
    productId: 7,
    productSku: 'SKU-7',
    productName: 'Высшая Свечная Магия 2/2',
    unit: 'шт',
    warehouseId: 1,
    warehouseName: 'Основной склад',
    type: 'supply',
    quantity: 5,
    signedQuantity: 5,
    unitCost: 12000,
    totalCost: 60000,
    date: '2026-12-20',
    transactionId: null,
    documentNumber: 'SUP-1',
    comment: 'Поставка',
    createdAt: '2026-12-20T10:00:00+00:00',
    ...overrides,
  } as StockMovement;
}

describe('ProductDetailPage', () => {
  beforeEach(() => {
    window.history.replaceState(null, '', '#/products/7');
    mocks.roles = ['admin'];
    mocks.permissions = [];
    mocks.product = makeProduct();
    mocks.stocks = [];
    mocks.movements = { items: [], total: 0, page: 1, perPage: 20, pages: 1 };
  });

  it('renders breadcrumbs, status, KPI, empty sections and neutral empty states', () => {
    renderWithProviders(<ProductDetailPage />);

    expect(screen.getByRole('navigation', { name: 'Хлебные крошки' })).toHaveTextContent('Товары');
    expect(screen.getByRole('heading', { level: 1, name: 'Высшая Свечная Магия 2/2' })).toBeInTheDocument();
    expect(screen.queryByText('Архив')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Редактировать' })).toBeEnabled();
    expect(document.querySelector('[data-qa="product-copy-sku"]')).not.toBeNull();

    const kpi = document.querySelector('[data-qa="product-kpi-grid"]') as HTMLElement;
    expect(kpi.querySelectorAll('article')).toHaveLength(4);
    expect(within(kpi).getByText('Всего на складах')).toBeInTheDocument();
    expect(within(kpi).getByText('Цена продажи')).toBeInTheDocument();
    expect(within(kpi).queryByText('Себестоимость')).not.toBeInTheDocument();
    expect(within(kpi).queryByText('НДС')).not.toBeInTheDocument();

    expect(screen.getAllByText('Не заполнено').length).toBeGreaterThan(0);
    expect(screen.getByText('Остатков пока нет')).toBeInTheDocument();
    expect(screen.getByText('Движений пока нет')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Оприходовать товар' })).toBeEnabled();
    expect(screen.queryByRole('button', { name: 'Создать движение' })).not.toBeInTheDocument();
    expect(screen.getAllByRole('tab')).toHaveLength(6);
    expect(screen.getByRole('tab', { name: 'Идентификация' })).toHaveAttribute('aria-selected', 'true');
    expect(screen.getByRole('button', { name: 'Сбросить фильтры' })).toBeDisabled();
    expect(screen.queryByText(/Активных фильтров/)).not.toBeInTheDocument();

    const scrollSpy = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
    fireEvent.click(screen.getByRole('tab', { name: 'Описание' }));
    expect(screen.getByRole('tab', { name: 'Описание' })).toHaveAttribute('aria-selected', 'true');
    expect(window.location.hash).toContain('section=description');
    expect(scrollSpy).toHaveBeenCalled();
    scrollSpy.mockRestore();
    expect(screen.getByRole('button', { name: 'Редактировать раздел «Идентификация»' })).toBeInTheDocument();
  });

  it('shows stock totals, movements, presets and resets active filters', () => {
    mocks.product = makeProduct({ quantity: 5 });
    mocks.stocks = [makeStock()];
    mocks.movements = {
      items: [makeMovement()],
      total: 1,
      page: 1,
      perPage: 20,
      pages: 1,
    };

    renderWithProviders(<ProductDetailPage />);

    expect(document.querySelector('[data-qa="product-stock-table"]')).not.toBeNull();
    const totalRow = document.querySelector('[data-qa="product-stock-total"]') as HTMLElement;
    expect(within(totalRow).getByText('Итого')).toBeInTheDocument();
    expect(within(totalRow).getByText('5')).toBeInTheDocument();
    expect(within(totalRow).getByText('4')).toBeInTheDocument();

    expect(document.querySelector('[data-qa="product-movements-table"]')).not.toBeNull();
    expect(screen.getAllByText('Поставка').length).toBeGreaterThan(0);
    expect(screen.getByText('SUP-1')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Неделя' }));
    expect(screen.getByText('Активных фильтров: 1')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Сбросить фильтры' })).toBeEnabled();

    fireEvent.click(screen.getByRole('button', { name: 'Сбросить фильтры' }));
    expect(screen.queryByText(/Активных фильтров/)).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Сбросить фильтры' })).toBeDisabled();
  });

  it('disables actions when the user has no product permissions', () => {
    mocks.roles = ['accountant'];
    mocks.permissions = ['inventory/stock'];
    renderWithProviders(<ProductDetailPage />);

    expect(screen.getByRole('button', { name: 'Редактировать' })).toBeDisabled();
    expect(document.querySelector('[data-qa="product-detail-actions"]')).toBeDisabled();
    expect(screen.getByRole('button', { name: 'Оприходовать товар' })).toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Создать движение' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Редактировать раздел/ })).not.toBeInTheDocument();
  });

  it('opens section from URL query and scrolls to it', async () => {
    window.history.replaceState(null, '', '#/products/7?section=description');
    const scrollSpy = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
    renderWithProviders(<ProductDetailPage />);

    expect(screen.getByRole('tab', { name: 'Описание' })).toHaveAttribute('aria-selected', 'true');
    await waitFor(() => expect(scrollSpy).toHaveBeenCalled());
    scrollSpy.mockRestore();
  });

  it('shows archive badge for inactive product', () => {
    mocks.product = makeProduct({ isActive: false });
    renderWithProviders(<ProductDetailPage />);
    expect(screen.getByText('Архив')).toBeInTheDocument();
  });
});
