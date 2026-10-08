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

import { asKopecks, type Kopecks } from '../shared/lib/money';

/** Wallet entity (GET /wallets). */
export interface Wallet {
  id: number;
  name: string;
  currency: string;
  isActive: boolean;
  /** Юрлицо группы компаний (N4). */
  legalEntityId: number | null;
}

export interface WalletBalance {
  /** Kopecks (API.md: сумма в копейках). */
  balance: Kopecks;
}

export function walletBalanceFromApi(raw: { balance: number }): WalletBalance {
  return { balance: asKopecks(raw.balance) };
}
