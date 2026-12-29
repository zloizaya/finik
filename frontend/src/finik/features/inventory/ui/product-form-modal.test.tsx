/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, screen, waitFor } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import type { Product } from '../../../entities/inventory';
import { asKopecks } from '../../../shared/lib/money';
import { ProductFormModal } from './product-form-modal';

const mocks = vi.hoisted(() => ({
  create: vi.fn(),
  update: vi.fn(),
  notifyError: vi.fn(),
  notifySuccess: vi.fn(),
}));

vi.mock('../api/inventory-api', () => ({
  useCreateProductMutation: () => ({ mutateAsync: mocks.create, isPending: false }),
  useUpdateProductMutation: () => ({ mutateAsync: mocks.update, isPending: false }),
  useAllWarehousesQuery: () => ({ data: [], isLoading: false }),
  useInventoryStockQuery: () => ({ data: [], isLoading: false }),
}));

vi.mock('../../../shared/lib/toasts', () => ({
  notifyError: mocks.notifyError,
  notifySuccess: mocks.notifySuccess,
}));

function field(selector: string): HTMLInputElement {
  return document.querySelector<HTMLInputElement>(`[data-qa="${selector}"] input`) as HTMLInputElement;
}

function textarea(selector: string): HTMLTextAreaElement {
  return document.querySelector<HTMLTextAreaElement>(
    `[data-qa="${selector}"] textarea`,
  ) as HTMLTextAreaElement;
}

function fillRequired(): void {
  fireEvent.change(field('product-sku-input'), { target: { value: 'SKU-1' } });
  fireEvent.change(field('product-name-input'), { target: { value: 'Товар' } });
}

function makeProduct(overrides: Partial<Product> = {}): Product {
  return {
    id: 7,
    sku: 'SKU-7',
    name: 'Товар',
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
    quantity: 0,
    hasMovements: false,
    createdAt: '2026-12-22T00:00:00+00:00',
    updatedAt: null,
    ...overrides,
  } as Product;
}

beforeEach(() => {
  mocks.create.mockReset().mockResolvedValue({ id: 1 });
  mocks.update.mockReset().mockResolvedValue({ id: 7 });
  mocks.notifyError.mockReset();
  mocks.notifySuccess.mockReset();
});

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

  it('shows accounting cost helper and submits empty cost as null', async () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    expect(document.querySelector('[data-qa="product-cost-helper"]')).toHaveTextContent(
      'Влияет на стоимость остатков на складе',
    );
    fillRequired();
    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);

    await waitFor(() => expect(mocks.create).toHaveBeenCalledTimes(1));
    expect(mocks.create.mock.calls[0][0]).toMatchObject({ costPrice: null });
  });

  it('submits explicit zero cost as zero', async () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    fillRequired();
    fireEvent.change(field('product-cost-price-input'), { target: { value: '0' } });
    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);

    await waitFor(() => expect(mocks.create).toHaveBeenCalledTimes(1));
    expect(mocks.create.mock.calls[0][0]).toMatchObject({ costPrice: 0 });
  });

  it('rejects negative cost without submitting', async () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    fillRequired();
    fireEvent.change(field('product-cost-price-input'), { target: { value: '-5' } });
    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);

    expect((await screen.findAllByText('Себестоимость не может быть отрицательной')).length).toBeGreaterThan(0);
    expect(mocks.create).not.toHaveBeenCalled();
  });


  it('prefills zero cost and sale price for inline receipt creation and submits cleared values as zero', async () => {
    renderWithProviders(
      <ProductFormModal open onClose={vi.fn()} variant="offcanvas" zeroCostDefaults />,
    );

    const costInput = field('product-cost-price-input');
    const saleInput = field('product-sale-price-input');
    expect(costInput).toHaveValue('0,00');
    expect(saleInput).toHaveValue('0,00');

    fillRequired();
    fireEvent.change(costInput, { target: { value: '' } });
    fireEvent.change(saleInput, { target: { value: '' } });
    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);

    await waitFor(() => expect(mocks.create).toHaveBeenCalledTimes(1));
    expect(mocks.create.mock.calls[0][0]).toMatchObject({ costPrice: 0, salePrice: 0 });
  });

  it('renders description as a full-width textarea on its own row', async () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    const description = textarea('product-description-input');
    expect(description).toBeInTheDocument();
    expect(description.closest('[class*="field"]')).not.toBeNull();
    fillRequired();
    fireEvent.change(description, { target: { value: 'Подробное описание' } });
    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);

    await waitFor(() => expect(mocks.create).toHaveBeenCalledTimes(1));
    expect(mocks.create.mock.calls[0][0]).toMatchObject({ description: 'Подробное описание' });
  });

  it('keeps general catalog create defaults empty for cost when zero defaults are not requested', async () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    expect(field('product-cost-price-input')).toHaveValue('');
    expect(field('product-sale-price-input')).toHaveValue('');
  });

  it('keeps unset cost empty and warns when editing cost with stock movements', async () => {
    renderWithProviders(
      <ProductFormModal
        open
        product={makeProduct({ costPrice: asKopecks(0), costPriceSet: false, hasMovements: true })}
        onClose={vi.fn()}
      />,
    );

    const costInput = field('product-cost-price-input');
    expect(costInput).toHaveValue('');
    fireEvent.change(costInput, { target: { value: '150' } });

    expect(document.querySelector('[data-qa="product-cost-change-warning"]')).toHaveTextContent(
      'Исторические приходы с явной ценой не изменятся автоматически',
    );

    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);
    await waitFor(() => expect(mocks.update).toHaveBeenCalledTimes(1));
    expect(mocks.update.mock.calls[0][0]).toMatchObject({
      id: 7,
      payload: { costPrice: 15000 },
    });
  });
  it('validates sale price and VAT and shows an error summary', async () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    fillRequired();
    fireEvent.change(field('product-sale-price-input'), { target: { value: '-10' } });
    fireEvent.change(field('product-vat-rate-input'), { target: { value: '101' } });
    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);

    expect((await screen.findAllByText('Цена продажи не может быть отрицательной')).length).toBeGreaterThan(0);
    expect((await screen.findAllByText('Ставка НДС должна быть от 0 до 100')).length).toBeGreaterThan(0);
    expect(document.querySelector('[data-qa="product-form-error-summary"]')).toBeInTheDocument();
    expect(mocks.create).not.toHaveBeenCalled();
  });

  it('accepts VAT equal to zero', async () => {
    renderWithProviders(<ProductFormModal open onClose={vi.fn()} />);

    fillRequired();
    fireEvent.change(field('product-vat-rate-input'), { target: { value: '0' } });
    fireEvent.click(document.querySelector('[data-qa="product-submit"]') as HTMLButtonElement);

    await waitFor(() => expect(mocks.create).toHaveBeenCalledTimes(1));
    expect(mocks.create.mock.calls[0][0]).toMatchObject({ vatRate: 0 });
  });

  it('asks for confirmation before closing a dirty form', async () => {
    const onClose = vi.fn();
    renderWithProviders(<ProductFormModal open onClose={onClose} />);

    fireEvent.change(field('product-name-input'), { target: { value: 'Товар' } });
    fireEvent.click(document.querySelector('[data-qa="product-cancel"]') as HTMLButtonElement);

    expect(await screen.findByText('Закрыть форму без сохранения?')).toBeInTheDocument();
    expect(onClose).not.toHaveBeenCalled();
  });
});
