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

/** Статус сессии импорта: предпросмотр или уже применён. */
export type ImportSessionStatus = 'previewed' | 'committed';

/** Запись журнала импорта (`GET /imports`, `GET /imports/{id}`). */
export interface ImportSession {
  /** Бэкенд отдаёт id строкой — маппится в number. */
  id: number;
  fileName: string;
  size: number;
  status: ImportSessionStatus;
  statusLabel: string;
  columns: string[];
  suggestedMapping: Record<string, number>;
  importedCount: number;
  skippedCount: number;
  /** Сколько строк пропущено как уже импортированные дубли. */
  skippedDuplicatesCount: number;
  errors: string[];
  createdBy: string;
  createdAt: string;
  committedAt: string | null;
}

/** Целевое поле маппинга колонки файла (совпадает с бэкендовым `ImportMapping`). */
export type ImportMappingField =
  | 'date'
  | 'type'
  | 'amount'
  | 'currency'
  | 'counterpartyName'
  | 'counterpartyInn'
  | 'category'
  | 'project'
  | 'description'
  | 'documentNumber';

/** Подписи полей маппинга для мастера. */
export const IMPORT_FIELD_LABELS: Record<ImportMappingField, string> = {
  date: 'Дата',
  type: 'Тип операции',
  amount: 'Сумма',
  currency: 'Валюта',
  counterpartyName: 'Контрагент',
  counterpartyInn: 'ИНН контрагента',
  category: 'Категория',
  project: 'Проект',
  description: 'Описание',
  documentNumber: 'Номер документа',
};

/** Обязательные поля маппинга — commit без них отклоняется (422). */
export const IMPORT_REQUIRED_FIELDS: readonly ImportMappingField[] = ['date', 'type', 'amount'];

/** Опциональные поля маппинга. */
export const IMPORT_OPTIONAL_FIELDS: readonly ImportMappingField[] = [
  'currency',
  'counterpartyName',
  'counterpartyInn',
  'category',
  'project',
  'description',
  'documentNumber',
];

/** Ответ `POST /imports/preview`. */
export interface ImportPreview {
  sessionId: number;
  fileName: string;
  columns: string[];
  sampleRows: string[][];
  suggestedMapping: Record<string, number>;
  detectedEncoding: string | null;
  detectedDelimiter: string | null;
  rowCount: number;
}

/** Ответ `POST /imports/commit`. */
export interface ImportResult {
  imported: number;
  skipped: number;
  /** Сколько строк пропущено как уже импортированные дубли. */
  skippedDuplicates: number;
  errors: string[];
}

/** Тело `POST /imports/commit`. */
export interface ImportCommitPayload {
  sessionId: number;
  mapping: Partial<Record<ImportMappingField, number>>;
  defaults: { walletId: number; categoryId?: number | null };
}

/** Маппинг из предпросмотра, приведённый к типизированному виду. */
export function mappingFromApi(raw: Record<string, number>): Partial<Record<ImportMappingField, number>> {
  const mapping: Partial<Record<ImportMappingField, number>> = {};
  for (const [field, index] of Object.entries(raw)) {
    if (typeof index === 'number') {
      mapping[field as ImportMappingField] = index;
    }
  }
  return mapping;
}

/** Бэкенд отдаёт `id` строкой — приводим к number. */
export function importSessionFromApi(raw: ImportSession): ImportSession {
  return { ...raw, id: Number(raw.id) };
}
