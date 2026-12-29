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

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, apiDownload, apiRequest, apiUpload } from '../../../shared/api/http-client';
import { MAX_PER_PAGE, type PaginatedResponse } from '../../../shared/api/pagination';
import { qk } from '../../../shared/api/query-keys';
import { attachmentFromApi, type Attachment, type AttachmentEntityType } from '../../../entities/attachment';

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

/** Server-side limit of the upload endpoint (10 МБ). */
export const ATTACHMENT_MAX_SIZE = 10 * 1024 * 1024;

/** Mirrors the MIME whitelist of AttachmentService. */
export const ATTACHMENT_ACCEPT = [
  'application/pdf',
  'image/png',
  'image/jpeg',
  'image/gif',
  'image/webp',
  'image/heic',
  'text/csv',
  'text/plain',
  'text/xml',
  'application/xml',
  'application/zip',
  'application/msword',
  'application/vnd.ms-excel',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
].join(',');

/** Document kinds supported by stock receipt attachments (Attachment::DOCUMENT_TYPES). */
export type StockReceiptDocumentType = 'receipt' | 'invoice' | 'upd' | 'other';

export const STOCK_RECEIPT_DOCUMENT_TYPE_OPTIONS: ReadonlyArray<{
  value: StockReceiptDocumentType;
  label: string;
}> = [
  { value: 'receipt', label: 'Товарная накладная' },
  { value: 'invoice', label: 'Счёт-фактура' },
  { value: 'upd', label: 'УПД' },
  { value: 'other', label: 'Прочее' },
];

export function stockReceiptDocumentTypeLabel(value: unknown): string {
  return (
    STOCK_RECEIPT_DOCUMENT_TYPE_OPTIONS.find((option) => option.value === value)?.label ??
    'Прочее'
  );
}

/** Whitelist of stock receipt attachments (AttachmentService::STOCK_RECEIPT_MIME_TYPES). */
export const STOCK_RECEIPT_ATTACHMENT_MIME_TYPES: readonly string[] = [
  'application/pdf',
  'image/jpeg',
  'image/png',
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];

const STOCK_RECEIPT_ATTACHMENT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx'] as const;

/** `accept` for the stock receipt file picker (PDF, JPG/JPEG, PNG, DOCX, XLSX). */
export const STOCK_RECEIPT_ATTACHMENT_ACCEPT = STOCK_RECEIPT_ATTACHMENT_EXTENSIONS
  .map((extension) => `.${extension}`)
  .join(',');

/** GET /attachments?entityType=&entityId= — вложения документа. */
export function useAttachmentsQuery(entityType: AttachmentEntityType, entityId: number | null) {
  return useQuery({
    queryKey: qk.attachments(entityType, String(entityId ?? 0)),
    queryFn: async () => {
      const response = await apiRequest<PaginatedResponse<AttachmentRaw>>('/attachments', {
        params: { entityType, entityId: String(entityId ?? ''), page: 1, perPage: MAX_PER_PAGE },
      });
      return response.items.map(attachmentFromApi);
    },
    enabled: entityId !== null,
  });
}

export interface UploadAttachmentInput {
  entityType: AttachmentEntityType;
  entityId: number;
  file: File;
  meta?: Record<string, unknown>;
}

/** POST /attachments (multipart/form-data). */
export function useUploadAttachmentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ entityType, entityId, file, meta }: UploadAttachmentInput) => {
      const formData = new FormData();
      formData.append('file', file, file.name);
      formData.append('entityType', entityType);
      formData.append('entityId', String(entityId));
      if (meta) formData.append('meta', JSON.stringify(meta));
      return apiUpload<AttachmentRaw>('/attachments', formData);
    },
    onSuccess: (_attachment, input) => {
      void queryClient.invalidateQueries({ queryKey: qk.attachments(input.entityType, String(input.entityId)) });
    },
  });
}

/** PATCH /attachments/{id} — обновление метаданных вложения (например, documentType). */
export function useUpdateAttachmentMetaMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({
      id,
      meta,
      documentType,
    }: {
      id: string;
      entityType: AttachmentEntityType;
      entityId: number;
      meta?: Record<string, unknown>;
      documentType?: StockReceiptDocumentType;
    }) => {
      const response = await apiRequest<AttachmentRaw>(`/attachments/${id}`, {
        method: 'PATCH',
        body: {
          ...(meta !== undefined ? { meta } : {}),
          ...(documentType !== undefined ? { documentType } : {}),
        },
      });
      return attachmentFromApi(response);
    },
    onSuccess: (_attachment, input) => {
      void queryClient.invalidateQueries({ queryKey: qk.attachments(input.entityType, String(input.entityId)) });
    },
  });
}

/** DELETE /attachments/{id} */
export function useDeleteAttachmentMutation() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id }: { id: string; entityType: AttachmentEntityType; entityId: number }) =>
      apiRequest<{ deleted: boolean }>(`/attachments/${id}`, { method: 'DELETE' }),
    onSuccess: (_result, input) => {
      void queryClient.invalidateQueries({ queryKey: qk.attachments(input.entityType, String(input.entityId)) });
    },
  });
}

/** GET /attachments/{id} — скачивание вложения. */
export function downloadAttachment(attachment: Attachment): Promise<{ blob: Blob; filename: string }> {
  return apiDownload(attachment.downloadUrl, {}, { fallbackFilename: attachment.fileName });
}

/** Клиентская проверка размера/типа до отправки — сервер проверяет повторно. */
export function validateAttachmentFile(file: File): string | null {
  if (file.size === 0) return 'Файл пуст.';
  if (file.size > ATTACHMENT_MAX_SIZE) return 'Файл больше 10 МБ.';
  return null;
}

function fileExtension(fileName: string): string {
  const dot = fileName.lastIndexOf('.');
  return dot === -1 ? '' : fileName.slice(dot + 1).toLowerCase();
}

/**
 * Проверка файла приёмки до загрузки: только PDF, JPG/JPEG, PNG, DOCX, XLSX
 * и не больше 10 МБ. Сервер проверяет MIME и размер повторно.
 */
export function validateStockReceiptAttachmentFile(file: File): string | null {
  const basic = validateAttachmentFile(file);
  if (basic) return basic;
  const extensionAllowed = (STOCK_RECEIPT_ATTACHMENT_EXTENSIONS as readonly string[]).includes(
    fileExtension(file.name),
  );
  const mime = file.type.trim().toLowerCase();
  const mimeKnown = mime !== '' && mime !== 'application/octet-stream';
  const mimeAllowed = !mimeKnown || STOCK_RECEIPT_ATTACHMENT_MIME_TYPES.includes(mime);
  if (!extensionAllowed || !mimeAllowed) {
    return 'Недопустимый тип файла. Разрешены PDF, JPG, PNG, DOCX и XLSX.';
  }
  return null;
}

export function attachmentErrorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return 'Не удалось выполнить операцию с вложением.';
}
