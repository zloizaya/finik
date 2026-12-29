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

import type { Product } from '../../../entities/inventory';
import type {
  CreatePurchaseRequestPayload,
  PurchasePriority,
  PurchaseRequestDetail,
} from '../../../entities/purchase-request';
import { asKopecks, type Kopecks } from '../../../shared/lib/money';

export const JUSTIFICATION_MAX = 10_000;
export const NOTE_MAX = 1_000;
export const UNIT_MAX = 16;

export interface PurchaseRequestDraftLine {
  /** Стабильный ключ строки для React и ошибок валидации. */
  key: string;
  product: Product | null;
  quantity: string;
  unit: string;
  note: string;
}

export interface PurchaseRequestDraftLineErrors {
  product?: string;
  quantity?: string;
  unit?: string;
  note?: string;
}

export type PurchaseRequestDraftErrors = Record<string, PurchaseRequestDraftLineErrors>;

let lineCounter = 0;

/** Новый ключ строки. Счётчик не сбрасывается — повторные открытия формы безопасны. */
export function nextPurchaseRequestLineKey(): string {
  lineCounter += 1;
  return `line-${lineCounter}`;
}

export function createPurchaseRequestDraftLine(key = nextPurchaseRequestLineKey()): PurchaseRequestDraftLine {
  return {
    key,
    product: null,
    quantity: '1',
    unit: '',
    note: '',
  };
}

/**
 * Преобразует позиции сохранённой заявки в редактируемый черновик.
 * Карточка товара может быть удалена — тогда строка остаётся без товара
 * и требует замены перед сохранением.
 */
export function purchaseRequestDraftLinesFromDetail(
  request: PurchaseRequestDetail,
): PurchaseRequestDraftLine[] {
  return request.items.map((item) => ({
    key: nextPurchaseRequestLineKey(),
    product:
      item.productId === null
        ? null
        : {
            id: item.productId,
            sku: item.productSku ?? '',
            name: item.productName ?? `Товар #${item.productId}`,
            unit: item.unit,
            costPrice: item.estimatedUnitPrice,
            salePrice: item.estimatedUnitPrice,
            vatRate: item.vatRate ?? null,
            isActive: true,
            createdAt: item.createdAt,
            updatedAt: item.updatedAt,
          },
    quantity: String(item.quantity),
    unit: item.unit,
    note: item.note ?? '',
  }));
}

/**
 * Подставляет товар в строку: единицу измерения. Цена и НДС больше не
 * редактируются в форме — их выводит сервер из карточки товара.
 */
export function applyProductToDraftLine(
  line: PurchaseRequestDraftLine,
  product: Product,
): PurchaseRequestDraftLine {
  return {
    ...line,
    product,
    unit: product.unit,
  };
}

/** Целое положительное количество или null. */
export function parseDraftQuantity(value: string): number | null {
  const trimmed = value.trim();
  if (!/^\d+$/.test(trimmed)) return null;
  const quantity = Number(trimmed);
  return Number.isSafeInteger(quantity) && quantity > 0 ? quantity : null;
}

/** Убирает из ввода всё, кроме цифр — маска числового поля количества. */
export function maskDraftQuantityInput(value: string): string {
  return value.replace(/\D+/g, '');
}

export interface PurchaseRequestDraftLinePricing {
  quantity: number;
  unitPrice: Kopecks;
  vatRate: number | null;
  /** Количество × цена за единицу, без НДС. */
  amount: Kopecks;
  /** НДС по ставке товара (справочно, начисляется сверх суммы). */
  vatAmount: Kopecks;
  /** Сумма позиции с НДС. */
  totalAmount: Kopecks;
}

export interface PurchaseRequestDraftTotals {
  /** Сумма всех рассчитанных позиций без НДС — совпадает с totalAmount заявки. */
  amount: Kopecks;
  vatAmount: Kopecks;
  totalAmount: Kopecks;
  /** Сколько позиций участвовало в расчёте (товар выбран, количество корректно). */
  pricedLines: number;
}

function vatForAmount(
  amount: Kopecks,
  vatRate: number | null | undefined,
): Kopecks {
  if (vatRate === null || vatRate === undefined || vatRate <= 0) {
    return asKopecks(0);
  }
  return asKopecks(Math.round((amount * vatRate) / 100));
}

/**
 * Расчёт позиции по товару: цена и НДС берутся из карточки, а не из полей формы.
 * Строка без товара или с некорректным количеством не рассчитывается.
 */
