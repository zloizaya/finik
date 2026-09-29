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

'use client';

import { SETTING_KEYS } from '../../../entities/setting';
import { useSettingsQuery } from '../../settings/api/settings-api';
import { useCurrencyConversionQuery } from '../api/currency-api';

/**
 * Базовая (учётная) валюта приложения из настройки `currency.default`.
 * Фолбэк RUB — то же значение, что и дефолт бэкенда.
 */
export function useBaseCurrency(): string {
  const settingsQuery = useSettingsQuery();
  const setting = settingsQuery.data?.find((item) => item.key === SETTING_KEYS.currencyDefault);
  const value = setting?.value;

  return typeof value === 'string' && /^[A-Z]{3}$/.test(value) ? value : 'RUB';
}

export interface BaseAmount {
  /** Сумма в базовой валюте, минорные единицы. */
  amount: number;
  baseCurrency: string;
  /** Обратный пересчёт — сумма в исходной валюте, минорные единицы. */
  originalAmount: number;
  currency: string;
  /** true — базовая валюта совпадает с исходной (конвертация не требуется). */
  sameCurrency: boolean;
  /** true — курс на дату операции найден. */
  hasRate: boolean;
}

/**
 * Пересчитывает сумму из валюты операции в базовую по курсу на дату операции
 * (курс берётся последним на эту дату, включая кросс-курс через базу).
 * Возвращает null, пока базовая валюта неизвестна или курс ещё грузится.
 */
export function useBaseAmount(
  amount: number | null,
  currency: string | null,
  date: string | null,
): BaseAmount | null {
  const baseCurrency = useBaseCurrency();
  const from = currency && currency !== baseCurrency ? currency : null;
  const query = useCurrencyConversionQuery(from, from ? baseCurrency : null, date);
  const rate = query.data?.conversion?.rate ?? null;

  if (amount === null || !currency) return null;
  if (currency === baseCurrency) {
    return {
      amount,
      baseCurrency,
      originalAmount: amount,
      currency,
      sameCurrency: true,
      hasRate: true,
    };
  }
  if (rate === null) {
    return {
      amount: 0,
      baseCurrency,
      originalAmount: amount,
      currency,
      sameCurrency: false,
      hasRate: false,
    };
  }

  return {
    amount: Math.round((amount * rate) / 100),
    baseCurrency,
    originalAmount: Math.round((amount * 100) / rate),
    currency,
    sameCurrency: false,
    hasRate: true,
  };
}
