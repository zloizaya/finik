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

import { describe, expect, it } from 'vitest';
import {
  canMarkPurchaseBatchSent,
  purchaseBatchPdfFileName,
  type PurchaseBatchStatus,
} from './purchase-batch';

describe('purchase batch actions', () => {
  it.each<[PurchaseBatchStatus, boolean]>([
    ['draft', true],
    ['pdf_generated', true],
    ['sent', false],
    ['closed', false],
    ['cancelled', false],
  ])('mark-sent availability for %s is %s', (status, expected) => {
    expect(canMarkPurchaseBatchSent(status)).toBe(expected);
  });

  it('builds the same fallback filename as the backend', () => {
    expect(purchaseBatchPdfFileName('PB-20261130-001')).toBe(
      'purchase-batch-PB-20261130-001.pdf',
    );
  });
});
