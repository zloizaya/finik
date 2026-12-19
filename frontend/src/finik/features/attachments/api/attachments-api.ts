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

export function attachmentErrorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return 'Не удалось выполнить операцию с вложением.';
}
