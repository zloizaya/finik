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

import { describe, expect, it, vi, beforeEach } from 'vitest';
import { screen } from '@testing-library/react';
import { renderWithProviders } from '../../../../test/render';
import { MoneyWithBase } from './money-with-base';
import { useBaseAmount, type BaseAmount } from './base-amount';

vi.mock('./base-amount', () => ({ useBaseAmount: vi.fn() }));

const mockUseBaseAmount = vi.mocked(useBaseAmount);

function baseAmount(overrides: Partial<BaseAmount>): BaseAmount {
  return {
    amount: 8493000,
    baseCurrency: 'RUB',
    originalAmount: 100000,
    currency: 'USD',
    sameCurrency: false,
    hasRate: true,
    ...overrides,
  };
}

describe('MoneyWithBase', () => {
  beforeEach(() => {
    mockUseBaseAmount.mockReset();
  });

  it('renders nothing while amounts are unknown (null / base currency)', () => {
    mockUseBaseAmount.mockReturnValue(null);
    const { container } = renderWithProviders(
      <MoneyWithBase amount={null} currency={null} date="2026-10-06" />,
    );
    expect(container).toBeEmptyDOMElement();

    mockUseBaseAmount.mockReturnValue(baseAmount({ sameCurrency: true }));
    const second = renderWithProviders(
      <MoneyWithBase amount={100000} currency="RUB" date="2026-10-06" />,
    );
    expect(second.container).toBeEmptyDOMElement();
  });

  it('shows the converted amount in the base currency', () => {
    mockUseBaseAmount.mockReturnValue(baseAmount({ amount: 8493000, baseCurrency: 'RUB' }));
    renderWithProviders(<MoneyWithBase amount={100000} currency="USD" date="2026-10-06" qa="base-hint" />);

    // 8493000 коп = 84 930,00 ₽ (строковое сравнение нормализует NBSP)
    expect(screen.getByText('≈ 84 930,00 ₽')).toBeInTheDocument();
    expect(document.querySelector('[data-qa="base-hint"]')).not.toBeNull();
  });

  it('warns instead of silently showing zero when the rate is missing', () => {
    mockUseBaseAmount.mockReturnValue(baseAmount({ amount: 0, hasRate: false }));
    renderWithProviders(<MoneyWithBase amount={100000} currency="USD" date="2026-10-06" />);

    expect(
      screen.getByText('Курс USD/RUB на дату операции не найден'),
    ).toBeInTheDocument();
  });
});
