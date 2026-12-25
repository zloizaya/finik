/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { ProductFormModal } from './product-form-modal';

vi.mock('../api/inventory-api', () => ({
  useCreateProductMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useUpdateProductMutation: () => ({ mutateAsync: vi.fn(), isPending: false }),
  useAllWarehousesQuery: () => ({ data: [], isLoading: false }),
  useInventoryStockQuery: () => ({ data: [], isLoading: false }),
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

describe('ProductFormModal', () => {
  it('supports right-side offcanvas variant for the products page', () => {
    renderWithProviders(
      <ProductFormModal open onClose={vi.fn()} variant="offcanvas" />,
    );

    const dialog = screen.getByRole('dialog', { name: 'Новый товар' });
    expect(dialog).toHaveAttribute('data-variant', 'offcanvas');
    expect(dialog).toHaveAttribute('data-placement', 'right');
    expect(dialog).toHaveAttribute('data-qa', 'product-form-dialog');
    expect(dialog).toHaveAttribute('aria-modal', 'true');
    expect(screen.getByRole('button', { name: 'Создать' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Отмена' })).toBeInTheDocument();
    const writeOff = document.querySelector('[data-qa="product-write-off-stock-checkbox"] input');
    expect(writeOff).toBeChecked();
  });

  it('keeps centered modal variant by default', () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    const dialog = screen.getByRole('dialog', { name: 'Новый товар' });
    expect(dialog).toHaveAttribute('data-variant', 'modal');
  });
});