export function purchaseRequestDraftLinePricing(
  line: PurchaseRequestDraftLine,
): PurchaseRequestDraftLinePricing | null {
  // Пустая себестоимость означает, что цена ещё не задана. Явный 0 — валидная
  // учётная себестоимость (например, бонусный товар), его рассчитываем.
  if (line.product === null) return null;
  if (line.product.costPriceSet === false) return null;
  if (line.product.costPriceSet === undefined && line.product.costPrice <= 0) return null;

  const quantity = parseDraftQuantity(line.quantity);
  if (quantity === null) return null;

  const unitPrice = line.product.costPrice;
  const vatRate = line.product.vatRate ?? null;
  const amount = asKopecks(quantity * unitPrice);
  const vatAmount = vatForAmount(amount, vatRate);

  return {
    quantity,
    unitPrice,
    vatRate,
    amount,
    vatAmount,
    totalAmount: asKopecks(amount + vatAmount),
  };
}

/** Итоги заявки по рассчитанным позициям; нерассчитанные строки пропускаются. */
export function purchaseRequestDraftTotals(
  lines: readonly PurchaseRequestDraftLine[],
): PurchaseRequestDraftTotals {
  let amount = 0;
  let vatAmount = 0;
  let pricedLines = 0;

  for (const line of lines) {
    const pricing = purchaseRequestDraftLinePricing(line);
    if (pricing === null) continue;

    amount += pricing.amount;
    vatAmount += pricing.vatAmount;
    pricedLines += 1;
  }

  return {
    amount: asKopecks(amount),
    vatAmount: asKopecks(vatAmount),
    totalAmount: asKopecks(amount + vatAmount),
    pricedLines,
  };
}

/** Есть ли в строке данные, которые пользователь потеряет при удалении. */
export function purchaseRequestDraftLineHasData(line: PurchaseRequestDraftLine): boolean {
  return line.product !== null || line.note.trim() !== '' || line.quantity.trim() !== '1';
}

/** Ставка НДС для read-only поля позиции. */
export function vatRateLabel(vatRate: number | null | undefined): string {
  return vatRate === null || vatRate === undefined ? 'Без НДС' : `${vatRate}%`;
}

export interface PurchaseRequestDraftValidation {
  valid: boolean;
  lineErrors: PurchaseRequestDraftErrors;
  justificationError: string | null;
  formError: string | null;
}

/**
 * Валидация строк и шапки заявки. Возвращает ошибки по ключам строк,
 * чтобы форма показала их рядом с полями, а не одним общим сообщением.
 */
export function validatePurchaseRequestDraft(
  lines: readonly PurchaseRequestDraftLine[],
  justification: string,
): PurchaseRequestDraftValidation {
  const lineErrors: PurchaseRequestDraftErrors = {};

  if (lines.length === 0) {
    return {
      valid: false,
      lineErrors,
      justificationError: null,
      formError: 'Добавьте хотя бы одну позицию',
    };
  }

  for (const line of lines) {
    const errors: PurchaseRequestDraftLineErrors = {};

    if (line.product === null) {
      errors.product = 'Выберите товар';
    }

    if (parseDraftQuantity(line.quantity) === null) {
      errors.quantity = 'Укажите количество больше нуля';
    }

    if (line.unit.trim().length > UNIT_MAX) {
      errors.unit = `Единица измерения товара — не больше ${UNIT_MAX} символов`;
    }

    if (line.note.trim().length > NOTE_MAX) {
      errors.note = `Не больше ${NOTE_MAX} символов`;
    }

    if (Object.keys(errors).length > 0) {
      lineErrors[line.key] = errors;
    }
  }

  const justificationError =
    justification.length > JUSTIFICATION_MAX
      ? `Обоснование — не больше ${JUSTIFICATION_MAX} символов`
      : null;
  const valid = Object.keys(lineErrors).length === 0 && justificationError === null;

  return {
    valid,
    lineErrors,
    justificationError,
    formError: valid ? null : 'Проверьте выделенные поля',
  };
}

export interface PurchaseRequestDraftHeader {
  projectId?: number | null;
  departmentId?: number | null;
  currency?: string;
}

/**
 * Тело POST/PATCH /purchase-requests. Вызывать после успешной валидации:
 * при некорректной строке бросает исключение, чтобы не отправить неполный payload.
 */
export function buildPurchaseRequestPayload(
  priority: PurchasePriority,
  justification: string,
  lines: readonly PurchaseRequestDraftLine[],
  header: PurchaseRequestDraftHeader = {},
): CreatePurchaseRequestPayload {
  if (lines.length === 0) {
    throw new Error('Purchase request must contain at least one item');
  }

  const items = lines.map((line) => {
    const quantity = parseDraftQuantity(line.quantity);

    if (line.product === null || quantity === null) {
      throw new Error('Purchase request draft contains invalid line');
    }

    const note = line.note.trim();

    return {
      productId: line.product.id,
      quantity,
      unit: line.unit.trim() === '' ? null : line.unit.trim(),
      note: note === '' ? null : note,
    };
  });

  const trimmedJustification = justification.trim();

  return {
    priority,
    justification: trimmedJustification === '' ? null : trimmedJustification,
    projectId: header.projectId ?? null,
    departmentId: header.departmentId ?? null,
    currency: header.currency ?? 'RUB',
    items,
  };
}
