import { describe, expect, it } from 'vitest';
import { stockReceiptFromApi } from '../../../entities/stock-receipt';
import { asKopecks } from '../../../shared/lib/money';
import {
  applyProductToReceiptRow,
  buildStockReceiptPayload,
  createEmptyReceiptRow,
  initialNewReceiptForm,
  receiptRowPricing,
  stockReceiptFormFromReceipt,
  stockReceiptTotals,
  validateStockReceiptForm,
} from './stock-receipt-form';

describe('stock receipt form model', () => {
  it('maps receipt items and totals from API money fields', () => {
    const receipt = stockReceiptFromApi({
      id: 5,
      number: 'ПР-2026-0001',
      date: '2026-12-29',
      warehouseId: 2,
      warehouseName: 'Основной',
      status: 'posted',
      statusLabel: 'Проведена',
      totalQuantity: 3,
      totalAmount: 35000,
      totalVat: 5500,
      items: [
        {
          id: 11,
          productId: 7,
          sku: 'SKU-7',
          name: 'Товар',
          unit: 'шт',
          quantity: 3,
          unitCost: 10000,
          vatRate: 20,
          amount: 30000,
          vatAmount: 6000,
          position: 1,
        },
      ],
    });

    expect(receipt.totalAmount).toBe(35000);
    expect(receipt.totalVat).toBe(5500);
    expect(receipt.items[0]?.unitCost).toBe(10000);
    expect(receipt.items[0]?.name).toBe('Товар');
  });

  it('calculates row pricing and totals with half-up VAT', () => {
    const row = {
      ...createEmptyReceiptRow(),
      productId: '1',
      quantity: '3',
      unitCost: '100,50',
      vatRate: '20',
    };
    const pricing = receiptRowPricing(row);
    expect(pricing).toEqual({
      quantity: 3,
      unitCost: asKopecks(10050),
      vatRate: 20,
      amount: asKopecks(30150),
      vatAmount: asKopecks(6030),
      totalAmount: asKopecks(36180),
    });
    expect(stockReceiptTotals([row])).toEqual({
      positions: 1,
      quantity: 3,
      amount: asKopecks(30150),
      vat: asKopecks(6030),
      total: asKopecks(36180),
    });
  });

  it('validates required fields and builds payload in kopecks', () => {
    const empty = createEmptyReceiptRow();
    const invalid = {
      number: '',
      date: '2026-12-29',
      warehouseId: '',
      counterpartyId: '',
      comment: '',
      items: [empty],
    };
    const result = validateStockReceiptForm(invalid);
    expect(result.valid).toBe(false);
    expect(result.errors.number).toBeTruthy();
    expect(result.errors.warehouseId).toBeTruthy();
    expect(result.errors.items[empty.key]?.productId).toBeTruthy();
    expect(result.errors.items[empty.key]?.quantity).toBeTruthy();
    expect(result.errors.items[empty.key]?.unitCost).toBeTruthy();

    const valid = {
      ...invalid,
      number: 'ПР-1',
      warehouseId: '2',
      items: [
        {
          ...empty,
          productId: '7',
          quantity: '2',
          unitCost: '150,50',
          vatRate: 'none',
        },
      ],
    };
    expect(validateStockReceiptForm(valid).valid).toBe(true);
    expect(buildStockReceiptPayload(valid)).toEqual({
      number: 'ПР-1',
      date: '2026-12-29',
      warehouseId: 2,
      counterpartyId: null,
      comment: null,
      items: [
        {
          productId: 7,
          quantity: 2,
          unitCost: 15050,
          vatRate: null,
          series: null,
          expiresAt: null,
        },
      ],
    });
  });

  it('starts new receipts and empty receipts without a placeholder row', () => {
    expect(initialNewReceiptForm('2026-12-29')).toMatchObject({
      number: '',
      date: '2026-12-29',
      warehouseId: '',
      counterpartyId: '',
      comment: '',
      items: [],
    });

    const receipt = stockReceiptFromApi({
      id: 6,
      number: 'ПР-2026-0006',
      date: '2026-12-29',
      warehouseId: 2,
      status: 'draft',
      items: [],
    });
    expect(stockReceiptFormFromReceipt(receipt).items).toEqual([]);

    const validation = validateStockReceiptForm({
      number: 'ПР-2026-0006',
      date: '2026-12-29',
      warehouseId: '2',
      counterpartyId: '',
      comment: '',
      items: [],
    });
    expect(validation.valid).toBe(false);
    expect(validation.errors.general).toBe('Добавьте хотя бы одну позицию');
  });

  it('prefills product fields, VAT and cost', () => {
    const row = applyProductToReceiptRow(createEmptyReceiptRow(), {
      id: 9,
      sku: 'SKU-9',
      name: 'Товар 9',
      unit: 'пачка',
      vatRate: 10,
      costPrice: asKopecks(25000),
      costPriceSet: true,
      isSerialTrackable: true,
      salePrice: asKopecks(0),
      isActive: true,
      createdAt: '',
      updatedAt: null,
    });
    expect(row).toMatchObject({
      productId: '9',
      sku: 'SKU-9',
      name: 'Товар 9',
      unit: 'пачка',
      unitCost: '250,00',
      vatRate: '10',
      isSerialTrackable: true,
    });
  });
});
