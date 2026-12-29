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

/** Document kinds attachments can be bound to (Attachment::ENTITY_TYPES). */
export type AttachmentEntityType =
  | 'transaction'
  | 'invoice'
  | 'vat-invoice'
  | 'contract'
  | 'counterparty'
  | 'document'
  | 'employee'
  | 'stock-receipt';

export const ATTACHMENT_ENTITY_TYPES: readonly AttachmentEntityType[] = [
  'transaction',
  'invoice',
  'vat-invoice',
  'contract',
  'counterparty',
  'document',
  'employee',
  'stock-receipt',
];

/** File attachment of a document (GET /attachments). */
export interface Attachment {
  id: string;
  entityType: AttachmentEntityType;
  entityId: string;
  fileName: string;
  mimeType: string;
  /** Size in bytes. */
  size: number;
  uploadedBy: string;
  createdAt: string;
  downloadUrl: string;
  meta?: Record<string, unknown> | null;
}

interface AttachmentRaw {
  id: string;
  entityType: string;
  entityId: string;
  fileName: string;
  mimeType: string;
  size: number;
  uploadedBy: string;
  createdAt: string;
  downloadUrl: string;
  meta?: Record<string, unknown> | null;
}

/** API returns DATE_ATOM; the UI renders «dd.MM.yyyy HH:mm» from «Y-m-d H:i:s». */
function normalizeCreatedAt(value: string): string {
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) return value;
  const pad = (part: number) => String(part).padStart(2, '0');
  const date = `${parsed.getFullYear()}-${pad(parsed.getMonth() + 1)}-${pad(parsed.getDate())}`;
  return `${date} ${pad(parsed.getHours())}:${pad(parsed.getMinutes())}:${pad(parsed.getSeconds())}`;
}

export function attachmentFromApi(raw: AttachmentRaw): Attachment {
  return {
    id: String(raw.id),
    entityType: (ATTACHMENT_ENTITY_TYPES as readonly string[]).includes(raw.entityType)
      ? (raw.entityType as AttachmentEntityType)
      : 'transaction',
    entityId: String(raw.entityId),
    fileName: raw.fileName,
    mimeType: raw.mimeType,
    size: raw.size,
    uploadedBy: raw.uploadedBy,
    createdAt: normalizeCreatedAt(raw.createdAt),
    downloadUrl: raw.downloadUrl,
    meta: raw.meta ?? null,
  };
}
