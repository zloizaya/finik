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
import {
  asKopecks,
  minorUnitsToInput,
  parseRublesInput,
  type Kopecks,
} from '../../../shared/lib/money';

export const JUSTIFICATION_MAX = 10_000;
export const NOTE_MAX = 1_000;
export const UNIT_MAX = 16;

export interface PurchaseRequestDraftLine {
  /** Стабильный ключ строки для React и ошибок валидации. */
  key: string;
  product: Product | null;
  quantity: string;
  unit: string;
  estimatedPrice: string;
  vatRate: string;
  note: string;
}

export interface PurchaseRequestDraftLineErrors {
  product?: string;
  quantity?: string;
  unit?: string;
  estimatedPrice?: string;
  vatRate?: string;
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
    estimatedPrice: '',
    vatRate: '',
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
            vatRate: item.vatRate,
            isActive: true,
            createdAt: item.createdAt,
            updatedAt: item.updatedAt,
          },
    quantity: String(item.quantity),
    unit: item.unit,
    estimatedPrice: minorUnitsToInput(item.estimatedUnitPrice, 2),
    vatRate: item.vatRate === null ? '' : String(item.vatRate),
    note: item.note ?? '',
  }));
}

/**
 * Подставляет товар в строку: единицу измерения и оценочную цену
 * (из себестоимости товара), не затирая уже введённую пользователем цену.
 */
export function applyProductToDraftLine(
  line: PurchaseRequestDraftLine,
  product: Product,
): PurchaseRequestDraftLine {
  return {
    ...line,
    product,
    unit: product.unit,
    estimatedPrice:
      line.estimatedPrice.trim() === ''
        ? minorUnitsToInput(product.costPrice, 2)
        : line.estimatedPrice,
  };
}

/** Целое положительное количество или null. */
export function parseDraftQuantity(value: string): number | null {
  const trimmed = value.trim();
  if (!/^\d+$/.test(trimmed)) return null;
  const quantity = Number(trimmed);
  return Number.isSafeInteger(quantity) && quantity > 0 ? quantity : null;
}

/** Ставка НДС: пусто -> null, иначе целое 0..100; null — ошибка. */
export function parseDraftVatRate(value: string): number | null | undefined {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  if (!/^\d+$/.test(trimmed)) return undefined;
  const rate = Number(trimmed);
  return Number.isSafeInteger(rate) && rate >= 0 && rate <= 100 ? rate : undefined;
}

/** Сумма строки или null, пока количество/цена некорректны. */
export function draftLineTotal(line: PurchaseRequestDraftLine): Kopecks | null {
  const quantity = parseDraftQuantity(line.quantity);
  const price = parseRublesInput(line.estimatedPrice);
  if (quantity === null || price === null) return null;
  return asKopecks(quantity * price);
}

/** Сумма всех корректно заполненных строк — для живого превью. */
export function draftLinesTotal(lines: readonly PurchaseRequestDraftLine[]): Kopecks {
  let total = 0;
  for (const line of lines) {
    const lineTotal = draftLineTotal(line);
    if (lineTotal !== null) total += lineTotal;
  }
  return asKopecks(total);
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
      errors.quantity = 'Количество должно быть целым больше нуля';
    }

    if (line.estimatedPrice.trim() === '') {
      errors.estimatedPrice = 'Укажите оценочную цену';
    } else if (parseRublesInput(line.estimatedPrice) === null) {
      errors.estimatedPrice = 'Введите сумму в рублях, например 1500 или 1500,50';
    }

    if (parseDraftVatRate(line.vatRate) === undefined) {
      errors.vatRate = 'НДС — целое число от 0 до 100';
    }

    if (line.unit.trim().length > UNIT_MAX) {
      errors.unit = `Не больше ${UNIT_MAX} символов`;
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
    const price = parseRublesInput(line.estimatedPrice);
    const vatRate = parseDraftVatRate(line.vatRate);

    if (line.product === null || quantity === null || price === null || vatRate === undefined) {
      throw new Error('Purchase request draft contains invalid line');
    }

    const note = line.note.trim();

    return {
      productId: line.product.id,
      quantity,
      unit: line.unit.trim() === '' ? null : line.unit.trim(),
      estimatedUnitPrice: price,
      vatRate,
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
