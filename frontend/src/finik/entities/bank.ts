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

/** Настраиваемое поле подключения банка (из GET /bank/providers). */
export interface BankSettingField {
  key: string;
  label: string;
  /** string | password | url | boolean */
  type: string;
  required: boolean;
  secret: boolean;
  placeholder: string | null;
  default: string | null;
}

/** Банковский провайдер (GET /bank/providers). */
export interface BankProvider {
  code: string;
  displayName: string;
  fields: BankSettingField[];
}

/** Значения учётных данных подключения (секретные маскируются '***'). */
export type BankCredentials = Record<string, string | null>;

/** Банковское подключение (GET /bank/connections). */
export interface BankConnection {
  id: number;
  providerCode: string;
  providerDisplayName: string;
  walletId: number;
  walletName: string;
  externalAccountNumber: string;
  displayName: string | null;
  isActive: boolean;
  credentials: BankCredentials;
  /** ISO-8601 */
  createdAt: string;
}

/** Тело POST /bank/connections. */
export interface CreateBankConnectionPayload {
  providerCode: string;
  walletId: number;
  externalAccountNumber: string;
  displayName?: string | null;
  isActive?: boolean;
  credentials?: BankCredentials;
}

/** Тело PATCH /bank/connections/{id}. */
export interface UpdateBankConnectionPayload {
  walletId?: number;
  externalAccountNumber?: string;
  displayName?: string | null;
  isActive?: boolean;
  credentials?: BankCredentials;
}

/** Результат POST /bank/connections/{id}/test. */
export interface BankTestResult {
  ok: boolean;
}

/** Результат POST /bank/statements/sync. */
export interface BankStatementSyncResult {
  status: string;
  operationsImported: number;
  operationsSkipped: number;
  errors: string[];
}

/** Результат POST /bank/correspondents/sync. */
export interface BankCorrespondentsSyncResult {
  status: string;
  created: number;
  updated: number;
  failed: number;
  errors: string[];
  contactsCreated?: number;
  contactsUpdated?: number;
}