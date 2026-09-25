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

import type { PaginatedResponse } from '@/finik/shared/api/pagination';

/** Источник курса: `cbr` — ЦБ РФ, `manual` — введён вручную. */
export type CurrencyRateSource = 'cbr' | 'manual';

export interface CurrencyRate {
  id: number;
  /** Котируемая валюта, ISO 4217. */
  currency: string;
  /** Базовая валюта, ISO 4217. */
  baseCurrency: string;
  /** Курс в минорных единицах базовой валюты на 1 major-единицу (9250 = 92,50 ₽ за 1 USD). */
  rate: number;
  /** Дата курса, YYYY-MM-DD. */
  rateDate: string;
  source: CurrencyRateSource | string;
}

/** Ответ GET /currency/rates: пагинированный список + расчётный кросс-курс. */
export interface CurrencyRatesResult extends PaginatedResponse<CurrencyRate> {
  /** Присутствует, когда заданы оба фильтра `from`/`to`. */
  conversion?: {
    from: string;
    to: string;
    /** null — одинаковые валюты или курс на дату не найден. */
    rate: number | null;
  } | null;
}

export interface CreateCurrencyRatePayload {
  currency: string;
  baseCurrency: string;
  rate: number;
  rateDate: string;
  source?: CurrencyRateSource;
}

export type UpdateCurrencyRatePayload = CreateCurrencyRatePayload;

/** Ответ POST /currency/rates/import. */
export interface CurrencyImportResult {
  date: string;
  baseCurrency: string;
  imported: number;
  skipped: number;
  source: string;
}

export interface CurrencyRateFilters {
  from?: string | null;
  to?: string | null;
  date?: string | null;
  source?: CurrencyRateSource | null;
}
